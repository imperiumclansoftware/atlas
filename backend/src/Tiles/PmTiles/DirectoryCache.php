<?php

declare(strict_types=1);

namespace App\Tiles\PmTiles;

/**
 * Cache des en-têtes et répertoires PMTiles : APCu (partagé entre requêtes) si disponible, sinon mémoire
 * du processus. Les entrées sont des objets de ce paquet uniquement.
 */
class DirectoryCache
{
    private const int TTL = 86400;

    /** @var array<string, Header|Directory> */
    private array $local = [];
    private readonly bool $apcu;

    public function __construct(?bool $useApcu = null)
    {
        $this->apcu = $useApcu ?? (\function_exists('apcu_enabled') && apcu_enabled());
    }

    public function get(string $key): Header|Directory|null
    {
        if (isset($this->local[$key])) {
            return $this->local[$key];
        }
        if (!$this->apcu) {
            return null;
        }
        $value = apcu_fetch($key, $success);
        if ($success && ($value instanceof Header || $value instanceof Directory)) {
            return $this->local[$key] = $value;
        }

        return null;
    }

    public function set(string $key, Header|Directory $value): void
    {
        $this->local[$key] = $value;
        if ($this->apcu) {
            apcu_store($key, $value, self::TTL);
        }
    }
}
