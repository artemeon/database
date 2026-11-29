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
use Artemeon\Database\Doctrine\Driver\Statement;
use Doctrine\DBAL\ParameterType;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\TestCase;
use stdClass;
use Stringable;

/**
 * @internal
 */
final class StatementTest extends TestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function testRoutesQueriesToFetchAllAssociativeWithParametersInPositionOrder(): void
    {
        $connection = Mockery::mock(ArtemeonConnection::class);
        $connection->expects('fetchAllAssociative')
            ->with('SELECT a FROM t WHERE b = ? AND c = ?', ['first', 1])
            ->andReturn([['a' => 'x'], ['a' => 'y']]);

        $statement = new Statement($connection, 'SELECT a FROM t WHERE b = ? AND c = ?');
        $statement->bindValue(2, true, ParameterType::BOOLEAN);
        $statement->bindValue(1, new class () implements Stringable {
            public function __toString(): string
            {
                return 'first';
            }
        }, ParameterType::STRING);
        $result = $statement->execute();

        $this->assertSame(['x', 'y'], $result->fetchFirstColumn());
        $this->assertSame(2, $result->rowCount());
    }

    public function testRoutesStatementsToPQueryWithoutEscaping(): void
    {
        $connection = Mockery::mock(ArtemeonConnection::class);
        $connection->expects('_pQuery')->with('DELETE FROM t WHERE b = ?', ['x'], [false])->andReturn(true);
        $connection->expects('getAffectedRowsCount')->andReturn(3);

        $statement = new Statement($connection, 'DELETE FROM t WHERE b = ?');
        $statement->bindValue(1, 'x', ParameterType::STRING);

        $this->assertSame(3, $statement->execute()->rowCount());
    }

    public function testRejectsNamedParameters(): void
    {
        $statement = new Statement(Mockery::mock(ArtemeonConnection::class), 'SELECT 1');

        $this->expectException(InvalidArgumentException::class);

        $statement->bindValue('name', 'x', ParameterType::STRING);
    }

    public function testRejectsNonScalarValues(): void
    {
        $statement = new Statement(Mockery::mock(ArtemeonConnection::class), 'SELECT ?');

        $this->expectException(InvalidArgumentException::class);

        $statement->bindValue(1, new stdClass(), ParameterType::STRING);
    }
}
