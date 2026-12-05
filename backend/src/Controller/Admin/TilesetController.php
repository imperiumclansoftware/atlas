<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Api\Presenter;
use App\Dto\TilesetInput;
use App\Entity\BuildJob;
use App\Entity\Tileset;
use App\Geofabrik\Catalog;
use App\Repository\BuildJobRepository;
use App\Repository\TilesetRepository;
use App\Settings\Paths;
use App\Tiles\PreviewToken;
use App\Tiles\RuntimeConfigWriter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/** Jeux de tuiles. Accès : ROLE_ADMIN (access_control sur /api/admin). */
#[Route('/api/admin/tilesets')]
final class TilesetController extends AbstractController
{
    /** Identifiants d'URL réservés (collision avec les routes du serveur de tuiles). */
    private const array RESERVED = ['index', 'tiles'];

    public function __construct(
        private readonly TilesetRepository $tilesets,
        private readonly BuildJobRepository $jobs,
        private readonly EntityManagerInterface $em,
        private readonly Presenter $presenter,
        private readonly RuntimeConfigWriter $runtime,
    ) {
    }

    #[Route('', name: 'admin_tilesets', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $items = array_map(fn (Tileset $t): array => $this->present($t), $this->tilesets->findBy([], ['name' => 'ASC']));

        return $this->json(['items' => $items]);
    }

    #[Route('/{id}', name: 'admin_tileset', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] Tileset $tileset): JsonResponse
    {
        return $this->json($this->present($tileset));
    }

    #[Route('', name: 'admin_tileset_create', methods: ['POST'])]
    public function create(#[MapRequestPayload] TilesetInput $input, Catalog $catalog): JsonResponse
    {
        $slug = '' !== $input->slug ? $input->slug : self::slugify($input->name);
        if ('' === $slug || \in_array($slug, self::RESERVED, true)) {
            return $this->json(['detail' => 'Identifiant d’URL invalide ou réservé.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (null !== $this->tilesets->findOneBy(['slug' => $slug])) {
            return $this->json(['detail' => \sprintf('L’identifiant « %s » est déjà utilisé.', $slug)], Response::HTTP_CONFLICT);
        }
        if (null !== ($error = $this->checkRegions($input->regions, $catalog))) {
            return $error;
        }

        // Une région déjà couverte par une autre de la liste (France avec Europe) est retirée : doublon de données.
        $tileset = new Tileset($slug, trim($input->name), $catalog->withoutCovered($input->regions));
        $this->apply($tileset, $input);
        $this->em->persist($tileset);
        $this->em->flush();

        return $this->json($this->present($tileset), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'admin_tileset_update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    public function update(#[MapEntity(id: 'id')] Tileset $tileset, #[MapRequestPayload] TilesetInput $input, Catalog $catalog): JsonResponse
    {
        if ($input->regions !== $tileset->getRegions()) {
            if (null !== ($error = $this->checkRegions($input->regions, $catalog))) {
                return $error;
            }
            $tileset->setRegions($catalog->withoutCovered($input->regions));
        }
        $tileset->setName(trim($input->name));
        $this->apply($tileset, $input);
        $this->em->flush();
        $this->runtime->write();

        return $this->json($this->present($tileset));
    }

    #[Route('/{id}', name: 'admin_tileset_delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    public function delete(#[MapEntity(id: 'id')] Tileset $tileset, Paths $paths): JsonResponse
    {
        if (null !== $this->jobs->activeFor($tileset)) {
            return $this->json(['detail' => 'Une génération est en cours : l’annuler avant de supprimer ce jeu.'], Response::HTTP_CONFLICT);
        }
        $file = $paths->tileFile($tileset->getSlug());
        $this->em->remove($tileset);
        $this->em->flush();
        $this->runtime->write(); // le serveur cesse de servir le jeu avant que le fichier disparaisse
        (new Filesystem())->remove($file);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}/build', name: 'admin_tileset_build', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function build(#[MapEntity(id: 'id')] Tileset $tileset): JsonResponse
    {
        if (null !== $this->jobs->activeFor($tileset)) {
            return $this->json(['detail' => 'Une génération de ce jeu est déjà en attente ou en cours.'], Response::HTTP_CONFLICT);
        }
        $job = new BuildJob($tileset, BuildJob::TRIGGER_MANUAL, force: true);
        $this->em->persist($job);
        $this->em->flush();

        return $this->json($this->presenter->job($job), Response::HTTP_ACCEPTED);
    }

    /**
     * Jeton d'aperçu (1 h) pour afficher le jeu dans la console, même s'il est protégé par clé.
     * Réponse non mise en cache : le jeton ne doit pas traîner dans un cache intermédiaire.
     */
    #[Route('/{id}/preview-token', name: 'admin_tileset_preview_token', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function previewToken(#[MapEntity(id: 'id')] Tileset $tileset): JsonResponse
    {
        $expiresAt = time() + PreviewToken::TTL;
        $response = $this->json([
            'token' => PreviewToken::issue($this->runtime->previewSecret(), $tileset->getSlug(), $expiresAt),
            'expiresAt' => (new \DateTimeImmutable('@'.$expiresAt))->format(\DATE_ATOM),
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** @return array<string, mixed> */
    private function present(Tileset $tileset): array
    {
        $recent = $this->jobs->recent($tileset, 1);

        return $this->presenter->tileset($tileset, $this->jobs->activeFor($tileset), $recent[0] ?? null);
    }

    private function apply(Tileset $tileset, TilesetInput $input): void
    {
        $tileset->setDescription(trim($input->description));
        $tileset->setMaxZoom($input->maxZoom);
        $tileset->setLanguage($input->language);
        $tileset->setAccess($input->access);
        $tileset->setSchedule($input->schedule);
    }

    /** @param list<string> $regions */
    private function checkRegions(array $regions, Catalog $catalog): ?JsonResponse
    {
        try {
            $known = $catalog->regions();
        } catch (\RuntimeException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_BAD_GATEWAY);
        }
        $unknown = array_values(array_filter($regions, static fn (string $id): bool => !isset($known[$id])));

        return [] === $unknown ? null : $this->json(['detail' => 'Régions inconnues : '.implode(', ', $unknown)], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public static function slugify(string $name): string
    {
        $ascii = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');

        return substr($slug, 0, 63);
    }
}
