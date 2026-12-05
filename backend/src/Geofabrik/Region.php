<?php

declare(strict_types=1);

namespace App\Geofabrik;

final readonly class Region
{
    /** @param list<string> $iso */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $parent,
        public string $pbfUrl,
        public array $iso = [],
    ) {
    }
}
