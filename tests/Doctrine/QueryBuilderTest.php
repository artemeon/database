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

namespace Artemeon\Database\Tests\Doctrine;

use Artemeon\Database\Connection;
use Artemeon\Database\ConnectionParameters;
use Artemeon\Database\Doctrine\Driver\MysqliDriver;
use Artemeon\Database\Doctrine\Driver\PostgresDriver;
use Artemeon\Database\Doctrine\Driver\Sqlite3Driver;
use Artemeon\Database\DriverFactory;
use Artemeon\Database\DriverInterface;
use Artemeon\Database\Exception\DriverNotFoundException;
use Artemeon\Database\Tests\ConnectionTestCase;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Runs against the database configured via DB_DRIVER (SQLite by default; CI also runs PostgreSQL, MariaDB and MySQL).
 *
 * @internal
 */
final class QueryBuilderTest extends ConnectionTestCase
{
    public function testSelectAllReturnsSeededRows(): void
    {
        $rows = $this->getConnection()->createQueryBuilder()
            ->select('temp_char10')
            ->from(self::TEST_TABLE_NAME)
            ->orderBy('temp_bigint', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        $this->assertCount(50, $rows);
        $this->assertSame('char10-1', $rows[0]['temp_char10']);
        $this->assertSame('char10-10', $rows[9]['temp_char10']);
    }

    public function testSelectWithPositionalParameter(): void
    {
        $row = $this->getConnection()->createQueryBuilder()
            ->select('temp_int', 'temp_char10')
            ->from(self::TEST_TABLE_NAME)
            ->where('temp_char10 = ?')
            ->setParameter(0, 'char10-3')
            ->executeQuery()
            ->fetchAssociative();

        $this->assertIsArray($row);
        $this->assertSame('char10-3', $row['temp_char10']);
        $this->assertEquals(123459, $row['temp_int']);
    }

    public function testSelectWithNamedParameterGetsRewrittenByDoctrine(): void
    {
        $value = $this->getConnection()->createQueryBuilder()
            ->select('temp_char20')
            ->from(self::TEST_TABLE_NAME)
            ->where('temp_char10 = :needle')
            ->setParameter('needle', 'char10-7')
            ->executeQuery()
            ->fetchOne();

        $this->assertSame('char20-7', $value);
    }

    public function testSelectWithArrayParameterGetsExpandedByDoctrine(): void
    {
        $qb = $this->getConnection()->createQueryBuilder();
        $values = $qb
            ->select('temp_char10')
            ->from(self::TEST_TABLE_NAME)
            ->where($qb->expr()->in('temp_char10', ':needles'))
            ->orderBy('temp_bigint', 'ASC')
            ->setParameter('needles', ['char10-2', 'char10-4', 'char10-6'], ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchFirstColumn();

        $this->assertSame(['char10-2', 'char10-4', 'char10-6'], $values);
    }

    public function testUnionIsRoutedAsQuery(): void
    {
        $qb = $this->getConnection()->createQueryBuilder();
        $values = $qb
            ->union($this->getConnection()->createQueryBuilder()->select('temp_char10')->from(self::TEST_TABLE_NAME)->where("temp_char10 = 'char10-1'"))
            ->addUnion($this->getConnection()->createQueryBuilder()->select('temp_char10')->from(self::TEST_TABLE_NAME)->where("temp_char10 = 'char10-2'"))
            ->orderBy('temp_char10')
            ->executeQuery()
            ->fetchFirstColumn();

        $this->assertSame(['char10-1', 'char10-2'], $values);
    }

    public function testCommonTableExpressionIsRoutedAsQuery(): void
    {
        $values = $this->getConnection()->createQueryBuilder()
            ->with('low', $this->getConnection()->createQueryBuilder()->select('temp_char10', 'temp_bigint')->from(self::TEST_TABLE_NAME)->where('temp_smallint <= 1002'))
            ->select('temp_char10')
            ->from('low')
            ->orderBy('temp_bigint')
            ->executeQuery()
            ->fetchFirstColumn();

        $this->assertSame(['char10-1', 'char10-2'], $values);
    }

    public function testLimitAndOffsetUseThePlatformSyntax(): void
    {
        $values = $this->getConnection()->createQueryBuilder()
            ->select('temp_char10')
            ->from(self::TEST_TABLE_NAME)
            ->orderBy('temp_bigint', 'ASC')
            ->setFirstResult(10)
            ->setMaxResults(3)
            ->executeQuery()
            ->fetchFirstColumn();

        $this->assertSame(['char10-11', 'char10-12', 'char10-13'], $values);
    }

    public function testUpdateThroughQueryBuilderReturnsAffectedRows(): void
    {
        $affected = $this->getConnection()->createQueryBuilder()
            ->update(self::TEST_TABLE_NAME)
            ->set('temp_char100', '?')
            ->where('temp_char10 = ?')
            ->setParameter(0, 'updated-via-qb')
            ->setParameter(1, 'char10-5')
            ->executeStatement();

        $this->assertSame(1, $affected);
        $this->assertSame('updated-via-qb', $this->getConnection()->fetchOne(
            'SELECT temp_char100 FROM ' . self::TEST_TABLE_NAME . ' WHERE temp_char10 = ?',
            ['char10-5'],
        ));
    }

    public function testInsertThroughQueryBuilder(): void
    {
        $affected = $this->getConnection()->createQueryBuilder()
            ->insert(self::TEST_TABLE_NAME)
            ->values(['temp_id' => ':id', 'temp_char10' => ':char10', 'temp_int' => ':int'])
            ->setParameter('id', $this->generateSystemid())
            ->setParameter('char10', 'inserted')
            ->setParameter('int', 42)
            ->executeStatement();

        $this->assertSame(1, $affected);
        $this->assertEquals(42, $this->getConnection()->fetchOne(
            'SELECT temp_int FROM ' . self::TEST_TABLE_NAME . ' WHERE temp_char10 = ?',
            ['inserted'],
        ));
    }

    public function testDeleteThroughQueryBuilderReturnsAffectedRows(): void
    {
        $qb = $this->getConnection()->createQueryBuilder();
        $affected = $qb
            ->delete(self::TEST_TABLE_NAME)
            ->where($qb->expr()->lte('temp_smallint', ':max'))
            ->setParameter('max', 1010)
            ->executeStatement();

        $this->assertSame(10, $affected);
        $this->assertEquals(40, $this->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . self::TEST_TABLE_NAME));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function literalProvider(): iterable
    {
        yield 'backslash and quotes' => ["back\\slash 'quoted'"];
        yield 'backslash before quote' => ["x\\' OR 1=1 --"];
        yield 'trailing backslash' => ['C:\\'];
        yield 'question marks' => ['Why? a?b ?'];
        yield 'empty' => [''];
    }

    #[DataProvider('literalProvider')]
    public function testLiteralRoundTripsOnReads(string $value): void
    {
        $qb = $this->getConnection()->createQueryBuilder();

        $this->assertSame($value, $qb->select($qb->expr()->literal($value))->executeQuery()->fetchOne());
    }

    #[DataProvider('literalProvider')]
    public function testLiteralRoundTripsOnWritesAndMatchesOnlyItself(string $value): void
    {
        $qb = $this->getConnection()->createQueryBuilder();
        $affected = $qb
            ->update(self::TEST_TABLE_NAME)
            ->set('temp_char100', $qb->expr()->literal($value))
            ->where('temp_char10 = ?')
            ->setParameter(0, 'char10-9')
            ->executeStatement();
        $this->assertSame(1, $affected);

        $qb = $this->getConnection()->createQueryBuilder();
        $rows = $qb
            ->select('temp_char10', 'temp_char100')
            ->from(self::TEST_TABLE_NAME)
            ->where($qb->expr()->eq('temp_char100', $qb->expr()->literal($value)))
            ->executeQuery()
            ->fetchAllAssociative();

        $this->assertSame([['temp_char10' => 'char10-9', 'temp_char100' => $value]], $rows);
    }

    public function testBooleanParametersWithoutExplicitTypeWorkOnReadsAndWrites(): void
    {
        $affected = $this->getConnection()->createQueryBuilder()
            ->update(self::TEST_TABLE_NAME)
            ->set('temp_tinyint', '?')
            ->where('temp_char10 = ?')
            ->setParameter(0, false)
            ->setParameter(1, 'char10-1')
            ->executeStatement();
        $this->assertSame(1, $affected);

        $values = $this->getConnection()->createQueryBuilder()
            ->select('temp_char10')
            ->from(self::TEST_TABLE_NAME)
            ->where('temp_tinyint = ?')
            ->setParameter(0, false)
            ->executeQuery()
            ->fetchFirstColumn();

        $this->assertSame(['char10-1'], $values);
    }

    public function testExposesColumnNames(): void
    {
        $result = $this->getConnection()->createQueryBuilder()
            ->select('temp_char10', 'temp_int AS alias_int')
            ->from(self::TEST_TABLE_NAME)
            ->executeQuery();

        $this->assertSame('temp_char10', $result->getColumnName(0));
        $this->assertSame('alias_int', $result->getColumnName(1));
    }

    public function testDetectsThePlatformFromTheRealServerVersion(): void
    {
        $connection = $this->getConnection();
        [$driver, $expectedPlatform] = match (getenv('DB_DRIVER') ?: 'sqlite3') {
            'mysqli' => [new MysqliDriver($connection), null],
            'postgres' => [new PostgresDriver($connection), PostgreSQLPlatform::class],
            default => [new Sqlite3Driver($connection), SQLitePlatform::class],
        };

        $driverConnection = $driver->connect([]);
        $version = $driverConnection->getServerVersion();
        $expectedPlatform ??= stripos($version, 'mariadb') !== false ? MariaDBPlatform::class : MySQLPlatform::class;

        $this->assertMatchesRegularExpression('/^\d+\.\d+/', $version);
        $this->assertInstanceOf($expectedPlatform, $driver->getDatabasePlatform($driverConnection));
    }

    public function testThrowsForDriversWithoutDbalCounterpart(): void
    {
        $driverFactory = Mockery::mock(DriverFactory::class);
        $driverFactory->allows('factory')->andReturn(Mockery::mock(DriverInterface::class)->shouldIgnoreMissing());
        $connection = new Connection(new ConnectionParameters('localhost', '', '', ':memory:', null, 'custom'), $driverFactory);

        $this->expectException(DriverNotFoundException::class);

        $connection->createQueryBuilder();
    }

    public function testWritesStoreSpecialCharactersUnencoded(): void
    {
        $value = 'Tom & Jerry <b> "quoted"';
        $this->getConnection()->createQueryBuilder()
            ->update(self::TEST_TABLE_NAME)
            ->set('temp_char100', ':value')
            ->where('temp_char10 = :key')
            ->setParameter('value', $value)
            ->setParameter('key', 'char10-8')
            ->executeStatement();

        $this->assertSame($value, $this->getConnection()->createQueryBuilder()
            ->select('temp_char100')
            ->from(self::TEST_TABLE_NAME)
            ->where('temp_char100 = :value')
            ->setParameter('value', $value)
            ->executeQuery()
            ->fetchOne());
    }
}
