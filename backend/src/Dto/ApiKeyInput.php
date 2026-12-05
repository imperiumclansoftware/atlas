<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Création / modification d'une clé d'accès. */
final readonly class ApiKeyInput
{
    /**
     * @param list<string>|null $tilesets null = tous les jeux
     * @param list<string>      $origins
     */
    public function __construct(
        #[Assert\NotBlank(message: 'Nom requis (ex. le site qui l’utilise).')]
        #[Assert\Length(max: 80)]
        public string $name,
        #[Assert\Count(max: 100)]
        #[Assert\All([new Assert\Regex('/^[a-z0-9][a-z0-9-]{0,62}$/')])]
        public ?array $tilesets = null,
        #[Assert\Count(max: 50)]
        #[Assert\All([
            new Assert\NotBlank(),
            new Assert\Regex('#^https?://(\*\.)?[a-zA-Z0-9.-]+(:\d{1,5})?/?$#', message: 'Origine invalide : https://site.fr ou https://*.site.fr.'),
        ])]
        public array $origins = [],
    ) {
    }
}
