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
use LongitudeOne\Spatial\ORM\Query\AST\Functions\Standard\StOverlaps;
use LongitudeOne\Spatial\Tests\Helper\PersistantPolygonHelperTrait;
use LongitudeOne\Spatial\Tests\PersistOrmTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * ST_Overlaps DQL function tests.
 *
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://alexandre-tranchant.mit-license.org MIT
 *
 * @internal
 */
#[CoversClass(StOverlaps::class)]
#[Group('dql')]
class StOverlapsTest extends PersistOrmTestCase
{
    use PersistantPolygonHelperTrait;

    /**
     * Set up the function type test.
     */
    protected function setUp(): void
    {
        $this->usesEntity(self::POLYGON_ENTITY);
        $this->supportsPlatform(PostgreSQLPlatform::class);
        $this->supportsPlatform(MariaDBPlatform::class);
        $this->supportsPlatform(MySQLPlatform::class);
        $this->supportsPlatform(SQLServerPlatform::class);

        parent::setUp();
    }

    /**
     * Test a DQL function in the predicate.
     */
    #[Group('geometry')]
    public function testFunctionInPredicate(): void
    {
        $bigPolygon = $this->persistBigPolygon();
        $this->persistSmallPolygon();
        $holeyPolygon = $this->persistHoleyPolygon();
        $polygonW = $this->persistPolygonW();
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $query = $this->getEntityManager()->createQuery(
            'SELECT p FROM LongitudeOne\Spatial\Tests\Fixtures\PolygonEntity p WHERE ST_Overlaps(p.polygon, ST_GeomFromText(:p, 0)) = true'
        );
        $query->setParameter('p', 'POLYGON((4 4, 4 12, 12 12, 12 4, 4 4))', 'string');
        $result = $query->getResult();

        static::assertIsArray($result);
        static::assertCount(3, $result);
        static::assertContainsEquals($bigPolygon, $result);
        static::assertContainsEquals($polygonW, $result);

        if ($this->getPlatform() instanceof MySQLPlatform) {
            static::markTestSkipped(
                'MySQL does not respect the initial polygon and reconstructs it in a bad (direction) way'
            );
        }

        static::assertContainsEquals($holeyPolygon, $result);
    }

    /**
     * Test a DQL containing function to test.
     */
    #[Group('geometry')]
    public function testFunctionInSelect(): void
    {
        $bigPolygon = $this->persistBigPolygon();
        $smallPolygon = $this->persistSmallPolygon();
        $polygonW = $this->persistPolygonW();
        $holeyPolygon = $this->persistHoleyPolygon();
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $query = $this->getEntityManager()->createQuery(
            'SELECT p, ST_Overlaps(p.polygon, ST_GeomFromText(:p, 0)) FROM LongitudeOne\Spatial\Tests\Fixtures\PolygonEntity p INDEX BY p.id'
        );
        $query->setParameter('p', 'POLYGON((0 0, 0 12, 12 12, 12 0, 0 0))', 'string');
        $result = $query->getResult();

        static::assertIsArray($result);
        static::assertCount(4, $result);
        $bigPolygonRow = $result[$bigPolygon->getId()];
        static::assertIsArray($bigPolygonRow);
        $smallPolygonRow = $result[$smallPolygon->getId()];
        static::assertIsArray($smallPolygonRow);
        $polygonWRow = $result[$polygonW->getId()];
        static::assertIsArray($polygonWRow);
        $holeyPolygonRow = $result[$holeyPolygon->getId()];
        static::assertIsArray($holeyPolygonRow);
        static::assertEquals($bigPolygon, $bigPolygonRow[0]);
        static::assertEquals(0, $bigPolygonRow[1]);
        static::assertEquals($smallPolygon, $smallPolygonRow[0]);
        static::assertEquals(0, $smallPolygonRow[1]);
        static::assertEquals($polygonW, $polygonWRow[0]);
        static::assertEquals(1, $polygonWRow[1]);
        static::assertEquals($holeyPolygon, $holeyPolygonRow[0]);
        static::assertEquals(0, $holeyPolygonRow[1]);
    }
}
