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

namespace Artemeon\Database\Tests\Doctrine\Driver;

use Artemeon\Database\Connection as ArtemeonConnection;
use Artemeon\Database\Doctrine\Driver\Connection;
use Artemeon\Database\Exception\ConnectionException;
use Doctrine\DBAL\Driver\Exception\NoIdentityValue;
use Mockery;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class ConnectionTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function testReadsTheServerVersionOnlyOnce(): void
    {
        $artemeon = Mockery::mock(ArtemeonConnection::class);
        $artemeon->expects('fetchOne')->once()->with('SELECT VERSION()')->andReturn('10.6.21-MariaDB');

        $connection = new Connection($artemeon, 'SELECT VERSION()');

        $this->assertSame('10.6.21-MariaDB', $connection->getServerVersion());
        $this->assertSame('10.6.21-MariaDB', $connection->getServerVersion());
    }

    public function testThrowsWhenTheServerReportsNoVersion(): void
    {
        $artemeon = Mockery::mock(ArtemeonConnection::class);
        $artemeon->allows('fetchOne')->andReturn(false);

        $this->expectException(ConnectionException::class);

        (new Connection($artemeon, 'SELECT VERSION()'))->getServerVersion();
    }

    public function testQuotesBackslashesOnlyWhenTheDatabaseTreatsThemAsEscapes(): void
    {
        $artemeon = Mockery::mock(ArtemeonConnection::class);

        $this->assertSame("'a\\b''c'", (new Connection($artemeon, ''))->quote("a\\b'c"));
        $this->assertSame("'a\\\\b''c'", (new Connection($artemeon, '', escapeBackslashes: true))->quote("a\\b'c"));
    }

    public function testConcatenatesCharactersTheArtemeonDriversWouldRewrite(): void
    {
        $connection = new Connection(Mockery::mock(ArtemeonConnection::class), '', characterExpressions: ['\\' => 'char(92)', '?' => 'char(63)']);

        $this->assertSame("('it''s' || char(92) || char(63))", $connection->quote("it's\\?"));
        $this->assertSame('(char(63))', $connection->quote('?'));
        $this->assertSame("'plain'", $connection->quote('plain'));
        $this->assertSame("''", $connection->quote(''));
    }

    public function testHasNoIdentityValue(): void
    {
        $this->expectException(NoIdentityValue::class);

        (new Connection(Mockery::mock(ArtemeonConnection::class), ''))->lastInsertId();
    }
}
