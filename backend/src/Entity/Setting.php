<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Réglage de l'instance (clé → valeur JSON). Lu et écrit uniquement via App\Settings\Settings. */
#[ORM\Entity]
class Setting
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 64)]
        private string $name,
        #[ORM\Column(type: Types::JSON)]
        private mixed $value,
    ) {
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }

    public function setValue(mixed $value): void
    {
        $this->value = $value;
    }
}
