<?php

declare(strict_types=1);

namespace App\Build;

use App\Entity\BuildJob;
use App\Enum\JobStatus;
use App\Repository\BuildJobRepository;
use App\Repository\TilesetRepository;
use App\Settings\Paths;
use App\Tiles\RuntimeConfigWriter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Exécute les générations en file d'attente, une à la fois, et met en file les mises à jour planifiées.
 * Utilisé par la commande app:worker (processus de fond du conteneur).
 */
final readonly class JobRunner
{
    public function __construct(
        private EntityManagerInterface $em,
        private BuildJobRepository $jobs,
        private TilesetRepository $tilesets,
        private Builder $builder,
        private RuntimeConfigWriter $runtime,
        private Paths $paths,
        private LoggerInterface $logger,
    ) {
    }

    /** Fichiers temporaires d'une génération interrompue (arrêt brutal) : inutiles, parfois volumineux. */
    public function cleanTemporaryFiles(): void
    {
        $tmp = $this->paths->tmp();
        if (is_dir($tmp)) {
            (new Filesystem())->remove(glob($tmp.'/*') ?: []);
        }
    }

    /** Signal de vie lu par le tableau de bord (aussi pendant une longue génération). */
    public function heartbeat(): void
    {
        $file = $this->paths->ensure($this->paths->runtime()).'/worker.json';
        file_put_contents($file, json_encode(['pid' => getmypid(), 'at' => time()], \JSON_THROW_ON_ERROR), \LOCK_EX);
    }

    /** Met en file les jeux dont la mise à jour planifiée est due. */
    public function enqueueDue(\DateTimeImmutable $now = new \DateTimeImmutable()): int
    {
        $count = 0;
        foreach ($this->tilesets->findAll() as $tileset) {
            $next = $tileset->getNextRunAt();
            if (null === $next || $next > $now || null !== $this->jobs->activeFor($tileset)) {
                continue;
            }
            // Une mise à jour planifiée ne régénère que si les extraits Geofabrik ont changé.
            $this->em->persist(new BuildJob($tileset, BuildJob::TRIGGER_SCHEDULE, force: false));
            $tileset->scheduleNext($now);
            ++$count;
        }
        if ($count > 0) {
            $this->em->flush();
        }

        return $count;
    }

    /** Exécute la prochaine génération en attente ; false s'il n'y en a pas. */
    public function runNext(): bool
    {
        $job = $this->jobs->nextQueued();
        if (null === $job) {
            return false;
        }
        $this->run($job);

        return true;
    }

    public function run(BuildJob $job): void
    {
        $tileset = $job->getTileset();
        $job->start();
        $job->advance('download', 0, 'Démarrage');
        $this->em->flush();

        $log = new JobLog($this->paths->ensure($this->paths->logs()).'/'.$job->getId()->toRfc4122().'.log');
        $log->write(\sprintf('Génération de « %s » (%s), régions : %s, zoom max %d.', $tileset->getName(), $tileset->getSlug(), implode(', ', $tileset->getRegions()), $tileset->getMaxZoom()));

        $lastSave = 0.0;
        $lastStage = null;
        $progress = function (string $stage, int $percent, ?string $message) use ($job, &$lastSave, &$lastStage): void {
            $now = microtime(true);
            if (null === $message && $stage === $lastStage && $now - $lastSave < 2.0) {
                return;
            }
            if ($this->jobs->isCancelRequested($job)) {
                throw new BuildCancelled('Génération annulée.');
            }
            $job->advance($stage, $percent, $message);
            $this->em->flush();
            $this->heartbeat();
            $lastSave = $now;
            $lastStage = $stage;
        };

        try {
            $result = $this->builder->build($job, $log, $progress);
            if ($result['published'] && isset($result['header'], $result['size'])) {
                $header = $result['header'];
                $tileset->markPublished(
                    builtAt: new \DateTimeImmutable(),
                    dataDate: Builder::dataDate($result['metadata'] ?? []),
                    fileSize: $result['size'],
                    tileCount: $header->addressedTiles,
                    bounds: [$header->minLon, $header->minLat, $header->maxLon, $header->maxLat],
                    center: [$header->centerLon, $header->centerLat, (float) $header->centerZoom],
                    fingerprint: $result['fingerprint'],
                );
            }
            $tileset->scheduleNext(new \DateTimeImmutable());
            $job->finish(JobStatus::Succeeded, $result['message']);
            $this->em->flush();
            if ($result['published']) {
                $this->runtime->write();
            }
            $log->write('Terminé : '.$result['message']);
        } catch (BuildCancelled) {
            $job->finish(JobStatus::Cancelled, 'Génération annulée.');
            $this->em->flush();
            $log->write('Génération annulée.');
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            $log->write('Échec : '.$message);
            $this->logger->error('Génération échouée', ['tileset' => $tileset->getSlug(), 'exception' => $e]);
            $tileset->scheduleNext(new \DateTimeImmutable());
            $job->finish(JobStatus::Failed, $message);
            $this->em->flush();
        }
    }
}
