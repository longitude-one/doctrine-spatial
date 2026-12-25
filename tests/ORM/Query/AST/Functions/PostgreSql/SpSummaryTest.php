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

namespace LongitudeOne\Spatial\Tests\ORM\Query\AST\Functions\PostgreSql;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\OptimisticLockException;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\ORM\Query\AST\Functions\PostgreSql\SpSummary;
use LongitudeOne\Spatial\Tests\Fixtures\GeographyEntity;
use LongitudeOne\Spatial\Tests\Fixtures\GeometryEntity;
use LongitudeOne\Spatial\Tests\PersistOrmTestCase;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\LineStringImmutable as GeographyLineString;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PointImmutable as GeographyPoint;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PolygonImmutable as GeographyPolygon;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\LineStringImmutable as GeometryLineString;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable as GeometryPoint;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PolygonImmutable as GeometryPolygon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * SP_Summary DQL function tests.
 *
 * @author  Derek J. Lambert <dlambert@dereklambert.com>
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://dlambert.mit-license.org MIT
 *
 * @internal
 */
#[CoversClass(SpSummary::class)]
#[Group('dql')]
#[Group('pgsql-only')]
class SpSummaryTest extends PersistOrmTestCase
{
    /**
     * Set up the function type test.
     */
    protected function setUp(): void
    {
        $this->usesEntity(self::GEOMETRY_ENTITY);
        $this->usesEntity(self::GEOGRAPHY_ENTITY);
        $this->supportsPlatform(PostgreSQLPlatform::class);

        parent::setUp();
    }

    /**
     * Test a DQL containing function to test in the select with a geography.
     *
     * @throws ORMException            when cache is not set
     * @throws OptimisticLockException when clear fails
     * @throws InvalidValueException   when geometries are not valid
     */
    #[Group('geography')]
    public function testSelectStSummaryGeography(): void
    {
        $point = new GeographyEntity();
        $point->setGeography(new GeographyPoint(5, 5, 4326));
        $this->getEntityManager()->persist($point);

        $linestring = new GeographyEntity();
        $linestring->setGeography(new GeographyLineString([
            [1, 1],
            [2, 2],
            [3, 3],
        ], 4326));
        $this->getEntityManager()->persist($linestring);

        $polygon = new GeographyEntity();
        $polygon->setGeography(new GeographyPolygon([[
            [0, 0],
            [10, 0],
            [10, 10],
            [0, 10],
            [0, 0],
        ]], 4326));
        $this->getEntityManager()->persist($polygon);
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $query = $this->getEntityManager()->createQuery(
            'SELECT g, PgSql_Summary(g.geography) FROM LongitudeOne\Spatial\Tests\Fixtures\GeographyEntity g INDEX BY g.id'
        );
        $result = $query->getResult();

        static::assertIsArray($result);
        static::assertCount(3, $result);
        $pointRow = $result[$point->getId()];
        static::assertIsArray($pointRow);
        $linestringRow = $result[$linestring->getId()];
        static::assertIsArray($linestringRow);
        $polygonRow = $result[$polygon->getId()];
        static::assertIsArray($polygonRow);
        static::assertEquals($point, $pointRow[0]);
        static::assertIsString($pointRow[1]);
        static::assertMatchesRegularExpression('/^Point\[.*G.*]/', $pointRow[1]);
        static::assertEquals($linestring, $linestringRow[0]);
        static::assertIsString($linestringRow[1]);
        static::assertMatchesRegularExpression('/^LineString\[.*G.*]/', $linestringRow[1]);
        static::assertEquals($polygon, $polygonRow[0]);
        static::assertIsString($polygonRow[1]);
        static::assertMatchesRegularExpression('/^Polygon\[.*G.*]/', $polygonRow[1]);
    }

    /**
     * Test a DQL containing function to test in the select with a geometry.
     *
     * @throws ORMException            when cache is not set
     * @throws OptimisticLockException when clear fails
     * @throws InvalidValueException   when geometries are not valid
     */
    #[Group('geometry')]
    public function testSelectStSummaryGeometry(): void
    {
        $point = new GeometryEntity();
        $point->setGeometry(new GeometryPoint(5, 5));
        $this->getEntityManager()->persist($point);

        $linestring = new GeometryEntity();
        $linestring->setGeometry(new GeometryLineString([
            [1, 1],
            [2, 2],
            [3, 3],
        ]));
        $this->getEntityManager()->persist($linestring);

        $polygon = new GeometryEntity();
        $polygon->setGeometry(new GeometryPolygon([[
            [0, 0],
            [10, 0],
            [10, 10],
            [0, 10],
            [0, 0],
        ]]));
        $this->getEntityManager()->persist($polygon);
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $query = $this->getEntityManager()->createQuery(
            'SELECT g, PgSql_Summary(g.geometry) FROM LongitudeOne\Spatial\Tests\Fixtures\GeometryEntity g INDEX BY g.id'
        );
        $result = $query->getResult();

        static::assertIsArray($result);
        static::assertCount(3, $result);
        $pointRow = $result[$point->getId()];
        static::assertIsArray($pointRow);
        $linestringRow = $result[$linestring->getId()];
        static::assertIsArray($linestringRow);
        $polygonRow = $result[$polygon->getId()];
        static::assertIsArray($polygonRow);
        static::assertEquals($point, $pointRow[0]);
        static::assertIsString($pointRow[1]);
        static::assertMatchesRegularExpression('/^Point\[[^G]*]/', $pointRow[1]);
        static::assertEquals($linestring, $linestringRow[0]);
        static::assertIsString($linestringRow[1]);
        static::assertMatchesRegularExpression('/^LineString\[[^G]*]/', $linestringRow[1]);
        static::assertEquals($polygon, $polygonRow[0]);
        static::assertIsString($polygonRow[1]);
        static::assertMatchesRegularExpression('/^Polygon\[[^G]*]/', $polygonRow[1]);
    }
}
