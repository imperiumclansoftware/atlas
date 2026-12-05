<?php

declare(strict_types=1);

namespace App\Tiles;

use App\Repository\ApiKeyRepository;
use App\Repository\TilesetRepository;
use App\Settings\Paths;
use App\Settings\Settings;

/**
 * Écrit <données>/runtime/config.json, lu par le serveur de tuiles. Écriture atomique (fichier temporaire
 * puis renommage) : une requête de tuile ne lit jamais un fichier à moitié écrit.
 * À appeler après tout changement de jeu de tuiles, de clé ou de réglage (après le flush).
 */
final readonly class RuntimeConfigWriter
{
    public function __construct(
        private TilesetRepository $tilesets,
        private ApiKeyRepository $keys,
        private Settings $settings,
        private Paths $paths,
    ) {
    }

    /** Secret des jetons d'aperçu, créé au premier besoin et stable ensuite. */
    public function previewSecret(): string
    {
        $file = $this->paths->ensure($this->paths->runtime()).'/preview.key';
        $secret = is_file($file) ? trim((string) file_get_contents($file)) : '';
        if (1 !== preg_match('/^[0-9a-f]{64}$/', $secret)) {
            $secret = bin2hex(random_bytes(32));
            $tmp = $file.'.'.bin2hex(random_bytes(4));
            file_put_contents($tmp, $secret);
            @chmod($tmp, 0600);
            rename($tmp, $file);
        }

        return $secret;
    }

    public function write(): void
    {
        $tilesets = [];
        foreach ($this->tilesets->findBy([], ['slug' => 'ASC']) as $tileset) {
            if (!$tileset->isPublished()) {
                continue;
            }
            $tilesets[$tileset->getSlug()] = [
                'file' => $this->paths->tileFile($tileset->getSlug()),
                'name' => $tileset->getName(),
                'description' => $tileset->getDescription(),
                'access' => $tileset->getAccess()->value,
                'version' => $tileset->getVersion(),
                'language' => $tileset->getLanguage(),
                'minzoom' => 0,
                'maxzoom' => $tileset->getMaxZoom(),
                'bounds' => $tileset->getBounds() ?? [],
                'center' => $tileset->getCenter() ?? [],
            ];
        }

        $keys = [];
        foreach ($this->keys->findBy(['revokedAt' => null]) as $key) {
            $keys[$key->getHash()] = ['tilesets' => $key->getTilesets(), 'origins' => $key->getOrigins()];
        }

        $config = [
            'generatedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'publicUrl' => $this->settings->string(Settings::PUBLIC_URL),
            'attribution' => $this->settings->string(Settings::ATTRIBUTION),
            'corsOrigins' => $this->settings->strings(Settings::CORS_ORIGINS),
            'cacheMaxAge' => $this->settings->int(Settings::CACHE_MAX_AGE),
            'tilesets' => $tilesets,
            'keys' => (object) $keys,
            'previewSecret' => $this->previewSecret(),
        ];

        $dir = $this->paths->ensure($this->paths->runtime());
        $tmp = $dir.'/config.json.'.bin2hex(random_bytes(6)).'.tmp';
        if (false === file_put_contents($tmp, json_encode($config, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR))) {
            throw new \RuntimeException('Écriture de la configuration du serveur de tuiles impossible.');
        }
        @chmod($tmp, 0640);
        if (!rename($tmp, $dir.'/config.json')) {
            @unlink($tmp);
            throw new \RuntimeException('Publication de la configuration du serveur de tuiles impossible.');
        }
    }
}
