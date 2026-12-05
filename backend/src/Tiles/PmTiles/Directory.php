<?php

declare(strict_types=1);

namespace App\Tiles\PmTiles;

/**
 * Répertoire PMTiles décodé. Les quatre colonnes sont gardées en tableaux d'entiers (compact, sérialisable
 * dans APCu). Une entrée de longueur de série 0 pointe vers un répertoire feuille.
 */
final readonly class Directory
{
    /**
     * @param list<int> $tileIds
     * @param list<int> $runLengths
     * @param list<int> $lengths
     * @param list<int> $offsets
     */
    public function __construct(
        public array $tileIds,
        public array $runLengths,
        public array $lengths,
        public array $offsets,
    ) {
    }

    /** Décode un répertoire déjà décompressé (varints, identifiants en delta, offsets implicites). */
    public static function decode(string $bytes): self
    {
        $pos = 0;
        $count = self::varint($bytes, $pos);
        if ($count < 0 || $count > \strlen($bytes)) {
            throw new InvalidArchive('Répertoire PMTiles invalide.');
        }

        $tileIds = $runLengths = $lengths = $offsets = [];
        $last = 0;
        for ($i = 0; $i < $count; ++$i) {
            $last += self::varint($bytes, $pos);
            $tileIds[] = $last;
        }
        for ($i = 0; $i < $count; ++$i) {
            $runLengths[] = self::varint($bytes, $pos);
        }
        for ($i = 0; $i < $count; ++$i) {
            $lengths[] = self::varint($bytes, $pos);
        }
        for ($i = 0; $i < $count; ++$i) {
            $value = self::varint($bytes, $pos);
            // 0 = juste après l'entrée précédente ; sinon offset + 1.
            $offsets[] = (0 === $value && $i > 0) ? $offsets[$i - 1] + $lengths[$i - 1] : $value - 1;
        }

        return new self($tileIds, $runLengths, $lengths, $offsets);
    }

    /** Indice de la dernière entrée dont l'identifiant est ≤ $tileId, ou null. */
    public function find(int $tileId): ?int
    {
        $low = 0;
        $high = \count($this->tileIds) - 1;
        $found = null;
        while ($low <= $high) {
            $mid = ($low + $high) >> 1;
            if ($this->tileIds[$mid] <= $tileId) {
                $found = $mid;
                $low = $mid + 1;
            } else {
                $high = $mid - 1;
            }
        }

        return $found;
    }

    private static function varint(string $bytes, int &$pos): int
    {
        $result = 0;
        $shift = 0;
        $length = \strlen($bytes);
        while (true) {
            if ($pos >= $length || $shift > 63) {
                throw new InvalidArchive('Répertoire PMTiles tronqué.');
            }
            $byte = \ord($bytes[$pos++]);
            $result |= ($byte & 0x7F) << $shift;
            if (0 === ($byte & 0x80)) {
                return $result;
            }
            $shift += 7;
        }
    }
}
