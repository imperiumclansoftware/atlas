<?php

declare(strict_types=1);

namespace App\Enum;

/** Mise à jour automatique d'un jeu de tuiles (Geofabrik publie ses extraits chaque jour). */
enum Schedule: string
{
    case None = 'none';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    public function next(\DateTimeImmutable $from): ?\DateTimeImmutable
    {
        return match ($this) {
            self::None => null,
            self::Daily => $from->modify('+1 day'),
            self::Weekly => $from->modify('+7 days'),
            self::Monthly => $from->modify('+1 month'),
        };
    }
}
