<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/** Réglages de l'instance. */
final readonly class SettingsInput
{
    /** @param list<string> $corsOrigins */
    public function __construct(
        #[Assert\Length(max: 255)]
        #[Assert\Url(requireTld: false, message: 'Adresse publique invalide (ex. https://cartes.exemple.fr).')]
        #[Assert\Regex('#^(https?://[^/?\#\s]+(/[^?\#\s]*)?)?$#', message: 'Adresse publique : https://hôte ou https://hôte/sous-chemin, sans paramètres.')]
        public string $publicUrl = '',
        #[Assert\Length(max: 200)]
        public string $attribution = '',
        #[Assert\Count(max: 50)]
        #[Assert\All([
            new Assert\NotBlank(),
            new Assert\Regex('#^(\*|https?://(\*\.)?[a-zA-Z0-9.-]+(:\d{1,5})?/?)$#', message: 'Origine invalide : « * » ou https://site.fr, https://*.site.fr.'),
        ])]
        public array $corsOrigins = ['*'],
        #[Assert\Range(min: 0, max: 31536000)]
        public int $cacheMaxAge = 86400,
        #[Assert\NotBlank]
        #[Assert\Url]
        #[Assert\Regex('#^https://#', message: 'Le miroir Geofabrik doit être en HTTPS.')]
        #[Assert\Length(max: 255)]
        public string $geofabrikUrl = 'https://download.geofabrik.de',
        #[Assert\Regex('/^(\d{1,4}[mMgG])?$/', message: 'Mémoire Java : vide (automatique) ou par ex. 4g, 1500m.')]
        public string $javaMemory = '',
        #[Assert\Range(min: 0, max: 256)]
        public int $buildThreads = 0,
        public bool $keepSources = true,
    ) {
    }
}
