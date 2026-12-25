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

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use LongitudeOne\Spatial\ORM\Query\AST\Functions\Standard\StDistance;
use LongitudeOne\Spatial\Tests\Helper\PersistantPointHelperTrait;
use LongitudeOne\Spatial\Tests\PersistOrmTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * ST_Distance DQL function tests.
 *
 * @author  Derek J. Lambert <dlambert@dereklambert.com>
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://dlambert.mit-license.org MIT
 *
 * @internal
 */
#[CoversClass(StDistance::class)]
#[Group('dql')]
class StDistanceTest extends PersistOrmTestCase
{
    use PersistantPointHelperTrait;

    /**
     * Set up the function type test.
     */
    protected function setUp(): void
    {
        $this->usesEntity(self::POINT_ENTITY);
        $this->usesEntity(self::GEOGRAPHY_ENTITY);
        $this->usesType('geopoint');
        $this->supportsPlatform(PostgreSQLPlatform::class);
        $this->supportsPlatform(SQLServerPlatform::class);
        // TODO Check whether MySQL supports this function or whether it is missing from the registration.

        parent::setUp();
    }

    /**
     * Test a DQL containing function to test in the select.
     */
    #[Group('geography')]
    public function testSelectStDistanceGeographyCartesian(): void
    {
        $newYork = $this->persistNewYorkGeography();
        $losAngeles = $this->persistLosAngelesGeography();
        $dallas = $this->persistDallasGeography();

        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $dql = 'SELECT g, ST_Distance(g.geography, ST_GeographyFromText(:p1, 4326)) FROM LongitudeOne\Spatial\Tests\Fixtures\GeographyEntity g INDEX BY g.id';

        if ($this->getPlatform() instanceof PostgreSQLPlatform) {
            // we do not use the srid, because we're testing ST_Distance, not ST_GeographyFromText
            $dql = 'SELECT g, ST_Distance(g.geography, PgSql_GeographyFromText(:p1)) FROM LongitudeOne\Spatial\Tests\Fixtures\GeographyEntity g INDEX BY g.id';
        }

        $query = $this->getEntityManager()->createQuery($dql);

        $query->setParameter('p1', 'POINT(-89.4 43.066667)', 'string');

        $result = $query->getResult();

        static::assertIsArray($result);
        static::assertCount(3, $result);
        $newYorkRow = $result[$newYork->getId()];
        static::assertIsArray($newYorkRow);
        $losAngelesRow = $result[$losAngeles->getId()];
        static::assertIsArray($losAngelesRow);
        $dallasRow = $result[$dallas->getId()];
        static::assertIsArray($dallasRow);
        static::assertEquals($newYork, $newYorkRow[0]);
        static::assertGreaterThan(1309000, $newYorkRow[1]);
        static::assertLessThan(1310000, $newYorkRow[1]);
        static::assertEquals($losAngeles, $losAngelesRow[0]);
        static::assertGreaterThan(2680000, $losAngelesRow[1]);
        static::assertLessThan(2690000, $losAngelesRow[1]);
        static::assertEquals($dallas, $dallasRow[0]);
        static::assertGreaterThan(1310000, $dallasRow[1]);
        static::assertLessThan(1320000, $dallasRow[1]);
    }

    /**
     * Test a DQL containing function to test in the select.
     */
    #[Group('geography')]
    public function testSelectStDistanceGeographySpheroid(): void
    {
        $newYork = $this->persistNewYorkGeography();
        $losAngeles = $this->persistLosAngelesGeography();
        $dallas = $this->persistDallasGeography();
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $dql = 'SELECT g, ST_Distance(g.geography, ST_GeographyFromText(:p1, 4326)) FROM LongitudeOne\Spatial\Tests\Fixtures\GeographyEntity g INDEX BY g.id';
        if ($this->getPlatform() instanceof PostgreSQLPlatform) {
            // we do not use the srid, because we're testing ST_Distance, not ST_GeographyFromText
            $dql = 'SELECT g, ST_Distance(g.geography, PgSql_GeographyFromText(:p1)) FROM LongitudeOne\Spatial\Tests\Fixtures\GeographyEntity g INDEX BY g.id';
        }
        $query = $this->getEntityManager()->createQuery($dql);

        $query->setParameter('p1', 'POINT(-89.4 43.066667)', 'string');

        $result = $query->getResult();

        static::assertIsArray($result);
        static::assertCount(3, $result);
        $newYorkRow = $result[$newYork->getId()];
        static::assertIsArray($newYorkRow);
        $losAngelesRow = $result[$losAngeles->getId()];
        static::assertIsArray($losAngelesRow);
        $dallasRow = $result[$dallas->getId()];
        static::assertIsArray($dallasRow);
        static::assertEquals($newYork, $newYorkRow[0]);
        static::assertIsNumeric($newYorkRow[1]);
        static::assertEquals($losAngeles, $losAngelesRow[0]);
        static::assertIsNumeric($losAngelesRow[1]);
        static::assertEquals($dallas, $dallasRow[0]);
        static::assertIsNumeric($dallasRow[1]);
    }

    /**
     * Test a DQL containing function to test.
     */
    #[Group('geometry')]
    public function testSelectStDistanceGeometryCartesian(): void
    {
        $newYork = $this->persistNewYorkGeometry();
        $losAngeles = $this->persistLosAngelesGeometry();
        $dallas = $this->persistDallasGeometry();
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $dql = 'SELECT p, ST_Distance(p.point, ST_GeomFromText(:p1, 0)) FROM LongitudeOne\Spatial\Tests\Fixtures\PointEntity p INDEX BY p.id';
        if ($this->getPlatform() instanceof PostgreSQLPlatform) {
            // we do not use the srid, because we're testing ST_Distance, not ST_GeomFromText
            $dql = 'SELECT p, ST_Distance(p.point, ST_GeomFromText(:p1)) FROM LongitudeOne\Spatial\Tests\Fixtures\PointEntity p INDEX BY p.id';
        }

        $query = $this->getEntityManager()->createQuery($dql);

        $query->setParameter('p1', 'POINT(-89.4 43.066667)', 'string');

        $result = $query->getResult();

        static::assertIsArray($result);
        static::assertCount(3, $result);
        $newYorkRow = $result[$newYork->getId()];
        static::assertIsArray($newYorkRow);
        $losAngelesRow = $result[$losAngeles->getId()];
        static::assertIsArray($losAngelesRow);
        $dallasRow = $result[$dallas->getId()];
        static::assertIsArray($dallasRow);
        static::assertEquals($newYork, $newYorkRow[0]);
        static::assertEqualsWithDelta(15.646934398128, $newYorkRow[1], 0.000000000001);
        static::assertEquals($losAngeles, $losAngelesRow[0]);
        static::assertEqualsWithDelta(30.2188561049899, $losAngelesRow[1], 0.000000000001);
        static::assertEquals($dallas, $dallasRow[0]);
        static::assertEqualsWithDelta(12.6718564262953, $dallasRow[1], 0.000000000001);
    }
}
