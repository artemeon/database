<?php

declare(strict_types=1);

namespace Artemeon\Database\Tests\Driver;

use Artemeon\Database\ConnectionParameters;
use Artemeon\Database\Driver\MysqliDriver;
use Artemeon\Database\Exception\ConnectionException;
use Artemeon\Database\Schema\DataType;
use Mockery;
use mysqli_sql_exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * @internal
 */
final class MysqliDriverTest extends TestCase
{
    public function testBuildsDatabaseSpecificSubstringExpression(): void
    {
        $mysqliDriver = new MysqliDriver();

        self::assertEquals('SUBSTRING(test_column, 1)', $mysqliDriver->getSubstringExpression('test_column', 1, null));
        self::assertEquals('SUBSTRING(test_column, 1, 1)', $mysqliDriver->getSubstringExpression('test_column', 1, 1));
        self::assertEquals('SUBSTRING("test value", 1)', $mysqliDriver->getSubstringExpression('"test value"', 1, null));
        self::assertEquals('SUBSTRING("test value", 1, 1)', $mysqliDriver->getSubstringExpression('"test value"', 1, 1));
    }

    public function testEnclosesColumnNamesOnlyOnce(): void
    {
        $driver = new MysqliDriver();

        self::assertSame('`ref_system_id`', $driver->encloseColumnName('ref_system_id'));
        self::assertSame('`ref_system_id`', $driver->encloseColumnName('`ref_system_id`'));
    }

    public function testWrapsFailedConnectInConnectionException(): void
    {
        // Nothing listens on port 1, so no database server is needed.
        $params = new ConnectionParameters('127.0.0.1', 'test', 'test', 'test', 1, 'mysqli');

        try {
            (new MysqliDriver())->dbconnect($params);
            self::fail('Expected a ConnectionException.');
        } catch (ConnectionException $e) {
            self::assertStringStartsWith('Error connecting to database: ', $e->getMessage());
            self::assertInstanceOf(mysqli_sql_exception::class, $e->getPrevious());
        }
    }

    public function testKeepsIntegerTypesDistinct(): void
    {
        $driver = new MysqliDriver();

        self::assertSame(' TINYINT ', $driver->getDatatype(DataType::TINYINT));
        self::assertSame(' SMALLINT ', $driver->getDatatype(DataType::SMALLINT));
        self::assertSame(' INT ', $driver->getDatatype(DataType::INT));
        self::assertSame(' BIGINT ', $driver->getDatatype(DataType::BIGINT));
    }

    /**
     * @return array{string,list<string>,string,string}[]
     */
    public static function provideValidExportFilenameAndPasswordAndExpectedCommandLine(): array
    {
        return [
            [
                '/path/to/dump.sql',
                [],
                'securepassword',
                "'bash' '-c' '/usr/bin/mysqldump -h '\''localhost'\'' -u '\''sebastian_bergmann'\'' -p'\''securepassword'\'' -P 3306 '\''testdb'\''  | gzip > '\''/path/to/dump.sql.gz'\'''",
            ],
            [
                '/path/to/dump.sql',
                ['agp_user', 'agp_tours'],
                'securepassword',
                "'bash' '-c' '/usr/bin/mysqldump -h '\''localhost'\'' -u '\''sebastian_bergmann'\'' -p'\''securepassword'\'' -P 3306 '\''testdb'\'' '\''agp_user'\'' '\''agp_tours'\'' | gzip > '\''/path/to/dump.sql.gz'\'''",
            ],
        ];
    }

