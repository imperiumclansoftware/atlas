<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Api\Presenter;
use App\Dto\ApiKeyInput;
use App\Entity\ApiKey;
use App\Repository\ApiKeyRepository;
use App\Tiles\RuntimeConfigWriter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/** Clés d'accès aux jeux protégés. La clé en clair n'est renvoyée qu'à la création. Accès : ROLE_ADMIN. */
#[Route('/api/admin/keys')]
final class ApiKeyController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Presenter $presenter,
        private readonly RuntimeConfigWriter $runtime,
    ) {
    }

    #[Route('', name: 'admin_keys', methods: ['GET'])]
    public function list(ApiKeyRepository $keys): JsonResponse
    {
        $items = array_map($this->presenter->key(...), $keys->findBy([], ['createdAt' => 'DESC']));

        return $this->json(['items' => $items]);
    }

    #[Route('', name: 'admin_key_create', methods: ['POST'])]
    public function create(#[MapRequestPayload] ApiKeyInput $input): JsonResponse
    {
        $secret = ApiKey::generateSecret();
        $key = new ApiKey(trim($input->name), $secret, $input->tilesets, self::origins($input->origins));
        $this->em->persist($key);
        $this->em->flush();
        $this->runtime->write();

        $data = $this->presenter->key($key);
        $data['secret'] = $secret;
        $response = $this->json($data, Response::HTTP_CREATED);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    #[Route('/{id}', name: 'admin_key_update', requirements: ['id' => Requirement::UUID], methods: ['PUT'])]
    public function update(#[MapEntity(id: 'id')] ApiKey $key, #[MapRequestPayload] ApiKeyInput $input): JsonResponse
    {
        if ($key->isRevoked()) {
            return $this->json(['detail' => 'Clé révoquée : en créer une nouvelle.'], Response::HTTP_CONFLICT);
        }
        $key->setName(trim($input->name));
        $key->setTilesets($input->tilesets);
        $key->setOrigins(self::origins($input->origins));
        $this->em->flush();
        $this->runtime->write();

        return $this->json($this->presenter->key($key));
    }

    #[Route('/{id}/revoke', name: 'admin_key_revoke', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function revoke(#[MapEntity(id: 'id')] ApiKey $key): JsonResponse
    {
        $key->revoke();
        $this->em->flush();
        $this->runtime->write();

        return $this->json($this->presenter->key($key));
    }

    #[Route('/{id}', name: 'admin_key_delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    public function delete(#[MapEntity(id: 'id')] ApiKey $key): JsonResponse
    {
        $this->em->remove($key);
        $this->em->flush();
        $this->runtime->write();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * @param list<string> $origins
     *
     * @return list<string>
     */
    private static function origins(array $origins): array
    {
        return array_values(array_unique(array_map(static fn (string $o): string => strtolower(rtrim(trim($o), '/')), $origins)));
    }
}
