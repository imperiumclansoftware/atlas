<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\SettingsInput;
use App\Settings\Settings;
use App\Tiles\RuntimeConfigWriter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/** Réglages de l'instance. Accès : ROLE_ADMIN. */
#[Route('/api/admin/settings')]
final class SettingsController extends AbstractController
{
    #[Route('', name: 'admin_settings', methods: ['GET'])]
    public function show(Settings $settings): JsonResponse
    {
        return $this->json($settings->all());
    }

    #[Route('', name: 'admin_settings_update', methods: ['PUT'])]
    public function update(#[MapRequestPayload] SettingsInput $input, Settings $settings, EntityManagerInterface $em, RuntimeConfigWriter $runtime): JsonResponse
    {
        $origins = array_values(array_unique(array_map(static fn (string $o): string => strtolower(rtrim(trim($o), '/')), $input->corsOrigins)));

        $settings->set(Settings::PUBLIC_URL, rtrim(trim($input->publicUrl), '/'));
        $settings->set(Settings::ATTRIBUTION, trim($input->attribution));
        $settings->set(Settings::CORS_ORIGINS, $origins);
        $settings->set(Settings::CACHE_MAX_AGE, $input->cacheMaxAge);
        $settings->set(Settings::GEOFABRIK_URL, rtrim(trim($input->geofabrikUrl), '/'));
        $settings->set(Settings::JAVA_MEMORY, strtolower($input->javaMemory));
        $settings->set(Settings::BUILD_THREADS, $input->buildThreads);
        $settings->set(Settings::KEEP_SOURCES, $input->keepSources);
        $em->flush();
        $runtime->write();

        return $this->json($settings->all());
    }
}
