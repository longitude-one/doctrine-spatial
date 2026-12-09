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

namespace LongitudeOne\Spatial\Tests\DBAL\Types\Geography;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\TypeNotRegistered;
use Doctrine\DBAL\Types\Type;
use LongitudeOne\Spatial\DBAL\Types\Geography\PointType;
use LongitudeOne\Spatial\Tests\Fixtures\GeoPointSridEntity;
use LongitudeOne\Spatial\Tests\PersistOrmTestCase;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PointImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Doctrine GeographyType tests.
 *
 * @author  Derek J. Lambert <dlambert@dereklambert.com>
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://dlambert.mit-license.org MIT
 *
 * @internal
 */
#[CoversClass(PointType::class)]
#[Group('srid')]
class GeoPointSridTest extends PersistOrmTestCase
{
    /**
     * Set up the test.
     */
    protected function setUp(): void
    {
        $this->usesEntity(self::GEO_POINT_SRID_ENTITY);
        $this->supportsPlatform(PostgreSQLPlatform::class);
        parent::setUp();
    }

    /**
     * Test to persist a geographic point then find it by its geography.
     */
    public function testFindGeographyBy(): void
    {
        $point = new PointImmutable(2, 48, 4326);
        $entity = new GeoPointSridEntity();
        $entity->setPoint($point);
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
        $manager->clear();

        $result = $manager->getRepository(GeoPointSridEntity::class)->findBy(['point' => $point]);
        static::assertCount(1, $result);
        static::assertEquals($point, $result[0]->getPoint());
    }

    /**
     * Unit test the getName, getSQLType and getBindingType methods.
     *
     * @throws TypeNotRegistered It shall not happen
     */
    public function testName(): void
    {
        if (!Type::hasType('geopoint')) {
            Type::addType('geopoint', PointType::class);
        }

        static::assertTrue(Type::hasType('geopoint'));
        $spatialInstance = new PointType();
        static::assertSame('geopoint', $spatialInstance->getName());
        static::assertSame(ParameterType::STRING, $spatialInstance->getBindingType());
        static::assertSame('Point', $spatialInstance->getSQLType());
    }

    /**
     * Test a null geography.
     */
    public function testNullGeography(): void
    {
        static::assertNull($this->persistAndReload(new GeoPointSridEntity())->getPoint());
    }

    /**
     * Test to persist a geographic point then find it by its id.
     */
    public function testPointGeographyById(): void
    {
        $point = new PointImmutable(2, 48);
        $entity = new GeoPointSridEntity();
        $entity->setPoint($point);

        $reloaded = $this->persistAndReload($entity);
        static::assertSame(0, $point->getSrid());
        static::assertEquals(new PointImmutable(2, 48, 4326), $reloaded->getPoint());
        static::assertSame([4326, 2.0, 48.0], $this->getEntityManager()->getConnection()->fetchNumeric(
            'SELECT ST_SRID(point), ST_X(point::geometry), ST_Y(point::geometry) FROM GeoPointSridEntity WHERE id = ?',
            [$entity->getId()],
        ));
    }

    /**
     * Reload an entity from PostGIS after flushing it.
     *
     * @param GeoPointSridEntity $entity entity to persist
     */
    private function persistAndReload(GeoPointSridEntity $entity): GeoPointSridEntity
    {
        $manager = $this->getEntityManager();
        $manager->persist($entity);
        $manager->flush();
        $manager->clear();
        $reloaded = $manager->find(GeoPointSridEntity::class, $entity->getId());
        static::assertInstanceOf(GeoPointSridEntity::class, $reloaded);

        return $reloaded;
    }
}
