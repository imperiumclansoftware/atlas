<?php

declare(strict_types=1);

namespace App\Command;

use App\Build\JobRunner;
use App\Repository\BuildJobRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Lock\LockFactory;

#[AsCommand(name: 'app:worker', description: 'Processus de fond : exécute les générations de tuiles et les mises à jour planifiées.')]
final class WorkerCommand extends Command
{
    public function __construct(
        private readonly JobRunner $runner,
        private readonly BuildJobRepository $jobs,
        private readonly EntityManagerInterface $em,
        private readonly LockFactory $locks,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('once', null, InputOption::VALUE_NONE, 'Traite la file une fois puis s’arrête')
            ->addOption('sleep', null, InputOption::VALUE_REQUIRED, 'Pause entre deux passages (secondes)', '3');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        set_time_limit(0);
        // Un seul worker par instance : deux générations simultanées se disputeraient mémoire et disque.
        $lock = $this->locks->createLock('atlas-worker', null);
        if (!$lock->acquire()) {
            $output->writeln('Un autre worker est déjà actif.');

            return Command::FAILURE;
        }

        // Sous verrou seulement : un autre conteneur (DISABLE_WORKER=1) partageant le volume ne doit jamais
        // effacer les fichiers d'une génération en cours.
        $this->runner->cleanTemporaryFiles();
        $interrupted = $this->jobs->failInterrupted();
        if ($interrupted > 0) {
            $output->writeln(\sprintf('%d génération(s) interrompue(s) marquée(s) en échec.', $interrupted));
        }
        $sleepOption = $input->getOption('sleep');
        $sleep = is_numeric($sleepOption) ? max(1, (int) $sleepOption) : 3;
        $once = (bool) $input->getOption('once');

        do {
            $this->runner->heartbeat();
            $this->runner->enqueueDue();
            while ($this->runner->runNext()) {
                $this->em->clear();
                $this->runner->heartbeat();
            }
            $this->em->clear();
            if (!$once) {
                sleep($sleep);
            }
        } while (!$once);

        $lock->release();

        return Command::SUCCESS;
    }
}
