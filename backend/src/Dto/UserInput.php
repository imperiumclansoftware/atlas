<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Ajout d'un administrateur de la console. */
final readonly class UserInput
{
    public function __construct(
        #[Assert\NotBlank(message: 'Adresse e-mail requise.')]
        #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]
        #[Assert\Length(max: 180)]
        public string $email,
        #[Assert\NotBlank(message: 'Mot de passe requis.')]
        #[Assert\Length(min: 12, max: 4096, minMessage: 'Au moins 12 caractères.')]
        #[Assert\PasswordStrength(message: 'Mot de passe trop faible : l’allonger ou varier les caractères.')]
        #[Assert\NotCompromisedPassword(message: 'Ce mot de passe figure dans des fuites connues.', skipOnError: true)]
        public string $password,
    ) {
    }
}
