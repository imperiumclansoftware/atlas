<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\BuildJob;
use App\Entity\Tileset;
use App\Enum\JobStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<BuildJob> */
class BuildJobRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BuildJob::class);
    }

    public function nextQueued(): ?BuildJob
    {
        return $this->findOneBy(['status' => JobStatus::Queued], ['queuedAt' => 'ASC']);
    }

    public function activeFor(Tileset $tileset): ?BuildJob
    {
        $job = $this->createQueryBuilder('j')
            ->where('j.tileset = :t')->andWhere('j.status IN (:active)')
            ->setParameter('t', $tileset->getId(), 'uuid')
            ->setParameter('active', [JobStatus::Queued->value, JobStatus::Running->value])
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();

        return $job instanceof BuildJob ? $job : null;
    }

    /** @return list<BuildJob> */
    public function recent(?Tileset $tileset, int $limit): array
    {
        $qb = $this->createQueryBuilder('j')->join('j.tileset', 't')->addSelect('t')
            ->orderBy('j.queuedAt', 'DESC')->setMaxResults(max(1, min($limit, 200)));
        if (null !== $tileset) {
            $qb->where('j.tileset = :t')->setParameter('t', $tileset->getId(), 'uuid');
        }

        $result = $qb->getQuery()->getResult();

        return \is_array($result) ? array_values(array_filter($result, static fn (mixed $j): bool => $j instanceof BuildJob)) : [];
    }

    /** Lecture fraîche du drapeau d'annulation (le worker garde ses entités en mémoire). */
    public function isCancelRequested(BuildJob $job): bool
    {
        $value = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT cancel_requested FROM build_job WHERE id = ?',
            [$job->getId()->toBinary()],
        );

        return (bool) $value;
    }

    /** Remet en échec les générations interrompues (arrêt brutal du conteneur pendant un « running »). */
    public function failInterrupted(): int
    {
        $count = 0;
        foreach ($this->findBy(['status' => JobStatus::Running]) as $job) {
            $job->finish(JobStatus::Failed, 'Interrompue par un redémarrage du serveur.');
            ++$count;
        }
        $this->getEntityManager()->flush();

        return $count;
    }
}
