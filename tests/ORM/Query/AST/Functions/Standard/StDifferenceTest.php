<?php
/**
 * This file is part of the Doctrine Spatial extension.
 *
 * PHP 8.4 | 8.5
 * Doctrine ORM ^3.6
 *
 * Copyright Alexandre Tranchant <alexandre.tranchant@gmail.com> 2017-2026
 * Copyright Longitude One 2020-2026
 * Copyright 2015 Derek J. Lambert
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 */

declare(strict_types=1);

namespace LongitudeOne\Spatial\Tests\ORM\Query\AST\Functions\Standard;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use LongitudeOne\Spatial\ORM\Query\AST\Functions\Standard\StDifference;
use LongitudeOne\Spatial\Tests\Helper\PersistantLineStringHelperTrait;
use LongitudeOne\Spatial\Tests\PersistOrmTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * ST_Difference DQL function tests.
 *
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://alexandre-tranchant.mit-license.org MIT
 *
 * @internal
 */
#[CoversClass(StDifference::class)]
#[Group('dql')]
class StDifferenceTest extends PersistOrmTestCase
{
    use PersistantLineStringHelperTrait;

    /**
     * Set up the function type test.
     */
    protected function setUp(): void
    {
        $this->usesEntity(self::LINESTRING_ENTITY);
        $this->supportsPlatform(PostgreSQLPlatform::class);
        $this->supportsPlatform(MariaDBPlatform::class);
        $this->supportsPlatform(MySQLPlatform::class);
        $this->supportsPlatform(SQLServerPlatform::class);

        parent::setUp();
    }

    /**
     * Test a DQL containing function to test in the select.
     */
    #[Group('geometry')]
    public function testSelectStDifference(): void
    {
        $lineStringA = $this->persistLineStringA();
        $lineStringB = $this->persistLineStringB();
        $lineStringC = $this->persistLineStringC();
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $query = $this->getEntityManager()->createQuery(
            'SELECT l, ST_AsText(ST_Difference(ST_GeomFromText(:p, 0), l.lineString)) FROM LongitudeOne\Spatial\Tests\Fixtures\LineStringEntity l INDEX BY l.id'
        );

        $query->setParameter('p', 'LINESTRING(0 0, 12 12)', 'string');

        $result = $query->getResult();

        static::assertIsArray($result);
        static::assertCount(3, $result);
        $lineStringARow = $result[$lineStringA->getId()];
        static::assertIsArray($lineStringARow);
        $lineStringBRow = $result[$lineStringB->getId()];
        static::assertIsArray($lineStringBRow);
        $lineStringCRow = $result[$lineStringC->getId()];
        static::assertIsArray($lineStringCRow);
        static::assertEquals($lineStringA, $lineStringARow[0]);
        static::assertIsString($lineStringARow[1]);
        static::assertStringContainsString('LINESTRING', $lineStringARow[1]);
        static::assertEquals($lineStringB, $lineStringBRow[0]);
        static::assertIsString($lineStringBRow[1]);
        static::assertStringContainsString('LINESTRING', $lineStringBRow[1]);
        static::assertEquals($lineStringC, $lineStringCRow[0]);
        static::assertIsString($lineStringCRow[1]);
        static::assertStringContainsString('LINESTRING', $lineStringCRow[1]);
    }

    /**
     * Test a DQL containing function to test in the predicate.
     */
    #[Group('geometry')]
    public function testStDifferenceWhereParameter(): void
    {
        $lineStringA = $this->persistLineStringA();
        $lineStringB = $this->persistLineStringB();
        $lineStringC = $this->persistLineStringC();
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $query = $this->getEntityManager()->createQuery(
            'SELECT l FROM LongitudeOne\Spatial\Tests\Fixtures\LineStringEntity l WHERE ST_IsEmpty(ST_Difference(ST_GeomFromText(:p1, 0), l.lineString)) = false'
        );

        $query->setParameter('p1', 'LINESTRING(0 0, 10 10)', 'string');

        $result = $query->getResult();

        static::assertIsArray($result);
        if ($this->getPlatform() instanceof MariaDBPlatform) {
            static::assertCount(3, $result);
            static::assertContainsEquals($lineStringA, $result);
            static::assertContainsEquals($lineStringB, $result);
            static::assertContainsEquals($lineStringC, $result);

            return;
        }

        static::assertCount(2, $result);
        static::assertContainsEquals($lineStringB, $result);
        static::assertContainsEquals($lineStringC, $result);
    }
}
