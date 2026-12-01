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
use Doctrine\DBAL\Driver\AbstractMySQLDriver;
use Override;
use SensitiveParameter;

/**
 * DBAL driver for an Artemeon connection using the mysqli driver.
 *
 * @internal Only reachable through {@see ArtemeonConnection::createQueryBuilder()}.
 */
final class MysqliDriver extends AbstractMySQLDriver
{
    public function __construct(private readonly ArtemeonConnection $connection)
    {
    }

    /**
     * The Artemeon connection is already configured, so DBAL's connection parameters are ignored.
     */
    #[Override]
    public function connect(#[SensitiveParameter] array $params): Connection
    {
        return new Connection($this->connection, serverVersionQuery: 'SELECT VERSION()', escapeBackslashes: true);
    }
}
