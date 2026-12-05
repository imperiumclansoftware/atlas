<?php

declare(strict_types=1);

namespace App\Tiles;

use App\Tiles\PmTiles\DirectoryCache;
use App\Tiles\PmTiles\Header;
use App\Tiles\PmTiles\InvalidArchive;
use App\Tiles\PmTiles\Reader;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serveur de tuiles public (sans noyau Symfony, appelé par public/tiles.php) :
 *
 *   GET /tiles/index.json                       catalogue des jeux accessibles
 *   GET /tiles/{jeu}.json                       TileJSON 3.0
 *   GET /tiles/{jeu}/{z}/{x}/{y}.pbf            tuile vectorielle (gzip transmis tel quel si accepté)
 *   GET /styles/{style}/{jeu}.json              style MapLibre prêt à l'emploi (?lang=fr pour forcer une langue)
 *   GET /styles/{style}/sprite[@2x].{json|png}  sprites
 *   GET /fonts/{police[,police…]}/{début}-{fin}.pbf  glyphes
 *
 * Accès : un jeu « public » est ouvert ; un jeu « key » exige ?key=… (ou l'en-tête X-Api-Key). Les origines
 * navigateur (Origin / Referer) sont filtrées par la liste globale et, le cas échéant, par celle de la clé.
 */
final class TileServer
{
    private const string SLUG = '[a-z0-9][a-z0-9-]{0,62}';

    /** @var array<string, Reader> */
    private array $readers = [];

    public function __construct(
        private readonly RuntimeConfig $config,
        private readonly string $assetsDir,
        private readonly DirectoryCache $cache = new DirectoryCache(),
    ) {
    }

    public function handle(Request $request): Response
    {
        $response = $this->route($request);
        $origin = $request->headers->get('Origin');
        if (null !== $origin && $this->originAllowed($origin, $this->allowedOrigins($request), $request)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Expose-Headers', 'ETag, Content-Length');
        }
        $response->setVary(['Origin', 'Accept-Encoding'], false);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cross-Origin-Resource-Policy', 'cross-origin');

        return $response;
    }

    private function route(Request $request): Response
    {
        $method = $request->getMethod();
        if ('OPTIONS' === $method) {
            $response = new Response('', Response::HTTP_NO_CONTENT);
            $response->headers->set('Access-Control-Allow-Methods', 'GET, HEAD, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'X-Api-Key, If-None-Match');
            $response->headers->set('Access-Control-Max-Age', '86400');

            return $response;
        }
        if ('GET' !== $method && 'HEAD' !== $method) {
            return self::error(Response::HTTP_METHOD_NOT_ALLOWED, 'Méthode non autorisée.');
        }

        $origin = $request->headers->get('Origin');
        if (null !== $origin && !$this->originAllowed($origin, $this->allowedOrigins($request), $request)) {
            return self::error(Response::HTTP_FORBIDDEN, 'Origine non autorisée.');
        }

        $path = rawurldecode($request->getPathInfo());
        $slug = self::SLUG;

        return match (true) {
            '/tiles' === $path, '/tiles/' === $path, '/tiles/index.json' === $path => $this->catalog($request),
            1 === preg_match("#^/tiles/($slug)/(\\d{1,2})/(\\d{1,8})/(\\d{1,8})\\.(pbf|mvt|png|jpg|webp|avif)$#", $path, $m) => $this->tile($request, $m[1], (int) $m[2], (int) $m[3], (int) $m[4]),
            1 === preg_match("#^/tiles/($slug)(?:\\.json|/tiles\\.json)$#", $path, $m) => $this->tileJson($request, $m[1]),
            1 === preg_match('#^/styles/('.StyleBuilder::ID_PATTERN.')/sprite(@2x)?\.(json|png)$#', $path, $m) => $this->sprite($m[1], $m[2], $m[3]),
            1 === preg_match('#^/styles/('.StyleBuilder::ID_PATTERN.")/($slug)(?:\\.json|/style\\.json)$#", $path, $m) => $this->style($request, $m[1], $m[2]),
            1 === preg_match('#^/fonts/([^/]{1,256})/(\d{1,5})-(\d{1,5})\.pbf$#', $path, $m) => $this->glyphs($m[1], (int) $m[2], (int) $m[3]),
            default => self::error(Response::HTTP_NOT_FOUND, 'Ressource inconnue.'),
        };
    }

    private function catalog(Request $request): Response
    {
        $base = $this->baseUrl($request);
        $key = $this->presentedKey($request);
        $items = [];
        foreach ($this->config->tilesets as $slug => $tileset) {
            if (null !== $this->deny($request, $slug)) {
                continue;
            }
            $query = $this->keyQuery($tileset, $key);
            $items[] = [
                'id' => $slug,
                'name' => $tileset['name'],
                'tilejson' => $base.'/tiles/'.$slug.'.json'.$query,
            ];
        }

        return $this->json($request, ['tilesets' => $items], 'private', 0);
    }

    private function tileJson(Request $request, string $slug): Response
    {
        if (null !== ($denied = $this->deny($request, $slug))) {
            return $denied;
        }
        $tileset = $this->config->tilesets[$slug];
        try {
            $reader = $this->reader($slug);
            $header = $reader->header();
            $metadata = $reader->metadataObject();
        } catch (InvalidArchive) {
            return self::error(Response::HTTP_SERVICE_UNAVAILABLE, 'Jeu de tuiles indisponible.');
        }

        $query = $this->keyQuery($tileset, $this->presentedKey($request));
        $base = $this->baseUrl($request);
        $tileUrl = $base.'/tiles/'.$slug.'/{z}/{x}/{y}.'.$header->extension();
        // ?v= : change à chaque génération, pour que navigateurs et CDN ne mélangent pas deux versions.
        $tileUrl .= ('' === $query ? '?' : $query.'&').'v='.$tileset['version'];

        $data = [
            'tilejson' => '3.0.0',
            'name' => $tileset['name'],
            'description' => $tileset['description'],
            'version' => (string) $tileset['version'],
            'attribution' => $this->attribution(),
            'scheme' => 'xyz',
            'tiles' => [$tileUrl],
            'minzoom' => $header->minZoom,
            'maxzoom' => $header->maxZoom,
            'bounds' => [$header->minLon, $header->minLat, $header->maxLon, $header->maxLat],
            'center' => [$header->centerLon, $header->centerLat, $header->centerZoom],
            'format' => $header->extension(),
        ];
        // Décodées en objets JSON : un « fields: {} » vide doit rester un objet.
        $vectorLayers = $metadata->vector_layers ?? null;
        if (\is_array($vectorLayers)) {
            $data['vector_layers'] = $vectorLayers;
        }

        return $this->json($request, $data, $this->cacheScope($tileset), min($this->config->cacheMaxAge, 300));
    }

    private function tile(Request $request, string $slug, int $z, int $x, int $y): Response
    {
        if (null !== ($denied = $this->deny($request, $slug))) {
            return $denied;
        }
        $tileset = $this->config->tilesets[$slug];
        if ($z > 30 || $x >= (1 << $z) || $y >= (1 << $z)) {
            return self::error(Response::HTTP_BAD_REQUEST, 'Coordonnées invalides.');
        }

        try {
            $reader = $this->reader($slug);
            $header = $reader->header();
            $data = $reader->tile($z, $x, $y);
        } catch (InvalidArchive|\InvalidArgumentException) {
            return self::error(Response::HTTP_SERVICE_UNAVAILABLE, 'Jeu de tuiles indisponible.');
        }

        $etag = '"'.hash('xxh128', $slug.'|'.$tileset['version'].'|'.$z.'/'.$x.'/'.$y).'"';
        $response = new Response();
        $response->setEtag(trim($etag, '"'));
        $this->cacheHeaders($response, $this->cacheScope($tileset), $this->config->cacheMaxAge);
        if ($response->isNotModified($request)) {
            return $response;
        }
        if (null === $data) {
            // Tuile vide (mer, hors zone) : 204, que MapLibre traite comme une tuile vide sans erreur.
            $response->setStatusCode(Response::HTTP_NO_CONTENT);

            return $response;
        }

        $response->headers->set('Content-Type', $header->contentType());
        if (Header::COMPRESSION_GZIP === $header->tileCompression) {
            if (str_contains((string) $request->headers->get('Accept-Encoding'), 'gzip')) {
                $response->headers->set('Content-Encoding', 'gzip');
            } else {
                $data = Reader::gunzip($data);
            }
        } elseif (Header::COMPRESSION_NONE !== $header->tileCompression && Header::COMPRESSION_UNKNOWN !== $header->tileCompression) {
            return self::error(Response::HTTP_SERVICE_UNAVAILABLE, 'Compression de tuiles non prise en charge.');
        }
        $response->setContent($data);

        return $response;
    }

    private function style(Request $request, string $styleId, string $slug): Response
    {
        if (null !== ($denied = $this->deny($request, $slug))) {
            return $denied;
        }
        $styles = new StyleBuilder($this->assetsDir);
        if (!$styles->exists($styleId)) {
            return self::error(Response::HTTP_NOT_FOUND, 'Style inconnu.');
        }
        $tileset = $this->config->tilesets[$slug];
        $lang = $request->query->get('lang');
        $language = \is_string($lang) && 1 === preg_match('/^[a-z]{2,3}$/', $lang) ? $lang : $tileset['language'];
        if ('local' === $lang) {
            $language = '';
        }
        $query = $this->keyQuery($tileset, $this->presentedKey($request));

        try {
            $style = $styles->build($styleId, $slug, $tileset, $this->baseUrl($request), $query, $language);
        } catch (\RuntimeException) {
            return self::error(Response::HTTP_SERVICE_UNAVAILABLE, 'Style indisponible.');
        }

        return $this->json($request, $style, $this->cacheScope($tileset), min($this->config->cacheMaxAge, 300));
    }

    private function sprite(string $styleId, string $ratio, string $extension): Response
    {
        $file = $this->assetsDir.'/styles/'.$styleId.'/sprite'.$ratio.'.'.$extension;
        if (!is_file($file)) {
            return self::error(Response::HTTP_NOT_FOUND, 'Sprite inconnu.');
        }
        $response = new Response((string) file_get_contents($file));
        $response->headers->set('Content-Type', 'png' === $extension ? 'image/png' : 'application/json');
        $this->cacheHeaders($response, 'public', 86400);

        return $response;
    }

    private function glyphs(string $fontstack, int $start, int $end): Response
    {
        if (0 !== $start % 256 || $end !== $start + 255 || $end > 65535) {
            return self::error(Response::HTTP_BAD_REQUEST, 'Plage de glyphes invalide.');
        }
        $chosen = null;
        foreach (explode(',', $fontstack) as $font) {
            $font = trim($font);
            if (1 !== preg_match('/^[A-Za-z0-9 _-]{1,64}$/', $font)) {
                continue;
            }
            $file = $this->assetsDir.'/fonts/'.$font.'/'.$start.'-'.$end.'.pbf';
            $size = @filesize($file);
            if (false === $size) {
                continue;
            }
            $chosen ??= $file;
            // Une plage sans glyphe pèse quelques dizaines d'octets : on préfère la police suivante qui en a.
            if ($size > 64) {
                $chosen = $file;
                break;
            }
        }
        if (null === $chosen) {
            return self::error(Response::HTTP_NOT_FOUND, 'Police inconnue.');
        }

        $response = new Response((string) file_get_contents($chosen));
        $response->headers->set('Content-Type', 'application/x-protobuf');
        $this->cacheHeaders($response, 'public', 604800);

        return $response;
    }

    /** null si l'accès est autorisé, sinon la réponse d'erreur. Jeu inconnu et jeu refusé sont distingués (401/403/404). */
    private function deny(Request $request, string $slug): ?Response
    {
        $tileset = $this->config->tilesets[$slug] ?? null;
        if (null === $tileset) {
            return self::error(Response::HTTP_NOT_FOUND, 'Jeu de tuiles inconnu.');
        }
        $key = $this->presentedKey($request);
        if (null === $key) {
            return RuntimeConfig::ACCESS_PUBLIC === $tileset['access']
                ? null
                : self::error(Response::HTTP_UNAUTHORIZED, 'Clé d’accès requise (paramètre key).');
        }

        if (str_starts_with($key, PreviewToken::PREFIX)) {
            return PreviewToken::verify($this->config->previewSecret, $key, $slug, time())
                ? null
                : self::error(Response::HTTP_FORBIDDEN, 'Jeton d’aperçu invalide ou expiré.');
        }

        // Une clé fournie est toujours vérifiée, même sur un jeu public : une clé révoquée ne doit pas sembler valide.
        $grant = $this->config->keys[hash('sha256', $key)] ?? null;
        if (null === $grant) {
            return self::error(Response::HTTP_FORBIDDEN, 'Clé d’accès invalide ou révoquée.');
        }
        if (RuntimeConfig::ACCESS_PUBLIC === $tileset['access']) {
            return null; // jeu ouvert : le périmètre de la clé ne restreint rien (les origines sont filtrées en amont)
        }
        if (null !== $grant['tilesets'] && !\in_array($slug, $grant['tilesets'], true)) {
            return self::error(Response::HTTP_FORBIDDEN, 'Cette clé ne donne pas accès à ce jeu de tuiles.');
        }
        if ([] !== $grant['origins']) {
            $origin = $request->headers->get('Origin') ?? self::refererOrigin($request->headers->get('Referer'));
            if (null === $origin || !$this->originAllowed($origin, $grant['origins'], $request)) {
                return self::error(Response::HTTP_FORBIDDEN, 'Origine non autorisée pour cette clé.');
            }
        }

        return null;
    }

    /**
     * Origines navigateur admises pour cette requête : celles de la clé présentée si elle en restreint,
     * sinon la liste globale des réglages.
     *
     * @return list<string>
     */
    private function allowedOrigins(Request $request): array
    {
        $key = $this->presentedKey($request);
        $grant = null === $key ? null : ($this->config->keys[hash('sha256', $key)] ?? null);

        return null !== $grant && [] !== $grant['origins'] ? $grant['origins'] : $this->config->corsOrigins;
    }

    /** @param list<string> $allowed */
    private function originAllowed(string $origin, array $allowed, Request $request): bool
    {
        $origin = strtolower(rtrim($origin, '/'));
        if ($origin === strtolower((string) self::refererOrigin($this->baseUrl($request)))) {
            return true; // la console elle-même
        }
        foreach ($allowed as $rule) {
            $rule = strtolower(rtrim(trim($rule), '/'));
            if ('*' === $rule || $rule === $origin) {
                return true;
            }
            // « https://*.exemple.fr » : tout sous-domaine (pas le domaine nu).
            if (1 === preg_match('#^(https?)://\*\.([a-z0-9.-]+(?::\d+)?)$#', $rule, $m)
                && 1 === preg_match('#^'.preg_quote($m[1], '#').'://[a-z0-9-]+(\.[a-z0-9-]+)*\.'.preg_quote($m[2], '#').'$#', $origin)) {
                return true;
            }
        }

        return false;
    }

    /** Origine (schéma://hôte[:port]) d'une URL : Referer, ou adresse publique avec sous-chemin. */
    private static function refererOrigin(?string $referer): ?string
    {
        if (null === $referer) {
            return null;
        }
        $parts = parse_url($referer);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private function presentedKey(Request $request): ?string
    {
        $key = $request->query->get('key') ?? $request->headers->get('X-Api-Key');

        return \is_string($key) && 1 === preg_match('/^[A-Za-z0-9_-]{16,128}$/', $key) ? $key : null;
    }

    /**
     * Clé à propager dans les URL générées (TileJSON, style) : seulement pour un jeu protégé, et seulement si
     * le visiteur l'a lui-même fournie — on ne divulgue jamais une clé qu'il n'a pas.
     *
     * @param array{access: string} $tileset
     */
    private function keyQuery(array $tileset, ?string $key): string
    {
        return null !== $key && RuntimeConfig::ACCESS_KEY === $tileset['access'] ? '?key='.rawurlencode($key) : '';
    }

    /** @param array{access: string} $tileset */
    private function cacheScope(array $tileset): string
    {
        return RuntimeConfig::ACCESS_PUBLIC === $tileset['access'] ? 'public' : 'private';
    }

    private function baseUrl(Request $request): string
    {
        // L'adresse publique réglée dans la console fait foi ; l'en-tête Host n'est qu'un repli avant l'installation.
        return '' !== $this->config->publicUrl ? $this->config->publicUrl : $request->getSchemeAndHttpHost();
    }

    private function attribution(): string
    {
        $base = '<a href="https://openmaptiles.org/" target="_blank">© OpenMapTiles</a> '
            .'<a href="https://www.openstreetmap.org/copyright" target="_blank">© OpenStreetMap contributors</a>';
        $extra = trim($this->config->attribution);

        return '' === $extra ? $base : $base.' '.htmlspecialchars($extra, \ENT_QUOTES | \ENT_HTML5);
    }

    private function reader(string $slug): Reader
    {
        $file = $this->config->tilesets[$slug]['file'];
        if ('' === $file || !is_file($file)) {
            throw new InvalidArchive('Archive absente.');
        }

        return $this->readers[$slug] ??= new Reader($file, $this->cache);
    }

    /** @param array<mixed>|\stdClass $data */
    private function json(Request $request, array|\stdClass $data, string $scope, int $maxAge): Response
    {
        $response = new JsonResponse($data);
        $response->setEncodingOptions(\JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION);
        $response->setEtag(hash('xxh128', (string) $response->getContent()));
        $this->cacheHeaders($response, $scope, $maxAge);
        $response->isNotModified($request);

        return $response;
    }

    private function cacheHeaders(Response $response, string $scope, int $maxAge): void
    {
        $response->headers->set('Cache-Control', \sprintf('%s, max-age=%d', $scope, $maxAge));
    }

    private static function error(int $status, string $message): Response
    {
        $response = new JsonResponse(['error' => $message], $status);
        $response->setEncodingOptions(\JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
