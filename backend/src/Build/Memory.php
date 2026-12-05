<?php

declare(strict_types=1);

namespace App\Build;

/**
 * Dimensionnement mémoire de Planetiler.
 *
 * Planetiler range les positions des nœuds OSM dans des fichiers projetés en mémoire (mmap, son réglage par défaut) :
 * il lui faut donc un tas Java ET de la mémoire libre pour le cache de pages du système, chacun d'environ la moitié de
 * la taille de l'extrait. Donner 60 % de la RAM totale au tas (ancien réglage automatique) privait ce cache sur un
 * serveur partagé, et le système finissait par tuer Java (code 137).
 */
final readonly class Memory
{
    /** Part de la mémoire disponible donnée au tas Java ; le reste sert au cache de pages (mmap). */
    private const float HEAP_SHARE = 0.5;
    private const int MIN_HEAP = 1024 * 1024 * 1024;

    public function __construct(
        private string $meminfo = '/proc/meminfo',
        private string $cgroupMax = '/sys/fs/cgroup/memory.max',
        private string $cgroupCurrent = '/sys/fs/cgroup/memory.current',
    ) {
    }

    /** Mémoire réellement disponible (octets) : MemAvailable, bornée par la limite du conteneur s'il y en a une. */
    public function available(): ?int
    {
        $available = null;
        $info = @file_get_contents($this->meminfo);
        if (false !== $info && 1 === preg_match('/^MemAvailable:\s+(\d+)\s+kB/m', $info, $m)) {
            $available = (int) $m[1] * 1024;
        }
        $max = trim((string) @file_get_contents($this->cgroupMax));
        if (ctype_digit($max)) {
            $free = (int) $max - (int) trim((string) @file_get_contents($this->cgroupCurrent));
            $available = null === $available ? $free : min($available, $free);
        }

        return null === $available ? null : max(0, $available);
    }

    /**
     * Taille du tas Java en octets : le réglage « Mémoire Java » (ex. 8g) s'il est renseigné, sinon la moitié de la
     * mémoire disponible (au moins 1 Go). Null si rien n'est mesurable : la JVM décide alors.
     */
    public function heap(string $setting): ?int
    {
        if (1 === preg_match('/^(\d+)([mg])$/i', $setting, $m)) {
            return (int) $m[1] * ('g' === strtolower($m[2]) ? 1024 ** 3 : 1024 ** 2);
        }
        $available = $this->available();

        return null === $available ? null : max(self::MIN_HEAP, (int) ($available * self::HEAP_SHARE));
    }

    /** Option de la JVM correspondant à heap(). */
    public static function javaOption(?int $heap): string
    {
        return null === $heap ? '-XX:MaxRAMPercentage=50' : '-Xmx'.intdiv($heap, 1024 * 1024).'m';
    }

    /** Mémoire totale (tas + cache de pages) qu'il faut prévoir pour un extrait OSM de cette taille, à la louche. */
    public static function needed(int $inputBytes): int
    {
        return $inputBytes;
    }
}
