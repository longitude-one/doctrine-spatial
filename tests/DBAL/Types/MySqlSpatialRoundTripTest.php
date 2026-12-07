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

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Types\Type;
use LongitudeOne\Core\Enum\SpatialModelEnum;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\PHP\Types\Geometry\MultiPoint;
use LongitudeOne\Spatial\PHP\Types\Geometry\Point;
use LongitudeOne\Spatial\PHP\Types\SpatialInterface as LegacySpatialInterface;
use LongitudeOne\Spatial\Tests\Fixtures\SpatialTypesGeometryEntity;
use LongitudeOne\Spatial\Tests\OrmTestCase;
use LongitudeOne\SpatialDecoder\Strategy\EwktDecoderStrategy;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\GeometryCollectionImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * MySQL DBAL and ORM integration with Spatial Types.
 *
 * @internal
 *
 * @coversNothing
 */
#[Group('mysql-only')]
class MySqlSpatialRoundTripTest extends OrmTestCase
{
    /**
     * Prepare the spatial table and DBAL mappings.
     */
    protected function setUp(): void
    {
        $this->supportsPlatform(MySQLPlatform::class);
        $this->usesEntity(SpatialTypesGeometryEntity::class);
        foreach (array_keys(self::$types) as $typeName) {
            $this->usesType($typeName);
        }

        parent::setUp();
    }

    /**
     * Exercise both MySQL SQL conversions through each applicable DBAL type.
     *
     * @param string           $typeName the registered DBAL spatial type
     * @param SpatialModelEnum $family   the expected Spatial Types family
     * @param string           $wkt      the fixture with distinct XY coordinates
     */
    #[DataProvider('shapeProvider')]
    public function testDbalRoundTrip(string $typeName, SpatialModelEnum $family, string $wkt): void
    {
        $expected = (new EwktDecoderStrategy(['mode' => $family]))->decode('SRID=4326;'.$wkt);
        [$storedSrid, $result] = $this->roundTrip($typeName, $expected);

        static::assertSame(4326, $storedSrid);
        static::assertEquals($expected, $result);
    }

    /**
     * @return iterable<string, array{string, SpatialModelEnum, string}>
     */
    public static function shapeProvider(): iterable
    {
        $point = '2 48';
        $line = '2 48, 3 49';
        $ring = '(2 48, 4 48, 4 50, 2 48)';

        yield 'Geometry Point' => ['point', SpatialModelEnum::GEOMETRY, "POINT ({$point})"];

        yield 'Geometry LineString' => ['linestring', SpatialModelEnum::GEOMETRY, "LINESTRING ({$line})"];

        yield 'Geometry Polygon' => ['polygon', SpatialModelEnum::GEOMETRY, "POLYGON ({$ring})"];

        yield 'Geometry MultiPoint' => ['multipoint', SpatialModelEnum::GEOMETRY, "MULTIPOINT ({$line})"];

        yield 'Geometry MultiLineString' => ['multilinestring', SpatialModelEnum::GEOMETRY, "MULTILINESTRING (({$line}))"];

        yield 'Geometry MultiPolygon' => ['multipolygon', SpatialModelEnum::GEOMETRY, "MULTIPOLYGON (({$ring}))"];

        yield 'Geometry nested GeometryCollection' => [
            'geometry',
            SpatialModelEnum::GEOMETRY,
            "GEOMETRYCOLLECTION (POINT ({$point}), GEOMETRYCOLLECTION (LINESTRING ({$line}), POLYGON ({$ring})))",
        ];

        yield 'Geography Point' => ['geopoint', SpatialModelEnum::GEOGRAPHY, "POINT ({$point})"];

        yield 'Geography LineString' => ['geolinestring', SpatialModelEnum::GEOGRAPHY, "LINESTRING ({$line})"];

        yield 'Geography Polygon' => ['geopolygon', SpatialModelEnum::GEOGRAPHY, "POLYGON ({$ring})"];

        yield 'Geography MultiPoint' => ['geography', SpatialModelEnum::GEOGRAPHY, "MULTIPOINT ({$line})"];

        yield 'Geography MultiLineString' => ['geography', SpatialModelEnum::GEOGRAPHY, "MULTILINESTRING (({$line}))"];

        yield 'Geography MultiPolygon' => ['geography', SpatialModelEnum::GEOGRAPHY, "MULTIPOLYGON (({$ring}))"];
    }

    /**
     * MySQL column storage has one SRID and no PHP class marker.
     */
    public function testDefaultSridRoundTrip(): void
    {
        [$storedSrid, $result] = $this->roundTrip('geometry', new PointImmutable(2, 48));

        static::assertSame(0, $storedSrid);
        static::assertInstanceOf(Point::class, $result);
        static::assertNull($result->getSrid());
        static::assertEquals([2, 48], $result->toArray());
    }

