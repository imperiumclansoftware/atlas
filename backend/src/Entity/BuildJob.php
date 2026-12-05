<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\JobStatus;
use App\Repository\BuildJobRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Génération d'un jeu de tuiles, exécutée par le processus de fond (app:worker).
 * Le journal détaillé est dans <données>/logs/<id>.log.
 */
#[ORM\Entity(repositoryClass: BuildJobRepository::class)]
#[ORM\Index(columns: ['status'])]
class BuildJob
{
    public const string TRIGGER_MANUAL = 'manual';
    public const string TRIGGER_SCHEDULE = 'schedule';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(enumType: JobStatus::class, length: 16)]
    private JobStatus $status = JobStatus::Queued;

    /** Étape en cours : download, merge, generate, publish. */
    #[ORM\Column(length: 16, nullable: true)]
    private ?string $stage = null;

    #[ORM\Column]
    private int $progress = 0;

    /** Dernier message lisible (étape, erreur…). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $message = null;

    #[ORM\Column]
    private bool $cancelRequested = false;

    #[ORM\Column]
    private \DateTimeImmutable $queuedAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Tileset $tileset,
        #[ORM\Column(length: 16)]
        private string $trigger = self::TRIGGER_MANUAL,
        /** Forcer la génération même si sources et paramètres sont inchangés. */
        #[ORM\Column]
        private bool $force = true,
    ) {
        $this->id = Uuid::v7();
        $this->queuedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTileset(): Tileset
    {
        return $this->tileset;
    }

    public function getTrigger(): string
    {
        return $this->trigger;
    }

    public function isForce(): bool
    {
        return $this->force;
    }

    public function getStatus(): JobStatus
    {
        return $this->status;
    }

    public function getStage(): ?string
    {
        return $this->stage;
    }

    public function getProgress(): int
    {
        return $this->progress;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function isCancelRequested(): bool
    {
        return $this->cancelRequested;
    }

    public function requestCancel(): void
    {
        if (JobStatus::Queued === $this->status) {
            $this->finish(JobStatus::Cancelled, 'Annulée avant son démarrage.');

            return;
        }
        $this->cancelRequested = true;
    }

    public function getQueuedAt(): \DateTimeImmutable
    {
        return $this->queuedAt;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function start(): void
    {
        $this->status = JobStatus::Running;
        $this->startedAt = new \DateTimeImmutable();
        $this->progress = 0;
    }

    public function advance(string $stage, int $progress, ?string $message = null): void
    {
        $this->stage = $stage;
        $this->progress = max(0, min(100, $progress));
        if (null !== $message) {
            $this->message = mb_substr($message, 0, 1000);
        }
    }

    public function finish(JobStatus $status, ?string $message = null): void
    {
        $this->status = $status;
        $this->finishedAt = new \DateTimeImmutable();
        if (JobStatus::Succeeded === $status) {
            $this->progress = 100;
        }
        if (null !== $message) {
            $this->message = mb_substr($message, 0, 1000);
        }
    }
}
