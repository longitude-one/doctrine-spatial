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

namespace LongitudeOne\Spatial\Tests\Issues;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use LongitudeOne\Spatial\Tests\Fixtures\PointEntity;
use LongitudeOne\Spatial\Tests\Fixtures\SpatialTypesPointEntity;
use LongitudeOne\Spatial\Tests\PersistOrmTestCase;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable as Point;
use PHPUnit\Framework\Attributes\Group;

/**
 * Regression coverage for MySQL point SRID persistence.
 *
 * @internal
 *
 * @see https://github.com/longitude-one/doctrine-spatial/pull/99
 *
 * @coversNothing
 */
#[Group('mysql-only')]
class Issue17Test extends PersistOrmTestCase
{
    /**
     * Register the MySQL point fixtures.
     */
    protected function setUp(): void
    {
        $this->supportsPlatform(MySQLPlatform::class);
        $this->usesEntity(self::POINT_ENTITY);
        $this->usesEntity(SpatialTypesPointEntity::class);
        parent::setUp();
    }

    /**
     * Persist a Spatial Types point and check the stored and hydrated SRIDs separately.
     */
    public function testGeometryPointWithSridRoundTrip(): void
    {
        $manager = $this->getEntityManager();
        $entity = new SpatialTypesPointEntity(new PointImmutable(2, 48, 4326));
        $manager->persist($entity);
        $manager->flush();

        $stored = $manager->getConnection()->fetchNumeric(
            'SELECT ST_SRID(point), ST_Longitude(point), ST_Latitude(point) FROM SpatialTypesPointEntity WHERE id = ?',
            [$entity->getId()],
            [ParameterType::INTEGER],
        );
        static::assertIsArray($stored);
        static::assertEquals([4326, 2, 48], $stored);

        $manager->clear();
        $result = $manager->find(SpatialTypesPointEntity::class, $entity->getId());
        static::assertInstanceOf(SpatialTypesPointEntity::class, $result);
        $point = $result->getPoint();
        static::assertSame(4326, $point->getSrid());
        static::assertEquals(2, $point->getX());
        static::assertEquals(48, $point->getY());
    }

    /**
     * Hydrate a Spatial Types point when the stored row has SRID 0.
     */
    public function testPointWithDefaultSridRoundTrip(): void
    {
        $manager = $this->getEntityManager();
        $entity = new PointEntity();
        $entity->setPoint(new Point(2, 48));
        $manager->persist($entity);
        $manager->flush();
        $manager->clear();

        $result = $manager->find(PointEntity::class, $entity->getId());
        static::assertInstanceOf(PointEntity::class, $result);
        static::assertEquals(new Point(2, 48, 0), $result->getPoint());
    }
}
