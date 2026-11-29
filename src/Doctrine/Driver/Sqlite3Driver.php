<?php

/*
 * This file is part of the Artemeon Core - Web Application Framework.
 *
 * (c) Artemeon <www.artemeon.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Artemeon\Database\Doctrine\Driver;

use Artemeon\Database\Connection as ArtemeonConnection;
use Artemeon\Database\Doctrine\Driver\Connection as DriverConnectionAdapter;
use Doctrine\DBAL\Driver\AbstractSQLiteDriver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use SensitiveParameter;

/**
 * DBAL driver façade for an Artemeon Sqlite3 driver.
 *
 * @internal Only reachable through {@see ArtemeonConnection::createQueryBuilder()}.
 */
final class Sqlite3Driver extends AbstractSQLiteDriver
{
    public function __construct(private readonly ArtemeonConnection $connection)
    {
    }

    public function connect(#[SensitiveParameter] array $params): DriverConnection
    {
        return new DriverConnectionAdapter($this->connection, '3.0.0');
    }
}
