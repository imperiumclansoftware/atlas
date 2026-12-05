<?php

declare(strict_types=1);

namespace App\Geofabrik;

use App\Settings\Paths;
use App\Settings\Settings;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Catalogue des extraits Geofabrik (index-v1-nogeom.json), mis en cache 24 h dans <données>/cache.
 * Seules les URL de téléchargement situées sous l'adresse Geofabrik réglée sont retenues.
 */
final class Catalog
{
    private const int TTL = 86400;

    /** @var array<string, Region>|null */
    private ?array $regions = null;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly Settings $settings,
        private readonly Paths $paths,
    ) {
    }

    /** @return array<string, Region> */
    public function regions(bool $refresh = false): array
    {
        if (null !== $this->regions && !$refresh) {
            return $this->regions;
        }
        $file = $this->paths->ensure($this->paths->data.'/cache').'/geofabrik-index.json';
        $fresh = is_file($file) && (time() - (int) filemtime($file)) < self::TTL;
        if ($refresh || !$fresh) {
            try {
                $this->download($file);
            } catch (\Throwable $e) {
                if (!is_file($file)) {
                    throw new \RuntimeException('Catalogue Geofabrik injoignable : '.$e->getMessage(), 0, $e);
                }
                // Catalogue périmé mais présent : on s'en contente.
            }
        }

        return $this->regions = $this->parse((string) file_get_contents($file));
    }

    public function get(string $id): ?Region
    {
        return $this->regions()[$id] ?? null;
    }

    /**
     * Régions déjà contenues dans une autre région de la liste (ex. « france » quand « europe » est choisie) :
     * identifiant → région englobante. Les télécharger et les fusionner ne ferait que dupliquer des données.
     *
     * @param list<string> $ids
     *
     * @return array<string, string>
     */
    public function covered(array $ids): array
    {
        $selected = array_flip($ids);
        $covered = [];
        foreach ($ids as $id) {
            $parent = $this->get($id)?->parent;
            for ($depth = 0; null !== $parent && $depth < 10; ++$depth) {
                if (isset($selected[$parent])) {
                    $covered[$id] = $parent;
                }
                $parent = $this->get($parent)?->parent;
            }
        }

        return $covered;
    }

    /**
     * La liste sans les régions déjà couvertes, ordre conservé.
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    public function withoutCovered(array $ids): array
    {
        $covered = $this->covered($ids);

        return array_values(array_filter(array_unique($ids), static fn (string $id): bool => !isset($covered[$id])));
    }

    public function cachedAt(): ?\DateTimeImmutable
    {
        $file = $this->paths->data.'/cache/geofabrik-index.json';

        return is_file($file) ? new \DateTimeImmutable('@'.filemtime($file)) : null;
    }

    private function download(string $file): void
    {
        $base = rtrim($this->settings->string(Settings::GEOFABRIK_URL), '/');
        $response = $this->httpClient->request('GET', $base.'/index-v1-nogeom.json', ['timeout' => 30, 'max_duration' => 120]);
        $content = $response->getContent();
        $this->parse($content); // valide avant de remplacer le cache
        $tmp = $file.'.tmp';
        file_put_contents($tmp, $content);
        rename($tmp, $file);
    }

    /** @return array<string, Region> */
    private function parse(string $json): array
    {
        $data = json_decode($json, true);
        if (!\is_array($data) || !\is_array($data['features'] ?? null)) {
            throw new \RuntimeException('Catalogue Geofabrik invalide.');
        }
        $base = rtrim($this->settings->string(Settings::GEOFABRIK_URL), '/').'/';

        $regions = [];
        foreach ($data['features'] as $feature) {
            $p = \is_array($feature) && \is_array($feature['properties'] ?? null) ? $feature['properties'] : null;
            $id = $p['id'] ?? null;
            $name = $p['name'] ?? null;
            $pbf = \is_array($p['urls'] ?? null) ? ($p['urls']['pbf'] ?? null) : null;
            if (!\is_string($id) || 1 !== preg_match('/^[a-z0-9][a-z0-9_-]{0,80}$/', $id) || !\is_string($name)
                || !\is_string($pbf) || !str_starts_with($pbf, $base) || !str_ends_with($pbf, '.osm.pbf')) {
                continue;
            }
            $parent = $p['parent'] ?? null;
            $iso = $p['iso3166-1:alpha2'] ?? null;
            $regions[$id] = new Region(
                id: $id,
                name: $name,
                parent: \is_string($parent) ? $parent : null,
                pbfUrl: $pbf,
                iso: \is_array($iso) ? array_values(array_filter($iso, \is_string(...))) : [],
            );
        }
        if ([] === $regions) {
            throw new \RuntimeException('Catalogue Geofabrik vide.');
        }

        return $regions;
    }
}
