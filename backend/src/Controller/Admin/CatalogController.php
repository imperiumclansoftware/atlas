<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Geofabrik\Catalog;
use App\Geofabrik\Region;
use App\Settings\Paths;
use App\Tiles\StyleBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/** Catalogue des régions Geofabrik et styles disponibles. Accès : ROLE_ADMIN. */
#[Route('/api/admin')]
final class CatalogController extends AbstractController
{
    #[Route('/regions', name: 'admin_regions', methods: ['GET'])]
    public function regions(Catalog $catalog, #[MapQueryParameter] bool $refresh = false): JsonResponse
    {
        try {
            $regions = $catalog->regions($refresh);
        } catch (\RuntimeException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_BAD_GATEWAY);
        }
        $items = array_map(static fn (Region $r): array => [
            'id' => $r->id,
            'name' => $r->name,
            'parent' => $r->parent,
            'iso' => $r->iso,
        ], array_values($regions));

        return $this->json(['items' => $items, 'cachedAt' => $catalog->cachedAt()?->format(\DATE_ATOM)]);
    }

    #[Route('/styles', name: 'admin_styles', methods: ['GET'])]
    public function styles(Paths $paths): JsonResponse
    {
        $builder = new StyleBuilder($paths->assets);
        $items = [];
        foreach ($builder->available() as $style) {
            $about = json_decode((string) @file_get_contents($paths->assets.'/styles/'.$style['id'].'/about.json'), true);
            $items[] = $style + [
                'source' => \is_array($about) && \is_string($about['source'] ?? null) ? $about['source'] : null,
                'license' => \is_array($about) && \is_string($about['license'] ?? null) ? $about['license'] : null,
            ];
        }

        return $this->json(['items' => $items]);
    }
}
