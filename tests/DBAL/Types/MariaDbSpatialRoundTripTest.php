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

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Types\Type;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\Tests\Fixtures\SpatialTypesGeometryEntity;
use LongitudeOne\Spatial\Tests\OrmTestCase;
use LongitudeOne\SpatialCore\Enum\SpatialModelEnum;
use LongitudeOne\SpatialDecoder\Strategy\EwktDecoderStrategy;
use LongitudeOne\SpatialDecoder\Strategy\WktDecoderStrategy;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\GeometryCollectionImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * MariaDB DBAL and ORM integration with Spatial Types.
 *
 * @internal
 *
 * @coversNothing
 */
#[Group('mariadb-only')]
class MariaDbSpatialRoundTripTest extends OrmTestCase
{
    /**
     * Prepare the spatial table and DBAL mappings.
     */
    protected function setUp(): void
    {
        $this->supportsPlatform(MariaDBPlatform::class);
        $this->usesEntity(SpatialTypesGeometryEntity::class);
        foreach (array_keys(self::$types) as $typeName) {
            $this->usesType($typeName);
        }

        parent::setUp();
    }

    /**
     * Verify the stored shapes and their hydration for both mapped families.
     *
     * @param string           $typeName the registered DBAL spatial type
     * @param SpatialModelEnum $family   the expected Spatial Types family
     * @param string           $wkt      the fixture with distinct XY coordinates
     */
    #[DataProvider('shapeProvider')]
    public function testDbalRoundTrip(string $typeName, SpatialModelEnum $family, string $wkt): void
    {
        $expected = (new EwktDecoderStrategy(['mode' => $family]))->decode('SRID=4326;'.$wkt);
        [$storedSrid, $storedWkt, $result] = $this->roundTrip($typeName, $expected);

        static::assertSame(4326, $storedSrid);
        $stored = (new WktDecoderStrategy(['mode' => $family]))->decode($storedWkt);
        static::assertSame($expected->getType(), $stored->getType());
        static::assertSame($expected->toArray(), $stored->toArray());
        static::assertEquals($expected, $result);
    }

    /**
     * @return iterable<string, array{string, SpatialModelEnum, string}>
     */
    public static function shapeProvider(): iterable
    {
        yield from MySqlSpatialRoundTripTest::shapeProvider();

        yield 'Geography nested collection' => [
            'geography',
            SpatialModelEnum::GEOGRAPHY,
            'GEOMETRYCOLLECTION (POINT (2 48), GEOMETRYCOLLECTION (LINESTRING (2 48, 3 49)))',
        ];
    }

    /**
     * Store and hydrate an empty collection with its explicit SRID.
     */
    public function testEmptyCollectionRoundTrip(): void
    {
        $collection = new GeometryCollectionImmutable(4326);
        [$storedSrid, , $result] = $this->roundTrip('geometry', $collection);

        static::assertSame(4326, $storedSrid);
        static::assertEquals($collection, $result);
    }

    /**
     * Verify ORM insert, update, reload and replacement with SQL NULL.
     */
    public function testOrmInsertUpdateAndNullRoundTrips(): void
    {
        $manager = $this->getEntityManager();
        $connection = $manager->getConnection();
        $first = new PointImmutable(2, 48, 4326);
        $entity = new SpatialTypesGeometryEntity();
        $entity->setShape($first);
        $manager->persist($entity);
        $manager->flush();
        $id = $entity->getId();

        $entity = $this->reload($id);
        static::assertEquals($first, $entity->getShape());
        $statement = 'SELECT ST_SRID(shape), ST_X(shape), ST_Y(shape) FROM SpatialTypesGeometryEntity WHERE id = ?';
        static::assertEquals([4326, 2, 48], $connection->fetchNumeric($statement, [$id]));

        $updated = new PointImmutable(123.25, 456.5, 3857);
        $entity->setShape($updated);
        $manager->flush();
        $entity = $this->reload($id);
        static::assertEquals($updated, $entity->getShape());
        static::assertEquals([3857, 123.25, 456.5], $connection->fetchNumeric($statement, [$id]));

        $entity->setShape(null);
        $manager->flush();
        static::assertNull($this->reload($id)->getShape());
        static::assertNull($connection->fetchOne('SELECT shape FROM SpatialTypesGeometryEntity WHERE id = ?', [$id]));
    }

    /**
     * Hydrate a row inserted independently by MariaDB and a NULL inserted by Doctrine.
     */
    public function testSqlCreatedPointAndOrmNullInsert(): void
    {
        $manager = $this->getEntityManager();
        $connection = $manager->getConnection();
        $connection->executeStatement(
            "INSERT INTO SpatialTypesGeometryEntity (shape) VALUES (ST_GeomFromText('POINT(3 47)', 4326))",
        );

        $id = (int) $connection->lastInsertId();
        static::assertEquals(new PointImmutable(3, 47, 4326), $this->reload($id)->getShape());

        $empty = new SpatialTypesGeometryEntity();
        $manager->persist($empty);
        $manager->flush();
        $id = $empty->getId();
        static::assertNull($connection->fetchOne('SELECT shape FROM SpatialTypesGeometryEntity WHERE id = ?', [$id]));
        static::assertNull($this->reload($id)->getShape());
    }

    /**
     * Verify that both implicit and explicit zero survive MariaDB storage and hydration.
     *
     * @param PointImmutable $point a Spatial Types value with implicit or explicit SRID zero
     */
    #[DataProvider('zeroSridProvider')]
    public function testZeroSridRoundTrip(PointImmutable $point): void
    {
        [$storedSrid, , $result] = $this->roundTrip('point', $point);

        static::assertSame(0, $storedSrid);
        static::assertEquals($point, $result);
        static::assertInstanceOf(PointImmutable::class, $result);
        static::assertSame(0, $result->getSrid());
    }

    /**
     * @return iterable<string, array{PointImmutable}>
     */
    public static function zeroSridProvider(): iterable
    {
        yield 'default' => [new PointImmutable(2, 48)];

        yield 'explicit zero' => [new PointImmutable(2, 48, 0)];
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
     * Exercise both DBAL conversions around a physical MariaDB row.
     *
     * @param string           $typeName the registered DBAL type
     * @param SpatialInterface $geometry the spatial value to store
     *
     * @return array{int, string, SpatialInterface}
     */
    private function roundTrip(string $typeName, SpatialInterface $geometry): array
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
            sprintf(
                'SELECT ST_SRID(shape), ST_AsText(shape), %s FROM SpatialTypesGeometryEntity WHERE id = ?',
                $type->convertToPhpValueSql('shape', $platform),
            ),
            [$connection->lastInsertId()],
        );
        static::assertIsArray($row);
        static::assertIsNumeric($row[0]);
        static::assertIsString($row[1]);
        static::assertIsString($row[2]);
        $result = $type->convertToPHPValue($row[2], $platform);
        static::assertInstanceOf(SpatialInterface::class, $result);

        return [(int) $row[0], $row[1], $result];
    }
}
