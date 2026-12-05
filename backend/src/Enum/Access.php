<?php

declare(strict_types=1);

namespace App\Enum;

use App\Tiles\RuntimeConfig;

enum Access: string
{
    /** Ouvert à tous (sous réserve des origines autorisées). */
    case Public = RuntimeConfig::ACCESS_PUBLIC;
    /** Clé d'accès obligatoire. */
    case Key = RuntimeConfig::ACCESS_KEY;
}
