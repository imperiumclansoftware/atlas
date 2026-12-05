<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * SQLite partagé entre la console (requêtes HTTP) et le worker : journal WAL (lectures pendant les écritures),
 * attente de 5 s sur verrou plutôt qu'une erreur « database is locked », clés étrangères actives (cascade).
 */
#[AsMiddleware]
final class SqlitePragmaMiddleware implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(array $params): Connection
            {
                $connection = parent::connect($params);
                if (\in_array($params['driver'] ?? null, ['pdo_sqlite', 'sqlite3'], true)) {
                    $connection->exec('PRAGMA busy_timeout = 5000');
                    $connection->exec('PRAGMA foreign_keys = ON');
                    if (!str_contains((string) ($params['path'] ?? ''), ':memory:') && !($params['memory'] ?? false)) {
                        $connection->exec('PRAGMA journal_mode = WAL');
                    }
                }

                return $connection;
            }
        };
    }
}
