<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tiles;

use App\Tiles\PmTiles\DirectoryCache;
use App\Tiles\PmTiles\Header;
use App\Tiles\PmTiles\InvalidArchive;
use App\Tiles\PmTiles\Reader;
use App\Tiles\PmTiles\TileId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PmTilesTest extends TestCase
{
    private const string MONACO = __DIR__.'/../../Fixtures/monaco.pmtiles';

    /** @return iterable<array{int, int, int, int}> */
    public static function tileIds(): iterable
    {
        // Valeurs de référence de la spécification PMTiles v3.
        yield [0, 0, 0, 0];
        yield [1, 0, 0, 1];
        yield [1, 0, 1, 2];
        yield [1, 1, 1, 3];
        yield [1, 1, 0, 4];
        yield [2, 0, 0, 5];
        yield [3, 7, 7, 63];
    }

    #[DataProvider('tileIds')]
    public function testTileIdFollowsHilbertCurve(int $z, int $x, int $y, int $expected): void
    {
        self::assertSame($expected, TileId::fromZxy($z, $x, $y));
    }

    public function testTileIdRejectsOutOfRangeCoordinates(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TileId::fromZxy(2, 4, 0);
    }

    public function testHeaderAndMetadata(): void
    {
        $reader = new Reader(self::MONACO, new DirectoryCache(false));
        $header = $reader->header();

        self::assertSame(Header::TYPE_MVT, $header->tileType);
        self::assertSame(Header::COMPRESSION_GZIP, $header->tileCompression);
        self::assertSame(0, $header->minZoom);
        self::assertSame(14, $header->maxZoom);
        self::assertSame(246, $header->addressedTiles);
        self::assertEqualsWithDelta(7.41, $header->minLon, 0.01);
        self::assertEqualsWithDelta(43.75, $header->maxLat, 0.01);
        self::assertArrayHasKey('vector_layers', $reader->metadata());
    }

    public function testEveryAddressedTileIsFoundAndDecodes(): void
    {
        $reader = new Reader(self::MONACO, new DirectoryCache(false));
        $header = $reader->header();
        $found = 0;
        for ($z = $header->minZoom; $z <= $header->maxZoom; ++$z) {
            [$x0, $y0] = self::lonLatToTile($header->minLon, $header->maxLat, $z);
            [$x1, $y1] = self::lonLatToTile($header->maxLon, $header->minLat, $z);
            for ($x = $x0; $x <= $x1; ++$x) {
                for ($y = $y0; $y <= $y1; ++$y) {
                    $tile = $reader->tile($z, $x, $y);
                    if (null === $tile) {
                        continue;
                    }
                    ++$found;
                    $mvt = Reader::gunzip($tile);
                    self::assertSame(0x1A, \ord($mvt[0]), "Tuile $z/$x/$y : message MVT attendu");
                }
            }
        }
        self::assertSame($header->addressedTiles, $found);
        self::assertNull($reader->tile(14, 0, 0), 'Tuile hors zone');
    }

    public function testRejectsNonPmTilesFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pm');
        self::assertIsString($file);
        file_put_contents($file, str_repeat('x', 200));
        try {
            $this->expectException(InvalidArchive::class);
            (new Reader($file, new DirectoryCache(false)))->header();
        } finally {
            unlink($file);
        }
    }

    /** @return array{int, int} */
    private static function lonLatToTile(float $lon, float $lat, int $z): array
    {
        $n = 1 << $z;
        $x = (int) floor(($lon + 180) / 360 * $n);
        $y = (int) floor((1 - log(tan(deg2rad($lat)) + 1 / cos(deg2rad($lat))) / M_PI) / 2 * $n);

        return [max(0, min($n - 1, $x)), max(0, min($n - 1, $y))];
    }
}
