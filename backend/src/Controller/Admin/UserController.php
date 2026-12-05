<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Api\Presenter;
use App\Dto\PasswordInput;
use App\Dto\UserInput;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Administrateurs de la console. Accès : ROLE_ADMIN. */
#[Route('/api/admin/users')]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Presenter $presenter,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    #[Route('', name: 'admin_users', methods: ['GET'])]
    public function list(UserRepository $users): JsonResponse
    {
        return $this->json(['items' => array_map($this->presenter->user(...), $users->findBy([], ['email' => 'ASC']))]);
    }

    #[Route('', name: 'admin_user_create', methods: ['POST'])]
    public function create(#[MapRequestPayload] UserInput $input, UserRepository $users): JsonResponse
    {
        $email = trim($input->email);
        if (null !== $users->findOneBy(['email' => $email])) {
            return $this->json(['detail' => 'Un compte existe déjà avec cette adresse.'], Response::HTTP_CONFLICT);
        }
        $user = new User($email);
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword($this->hasher->hashPassword($user, $input->password));
        $this->em->persist($user);
        $this->em->flush();

        return $this->json($this->presenter->user($user), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'admin_user_delete', requirements: ['id' => Requirement::UUID], methods: ['DELETE'])]
    public function delete(#[MapEntity(id: 'id')] User $user, #[CurrentUser] User $me): JsonResponse
    {
        if ($user->getId()->equals($me->getId())) {
            return $this->json(['detail' => 'Impossible de supprimer son propre compte.'], Response::HTTP_CONFLICT);
        }
        $this->em->remove($user);
        $this->em->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/me/password', name: 'admin_user_password', methods: ['PUT'])]
    public function password(#[MapRequestPayload] PasswordInput $input, #[CurrentUser] User $me): JsonResponse
    {
        $me->setPassword($this->hasher->hashPassword($me, $input->password));
        $this->em->flush();

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }
}
