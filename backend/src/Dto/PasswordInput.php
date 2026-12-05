<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/** Changement de son propre mot de passe. */
final readonly class PasswordInput
{
    public function __construct(
        #[UserPassword(message: 'Mot de passe actuel incorrect.')]
        public string $current,
        #[Assert\NotBlank(message: 'Nouveau mot de passe requis.')]
        #[Assert\Length(min: 12, max: 4096, minMessage: 'Au moins 12 caractères.')]
        #[Assert\PasswordStrength(message: 'Mot de passe trop faible : l’allonger ou varier les caractères.')]
        #[Assert\NotCompromisedPassword(message: 'Ce mot de passe figure dans des fuites connues.', skipOnError: true)]
        public string $password,
    ) {
    }
}
