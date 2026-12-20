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

use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use Doctrine\DBAL\Types\Type;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\Tests\Fixtures\SqlServerSpatialEntity;
use LongitudeOne\Spatial\Tests\OrmTestCase;
use LongitudeOne\SpatialCore\Enum\SpatialModelEnum;
use LongitudeOne\SpatialDecoder\Exception\InvalidArgumentException;
use LongitudeOne\SpatialDecoder\Strategy\EwktDecoderStrategy;
use LongitudeOne\SpatialTypes\Interfaces\MultiPointInterface;
use LongitudeOne\SpatialTypes\Interfaces\PointInterface;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Check SQL Server storage independently of the Doctrine identity map.
 *
 * @internal
 *
 * @coversNothing
 */
#[Group('sqlserver-only')]
class SqlServerSpatialRoundTripTest extends OrmTestCase
{
    /**
     * Map both column families.
     */
    protected function setUp(): void
    {
        $this->supportsPlatform(SQLServerPlatform::class);
        $this->usesEntity(SqlServerSpatialEntity::class);
        foreach (['geopoint', 'geolinestring', 'geopolygon'] as $name) {
            $this->usesType($name);
        }
        parent::setUp();
    }

    /**
     * Build the expected geographic graph.
     *
     * @param string $wkt  source text
     * @param int    $srid spatial reference
     */
    private static function geography(string $wkt, int $srid): SpatialInterface
    {
        return (new EwktDecoderStrategy(['mode' => SpatialModelEnum::GEOGRAPHY]))->decode("SRID={$srid};{$wkt}");
    }

    /**
     * Build the expected planar graph.
     *
     * @param string $wkt  source text
     * @param int    $srid spatial reference
     */
    private static function geometry(string $wkt, int $srid): SpatialInterface
    {
        return (new EwktDecoderStrategy())->decode("SRID={$srid};{$wkt}");
    }

    /**
     * Exercise the physical column type selected by each dedicated Geography mapping.
     */
    public function testDedicatedGeographyMappings(): void
    {
        $connection = self::getConnection();
        $platform = $this->getPlatform();
        foreach ([
            'geopoint' => 'POINT (2 48)',
            'geolinestring' => 'LINESTRING (2 48, 3 49)',
            'geopolygon' => 'POLYGON ((2 48, 4 48, 4 50, 2 48))',
        ] as $name => $wkt) {
            $type = Type::getType($name);
            $declaration = $type->getSQLDeclaration([], $platform);
            $write = $type->convertToDatabaseValueSql('?', $platform);
            $read = $type->convertToPhpValueSql('shape', $platform);
            $value = self::geography($wkt, 4269);
            $connection->executeStatement("CREATE TABLE #{$name} (shape {$declaration} NOT NULL)");

            try {
                $connection->executeStatement("INSERT INTO #{$name} (shape) VALUES ({$write})", [$value], [$type]);
                $row = $connection->fetchNumeric("SELECT shape.STSrid, shape.AsTextZM(), {$read} FROM #{$name}");
                static::assertIsArray($row);
                static::assertContains($row[0], [4269, '4269']);
                static::assertSame($wkt, $row[1]);
                static::assertEquals($value, $type->convertToPHPValue($row[2], $platform));
            } finally {
                $connection->executeStatement("DROP TABLE #{$name}");
            }
        }
    }

    /**
     * Read rows written without Doctrine, checking individual axes and measures in SQL.
     */
    public function testExistingRows(): void
    {
        $connection = self::getConnection();
        $connection->executeStatement(
            "INSERT INTO SqlServerSpatialEntity (planar, geodetic) VALUES (geometry::STGeomFromText('POINT (2 48 7 59)', 2154), geography::STGeomFromText('POINT (3 49 8 61)', 4269))"
        );
        $row = $connection->fetchNumeric(
            'SELECT id, planar.AsTextZM(), planar.STSrid, planar.STX, planar.STY, planar.Z, planar.M,
             geodetic.AsTextZM(), geodetic.STSrid, geodetic.Long, geodetic.Lat, geodetic.Z, geodetic.M FROM SqlServerSpatialEntity'
        );
        static::assertIsArray($row);
        static::assertIsNumeric($row[0]);
        static::assertEquals(['POINT (2 48 7 59)', 2154, 2, 48, 7, 59, 'POINT (3 49 8 61)', 4269, 3, 49, 8, 61], array_slice($row, 1));
        $entity = $this->reload((int) $row[0]);
        static::assertEquals(self::geometry('POINT ZM (2 48 7 59)', 2154), $entity->planar);
        static::assertEquals(self::geography('POINT ZM (3 49 8 61)', 4269), $entity->geodetic);
    }

