<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Access;
use App\Enum\Schedule;
use Symfony\Component\Validator\Constraints as Assert;

/** Création / modification d'un jeu de tuiles. Le slug n'est pris en compte qu'à la création. */
final readonly class TilesetInput
{
    /** @param list<string> $regions */
    public function __construct(
        #[Assert\NotBlank(message: 'Nom requis.')]
        #[Assert\Length(max: 120)]
        public string $name,
        #[Assert\Regex('/^[a-z0-9][a-z0-9-]{0,62}$/', message: 'Identifiant : minuscules, chiffres et tirets (63 max), sans tiret initial.')]
        public string $slug = '',
        #[Assert\Length(max: 2000)]
        public string $description = '',
        #[Assert\Count(min: 1, max: 20, minMessage: 'Choisir au moins une région.')]
        #[Assert\All([new Assert\Regex('/^[a-z0-9][a-z0-9_-]{0,80}$/')])]
        public array $regions = [],
        #[Assert\Range(min: 6, max: 15, notInRangeMessage: 'Zoom maximal entre {{ min }} et {{ max }}.')]
        public int $maxZoom = 14,
        #[Assert\Regex('/^([a-z]{2,3})?$/', message: 'Langue : code ISO à 2 lettres (fr, en…) ou vide pour le nom local.')]
        public string $language = 'fr',
        public Access $access = Access::Public,
        public Schedule $schedule = Schedule::None,
    ) {
    }
}
