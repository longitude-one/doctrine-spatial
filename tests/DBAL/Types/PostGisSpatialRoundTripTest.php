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

namespace LongitudeOne\Spatial\Tests\DBAL\Types;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use LongitudeOne\Spatial\DBAL\Types\GeometryType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Tests\Fixtures\GeographyEntity;
use LongitudeOne\Spatial\Tests\Fixtures\GeoPointSridEntity;
use LongitudeOne\Spatial\Tests\Fixtures\SpatialTypesGeometryEntity;
use LongitudeOne\Spatial\Tests\OrmTestCase;
use LongitudeOne\SpatialDecoder\Strategy\EwktDecoderStrategy;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PointImmutable as GeographyPoint;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension3m\Geometry\PointImmutable as PointXYM;
use LongitudeOne\SpatialTypes\Types\Dimension3z\Geometry\PointImmutable as PointXYZ;
use LongitudeOne\SpatialTypes\Types\Dimension4zm\Geometry\PointImmutable as PointXYZM;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * PostGIS storage and hydration through the existing Doctrine mappings.
 *
 * @internal
 *
 * @coversNothing
 */
#[Group('pgsql-only')]
final class PostGisSpatialRoundTripTest extends OrmTestCase
{
    /**
     * Prepare the existing Geometry and Geography mappings.
     */
    protected function setUp(): void
    {
        $this->supportsPlatform(PostgreSQLPlatform::class);
        $this->usesEntity(SpatialTypesGeometryEntity::class);
        $this->usesEntity(GeoPointSridEntity::class);
        $this->usesEntity(GeographyEntity::class);
        parent::setUp();
    }

    /**
     * Persist an empty geometry through the generic mapping.
     *
     * @param string $ewkt extended Well-Known Text (EWKT) representation of a geometry
     */
    #[DataProvider('complexGeometryProvider')]
    public function testComplexGeometryOrmRoundTrip(string $ewkt): void
    {
        $value = (new EwktDecoderStrategy())->decode($ewkt);
        $manager = $this->getEntityManager();
        $entity = new SpatialTypesGeometryEntity();
        $entity->setShape($value);
        $manager->persist($entity);
        $manager->flush();
        $id = $entity->getId();
        $manager->clear();

        $reloaded = $manager->find(SpatialTypesGeometryEntity::class, $id);
        self::assertInstanceOf(SpatialTypesGeometryEntity::class, $reloaded);
        self::assertEquals($value, $reloaded->getShape());
        self::assertSame(4326, $manager->getConnection()->fetchOne(
            'SELECT ST_SRID(shape) FROM SpatialTypesGeometryEntity WHERE id = ?',
            [$id],
        ));
    }

    /** @return iterable<string, array{string}> */
    public static function complexGeometryProvider(): iterable
    {
        yield 'empty point' => ['SRID=4326;POINT EMPTY'];
    }

    /**
     * Bind a Geography object with a non-default SRID in an existing lookup.
     */
    public function testGeographyRoundTripWithExplicitSrid(): void
    {
        $manager = $this->getEntityManager();
        $value = new GeographyPoint(2, 48, 4269);
        $entity = (new GeographyEntity())->setGeography($value);
        $manager->persist($entity);
        $manager->flush();
        $manager->clear();
        $result = $manager->getRepository(GeographyEntity::class)->findOneBy(['geography' => $value]);
        self::assertInstanceOf(GeographyEntity::class, $result);
        self::assertSame($entity->getId(), $result->getId());
        self::assertEquals($value, $result->getGeography());

        self::assertSame([4269, 2.0, 48.0], $manager->getConnection()->fetchNumeric(
            'SELECT ST_SRID(geography), ST_X(geography::geometry), ST_Y(geography::geometry) FROM GeographyEntity WHERE id = ?',
            [$entity->getId()],
        ));
    }