    /**
     * Verify the ORM insert and the complete hydrated graphs in both families.
     *
     * @param string $wkt the shape and its declared dimension
     */
    #[DataProvider('shapes')]
    public function testOrmInsert(string $wkt): void
    {
        $entity = new SqlServerSpatialEntity();
        $entity->planar = self::geometry($wkt, 2154);
        $entity->geodetic = self::geography($wkt, 4269);
        $this->getEntityManager()->persist($entity);
        $this->flushAndReload($entity);
    }

    /**
     * Supply independent EWKT inputs for both SQL Server columns.
     *
     * @return iterable<string, array{string}>
     */
    public static function shapes(): iterable
    {
        foreach (['XY' => ['', ''], 'XYZ' => [' Z', ' 7'], 'XYM' => [' M', ' 59'], 'XYZM' => [' ZM', ' 7 59']] as $layout => [$suffix, $extra]) {
            $point = "2 48{$extra}";
            $line = "{$point}, 4 48{$extra}";
            $ring = "({$line}, 4 50{$extra}, 2 50{$extra}, {$point})";
            $hole = "(2.5 48.5{$extra}, 3 49{$extra}, 3 48.5{$extra}, 2.5 48.5{$extra})";
            $mixed = "MULTIPOINT{$suffix} (EMPTY, ({$point}), EMPTY)";
            foreach ([
                'POINT' => "({$point})",
                'LINESTRING' => "({$line}, 4 50{$extra})",
                'POLYGON' => "({$ring}, {$hole})",
                'MULTIPOINT' => "(({$point}), (4 48{$extra}))",
                'MULTILINESTRING' => "(({$line}))",
                'MULTIPOLYGON' => "(({$ring}))",
                'GEOMETRYCOLLECTION' => "(POINT{$suffix} ({$point}), LINESTRING{$suffix} EMPTY, POLYGON{$suffix} EMPTY)",
            ] as $type => $body) {
                yield "{$layout} {$type}" => ["{$type}{$suffix} {$body}"];

                yield "{$layout} {$type} empty" => ["{$type}{$suffix} EMPTY"];
            }

            yield "{$layout} optimized line" => ["LINESTRING{$suffix} ({$line})"];

            yield "{$layout} mixed points" => [$mixed];

            yield "{$layout} nested points" => ["GEOMETRYCOLLECTION{$suffix} (LINESTRING{$suffix} ({$line}), GEOMETRYCOLLECTION{$suffix} ({$mixed}))"];

            yield "{$layout} empty descendants" => ["GEOMETRYCOLLECTION{$suffix} (POINT{$suffix} EMPTY, GEOMETRYCOLLECTION{$suffix} (LINESTRING{$suffix} EMPTY, POLYGON{$suffix} EMPTY))"];
        }
    }

    /**
     * Change only the reference, then the coordinates and finally the encoding.
     */
    public function testOrmUpdates(): void
    {
        $entity = new SqlServerSpatialEntity();
        $this->getEntityManager()->persist($entity);
        $entity = $this->flushAndReload($entity);
        foreach ([
            [new PointImmutable(2, 48), self::geography('POINT (2 48)', 4326), ['POINT (2 48)', 'POINT (2 48)']],
            [new PointImmutable(2, 48, 2154), self::geography('POINT (2 48)', 4269), ['POINT (2 48)', 'POINT (2 48)']],
            [new PointImmutable(700000, 6600000, 2154), self::geography('POINT (3 49)', 4269), ['POINT (700000 6600000)', 'POINT (3 49)']],
            [self::geometry('MULTIPOINT (EMPTY, (2 48))', 0), self::geography('POINT Z EMPTY', 4269), ['MULTIPOINT (EMPTY, (2 48))', 'POINT EMPTY']],
            [self::geometry('LINESTRING EMPTY', 0), self::geography('MULTIPOINT M (EMPTY, (2 48 59))', 4269), ['LINESTRING EMPTY', 'MULTIPOINT (EMPTY, (2 48 NULL 59))']],
            [null, null, [null, null]],
        ] as [$planar, $geodetic, $texts]) {
            $entity->planar = $planar;
            $entity->geodetic = $geodetic;
            $entity = $this->flushAndReload($entity);
            static::assertSame($texts, self::getConnection()->fetchNumeric(
                'SELECT planar.AsTextZM(), geodetic.AsTextZM() FROM SqlServerSpatialEntity WHERE id = ?',
                [$entity->getId()],
            ));
        }
    }

