<?php

declare(strict_types=1);

namespace App\Tiles;

/**
 * Construit un style MapLibre à partir d'un modèle OpenMapTiles (assets/styles/<id>/style.json) :
 * source, polices et sprites pointés vers ce serveur, vue initiale sur le jeu de tuiles, langue des libellés.
 */
final class StyleBuilder
{
    public const string ID_PATTERN = '[a-z0-9][a-z0-9-]{0,39}';

    public function __construct(private readonly string $assetsDir)
    {
    }

    /** @return list<array{id: string, name: string}> */
    public function available(): array
    {
        $styles = [];
        foreach (glob($this->assetsDir.'/styles/*/style.json') ?: [] as $file) {
            $id = basename(\dirname($file));
            if (1 !== preg_match('/^'.self::ID_PATTERN.'$/', $id)) {
                continue;
            }
            $name = $this->template($id)->name ?? null;
            $styles[] = ['id' => $id, 'name' => \is_string($name) ? $name : $id];
        }
        usort($styles, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));

        return $styles;
    }

    public function exists(string $id): bool
    {
        return 1 === preg_match('/^'.self::ID_PATTERN.'$/', $id) && is_file($this->assetsDir.'/styles/'.$id.'/style.json');
    }

    /**
     * Le style est manipulé en objets JSON (stdClass) et non en tableaux PHP : un objet vide « {} » (paint, layout…)
     * redeviendrait sinon un tableau « [] », que MapLibre refuse.
     *
     * @param array{name: string, minzoom: int, maxzoom: int, center: list<float>, bounds: list<float>} $tileset
     */
    public function build(string $id, string $slug, array $tileset, string $baseUrl, string $query, string $language): \stdClass
    {
        $style = $this->template($id);
        $name = $style->name ?? null;
        $style->name = \sprintf('%s — %s', \is_string($name) ? $name : $id, $tileset['name']);
        $style->sources = (object) [
            'openmaptiles' => (object) ['type' => 'vector', 'url' => $baseUrl.'/tiles/'.rawurlencode($slug).'.json'.$query],
        ];
        $style->glyphs = $baseUrl.'/fonts/{fontstack}/{range}.pbf';
        $style->sprite = $baseUrl.'/styles/'.rawurlencode($id).'/sprite';
        $center = $tileset['center'];
        if (\count($center) >= 2) {
            $style->center = [$center[0], $center[1]];
            $style->zoom = $center[2] ?? max($tileset['minzoom'], 2);
        }
        if (($style->metadata ?? null) instanceof \stdClass) {
            unset($style->metadata->{'openmaptiles:mapbox:source:url'});
        }
        if ('' !== $language && \is_array($style->layers ?? null)) {
            self::localize($style->layers, $language);
        }

        return $style;
    }

    /**
     * Remplace les libellés « {name…} » par le nom dans la langue choisie, à défaut le nom latin, à défaut le nom local.
     *
     * @param array<mixed> $layers couches du style (objets stdClass), modifiées sur place
     */
    public static function localize(array $layers, string $language): void
    {
        if (1 !== preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $language)) {
            return;
        }
        $expression = ['coalesce', ['get', 'name:'.$language], ['get', 'name:latin'], ['get', 'name']];
        foreach ($layers as $layer) {
            $layout = $layer instanceof \stdClass ? ($layer->layout ?? null) : null;
            if (!$layout instanceof \stdClass) {
                continue;
            }
            $field = $layout->{'text-field'} ?? null;
            if (\is_string($field) && str_contains($field, '{name')) {
                $layout->{'text-field'} = $expression;
            }
        }
    }

    /** Modèle décodé à neuf à chaque appel (objets modifiables sans effet de bord) ; le texte JSON est mis en cache. */
    private function template(string $id): \stdClass
    {
        $file = $this->assetsDir.'/styles/'.$id.'/style.json';
        $key = 'atlas:style:'.hash('xxh128', $file.'|'.(int) @filemtime($file));
        $apcu = \function_exists('apcu_enabled') && apcu_enabled();
        $json = $apcu ? apcu_fetch($key) : false;
        if (!\is_string($json)) {
            $json = (string) @file_get_contents($file);
            if ($apcu) {
                apcu_store($key, $json, 3600);
            }
        }
        $data = json_decode($json);
        if (!$data instanceof \stdClass) {
            throw new \RuntimeException('Modèle de style illisible : '.$id);
        }

        return $data;
    }
}
