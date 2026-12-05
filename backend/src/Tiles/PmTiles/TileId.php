<?php

declare(strict_types=1);

namespace App\Tiles\PmTiles;

/**
 * Identifiant de tuile PMTiles : nombre de tuiles des niveaux précédents + position sur la courbe de Hilbert.
 */
final class TileId
{
    public const int MAX_ZOOM = 26;

    public static function fromZxy(int $z, int $x, int $y): int
    {
        if ($z < 0 || $z > self::MAX_ZOOM) {
            throw new \InvalidArgumentException('Niveau de zoom hors limites.');
        }
        $n = 1 << $z;
        if ($x < 0 || $y < 0 || $x >= $n || $y >= $n) {
            throw new \InvalidArgumentException('Coordonnées de tuile hors limites.');
        }

        $acc = intdiv((1 << (2 * $z)) - 1, 3); // 4^0 + 4^1 + … + 4^(z-1)
        $d = 0;
        for ($s = $n >> 1; $s > 0; $s >>= 1) {
            $rx = ($x & $s) > 0 ? 1 : 0;
            $ry = ($y & $s) > 0 ? 1 : 0;
            $d += $s * $s * ((3 * $rx) ^ $ry);
            if (0 === $ry) {
                if (1 === $rx) {
                    $x = $s - 1 - $x;
                    $y = $s - 1 - $y;
                }
                [$x, $y] = [$y, $x];
            }
        }

        return $acc + $d;
    }
}