    /**
     * Exercise both DBAL SQL wrappers and one actual prepared statement across all routes.
     *
     * @param string $name   registered type
     * @param string $column mapped column
     * @param int    $srid   second spatial reference
     */
    #[DataProvider('families')]
    public function testPreparedStatement(string $name, string $column, int $srid): void
    {
        $type = Type::getType($name);
        static::assertInstanceOf(AbstractSpatialType::class, $type);
        $platform = $this->getPlatform();
        $write = $type->convertToDatabaseValueSql('?', $platform);
        $read = $type->convertToPhpValueSql($column, $platform);
        static::assertSame(1, mb_substr_count($write, '?'));
        $connection = self::getConnection();
        $connection->executeStatement("INSERT INTO SqlServerSpatialEntity ({$column}) VALUES ({$write})", [null], [$type]);
        static::assertNull($connection->fetchOne("SELECT {$read} FROM SqlServerSpatialEntity"));
        $statement = $connection->prepare("UPDATE SqlServerSpatialEntity SET {$column} = {$write}");
        $empty = str_repeat('EMPTY, ', 1200);
        $points = implode(', ', array_map(static fn (int $i): string => sprintf('(%d %d)', $i % 100, intdiv($i, 100)), range(0, 599)));
        $decoder = new EwktDecoderStrategy(['mode' => 'geometry' === $name ? SpatialModelEnum::GEOMETRY : SpatialModelEnum::GEOGRAPHY]);
        $values = [
            $decoder->decode('SRID=4326;POINT (2 48)'),
            null,
            $decoder->decode("SRID={$srid};MULTIPOINT (".$empty.'EMPTY)'),
            $decoder->decode("SRID={$srid};MULTIPOINT ({$points})"),
            $decoder->decode("SRID=4326;MULTIPOINT ({$empty}{$points})"),
            null,
        ];
        foreach ($values as $value) {
            $statement->bindValue(1, $value, $type);
            $statement->executeStatement();
            $bytes = $connection->fetchOne("SELECT {$read} FROM SqlServerSpatialEntity");
            if (null !== $bytes && !is_resource($bytes)) {
                static::assertIsString($bytes);
            }
            static::assertEquals($value, $type->convertToPHPValue($bytes, $platform));
        }
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function families(): iterable
    {
        yield 'Geometry' => ['geometry', 'planar', 2154];

        yield 'Geography' => ['geography', 'geodetic', 4269];
    }

    /**
     * Reject existing invalid or unsupported native rows during hydration.
     *
     * @param string $name   SQL Server family
     * @param string $column mapped column
     * @param string $wkt    invalid or V2 input
     */
    #[DataProvider('rejectedValues')]
    public function testRejectedReads(string $name, string $column, string $wkt): void
    {
        $connection = self::getConnection();
        $connection->executeStatement("INSERT INTO SqlServerSpatialEntity ({$column}) VALUES ({$name}::STGeomFromText(?, 4326))", [$wkt]);
        $id = $connection->fetchOne('SELECT id FROM SqlServerSpatialEntity');
        static::assertIsNumeric($id);
        $this->expectException(InvalidArgumentException::class);
        $this->reload((int) $id);
    }

    /**
     * Check both failed INSERT and failed UPDATE without relying on a rollback.
     *
     * @param string $name   registered type
     * @param string $column target column
     * @param string $wkt    invalid or V2 input
     */
    #[DataProvider('rejectedValues')]
    public function testRejectedWrites(string $name, string $column, string $wkt): void
    {
        $type = Type::getType($name);
        $value = 'geometry' === $name ? self::geometry($wkt, 4326) : self::geography($wkt, 4326);
        $write = $type->convertToDatabaseValueSql('?', $this->getPlatform());
        $connection = self::getConnection();
        $connection->executeStatement("INSERT INTO SqlServerSpatialEntity ({$column}) VALUES ({$name}::Point(1, 1, 4326))");
        foreach (["INSERT INTO SqlServerSpatialEntity ({$column}) VALUES ({$write})", "UPDATE SqlServerSpatialEntity SET {$column} = {$write}"] as $sql) {
            try {
                $connection->executeStatement($sql, [$value], [$type]);
                static::fail('SQL Server accepted an unsupported value.');
            } catch (DriverException $exception) {
                static::assertStringContainsString('24114', $exception->getMessage());
                static::assertSame(['POINT (1 1)'], $connection->fetchFirstColumn("SELECT {$column}.AsTextZM() FROM SqlServerSpatialEntity"));
            }
        }
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function rejectedValues(): iterable
    {
        yield 'overlapping edges' => ['geometry', 'planar', 'LINESTRING (0 0, 3 0, 2 0)'];

        yield 'geographic complement' => ['geography', 'geodetic', 'POLYGON ((2 48, 2 50, 4 50, 4 48, 2 48))'];

        yield 'near antipodes' => ['geography', 'geodetic', 'LINESTRING (0 0, 179.99999 0)'];
    }

    /**
     * Compare the binary64 sign after WKB storage and native hydration. Only the
     * text constructor may lose the sign of a negative zero.
     */
    public function testSignedZero(): void
    {
        $entity = new SqlServerSpatialEntity();
        $entity->planar = new PointImmutable(-0.0, 48, 0);
        $entity->geodetic = self::geography('POINT (-0.0 48)', 4326);
        $this->getEntityManager()->persist($entity);
        $entity = $this->flushAndReload($entity);
        foreach ([$entity->planar, $entity->geodetic] as $point) {
            static::assertInstanceOf(PointInterface::class, $point);
            static::assertSame(pack('E', -0.0), pack('E', $point->getX()));
        }

        $entity->planar = self::geometry('MULTIPOINT (EMPTY, (-0.0 48))', 0);
        $entity->geodetic = self::geography('MULTIPOINT (EMPTY, (-0.0 48))', 4326);
        $entity = $this->flushAndReload($entity);
        foreach ([$entity->planar, $entity->geodetic] as $multiPoint) {
            static::assertInstanceOf(MultiPointInterface::class, $multiPoint);
            static::assertContains(pack('E', $multiPoint->getPoints()[1]->getX()), [pack('E', -0.0), pack('E', 0.0)]);
        }
    }

    /**
     * An SRID inside the numeric bounds may still be absent from the Geography catalog.
     */
    public function testUnknownGeographySrid(): void
    {
        $type = Type::getType('geography');
        $write = $type->convertToDatabaseValueSql('?', $this->getPlatform());
        $connection = self::getConnection();

        try {
            $connection->executeStatement(
                "INSERT INTO SqlServerSpatialEntity (geodetic) VALUES ({$write})",
                [self::geography('POINT (2 48)', 4125)],
                [$type],
            );
            static::fail('SQL Server accepted an unsupported Geography SRID.');
        } catch (DriverException $exception) {
            static::assertStringContainsString('24204', $exception->getMessage());
            static::assertSame([], $connection->fetchFirstColumn('SELECT id FROM SqlServerSpatialEntity'));
        }
    }

    /**
     * Compare server-side metadata and typed accessors before fetching a fresh object.
     *
     * @param SqlServerSpatialEntity $entity managed row
     */
    private function flushAndReload(SqlServerSpatialEntity $entity): SqlServerSpatialEntity
    {
        $this->getEntityManager()->flush();
        foreach (['planar' => $entity->planar, 'geodetic' => $entity->geodetic] as $column => $value) {
            $row = self::getConnection()->fetchNumeric(
                "SELECT {$column}.STSrid, {$column}.STIsValid(), {$column}.STGeometryType(), {$column}.STNumPoints(),
                    SUBSTRING(CAST({$column} AS varbinary(max)), 5, 1) FROM SqlServerSpatialEntity WHERE id = ?",
                [$entity->getId()],
            );
            static::assertIsArray($row);
            if (null === $value) {
                static::assertSame([null, null, null, null, null], $row);

                continue;
            }

            static::assertIsNumeric($row[0]);
            static::assertSame($value->getSrid(), (int) $row[0]);
            static::assertContains($row[1], [1, '1', true]);
            static::assertIsString($row[2]);
            static::assertSame(mb_strtoupper($value->getType()->value), mb_strtoupper($row[2]));
            static::assertIsNumeric($row[3]);
            static::assertSame("\x01", $row[4]);
        }

        $loaded = $this->reload($entity->getId());
        static::assertEquals($entity->planar, $loaded->planar);
        static::assertEquals($entity->geodetic, $loaded->geodetic);

        return $loaded;
    }

    /**
     * Clear managed state before retrieving the same record.
     *
     * @param int $id generated identifier
     */
    private function reload(int $id): SqlServerSpatialEntity
    {
        $manager = $this->getEntityManager();
        $manager->clear();
        $entity = $manager->find(SqlServerSpatialEntity::class, $id);
        static::assertInstanceOf(SqlServerSpatialEntity::class, $entity);

        return $entity;
    }
}
