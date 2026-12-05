<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Remplace Geofabrik en environnement de test (framework.http_client.mock_response_factory). */
final class GeofabrikMock
{
    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options = []): ResponseInterface
    {
        if (str_ends_with($url, '/index-v1-nogeom.json')) {
            $feature = static fn (string $id, string $name, ?string $parent, string $path): array => [
                'type' => 'Feature',
                'properties' => ['id' => $id, 'name' => $name, 'parent' => $parent, 'urls' => ['pbf' => 'https://download.geofabrik.de/'.$path.'-latest.osm.pbf']],
            ];

            return new MockResponse((string) json_encode(['features' => [
                $feature('europe', 'Europe', null, 'europe'),
                $feature('monaco', 'Monaco', 'europe', 'europe/monaco'),
                $feature('france', 'France', 'europe', 'europe/france'),
                // URL hors du miroir réglé : écartée par le catalogue.
                ['properties' => ['id' => 'piege', 'name' => 'Piège', 'urls' => ['pbf' => 'https://evil.example/x.osm.pbf']]],
            ]]));
        }

        return new MockResponse('', ['http_code' => 404]);
    }
}
