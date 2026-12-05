<?php

declare(strict_types=1);

namespace App\Tiles;

/**
 * Configuration lue par le serveur de tuiles (public/tiles.php), qui ne démarre pas Symfony.
 *
 * Elle est écrite par la console (RuntimeConfigWriter) dans <données>/runtime/config.json à chaque
 * changement de jeu de tuiles, de clé ou de réglage. Elle ne contient que des empreintes SHA-256 de clés.
 *
 * @phpstan-type TilesetConfig array{file: string, name: string, access: string, version: int, language: string,
 *     minzoom: int, maxzoom: int, bounds: list<float>, center: list<float>, description: string}
 * @phpstan-type KeyConfig array{tilesets: list<string>|null, origins: list<string>}
 */
final readonly class RuntimeConfig
{
    public const string ACCESS_PUBLIC = 'public';
    public const string ACCESS_KEY = 'key';

    /**
     * @param array<string, TilesetConfig> $tilesets    indexés par identifiant d'URL (slug)
     * @param array<string, KeyConfig>     $keys        indexées par empreinte SHA-256 de la clé
     * @param list<string>                 $corsOrigins
     */
    public function __construct(
        public string $publicUrl = '',
        public string $attribution = '',
        public array $corsOrigins = ['*'],
        public int $cacheMaxAge = 86400,
        public array $tilesets = [],
        public array $keys = [],
        public string $previewSecret = '',
    ) {
    }

    public static function load(string $file): self
    {
        clearstatcache(true, $file);
        $mtime = @filemtime($file);
        if (false === $mtime) {
            return new self();
        }
        $cacheKey = 'atlas:runtime:'.hash('xxh128', $file.'|'.$mtime.'|'.(int) @filesize($file));
        $apcu = \function_exists('apcu_enabled') && apcu_enabled();
        if ($apcu) {
            $cached = apcu_fetch($cacheKey, $ok);
            if ($ok && $cached instanceof self) {
                return $cached;
            }
        }

        $data = json_decode((string) @file_get_contents($file), true);
        $config = \is_array($data) ? self::fromArray($data) : new self();
        if ($apcu) {
            apcu_store($cacheKey, $config, 3600);
        }

        return $config;
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $tilesets = [];
        foreach (self::arr($data['tilesets'] ?? null) as $slug => $t) {
            if (!\is_string($slug) || !\is_array($t)) {
                continue;
            }
            $tilesets[$slug] = [
                'file' => self::str($t['file'] ?? null),
                'name' => self::str($t['name'] ?? null, $slug),
                'description' => self::str($t['description'] ?? null),
                'access' => self::ACCESS_KEY === ($t['access'] ?? null) ? self::ACCESS_KEY : self::ACCESS_PUBLIC,
                'version' => self::int($t['version'] ?? null),
                'language' => self::str($t['language'] ?? null),
                'minzoom' => self::int($t['minzoom'] ?? null),
                'maxzoom' => self::int($t['maxzoom'] ?? null, 14),
                'bounds' => self::floats($t['bounds'] ?? null, [-180.0, -85.0511, 180.0, 85.0511]),
                'center' => self::floats($t['center'] ?? null, [0.0, 0.0, 2.0]),
            ];
        }

        $keys = [];
        foreach (self::arr($data['keys'] ?? null) as $hash => $k) {
            if (!\is_string($hash) || 1 !== preg_match('/^[0-9a-f]{64}$/', $hash) || !\is_array($k)) {
                continue;
            }
            $scope = $k['tilesets'] ?? null;
            $keys[$hash] = [
                'tilesets' => \is_array($scope) ? self::strings($scope) : null,
                'origins' => self::strings(self::arr($k['origins'] ?? null)),
            ];
        }

        return new self(
            publicUrl: rtrim(self::str($data['publicUrl'] ?? null), '/'),
            attribution: self::str($data['attribution'] ?? null),
            corsOrigins: self::strings(self::arr($data['corsOrigins'] ?? ['*'])),
            cacheMaxAge: max(0, self::int($data['cacheMaxAge'] ?? null, 86400)),
            tilesets: $tilesets,
            keys: $keys,
            previewSecret: self::str($data['previewSecret'] ?? null),
        );
    }

    /** @return array<mixed> */
    private static function arr(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    private static function str(mixed $value, string $default = ''): string
    {
        return \is_string($value) ? $value : $default;
    }

    private static function int(mixed $value, int $default = 0): int
    {
        return \is_int($value) ? $value : $default;
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_filter($values, \is_string(...)));
    }

    /**
     * @param list<float> $default
     *
     * @return list<float>
     */
    private static function floats(mixed $value, array $default): array
    {
        if (!\is_array($value) || [] === $value) {
            return $default;
        }
        $out = [];
        foreach ($value as $v) {
            if (!\is_int($v) && !\is_float($v)) {
                return $default;
            }
            $out[] = (float) $v;
        }

        return $out;
    }
}
