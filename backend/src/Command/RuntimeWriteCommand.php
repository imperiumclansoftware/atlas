<?php

declare(strict_types=1);

namespace App\Command;

use App\Tiles\RuntimeConfigWriter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:runtime:write', description: 'Réécrit la configuration lue par le serveur de tuiles (au démarrage du conteneur).')]
final class RuntimeWriteCommand
{
    public function __construct(private readonly RuntimeConfigWriter $writer)
    {
    }

    public function __invoke(OutputInterface $output): int
    {
        $this->writer->write();
        $output->writeln('Configuration du serveur de tuiles écrite.');

        return Command::SUCCESS;
    }
}