    /**
     * @param list<string> $tables
     */
    #[DataProvider('provideValidExportFilenameAndPasswordAndExpectedCommandLine')]
    public function testDbExportWillRunProcess(string $fileName, array $tables, string $password, string $expectedCommandLine): void
    {
        $host = 'localhost';
        $user = 'sebastian_bergmann';
        $database = 'testdb';
        $port = 3306;
        $driver = 'mysqli';

        $configMock = new ConnectionParameters($host, $user, $password, $database, $port, $driver);

        $dbServiceMock = Mockery::mock(MysqliDriver::class)
            ->makePartial();

        $dbServiceMock->shouldAllowMockingProtectedMethods()
            ->shouldReceive('findExecutable')
            ->once()
            ->with('mysqldump')
            ->andReturn('/usr/bin/mysqldump');

        $dbServiceMock->shouldAllowMockingProtectedMethods()
            ->shouldReceive('runProcess')
            ->once()
            ->withArgs(static function (Process $process) use ($expectedCommandLine): bool {
                self::assertSame($expectedCommandLine, $process->getCommandLine());

                return true;
            })
            ->andReturn(true);

        $dbServiceMock->setConfig($configMock);

        $result = $dbServiceMock->dbExport($fileName, $tables);

        $this->assertTrue($result);
    }

    /**
     * @return array{string,string,string}[]
     */
    public static function provideValidImportFilenameAndPasswordAndExpectedCommandLine(): array
    {
        return [
            [
                '/path/to/dump.sql',
                'securepassword',
                "'bash' '-c' 'cat '\''/path/to/dump.sql'\'' | /usr/bin/mysql -h '\''localhost'\'' -u '\''sebastian_bergmann'\'' -p'\''securepassword'\'' -P 3306 '\''testdb'\'''",
            ],
            [
                '/path/to/dump.sql.gz',
                'securepassword',
                "'bash' '-c' 'gunzip -c '\''/path/to/dump.sql.gz'\'' | /usr/bin/mysql -h '\''localhost'\'' -u '\''sebastian_bergmann'\'' -p'\''securepassword'\'' -P 3306 '\''testdb'\'''",
            ],
            [
                '/path/to/dump.sql',
                '',
                "'bash' '-c' 'cat '\''/path/to/dump.sql'\'' | /usr/bin/mysql -h '\''localhost'\'' -u '\''sebastian_bergmann'\''  -P 3306 '\''testdb'\'''",
            ],
            [
                '/path/to/dump.sql.gz',
                '',
                "'bash' '-c' 'gunzip -c '\''/path/to/dump.sql.gz'\'' | /usr/bin/mysql -h '\''localhost'\'' -u '\''sebastian_bergmann'\''  -P 3306 '\''testdb'\'''",
            ],
        ];
    }

    #[DataProvider('provideValidImportFilenameAndPasswordAndExpectedCommandLine')]
    public function testDbImportWillRunProcess(string $fileName, string $password, string $expectedCommandLine): void
    {
        $host = 'localhost';
        $user = 'sebastian_bergmann';
        $database = 'testdb';
        $port = 3306;
        $driver = 'mysqli';

        $configMock = new ConnectionParameters($host, $user, $password, $database, $port, $driver);

        $dbServiceMock = Mockery::mock(MysqliDriver::class)
            ->makePartial();

        $dbServiceMock->shouldReceive('handlesDumpCompression')
            ->once()
            ->andReturn(true);

        $dbServiceMock->shouldAllowMockingProtectedMethods()
            ->shouldReceive('findExecutable')
            ->once()
            ->with('mysql')
            ->andReturn('/usr/bin/mysql');

        $dbServiceMock->shouldAllowMockingProtectedMethods()
            ->shouldReceive('runProcess')
            ->once()
            ->withArgs(static function (Process $process) use ($expectedCommandLine): bool {
                self::assertSame($expectedCommandLine, $process->getCommandLine());

                return true;
            })
            ->andReturn(true);

        $dbServiceMock->setConfig($configMock);

        $result = $dbServiceMock->dbImport($fileName);

        $this->assertTrue($result);
    }

    public function testDbImportWillThrowException(): void
    {
        $fileName = '/path/to/dump.wrong';

        $this->expectException(\RuntimeException::class); // Erwartet, dass eine RuntimeException geworfen wird
        $this->expectExceptionMessage($fileName . ' is not a valid import file'); // Erwartet die spezifische Fehlermeldung

        $dbServiceMock = $this->getMockBuilder(MysqliDriver::class)
            ->onlyMethods(['runProcess'])
            ->getMock();
        $dbServiceMock->expects($this->never())->method('runProcess');
        $result = $dbServiceMock->dbImport($fileName);

        $this->assertTrue($result);
    }
}
