<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Build\Tools;
use App\Enum\JobStatus;
use App\Repository\ApiKeyRepository;
use App\Repository\BuildJobRepository;
use App\Repository\TilesetRepository;
use App\Settings\Paths;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** Vue d'ensemble : jeux, générations, disque, processus de fond, outils. Accès : ROLE_ADMIN. */
final class DashboardController extends AbstractController
{
    #[Route('/api/admin/dashboard', name: 'admin_dashboard', methods: ['GET'])]
    public function __invoke(
        TilesetRepository $tilesets,
        BuildJobRepository $jobs,
        ApiKeyRepository $keys,
        Paths $paths,
        Tools $tools,
        CacheInterface $cache,
    ): JsonResponse {
        $published = 0;
        $tilesBytes = 0;
        $all = $tilesets->findAll();
        foreach ($all as $tileset) {
            if ($tileset->isPublished()) {
                ++$published;
                $tilesBytes += $tileset->getFileSize() ?? 0;
            }
        }

        $heartbeat = json_decode((string) @file_get_contents($paths->runtime().'/worker.json'), true);
        $lastBeat = \is_array($heartbeat) && \is_int($heartbeat['at'] ?? null) ? $heartbeat['at'] : null;

        // Versions des outils : coûteux (lance Java), mis en cache une heure.
        $versions = $cache->get('atlas_tool_versions', static function (ItemInterface $item) use ($tools): array {
            $item->expiresAfter(3600);

            return $tools->versions();
        });

        $free = @disk_free_space($paths->data);
        $total = @disk_total_space($paths->data);

        return $this->json([
            'tilesets' => ['total' => \count($all), 'published' => $published, 'bytes' => $tilesBytes],
            'jobs' => [
                'queued' => $jobs->count(['status' => JobStatus::Queued]),
                'running' => $jobs->count(['status' => JobStatus::Running]),
                'failed' => $jobs->count(['status' => JobStatus::Failed]),
            ],
            'keys' => $keys->count(['revokedAt' => null]),
            'disk' => ['free' => false === $free ? null : (int) $free, 'total' => false === $total ? null : (int) $total],
            'sourcesBytes' => self::dirSize($paths->data.'/sources'),
            'worker' => [
                'lastSeen' => null === $lastBeat ? null : (new \DateTimeImmutable('@'.$lastBeat))->format(\DATE_ATOM),
                'alive' => null !== $lastBeat && time() - $lastBeat < 60,
            ],
            'tools' => $versions,
        ]);
    }

    private static function dirSize(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        $size = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile()) {
                $size += $file->getSize();
            }
        }

        return $size;
    }
}
