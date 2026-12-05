<?php

declare(strict_types=1);

namespace App\Tiles\PmTiles;

/**
 * En-tête PMTiles v3 (127 octets) : https://github.com/protomaps/PMTiles/blob/main/spec/v3/spec.md.
 */
final readonly class Header
{
    public const int LENGTH = 127;

    public const int COMPRESSION_UNKNOWN = 0;
    public const int COMPRESSION_NONE = 1;
    public const int COMPRESSION_GZIP = 2;
    public const int COMPRESSION_BROTLI = 3;
    public const int COMPRESSION_ZSTD = 4;

    public const int TYPE_MVT = 1;
    public const int TYPE_PNG = 2;
    public const int TYPE_JPEG = 3;
    public const int TYPE_WEBP = 4;
    public const int TYPE_AVIF = 5;

    public function __construct(
        public int $rootDirectoryOffset,
        public int $rootDirectoryLength,
        public int $metadataOffset,
        public int $metadataLength,
        public int $leafDirectoryOffset,
        public int $leafDirectoryLength,
        public int $tileDataOffset,
        public int $tileDataLength,
        public int $addressedTiles,
        public int $tileEntries,
        public int $tileContents,
        public bool $clustered,
        public int $internalCompression,
        public int $tileCompression,
        public int $tileType,
        public int $minZoom,
        public int $maxZoom,
        public float $minLon,
        public float $minLat,
        public float $maxLon,
        public float $maxLat,
        public int $centerZoom,
        public float $centerLon,
        public float $centerLat,
    ) {
    }

    public static function parse(string $bytes): self
    {
        if (\strlen($bytes) < self::LENGTH || !str_starts_with($bytes, 'PMTiles')) {
            throw new InvalidArchive('Ce fichier n’est pas une archive PMTiles.');
        }
        if (3 !== \ord($bytes[7])) {
            throw new InvalidArchive(\sprintf('Version PMTiles %d non prise en charge (v3 attendue).', \ord($bytes[7])));
        }

        $u64 = static fn (int $at): int => self::unpackInt('P', substr($bytes, $at, 8));
        $i32 = static function (int $at) use ($bytes): int {
            $value = self::unpackInt('V', substr($bytes, $at, 4)); // little-endian non signé

            return $value >= 0x80000000 ? $value - 0x100000000 : $value;
        };

        return new self(
            rootDirectoryOffset: $u64(8),
            rootDirectoryLength: $u64(16),
            metadataOffset: $u64(24),
            metadataLength: $u64(32),
            leafDirectoryOffset: $u64(40),
            leafDirectoryLength: $u64(48),
            tileDataOffset: $u64(56),
            tileDataLength: $u64(64),
            addressedTiles: $u64(72),
            tileEntries: $u64(80),
            tileContents: $u64(88),
            clustered: 1 === \ord($bytes[96]),
            internalCompression: \ord($bytes[97]),
            tileCompression: \ord($bytes[98]),
            tileType: \ord($bytes[99]),
            minZoom: \ord($bytes[100]),
            maxZoom: \ord($bytes[101]),
            minLon: $i32(102) / 1e7,
            minLat: $i32(106) / 1e7,
            maxLon: $i32(110) / 1e7,
            maxLat: $i32(114) / 1e7,
            centerZoom: \ord($bytes[118]),
            centerLon: $i32(119) / 1e7,
            centerLat: $i32(123) / 1e7,
        );
    }

    /** Type MIME des tuiles, pour l'en-tête Content-Type. */
    public function contentType(): string
    {
        return match ($this->tileType) {
            self::TYPE_MVT => 'application/vnd.mapbox-vector-tile',
            self::TYPE_PNG => 'image/png',
            self::TYPE_JPEG => 'image/jpeg',
            self::TYPE_WEBP => 'image/webp',
            self::TYPE_AVIF => 'image/avif',
            default => 'application/octet-stream',
        };
    }

    /** Extension conventionnelle des tuiles (pbf pour le vectoriel). */
    public function extension(): string
    {
        return match ($this->tileType) {
            self::TYPE_MVT => 'pbf',
            self::TYPE_PNG => 'png',
            self::TYPE_JPEG => 'jpg',
            self::TYPE_WEBP => 'webp',
            self::TYPE_AVIF => 'avif',
            default => 'bin',
        };
    }

    private static function unpackInt(string $format, string $bytes): int
    {
        $value = unpack($format, $bytes);
        if (false === $value || !\is_int($value[1] ?? null)) {
            throw new InvalidArchive('En-tête PMTiles tronqué.');
        }

        return $value[1];
    }
}
