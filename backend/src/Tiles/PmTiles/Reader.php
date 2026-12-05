<?php

declare(strict_types=1);

namespace App\Tiles\PmTiles;

/**
 * Lecture d'une archive PMTiles v3 locale. Les répertoires décodés sont mis en cache (APCu si présent),
 * clé = chemin + taille + date du fichier : un fichier remplacé (nouvelle génération) invalide le cache.
 */
final class Reader
{
    private const int MAX_DEPTH = 4;
    private const int MAX_DIRECTORY_BYTES = 64 * 1024 * 1024;

    private ?Header $header = null;
    /** @var resource|null */
    private $handle;
    private readonly string $cacheKey;

    public function __construct(
        private readonly string $path,
        private readonly DirectoryCache $cache = new DirectoryCache(),
    ) {
        clearstatcache(true, $path);
        $size = @filesize($path);
        $mtime = @filemtime($path);
        if (false === $size || false === $mtime) {
            throw new InvalidArchive('Archive PMTiles introuvable.');
        }
        $this->cacheKey = 'pmtiles:'.hash('xxh128', $path.'|'.$size.'|'.$mtime);
    }

    public function __destruct()
    {
        if (\is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    public function header(): Header
    {
        if (null === $this->header) {
            $cached = $this->cache->get($this->cacheKey.':h');
            $this->header = $cached instanceof Header ? $cached : Header::parse($this->read(0, Header::LENGTH));
            if (!$cached instanceof Header) {
                $this->cache->set($this->cacheKey.':h', $this->header);
            }
        }

        return $this->header;
    }

    /** @return array<string, mixed> */
    public function metadata(): array
    {
        $data = json_decode($this->metadataJson(), true);

        return \is_array($data) ? array_filter($data, static fn ($k): bool => \is_string($k), \ARRAY_FILTER_USE_KEY) : [];
    }

    /** Métadonnées en objets JSON (à retransmettre telles quelles : « {} » reste un objet). */
    public function metadataObject(): \stdClass
    {
        $data = json_decode($this->metadataJson());

        return $data instanceof \stdClass ? $data : new \stdClass();
    }

    private function metadataJson(): string
    {
        $header = $this->header();
        if (0 === $header->metadataLength) {
            return '{}';
        }

        return $this->decompress($this->read($header->metadataOffset, $header->metadataLength), $header->internalCompression);
    }

    /**
     * Octets de la tuile, tels que stockés (donc compressés selon header()->tileCompression), ou null si absente.
     */
    public function tile(int $z, int $x, int $y): ?string
    {
        $header = $this->header();
        if ($z < $header->minZoom || $z > $header->maxZoom) {
            return null;
        }
        $tileId = TileId::fromZxy($z, $x, $y);

        $offset = $header->rootDirectoryOffset;
        $length = $header->rootDirectoryLength;
        for ($depth = 0; $depth < self::MAX_DEPTH; ++$depth) {
            $directory = $this->directory($offset, $length);
            $index = $directory->find($tileId);
            if (null === $index) {
                return null;
            }
            $run = $directory->runLengths[$index];
            if ($run > 0) {
                if ($tileId >= $directory->tileIds[$index] + $run) {
                    return null;
                }

                return $this->read($header->tileDataOffset + $directory->offsets[$index], $directory->lengths[$index]);
            }
            // Répertoire feuille.
            $offset = $header->leafDirectoryOffset + $directory->offsets[$index];
            $length = $directory->lengths[$index];
        }

        throw new InvalidArchive('Répertoires PMTiles trop profonds.');
    }

    private function directory(int $offset, int $length): Directory
    {
        $key = $this->cacheKey.':d:'.$offset;
        $cached = $this->cache->get($key);
        if ($cached instanceof Directory) {
            return $cached;
        }
        if ($length <= 0 || $length > self::MAX_DIRECTORY_BYTES) {
            throw new InvalidArchive('Répertoire PMTiles de taille invalide.');
        }
        $directory = Directory::decode($this->decompress($this->read($offset, $length), $this->header()->internalCompression));
        $this->cache->set($key, $directory);

        return $directory;
    }

    private function decompress(string $bytes, int $compression): string
    {
        return match ($compression) {
            Header::COMPRESSION_NONE, Header::COMPRESSION_UNKNOWN => $bytes,
            Header::COMPRESSION_GZIP => self::gunzip($bytes),
            default => throw new InvalidArchive('Compression interne PMTiles non prise en charge.'),
        };
    }

    public static function gunzip(string $bytes): string
    {
        $out = @gzdecode($bytes);
        if (false === $out) {
            throw new InvalidArchive('Données gzip invalides.');
        }

        return $out;
    }

    private function read(int $offset, int $length): string
    {
        if ($length <= 0) {
            return '';
        }
        if (!\is_resource($this->handle)) {
            $handle = @fopen($this->path, 'r');
            if (false === $handle) {
                throw new InvalidArchive('Archive PMTiles illisible.');
            }
            $this->handle = $handle;
        }
        if (0 !== fseek($this->handle, $offset)) {
            throw new InvalidArchive('Lecture PMTiles hors du fichier.');
        }
        $data = '';
        while (\strlen($data) < $length && !feof($this->handle)) {
            $chunk = fread($this->handle, max(1, $length - \strlen($data)));
            if (false === $chunk || '' === $chunk) {
                break;
            }
            $data .= $chunk;
        }
        if (\strlen($data) !== $length) {
            throw new InvalidArchive('Archive PMTiles tronquée.');
        }

        return $data;
    }
}
