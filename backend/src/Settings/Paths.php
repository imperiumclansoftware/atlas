<?php

declare(strict_types=1);

namespace App\Settings;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Emplacements sur disque. Tout ce qui est persistant vit sous le dossier de données (volume /data en Docker).
 */
final readonly class Paths
{
    public function __construct(
        #[Autowire('%env(string:default:atlas_default_data_dir:ATLAS_DATA_DIR)%')]
        public string $data,
        #[Autowire('%env(string:default:atlas_default_assets_dir:ATLAS_ASSETS_DIR)%')]
        public string $assets,
    ) {
    }

    public function tiles(): string
    {
        return $this->data.'/tiles';
    }

    public function tileFile(string $slug): string
    {
        return $this->tiles().'/'.$slug.'.pmtiles';
    }

    /** Extraits OSM téléchargés (Geofabrik). */
    public function osmSources(): string
    {
        return $this->data.'/sources/osm';
    }

    /** Données mondiales de Planetiler (eau, Natural Earth, lacs), téléchargées une fois. */
    public function planetilerSources(): string
    {
        return $this->data.'/sources/planetiler';
    }

    public function tmp(): string
    {
        return $this->data.'/tmp';
    }

    public function logs(): string
    {
        return $this->data.'/logs';
    }

    public function runtime(): string
    {
        return $this->data.'/runtime';
    }

    public function ensure(string $dir): string
    {
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Dossier impossible à créer : '.$dir);
        }

        return $dir;
    }
}
