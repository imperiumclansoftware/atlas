<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\Access;
use App\Enum\Schedule;
use App\Repository\TilesetRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Jeu de tuiles : une ou plusieurs régions Geofabrik fusionnées, générées en une archive PMTiles
 * (<données>/tiles/<slug>.pmtiles) servie sous /tiles/<slug>.
 */
#[ORM\Entity(repositoryClass: TilesetRepository::class)]
class Tileset
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(type: Types::TEXT)]
    private string $description = '';

    /** @var list<string> identifiants Geofabrik */
    #[ORM\Column(type: Types::JSON)]
    private array $regions;

    #[ORM\Column]
    private int $maxZoom = 14;

    /** Langue des libellés des styles (code ISO 639-1), '' = nom local. */
    #[ORM\Column(length: 8)]
    private string $language = 'fr';

    #[ORM\Column(enumType: Access::class, length: 16)]
    private Access $access = Access::Public;

    #[ORM\Column(enumType: Schedule::class, length: 16)]
    private Schedule $schedule = Schedule::None;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $nextRunAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    // ---- Résultat de la dernière génération publiée ----

    /** Incrémentée à chaque publication : entre dans les URL de tuiles (invalidation des caches). */
    #[ORM\Column]
    private int $version = 0;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $builtAt = null;

    /** Date des données OpenStreetMap (réplication Geofabrik) de la dernière génération. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dataDate = null;

    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    private ?int $fileSize = null;

    #[ORM\Column(nullable: true)]
    private ?int $tileCount = null;

    /** @var list<float>|null [ouest, sud, est, nord] */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $bounds = null;

    /** @var list<float>|null [lon, lat, zoom] */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $center = null;

    /** Empreinte des sources + paramètres de la dernière génération : évite de régénérer à l'identique. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $fingerprint = null;

    /** @param list<string> $regions */
    public function __construct(
        #[ORM\Column(length: 63, unique: true)]
        private string $slug,
        string $name,
        array $regions,
    ) {
        $this->id = Uuid::v7();
        $this->name = $name;
        $this->regions = $regions;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): void
    {
        $this->description = $description;
    }

    /** @return list<string> */
    public function getRegions(): array
    {
        return $this->regions;
    }

    /** @param list<string> $regions */
    public function setRegions(array $regions): void
    {
        $this->regions = array_values(array_unique($regions));
    }

    public function getMaxZoom(): int
    {
        return $this->maxZoom;
    }

    public function setMaxZoom(int $maxZoom): void
    {
        $this->maxZoom = $maxZoom;
    }

    public function getLanguage(): string
    {
        return $this->language;
    }

    public function setLanguage(string $language): void
    {
        $this->language = $language;
    }

    public function getAccess(): Access
    {
        return $this->access;
    }

    public function setAccess(Access $access): void
    {
        $this->access = $access;
    }

    public function getSchedule(): Schedule
    {
        return $this->schedule;
    }

    /** Change la planification et recalcule la prochaine mise à jour. */
    public function setSchedule(Schedule $schedule, \DateTimeImmutable $now = new \DateTimeImmutable()): void
    {
        $changed = $schedule !== $this->schedule;
        $this->schedule = $schedule;
        if (Schedule::None === $schedule) {
            $this->nextRunAt = null;
        } elseif ($changed || null === $this->nextRunAt) {
            $this->nextRunAt = $schedule->next($this->builtAt ?? $now);
            if ($this->nextRunAt < $now) {
                $this->nextRunAt = $now;
            }
        }
    }

    public function getNextRunAt(): ?\DateTimeImmutable
    {
        return $this->nextRunAt;
    }

    public function scheduleNext(\DateTimeImmutable $from): void
    {
        $this->nextRunAt = Schedule::None === $this->schedule ? null : $this->schedule->next($from);
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getBuiltAt(): ?\DateTimeImmutable
    {
        return $this->builtAt;
    }

    public function getDataDate(): ?\DateTimeImmutable
    {
        return $this->dataDate;
    }

    public function getFileSize(): ?int
    {
        return $this->fileSize;
    }

    public function getTileCount(): ?int
    {
        return $this->tileCount;
    }

    /** @return list<float>|null */
    public function getBounds(): ?array
    {
        return $this->bounds;
    }

    /** @return list<float>|null */
    public function getCenter(): ?array
    {
        return $this->center;
    }

    public function getFingerprint(): ?string
    {
        return $this->fingerprint;
    }

    public function isPublished(): bool
    {
        return $this->version > 0;
    }

    /**
     * @param list<float> $bounds
     * @param list<float> $center
     */
    public function markPublished(
        \DateTimeImmutable $builtAt,
        ?\DateTimeImmutable $dataDate,
        int $fileSize,
        int $tileCount,
        array $bounds,
        array $center,
        string $fingerprint,
    ): void {
        ++$this->version;
        $this->builtAt = $builtAt;
        $this->dataDate = $dataDate;
        $this->fileSize = $fileSize;
        $this->tileCount = $tileCount;
        $this->bounds = $bounds;
        $this->center = $center;
        $this->fingerprint = $fingerprint;
    }
}
