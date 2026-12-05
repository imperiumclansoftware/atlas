<?php

declare(strict_types=1);

namespace App\Tests\Unit\Tiles;

use App\Tiles\PmTiles\DirectoryCache;
use App\Tiles\PreviewToken;
use App\Tiles\RuntimeConfig;
use App\Tiles\TileServer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class TileServerTest extends TestCase
{
    private const string KEY = 'atl_cle-de-test-1234567890';
    private const string ASSETS = __DIR__.'/../../Fixtures/assets';
    private const string SECRET = 'secret-de-test';
    private const string TILE = '/tiles/monaco/14/8531/5975.pbf';

    private TileServer $server;

    protected function setUp(): void
    {
        $file = realpath(__DIR__.'/../../Fixtures/monaco.pmtiles');
        self::assertIsString($file);
        $tileset = ['file' => $file, 'name' => 'Monaco', 'version' => 3, 'language' => 'fr', 'center' => [7.42, 43.73, 13]];
        $config = RuntimeConfig::fromArray([
            'publicUrl' => 'https://cartes.example',
            'corsOrigins' => ['https://site.example', 'https://*.agence.example'],
            'cacheMaxAge' => 3600,
            'tilesets' => [
                'monaco' => $tileset + ['access' => 'public'],
                'prive' => $tileset + ['access' => 'key'],
                'autre' => $tileset + ['access' => 'key'],
            ],
            'keys' => [hash('sha256', self::KEY) => ['tilesets' => ['prive'], 'origins' => []]],
            'previewSecret' => self::SECRET,
        ]);
        $this->server = new TileServer($config, self::ASSETS, new DirectoryCache(false));
    }

    public function testServesGzipTileAsIsWhenAccepted(): void
    {
        $response = $this->get(self::TILE, ['HTTP_ACCEPT_ENCODING' => 'gzip, br']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('gzip', $response->headers->get('Content-Encoding'));
        self::assertSame('application/vnd.mapbox-vector-tile', $response->headers->get('Content-Type'));
        self::assertStringContainsString('public', (string) $response->headers->get('Cache-Control'));
        self::assertNotFalse(gzdecode((string) $response->getContent()));
    }

    public function testDecompressesForClientsWithoutGzip(): void
    {
        $response = $this->get(self::TILE);

        self::assertSame(200, $response->getStatusCode());
        self::assertNull($response->headers->get('Content-Encoding'));
        self::assertSame(0x1A, \ord(((string) $response->getContent())[0]));
    }

    public function testEmptyTileIs204AndEtagGives304(): void
    {
        self::assertSame(204, $this->get('/tiles/monaco/3/0/0.pbf')->getStatusCode());

        $etag = (string) $this->get(self::TILE)->getEtag();
        self::assertSame(304, $this->get(self::TILE, ['HTTP_IF_NONE_MATCH' => $etag])->getStatusCode());
    }

    public function testTileJsonUsesPublicUrlAndVersion(): void
    {
        $data = $this->json('/tiles/monaco.json', ['HTTP_HOST' => 'pirate.example']);

        self::assertSame('3.0.0', $data['tilejson']);
        self::assertSame(['https://cartes.example/tiles/monaco/{z}/{x}/{y}.pbf?v=3'], $data['tiles']);
        self::assertSame(14, $data['maxzoom']);
        self::assertIsString($data['attribution']);
        self::assertStringContainsString('OpenStreetMap', $data['attribution']);
    }

    public function testProtectedTilesetRequiresValidKeyInScope(): void
    {
        self::assertSame(401, $this->get('/tiles/prive.json')->getStatusCode());
        self::assertSame(403, $this->get('/tiles/prive.json?key=atl_mauvaise-cle-0000000')->getStatusCode());
        self::assertSame(403, $this->get('/tiles/autre.json?key='.self::KEY)->getStatusCode(), 'Hors du périmètre de la clé');

        $data = $this->json('/tiles/prive.json?key='.self::KEY);
        self::assertIsArray($data['tiles']);
        self::assertSame('https://cartes.example/tiles/prive/{z}/{x}/{y}.pbf?key='.self::KEY.'&v=3', $data['tiles'][0]);
        self::assertStringContainsString('private', (string) $this->get('/tiles/prive/14/8531/5975.pbf?key='.self::KEY)->headers->get('Cache-Control'));
    }

    public function testPreviewTokenGrantsOneTilesetUntilExpiry(): void
    {
        $token = PreviewToken::issue(self::SECRET, 'autre', time() + 600);

        $data = $this->json('/tiles/autre.json?key='.$token);
        self::assertIsArray($data['tiles']);
        self::assertIsString($data['tiles'][0]);
        self::assertStringContainsString('key='.$token, $data['tiles'][0]);
        self::assertSame(403, $this->get('/tiles/prive.json?key='.$token)->getStatusCode(), 'Jeton lié à un seul jeu');
        self::assertSame(403, $this->get('/tiles/autre.json?key='.PreviewToken::issue(self::SECRET, 'autre', time() - 1))->getStatusCode(), 'Expiré');
        self::assertSame(403, $this->get('/tiles/autre.json?key='.PreviewToken::issue('autre-secret', 'autre', time() + 600))->getStatusCode(), 'Mauvais secret');
    }

    public function testPublicTilesetDoesNotEchoKeys(): void
    {
        $data = $this->json('/tiles/monaco.json?key='.self::KEY);

        self::assertIsArray($data['tiles']);
        self::assertIsString($data['tiles'][0]);
        self::assertStringNotContainsString('key=', $data['tiles'][0]);
    }

    public function testOriginsAreFiltered(): void
    {
        $ok = $this->get('/tiles/monaco.json', ['HTTP_ORIGIN' => 'https://site.example']);
        self::assertSame('https://site.example', $ok->headers->get('Access-Control-Allow-Origin'));

        $sub = $this->get('/tiles/monaco.json', ['HTTP_ORIGIN' => 'https://www.agence.example']);
        self::assertSame(200, $sub->getStatusCode());

        self::assertSame(403, $this->get('/tiles/monaco.json', ['HTTP_ORIGIN' => 'https://agence.example.evil'])->getStatusCode());
        self::assertSame(403, $this->get('/tiles/monaco.json', ['HTTP_ORIGIN' => 'https://autre.example'])->getStatusCode());
        // La console elle-même est toujours admise (même si l'adresse publique a un sous-chemin, cf. testSubPath…).
        self::assertSame(200, $this->get('/tiles/monaco.json', ['HTTP_ORIGIN' => 'https://cartes.example'])->getStatusCode());
    }

    public function testPublicUrlWithSubPath(): void
    {
        $config = RuntimeConfig::fromArray([
            'publicUrl' => 'https://exemple.fr/cartes',
            'corsOrigins' => ['https://site.example'],
            'tilesets' => ['monaco' => ['file' => (string) realpath(__DIR__.'/../../Fixtures/monaco.pmtiles'), 'access' => 'public', 'version' => 2]],
        ]);
        $server = new TileServer($config, self::ASSETS, new DirectoryCache(false));

        $response = $server->handle(Request::create('/tiles/monaco.json', 'GET', [], [], [], ['HTTP_ORIGIN' => 'https://exemple.fr']));
        self::assertSame(200, $response->getStatusCode(), 'Origine de la console (adresse publique sans son chemin)');
        $data = json_decode((string) $response->getContent(), true);
        self::assertIsArray($data);
        self::assertSame(['https://exemple.fr/cartes/tiles/monaco/{z}/{x}/{y}.pbf?v=2'], $data['tiles']);
    }

    public function testKeyOriginsReplaceGlobalList(): void
    {
        $config = RuntimeConfig::fromArray([
            'corsOrigins' => ['https://site.example'],
            'tilesets' => ['prive' => ['file' => (string) realpath(__DIR__.'/../../Fixtures/monaco.pmtiles'), 'access' => 'key', 'version' => 1]],
            'keys' => [hash('sha256', self::KEY) => ['tilesets' => null, 'origins' => ['https://client.example']]],
        ]);
        $server = new TileServer($config, self::ASSETS, new DirectoryCache(false));
        $request = static fn (array $server): Request => Request::create('/tiles/prive.json?key='.self::KEY, 'GET', [], [], [], $server);

        self::assertSame(200, $server->handle($request(['HTTP_ORIGIN' => 'https://client.example']))->getStatusCode());
        self::assertSame(200, $server->handle($request(['HTTP_REFERER' => 'https://client.example/carte']))->getStatusCode());
        self::assertSame(403, $server->handle($request(['HTTP_ORIGIN' => 'https://site.example']))->getStatusCode());
        self::assertSame(403, $server->handle($request([]))->getStatusCode(), 'Clé restreinte sans origine');
    }

    public function testStyleIsRewrittenAndLocalized(): void
    {
        $style = $this->json('/styles/demo/monaco.json');

        self::assertSame(['openmaptiles' => ['type' => 'vector', 'url' => 'https://cartes.example/tiles/monaco.json']], $style['sources']);
        self::assertSame('https://cartes.example/fonts/{fontstack}/{range}.pbf', $style['glyphs']);
        self::assertSame('https://cartes.example/styles/demo/sprite', $style['sprite']);
        self::assertSame([7.42, 43.73], $style['center']);
        self::assertSame(['coalesce', ['get', 'name:fr'], ['get', 'name:latin'], ['get', 'name']], self::textField($style, 1));
        self::assertSame('{ref}', self::textField($style, 2));

        // Régression : un objet vide du modèle reste un objet (MapLibre refuse « paint: [] »).
        self::assertStringContainsString('"paint":{},"layout":{}', (string) $this->get('/styles/demo/monaco.json')->getContent());

        $local = $this->json('/styles/demo/monaco.json?lang=local');
        self::assertSame("{name:latin}\n{name:nonlatin}", self::textField($local, 1));

        self::assertSame(404, $this->get('/styles/inconnu/monaco.json')->getStatusCode());
        self::assertSame(401, $this->get('/styles/demo/prive.json')->getStatusCode());
    }

    public function testGlyphsFallBackToFontWithGlyphs(): void
    {
        $response = $this->get('/fonts/Font%20A,Font%20B/0-255.pbf');
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(200, \strlen((string) $response->getContent()), 'Font A est vide : Font B est servie');

        self::assertSame(404, $this->get('/fonts/..%2F..%2Fetc/0-255.pbf')->getStatusCode());
        self::assertSame(400, $this->get('/fonts/Font%20A/1-256.pbf')->getStatusCode());
    }

    public function testUnknownRoutesAndMethods(): void
    {
        self::assertSame(404, $this->get('/tiles/inconnu.json')->getStatusCode());
        self::assertSame(404, $this->get('/tiles/../config.json')->getStatusCode());
        self::assertSame(400, $this->get('/tiles/monaco/2/9/0.pbf')->getStatusCode());
        self::assertSame(405, $this->server->handle(Request::create('/tiles/monaco.json', 'POST'))->getStatusCode());
        self::assertSame(204, $this->server->handle(Request::create('/tiles/monaco.json', 'OPTIONS'))->getStatusCode());
    }

    /** @param array<string, string> $server */
    private function get(string $uri, array $server = []): Response
    {
        return $this->server->handle(Request::create($uri, 'GET', [], [], [], $server));
    }

    /**
     * @param array<string, string> $server
     *
     * @return array<string, mixed>
     */
    private function json(string $uri, array $server = []): array
    {
        $response = $this->get($uri, $server);
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode((string) $response->getContent(), true);
        self::assertIsArray($data);

        return array_filter($data, static fn (int|string $k): bool => \is_string($k), \ARRAY_FILTER_USE_KEY);
    }

    /** @param array<string, mixed> $style */
    private static function textField(array $style, int $index): mixed
    {
        $layers = $style['layers'] ?? null;
        $layer = \is_array($layers) ? ($layers[$index] ?? null) : null;
        $layout = \is_array($layer) ? ($layer['layout'] ?? null) : null;

        return \is_array($layout) ? ($layout['text-field'] ?? null) : null;
    }
}