    /**
     * An empty collection stays empty and keeps its SRID.
     */
    public function testEmptyCollectionRoundTrip(): void
    {
        $collection = new GeometryCollectionImmutable(4326);
        [$storedSrid, $result] = $this->roundTrip('geometry', $collection);

        static::assertSame(4326, $storedSrid);
        static::assertEquals($collection, $result);
    }

    /**
     * Keep the modern Geography MultiPoint class when there is no legacy equivalent.
     */
    public function testGeographyMultiPointWithDefaultSridRoundTrip(): void
    {
        $value = (new EwktDecoderStrategy(['mode' => SpatialModelEnum::GEOGRAPHY]))->decode('MULTIPOINT (2.25 48.5, 3.75 49.125)');
        [$storedSrid, $result] = $this->roundTrip('geography', $value);

        static::assertSame(0, $storedSrid);
        static::assertEquals($value, $result);
    }

    /**
     * Preserve the legacy MultiPoint class when an existing application writes through DBAL.
     */
    public function testLegacyMultiPointRoundTrip(): void
    {
        $coordinates = [[2.25, 48.5], [3.75, 49.125]];
        [$storedSrid, $result] = $this->roundTrip('multipoint', new MultiPoint($coordinates));

        static::assertSame(0, $storedSrid);
        static::assertInstanceOf(MultiPoint::class, $result);
        static::assertNull($result->getSrid());
        static::assertEquals($coordinates, $result->toArray());
    }

    /**
     * Verify hydration and physical column values for ORM insert, update, and NULL.
     */
    public function testOrmUpdateAndNullRoundTrips(): void
    {
        $manager = $this->getEntityManager();
        $connection = $manager->getConnection();
        $entity = new SpatialTypesGeometryEntity();
        $manager->persist($entity);
        $manager->flush();
        $id = $entity->getId();

        $entity = $this->reload($id);
        static::assertNull($entity->getShape());
        static::assertNull($connection->fetchOne('SELECT shape FROM SpatialTypesGeometryEntity WHERE id = ?', [$id]));

        $first = new PointImmutable(2, 48, 4326);
        $entity->setShape($first);
        $manager->flush();
        $entity = $this->reload($id);
        static::assertEquals($first, $entity->getShape());
        static::assertEquals([4326, 2, 48], $connection->fetchNumeric(
            'SELECT ST_SRID(shape), ST_Longitude(shape), ST_Latitude(shape) FROM SpatialTypesGeometryEntity WHERE id = ?',
            [$id],
        ));

        $updated = new PointImmutable(123.25, 456.5, 3857);
        $entity->setShape($updated);
        $manager->flush();
        $entity = $this->reload($id);
        static::assertEquals($updated, $entity->getShape());
        static::assertEquals([3857, 123.25, 456.5], $connection->fetchNumeric(
            'SELECT ST_SRID(shape), ST_X(shape), ST_Y(shape) FROM SpatialTypesGeometryEntity WHERE id = ?',
            [$id],
        ));

        $entity->setShape(null);
        $manager->flush();
        static::assertNull($this->reload($id)->getShape());
        static::assertNull($connection->fetchOne('SELECT shape FROM SpatialTypesGeometryEntity WHERE id = ?', [$id]));
    }

    /**
     * Clear managed state before retrieving the same record.
     *
     * @param int $id the stored record identifier
     */
    private function reload(int $id): SpatialTypesGeometryEntity
    {
        $manager = $this->getEntityManager();
        $manager->clear();
        $entity = $manager->find(SpatialTypesGeometryEntity::class, $id);
        static::assertInstanceOf(SpatialTypesGeometryEntity::class, $entity);

        return $entity;
    }

    /**
     * Exercise DBAL parameter binding and PHP conversion around a physical MySQL row.
     *
     * @param string                                  $typeName the registered DBAL type
     * @param LegacySpatialInterface|SpatialInterface $geometry the spatial value to store
     *
     * @return array{int, null|LegacySpatialInterface|SpatialInterface}
     */
    private function roundTrip(string $typeName, LegacySpatialInterface|SpatialInterface $geometry): array
    {
        $connection = $this->getEntityManager()->getConnection();
        $platform = $this->getPlatform();
        $type = Type::getType($typeName);
        static::assertInstanceOf(AbstractSpatialType::class, $type);

        $connection->executeStatement(
            sprintf('INSERT INTO SpatialTypesGeometryEntity (shape) VALUES (%s)', $type->convertToDatabaseValueSql('?', $platform)),
            [$geometry],
            [$type],
        );

        $row = $connection->fetchNumeric(
            sprintf('SELECT ST_SRID(shape), %s FROM SpatialTypesGeometryEntity WHERE id = ?', $type->convertToPhpValueSql('shape', $platform)),
            [$connection->lastInsertId()],
        );
        static::assertIsArray($row);
        static::assertIsNumeric($row[0]);
        static::assertIsString($row[1]);

        return [(int) $row[0], $type->convertToPHPValue($row[1], $platform)];
    }
}