    /**
     * Verify the hydrated object and the physical coordinates and SRID independently.
     *
     * @param null|PointImmutable|PointXYM|PointXYZ|PointXYZM $point    spatial value to persist
     * @param array{?int, ?float, ?float, ?float, ?float}     $expected expected SQL row
     */
    #[DataProvider('geometryProvider')]
    public function testGeometryOrmRoundTrip(PointImmutable|PointXYM|PointXYZ|PointXYZM|null $point, array $expected): void
    {
        $manager = $this->getEntityManager();
        $entity = new SpatialTypesGeometryEntity();
        $entity->setShape($point);
        $manager->persist($entity);
        $manager->flush();
        $id = $entity->getId();
        $manager->clear();
        $reloaded = $manager->find(SpatialTypesGeometryEntity::class, $id);
        self::assertInstanceOf(SpatialTypesGeometryEntity::class, $reloaded);
        self::assertEquals($point, $reloaded->getShape());

        $coordinates = $manager->getConnection()->fetchNumeric(
            'SELECT ST_SRID(shape), ST_X(shape), ST_Y(shape), ST_Z(shape), ST_M(shape) FROM SpatialTypesGeometryEntity WHERE id = ?',
            [$id],
        );

        self::assertSame($expected, $coordinates);
    }

    /**
     * @return iterable<string, array{null|PointImmutable|PointXYM|PointXYZ|PointXYZM, array{?int, ?float, ?float, ?float, ?float}}>
     */
    public static function geometryProvider(): iterable
    {
        yield 'SQL NULL' => [null, [null, null, null, null, null]];

        yield 'default SRID' => [new PointImmutable(2, 48), [0, 2.0, 48.0, null, null]];

        yield 'projected SRID' => [new PointImmutable(125, 246, 3857), [3857, 125.0, 246.0, null, null]];

        yield 'XYZ' => [new PointXYZ(2, 48, 9, 4326), [4326, 2.0, 48.0, 9.0, null]];

        yield 'XYM' => [new PointXYM(2, 48, 15, 4326), [4326, 2.0, 48.0, null, 15.0]];

        yield 'XYZM' => [new PointXYZM(2, 48, 9, 15, 4326), [4326, 2.0, 48.0, 9.0, 15.0]];
    }

    /**
     * Hydrate rows written directly by PostGIS without a PHP class marker.
     */
    public function testHydrateExistingRows(): void
    {
        $manager = $this->getEntityManager();
        $connection = $manager->getConnection();
        $geometryId = $connection->fetchOne(
            "INSERT INTO SpatialTypesGeometryEntity (shape) VALUES (ST_GeomFromEWKT('SRID=3857;POINT(12 345)')) RETURNING id",
        );
        $geographyId = $connection->fetchOne(
            "INSERT INTO GeoPointSridEntity (point) VALUES (ST_GeographyFromText('SRID=4326;POINT(2 48)')) RETURNING id",
        );
        self::assertIsInt($geometryId);
        self::assertIsInt($geographyId);
        $geometry = $manager->find(SpatialTypesGeometryEntity::class, $geometryId);
        $geography = $manager->find(GeoPointSridEntity::class, $geographyId);
        self::assertInstanceOf(SpatialTypesGeometryEntity::class, $geometry);
        self::assertInstanceOf(GeoPointSridEntity::class, $geography);
        self::assertEquals(new PointImmutable(12, 345, 3857), $geometry->getShape());
        self::assertEquals(new GeographyPoint(2, 48, 4326), $geography->getPoint());
    }

    /**
     * Document the current mapping boundary for nested collections.
     */
    public function testNestedCollectionIsRejected(): void
    {
        $collection = (new EwktDecoderStrategy())->decode(
            'SRID=4326;GEOMETRYCOLLECTION(POINT(2 48),GEOMETRYCOLLECTION(LINESTRING EMPTY,POINT(3 49)))',
        );
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Unsupported PostGIS Geometry type GeometryCollection.');

        (new GeometryType())->convertToDatabaseValue($collection, $this->getPlatform());
    }
}
