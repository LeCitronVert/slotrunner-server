<?php

namespace App\Doctrine;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/** SQLite ignores foreign keys unless every connection asks for them, and deleting an account relies on them. */
final class SqliteForeignKeys implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                $connection = parent::connect($params);
                // By name: other middlewares may already hide the driver's class.
                if (str_contains($params['driver'] ?? '', 'sqlite')) {
                    $connection->exec('PRAGMA foreign_keys = ON');
                    $connection->exec('PRAGMA busy_timeout = 5000');
                }

                return $connection;
            }
        };
    }
}
