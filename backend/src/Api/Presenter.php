<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\ApiKey;
use App\Entity\BuildJob;
use App\Entity\Tileset;
use App\Entity\User;
use App\Settings\Settings;

/** Représentations JSON exposées par l'API d'administration (jamais les entités brutes). */
final readonly class Presenter
{
    public function __construct(private Settings $settings)
    {
    }

    /** @return array<string, mixed> */
    public function tileset(Tileset $t, ?BuildJob $active = null, ?BuildJob $last = null): array
    {
        return [
            'id' => $t->getId()->toRfc4122(),
            'slug' => $t->getSlug(),
            'name' => $t->getName(),
            'description' => $t->getDescription(),
            'regions' => $t->getRegions(),
            'maxZoom' => $t->getMaxZoom(),
            'language' => $t->getLanguage(),
            'access' => $t->getAccess()->value,
            'schedule' => $t->getSchedule()->value,
            'nextRunAt' => self::date($t->getNextRunAt()),
            'createdAt' => self::date($t->getCreatedAt()),
            'published' => $t->isPublished(),
            'version' => $t->getVersion(),
            'builtAt' => self::date($t->getBuiltAt()),
            'dataDate' => self::date($t->getDataDate()),
            'fileSize' => $t->getFileSize(),
            'tileCount' => $t->getTileCount(),
            'bounds' => $t->getBounds(),
            'center' => $t->getCenter(),
            'activeJob' => null === $active ? null : $this->job($active, false),
            'lastJob' => null === $last ? null : $this->job($last, false),
            'urls' => $this->urls($t),
        ];
    }

    /** @return array<string, string> */
    public function urls(Tileset $t): array
    {
        $base = $this->settings->string(Settings::PUBLIC_URL);
        $slug = $t->getSlug();

        return [
            'base' => $base,
            'tilejson' => $base.'/tiles/'.$slug.'.json',
            'tiles' => $base.'/tiles/'.$slug.'/{z}/{x}/{y}.pbf',
            'style' => $base.'/styles/{style}/'.$slug.'.json',
        ];
    }

    /** @return array<string, mixed> */
    public function job(BuildJob $j, bool $withTileset = true): array
    {
        $data = [
            'id' => $j->getId()->toRfc4122(),
            'status' => $j->getStatus()->value,
            'stage' => $j->getStage(),
            'progress' => $j->getProgress(),
            'message' => $j->getMessage(),
            'trigger' => $j->getTrigger(),
            'cancelRequested' => $j->isCancelRequested(),
            'queuedAt' => self::date($j->getQueuedAt()),
            'startedAt' => self::date($j->getStartedAt()),
            'finishedAt' => self::date($j->getFinishedAt()),
        ];
        if ($withTileset) {
            $data['tileset'] = ['id' => $j->getTileset()->getId()->toRfc4122(), 'slug' => $j->getTileset()->getSlug(), 'name' => $j->getTileset()->getName()];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function key(ApiKey $k): array
    {
        return [
            'id' => $k->getId()->toRfc4122(),
            'name' => $k->getName(),
            'hint' => $k->getHint(),
            'tilesets' => $k->getTilesets(),
            'origins' => $k->getOrigins(),
            'createdAt' => self::date($k->getCreatedAt()),
            'revokedAt' => self::date($k->getRevokedAt()),
        ];
    }

    /** @return array<string, mixed> */
    public function user(User $u): array
    {
        return ['id' => $u->getId()->toRfc4122(), 'email' => $u->getEmail(), 'createdAt' => self::date($u->getCreatedAt())];
    }

    public static function date(?\DateTimeImmutable $date): ?string
    {
        return $date?->format(\DATE_ATOM);
    }
}
