<?php

declare(strict_types=1);

namespace App\Build;

use App\Geofabrik\Region;
use App\Settings\Paths;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Télécharge un extrait Geofabrik et le vérifie avec le fichier .md5 publié à côté (contrôle d'intégrité du
 * transfert, pas de sécurité). Un extrait déjà présent avec la même somme n'est pas re-téléchargé.
 */
final readonly class SourceDownloader
{
    /** @param list<int> $retryDelays */
    public function __construct(
        private HttpClientInterface $httpClient,
        private Paths $paths,
        /** Attente avant chaque nouvel essai (secondes) ; Geofabrik répond parfois 503 aux heures chargées. */
        private array $retryDelays = [30, 120, 300],
    ) {
    }

    /**
     * @param callable(int $done, int $total): void $onProgress appelé régulièrement ; peut lever BuildCancelled
     *
     * @return array{file: string, md5: string, downloaded: bool}
     */
    public function fetch(Region $region, JobLog $log, callable $onProgress): array
    {
        $dir = $this->paths->ensure($this->paths->osmSources());
        $file = $dir.'/'.$region->id.'.osm.pbf';
        $sumFile = $file.'.md5';

        $expected = $this->remoteMd5($region);
        $current = is_file($file) && is_file($sumFile) ? trim((string) file_get_contents($sumFile)) : null;
        if (null !== $expected && $current === $expected) {
            $log->write(\sprintf('%s : extrait local à jour (%s).', $region->name, self::size((int) filesize($file))));

            return ['file' => $file, 'md5' => $expected, 'downloaded' => false];
        }

        $log->write(\sprintf('%s : téléchargement de %s', $region->name, $region->pbfUrl));
        $part = $file.'.part';
        for ($attempt = 1;; ++$attempt) {
            try {
                [$actual, $done] = $this->download($region, $part, $onProgress);
                break;
            } catch (BuildCancelled $e) {
                throw $e;
            } catch (\Throwable $e) {
                $delay = $this->retryDelays[$attempt - 1] ?? null;
                if (null === $delay || !self::isTransient($e)) {
                    throw $e;
                }
                $log->write(\sprintf('%s : %s — nouvel essai dans %d s.', $region->name, $e->getMessage(), $delay));
                for ($waited = 0; $waited < $delay; ++$waited) {
                    sleep(1);
                    $onProgress(0, 0); // laisse passer une annulation pendant l'attente
                }
            }
        }

        $onProgress($done, $done);

        if (null !== $expected && !hash_equals($expected, $actual)) {
            @unlink($part);
            throw new \RuntimeException(\sprintf('%s : somme MD5 incorrecte, téléchargement corrompu.', $region->name));
        }
        rename($part, $file);
        file_put_contents($sumFile, $actual);
        $log->write(\sprintf('%s : %s téléchargés, somme vérifiée.', $region->name, self::size($done)));

        return ['file' => $file, 'md5' => $actual, 'downloaded' => true];
    }

    /**
     * @param callable(int $done, int $total): void $onProgress
     *
     * @return array{0: string, 1: int} somme MD5 et taille reçue
     */
    private function download(Region $region, string $part, callable $onProgress): array
    {
        $out = fopen($part, 'w');
        if (false === $out) {
            throw new \RuntimeException('Écriture impossible : '.$part);
        }
        $context = hash_init('md5');
        $done = 0;
        $lastReport = 0;
        try {
            $response = $this->httpClient->request('GET', $region->pbfUrl, ['timeout' => 60]);
            $total = (int) ($response->getHeaders()['content-length'][0] ?? 0);
            foreach ($this->httpClient->stream($response) as $chunk) {
                $data = $chunk->getContent();
                if ('' === $data) {
                    continue;
                }
                fwrite($out, $data);
                hash_update($context, $data);
                $done += \strlen($data);
                if ($done - $lastReport >= 4 * 1024 * 1024) {
                    $lastReport = $done;
                    $onProgress($done, $total);
                }
            }
        } catch (\Throwable $e) {
            fclose($out);
            @unlink($part);
            throw $e;
        }
        fclose($out);

        return [hash_final($context), $done];
    }

    /** Erreur passagère qui vaut un nouvel essai : réseau coupé, délai dépassé, serveur surchargé (5xx, 429). */
    private static function isTransient(\Throwable $e): bool
    {
        if ($e instanceof TransportExceptionInterface) {
            return true;
        }
        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getResponse()->getStatusCode();

            return $status >= 500 || 429 === $status;
        }

        return false;
    }

    private function remoteMd5(Region $region): ?string
    {
        try {
            $content = $this->httpClient->request('GET', $region->pbfUrl.'.md5', ['timeout' => 30])->getContent();
        } catch (\Throwable) {
            return null;
        }

        return 1 === preg_match('/^([0-9a-f]{32})\b/', $content, $m) ? $m[1] : null;
    }

    public static function size(int $bytes): string
    {
        $units = ['o', 'Ko', 'Mo', 'Go', 'To'];
        $i = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $i < \count($units) - 1) {
            $value /= 1024;
            ++$i;
        }

        return 0 === $i ? $bytes.' o' : number_format($value, 1, ',', ' ').' '.$units[$i];
    }
}
