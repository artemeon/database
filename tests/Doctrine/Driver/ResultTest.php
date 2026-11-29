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

use Artemeon\Database\Doctrine\Driver\Result;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class ResultTest extends TestCase
{
    public function testReplaysRowsThroughTheFetchApi(): void
    {
        $result = new Result([['id' => 'a', 'n' => 1], ['id' => 'b', 'n' => 2], ['id' => 'c', 'n' => 3]], 3);

        $this->assertSame(['id' => 'a', 'n' => 1], $result->fetchAssociative());
        $this->assertSame(['b', 2], $result->fetchNumeric());
        $this->assertSame('c', $result->fetchOne());
        $this->assertFalse($result->fetchAssociative());
        $this->assertFalse($result->fetchOne());
    }

    public function testFetchAllContinuesFromTheCurrentRow(): void
    {
        $result = new Result([['id' => 'a'], ['id' => 'b'], ['id' => 'c']], 3);
        $result->fetchNumeric();

        $this->assertSame(['b', 'c'], $result->fetchFirstColumn());
        $this->assertSame([], $result->fetchAllAssociative());
    }

    public function testReportsCounts(): void
    {
        $this->assertSame(2, (new Result([['id' => 'a', 'n' => 1]], 7))->columnCount());
        $this->assertSame(7, (new Result([['id' => 'a', 'n' => 1]], 7))->rowCount());
        $this->assertSame(0, (new Result([], 4))->columnCount());
    }

    public function testFreeDropsTheRows(): void
    {
        $result = new Result([['id' => 'a']], 1);
        $result->free();

        $this->assertFalse($result->fetchAssociative());
        $this->assertSame(0, $result->columnCount());
    }
}
