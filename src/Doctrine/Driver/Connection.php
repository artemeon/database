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
use Artemeon\Database\Exception\ConnectionException;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Exception\NoIdentityValue;
use Doctrine\DBAL\Driver\Result as DriverResult;
use Doctrine\DBAL\Driver\Statement as DriverStatement;

/**
 * DBAL driver connection that delegates to an Artemeon Connection.
 *
 * Platform selection happens in the driver classes of this namespace; this class only
 * wires DBAL's per-query primitives to the matching Artemeon Connection calls.
 * The server version is read from the database on first use and only serves DBAL
 * to pick a platform variant (MySQL 8.4 vs 8.0, MariaDB 11.7 vs 10.6, etc.).
 *
 * @internal Only reachable through {@see ArtemeonConnection::createQueryBuilder()}.
 */
final class Connection implements DriverConnection
{
    private ?string $serverVersion = null;

    /**
     * @param string $serverVersionQuery SQL returning the server version as a single value
     * @param bool $escapeBackslashes whether the database treats a backslash in string literals as escape character (MySQL)
     * @param array<non-empty-string, non-empty-string> $characterExpressions characters that quote() must not emit
     *                                                                        verbatim, mapped to an SQL expression producing them. The Artemeon drivers rewrite the SQL text without
     *                                                                        regard for string literals (e.g. `?` becomes a placeholder), so these characters are concatenated in
     *                                                                        (`'a' || chr(63) || 'b'`) instead of appearing inside the literal.
     */
    public function __construct(
        private readonly ArtemeonConnection $connection,
        private readonly string $serverVersionQuery,
        private readonly bool $escapeBackslashes = false,
        private readonly array $characterExpressions = [],
    ) {
    }

    public function prepare(string $sql): DriverStatement
    {
        return new Statement($this->connection, $sql);
    }

    public function query(string $sql): DriverResult
    {
        return $this->prepare($sql)->execute();
    }

    public function quote(string $value): string
    {
        if ($this->escapeBackslashes) {
            $value = str_replace('\\', '\\\\', $value);
        }

        if ($this->characterExpressions === []) {
            return self::quoteVerbatim($value);
        }

        $pattern = '/(' . implode('|', array_map(static fn (string $character): string => preg_quote($character, '/'), array_keys($this->characterExpressions))) . ')/';
        if (preg_match($pattern, $value) !== 1) {
            return self::quoteVerbatim($value);
        }

        $parts = preg_split($pattern, $value, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $sql = array_map(fn (string $part): string => $this->characterExpressions[$part] ?? self::quoteVerbatim($part), $parts);

        return '(' . implode(' || ', $sql) . ')';
    }

    private static function quoteVerbatim(string $value): string
    {
        return "'" . str_replace("'", "''", $value) . "'";
    }

    public function exec(string $sql): int
    {
        return $this->connection->executeStatement($sql);
    }

    public function lastInsertId(): int | string
    {
        throw NoIdentityValue::new();
    }

    public function beginTransaction(): void
    {
        $this->connection->beginTransaction();
    }

    public function commit(): void
    {
        $this->connection->commit();
    }

    public function rollBack(): void
    {
        $this->connection->rollBack();
    }

    public function getNativeConnection(): object
    {
        return $this->connection;
    }

    /**
     * @throws ConnectionException if the database does not report a version
     */
    public function getServerVersion(): string
    {
        if ($this->serverVersion === null) {
            $version = $this->connection->fetchOne($this->serverVersionQuery);
            if (!is_string($version) || $version === '') {
                throw new ConnectionException('Could not determine the database server version via: ' . $this->serverVersionQuery);
            }

            $this->serverVersion = $version;
        }

        return $this->serverVersion;
    }
}
