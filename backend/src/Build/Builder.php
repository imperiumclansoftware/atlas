<?php

declare(strict_types=1);

namespace App\Build;

use App\Entity\BuildJob;
use App\Geofabrik\Catalog;
use App\Settings\Paths;
use App\Settings\Settings;
use App\Tiles\PmTiles\Header;
use App\Tiles\PmTiles\Reader;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Génère un jeu de tuiles : téléchargement des extraits → fusion (osmium, si plusieurs) → Planetiler
 * (profil OpenMapTiles) → contrôle de l'archive → remplacement atomique de <données>/tiles/<slug>.pmtiles.
 *
 * Le rappel $progress(étape, pourcentage, message) est appelé régulièrement ; il enregistre l'avancement et
 * lève BuildCancelled si l'annulation a été demandée.
 */
final readonly class Builder
{
    /** Bornes de progression globale de chaque étape Planetiler (sa sortie annonce « [étape] … NN% »). */
    private const array PLANETILER_STAGES = [
        'sources' => [26, 30], 'lake_centerlines' => [26, 30], 'water_polygons' => [26, 30], 'natural_earth' => [26, 30],
        'osm_pass1' => [30, 45], 'osm_pass2' => [45, 75], 'ne_lakes' => [75, 76], 'boundaries' => [76, 77],
        'agg_stop' => [77, 78], 'sort' => [78, 85], 'archive' => [85, 97],
    ];

    /** Libellés affichés dans la console pour chaque étape de Planetiler. */
    private const array PLANETILER_LABELS = [
        'sources' => 'données mondiales (océans, lacs, Natural Earth)', 'lake_centerlines' => 'données mondiales (lacs)',
        'water_polygons' => 'données mondiales (océans)', 'natural_earth' => 'données mondiales (Natural Earth)',
        'osm_pass1' => 'lecture OSM (1/2)', 'osm_pass2' => 'lecture OSM (2/2)', 'ne_lakes' => 'lacs',
        'boundaries' => 'frontières', 'agg_stop' => 'arrêts de transport', 'sort' => 'tri des tuiles', 'archive' => 'écriture de l’archive',
    ];

    public function __construct(
        private Catalog $catalog,
        private SourceDownloader $downloader,
        private Tools $tools,
        private Settings $settings,
        private Paths $paths,
        private Memory $memory = new Memory(),
    ) {
    }

    /**
     * @param callable(string, int, ?string): void $progress
     *
     * @return array{published: bool, message: string, header?: Header, metadata?: array<string, mixed>, fingerprint: string, size?: int}
     */
    public function build(BuildJob $job, JobLog $log, callable $progress): array
    {
        $tileset = $job->getTileset();
        $fs = new Filesystem();
        $tmp = $this->paths->ensure($this->paths->tmp());
        $work = $tmp.'/'.$job->getId()->toRfc4122();
        $merged = $work.'.osm.pbf';
        $output = $work.'.pmtiles';

        try {
            // 1. Sources
            $progress('download', 1, 'Catalogue Geofabrik');
            $selected = $tileset->getRegions();
            if ([] === $selected) {
                throw new \RuntimeException('Aucune région sélectionnée.');
            }
            // Jeux créés avant le contrôle à l'enregistrement : on ignore les régions déjà couvertes.
            foreach ($this->catalog->covered($selected) as $id => $parent) {
                $log->write(\sprintf('%s : déjà incluse dans %s, ignorée.', $this->catalog->get($id)->name ?? $id, $this->catalog->get($parent)->name ?? $parent));
            }
            $regions = $this->catalog->withoutCovered($selected);
            $sources = [];
            foreach ($regions as $i => $id) {
                $region = $this->catalog->get($id) ?? throw new \RuntimeException(\sprintf('Région « %s » absente du catalogue Geofabrik.', $id));
                $span = 24 / \count($regions);
                $from = 1 + (int) ($i * $span);
                $progress('download', $from, 'Téléchargement : '.$region->name);
                $sources[] = $this->downloader->fetch($region, $log, function (int $done, int $total) use ($progress, $from, $span, $region): void {
                    $ratio = $total > 0 ? min(1, $done / $total) : 0;
                    $progress('download', $from + (int) ($ratio * $span), \sprintf('Téléchargement : %s (%s)', $region->name, SourceDownloader::size($done)));
                });
            }

            $fingerprint = hash('sha256', json_encode([
                'sources' => array_column($sources, 'md5'),
                'maxZoom' => $tileset->getMaxZoom(),
                'planetiler' => @filesize($this->tools->planetilerJar) ?: null,
            ], \JSON_THROW_ON_ERROR));
            if (!$job->isForce() && $fingerprint === $tileset->getFingerprint() && is_file($this->paths->tileFile($tileset->getSlug()))) {
                $log->write('Données et paramètres inchangés depuis la dernière génération : rien à faire.');

                return ['published' => false, 'message' => 'Aucune nouvelle donnée depuis la dernière génération.', 'fingerprint' => $fingerprint];
            }

            // 2. Fusion
            if (\count($sources) > 1) {
                $progress('merge', 25, 'Fusion des extraits (osmium)');
                $log->write('Fusion de '.\count($sources).' extraits avec osmium…');
                $this->run([$this->tools->osmium, 'merge', ...array_column($sources, 'file'), '-o', $merged, '--overwrite', '--no-progress'], $log, $progress, 'merge', 25);
                $input = $merged;
            } else {
                $input = $sources[0]['file'];
            }

            // 3. Planetiler
            $this->warnIfLowDisk((int) filesize($input), $log);
            $progress('generate', 26, 'Génération des tuiles (Planetiler)');
            [$heap, $lowMemory] = $this->checkMemory((int) filesize($input), $log);
            $command = [
                $this->tools->java,
                Memory::javaOption($heap),
                '-jar', $this->tools->planetilerJar,
                '--osm-path='.$input,
                '--output='.$output,
                '--download-dir='.$this->paths->ensure($this->paths->planetilerSources()),
                '--download=true',
                '--tmpdir='.$work,
                '--maxzoom='.$tileset->getMaxZoom(),
                '--loginterval=5s',
                '--force',
            ];
            if ($lowMemory) {
                // Fichiers temporaires (plus de 150 Go pour l'Europe en zoom 15) lus normalement plutôt que projetés en
                // mémoire : sur un serveur juste en mémoire, la projection fait tuer Java pendant l'écriture de l'archive.
                $command[] = '--mmap-temp=false';
            }
            $threads = $this->settings->int(Settings::BUILD_THREADS);
            if ($threads > 0) {
                $command[] = '--threads='.$threads;
            }
            $log->write('Planetiler : '.implode(' ', array_slice($command, 4)));
            $this->run($command, $log, $progress, 'generate', 26, $this->paths->planetilerSources());

            // 4. Contrôle et publication
            $progress('publish', 98, 'Contrôle de l’archive');
            $reader = new Reader($output);
            $header = $reader->header();
            if (Header::TYPE_MVT !== $header->tileType || 0 === $header->addressedTiles) {
                throw new \RuntimeException('Archive générée invalide (aucune tuile vectorielle).');
            }
            $metadata = $reader->metadata();
            unset($reader);

            $target = $this->paths->tileFile($tileset->getSlug());
            $this->paths->ensure(\dirname($target));
            @chmod($output, 0640);
            if (!rename($output, $target)) {
                throw new \RuntimeException('Impossible de publier l’archive générée.');
            }
            $size = (int) filesize($target);
            $log->write(\sprintf('Publié : %s (%s, %d tuiles, zooms %d à %d).', basename($target), SourceDownloader::size($size), $header->addressedTiles, $header->minZoom, $header->maxZoom));

            if (!$this->settings->bool(Settings::KEEP_SOURCES)) {
                foreach ($sources as $source) {
                    $fs->remove([$source['file'], $source['file'].'.md5']);
                }
                $log->write('Extraits OSM supprimés (réglage « conserver les extraits » désactivé).');
            }

            return ['published' => true, 'message' => 'Jeu de tuiles publié.', 'header' => $header, 'metadata' => $metadata, 'fingerprint' => $fingerprint, 'size' => $size];
        } finally {
            $fs->remove([$work, $merged, $output]);
        }
    }

    /**
     * @param list<string>                         $command
     * @param callable(string, int, ?string): void $progress
     */
    private function run(array $command, JobLog $log, callable $progress, string $stage, int $base, ?string $cwd = null): void
    {
        // Planetiler interprète toute variable d'environnement PLANETILER_* comme une option : on n'en transmet aucune.
        $env = ['LANG' => 'C.UTF-8'];
        foreach (array_keys(getenv()) as $name) {
            if (str_starts_with($name, 'PLANETILER_')) {
                $env[$name] = false;
            }
        }
        $process = new Process($command, $cwd, $env, null, null);
        $process->start();
        $current = $base;
        $buffer = '';
        $label = null;
        $announced = null;
        $outOfMemory = false;
        try {
            while ($process->isRunning()) {
                usleep(500_000);
                $chunk = $process->getIncrementalOutput().$process->getIncrementalErrorOutput();
                if ('' !== $chunk) {
                    $log->raw($chunk);
                    $buffer .= $chunk;
                    $lines = explode("\n", $buffer);
                    $buffer = (string) array_pop($lines);
                    foreach ($lines as $line) {
                        $outOfMemory = $outOfMemory || str_contains($line, 'OutOfMemoryError');
                        $current = max($current, $this->parseProgress($line) ?? $current);
                        if (1 === preg_match('/\[([a-z_0-9]+)\]/', $line, $m) && isset(self::PLANETILER_LABELS[$m[1]])) {
                            $label = 'Planetiler : '.self::PLANETILER_LABELS[$m[1]];
                        }
                    }
                }
                $progress($stage, $current, $label !== $announced ? $label : null);
                $announced = $label;
            }
        } catch (BuildCancelled $e) {
            $log->write('Annulation : arrêt du processus…');
            $process->stop(15);
            throw $e;
        }
        $rest = $process->getIncrementalOutput().$process->getIncrementalErrorOutput();
        if ('' !== $rest) {
            $log->raw($rest);
        }
        if (!$process->isSuccessful()) {
            throw new \RuntimeException(self::failure(basename($command[0]), $process->getExitCode() ?? -1, $outOfMemory));
        }
    }

    /** « 0:01:05 [osm_pass2]  ways: [ 1.2M 45% 30k/s ] … » → avancement global. */
    private function parseProgress(string $line): ?int
    {
        if (1 !== preg_match('/\[([a-z_0-9]+)\]/', $line, $m) || !isset(self::PLANETILER_STAGES[$m[1]])) {
            return null;
        }
        [$from, $to] = self::PLANETILER_STAGES[$m[1]];
        $ratio = 1 === preg_match('/\s(\d{1,3})%/', $line, $p) ? min(100, (int) $p[1]) / 100 : 0;

        return $from + (int) (($to - $from) * $ratio);
    }

    /**
     * Taille du tas Java, et mode « mémoire réduite » si la zone dépasse visiblement la mémoire libre du serveur
     * (on tente quand même : le swap ou une estimation prudente peuvent suffire).
     *
     * @return array{0: int|null, 1: bool} tas Java, mode mémoire réduite
     */
    private function checkMemory(int $inputBytes, JobLog $log): array
    {
        $setting = $this->settings->string(Settings::JAVA_MEMORY);
        $heap = $this->memory->heap($setting);
        $available = $this->memory->available();
        $log->write(\sprintf(
            'Mémoire : %s disponible, tas Java %s (%s), extrait OSM de %s.',
            null === $available ? 'inconnue' : SourceDownloader::size($available),
            null === $heap ? '50 % de la RAM' : SourceDownloader::size($heap),
            '' === $setting ? 'réglage automatique' : 'réglage « Mémoire Java »',
            SourceDownloader::size($inputBytes),
        ));
        $needed = Memory::needed($inputBytes);
        $lowMemory = null !== $available && $needed > $available;
        if ($lowMemory) {
            $log->write(\sprintf(
                'Attention : une zone de cette taille demande environ %s de mémoire (tas Java + cache), %s seulement sont libres. '
                .'Mode mémoire réduite : fichiers temporaires lus sans projection en mémoire (plus lent). '
                .'En cas d’échec : choisir des pays plutôt qu’un continent, baisser le zoom maximal, ou libérer de la mémoire.',
                SourceDownloader::size($needed),
                SourceDownloader::size($available),
            ));
        }

        return [$heap, $lowMemory];
    }

    /** Message d'échec d'un outil externe, explicite pour les arrêts faute de mémoire. */
    public static function failure(string $tool, int $code, bool $outOfMemory): string
    {
        if ($outOfMemory) {
            return 'Mémoire Java insuffisante pour cette zone. Réduire la zone ou le zoom maximal, ou augmenter « Mémoire Java » dans les réglages.';
        }
        if (137 === $code) {
            return \sprintf('%s a été arrêté par le système (code 137), presque toujours faute de mémoire. '
                .'Réduire la zone (des pays plutôt qu’un continent) ou le zoom maximal, ou libérer de la mémoire sur le serveur.', $tool);
        }

        return \sprintf('%s a échoué (code %d). Voir le journal.', $tool, $code);
    }

    private function warnIfLowDisk(int $inputBytes, JobLog $log): void
    {
        $free = @disk_free_space($this->paths->data);
        if (false !== $free && $free < 3 * $inputBytes) {
            $log->write(\sprintf('Attention : %s libres pour un extrait de %s ; Planetiler peut manquer de place.', SourceDownloader::size((int) $free), SourceDownloader::size($inputBytes)));
        }
    }

    /**
     * Date des données OSM annoncée par Planetiler dans les métadonnées de l'archive.
     *
     * @param array<string, mixed> $metadata
     */
    public static function dataDate(array $metadata): ?\DateTimeImmutable
    {
        $value = $metadata['planetiler:osm:osmosisreplicationtime'] ?? null;
        if (!\is_string($value) || '' === $value) {
            return null;
        }
        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }

        // Extraits fusionnés par osmium : l'horodatage de réplication est perdu et Planetiler écrit l'époque Unix.
        return $date->getTimestamp() > 946684800 ? $date : null;
    }
}
