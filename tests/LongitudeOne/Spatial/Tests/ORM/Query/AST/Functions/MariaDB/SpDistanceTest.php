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

namespace LongitudeOne\Spatial\Tests\ORM\Query\AST\Functions\MariaDB;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use LongitudeOne\Spatial\ORM\Query\AST\Functions\MariaDB\SpDistance;
use LongitudeOne\Spatial\Tests\Helper\PersistantPointHelperTrait;
use LongitudeOne\Spatial\Tests\PersistOrmTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * ST_Distance MariaDB function tests.
 * Be careful, MariaDB implements ST_Distance, but this function does not respect the OGC Standard.
 * So you should use this specific function.
 *
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://alexandre-tranchant.mit-license.org MIT
 *
 * @internal
 */
#[CoversClass(SpDistance::class)]
#[Group('dql')]
#[Group('mariadb-only')]
class SpDistanceTest extends PersistOrmTestCase
{
    use PersistantPointHelperTrait;

    /**
     * Set up the function type test.
     */
    protected function setUp(): void
    {
        $this->usesEntity(self::POINT_ENTITY);
        $this->supportsPlatform(MariaDBPlatform::class);

        parent::setUp();
    }

    /**
     * Test a DQL containing function to test in the select.
     */
    #[Group('geometry')]
    public function testSelectStDistanceGeometry(): void
    {
        $pointO = $this->persistPointO();
        $pointA = $this->persistPointA();
        $pointB = $this->persistPointB();
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $query = $this->getEntityManager()->createQuery(
            'SELECT p, MariaDB_Distance(p.point, ST_GeomFromText(:p1)) FROM LongitudeOne\Spatial\Tests\Fixtures\PointEntity p INDEX BY p.id'
        );

        $query->setParameter('p1', 'POINT(0 0)', 'string');

        $result = $query->getResult();

        static::assertIsArray($result);
        static::assertCount(3, $result);
        $pointORow = $result[$pointO->getId()];
        static::assertIsArray($pointORow);
        $pointARow = $result[$pointA->getId()];
        static::assertIsArray($pointARow);
        $pointBRow = $result[$pointB->getId()];
        static::assertIsArray($pointBRow);
        static::assertEquals($pointO, $pointORow[0]);
        static::assertEquals(0, $pointORow[1]);
        static::assertEquals($pointA, $pointARow[0]);
        static::assertEquals(2.23606797749979, $pointARow[1]);
        static::assertEquals($pointB, $pointBRow[0]);
        static::assertEquals(3.605551275463989, $pointBRow[1]);
    }
}
