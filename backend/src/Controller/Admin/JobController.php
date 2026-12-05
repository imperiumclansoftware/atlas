<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Api\Presenter;
use App\Build\JobLog;
use App\Entity\BuildJob;
use App\Entity\Tileset;
use App\Repository\BuildJobRepository;
use App\Repository\TilesetRepository;
use App\Settings\Paths;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

/** Générations (file d'attente, avancement, journal, annulation). Accès : ROLE_ADMIN. */
#[Route('/api/admin/jobs')]
final class JobController extends AbstractController
{
    public function __construct(
        private readonly BuildJobRepository $jobs,
        private readonly Presenter $presenter,
    ) {
    }

    #[Route('', name: 'admin_jobs', methods: ['GET'])]
    public function list(TilesetRepository $tilesets, #[MapQueryParameter] ?string $tileset = null, #[MapQueryParameter] int $limit = 50): JsonResponse
    {
        $filter = null;
        if (null !== $tileset) {
            if (!Uuid::isValid($tileset)) {
                return $this->json(['detail' => 'Identifiant invalide.'], Response::HTTP_BAD_REQUEST);
            }
            $filter = $tilesets->find(Uuid::fromString($tileset));
            if (!$filter instanceof Tileset) {
                return $this->json(['items' => []]);
            }
        }
        $items = array_map(fn (BuildJob $j): array => $this->presenter->job($j), $this->jobs->recent($filter, $limit));

        return $this->json(['items' => $items]);
    }

    #[Route('/{id}', name: 'admin_job', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] BuildJob $job): JsonResponse
    {
        return $this->json($this->presenter->job($job));
    }

    #[Route('/{id}/log', name: 'admin_job_log', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function log(#[MapEntity(id: 'id')] BuildJob $job, Paths $paths): JsonResponse
    {
        // Chemin construit à partir de l'UUID de l'entité, jamais d'une valeur de la requête.
        $file = $paths->logs().'/'.$job->getId()->toRfc4122().'.log';

        return $this->json(['log' => JobLog::tail($file, 200_000)]);
    }

    #[Route('/{id}/cancel', name: 'admin_job_cancel', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function cancel(#[MapEntity(id: 'id')] BuildJob $job, EntityManagerInterface $em): JsonResponse
    {
        if (!$job->getStatus()->isActive()) {
            return $this->json(['detail' => 'Cette génération est déjà terminée.'], Response::HTTP_CONFLICT);
        }
        $job->requestCancel();
        $em->flush();

        return $this->json($this->presenter->job($job));
    }
}
