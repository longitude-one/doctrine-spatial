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

namespace LongitudeOne\Spatial\Tests\Unit\DBAL\Types;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use LongitudeOne\Spatial\DBAL\Platform\Internal\SqlServerValueCodec;
use LongitudeOne\Spatial\DBAL\Platform\Internal\SqlServerWriteParameter;
use LongitudeOne\Spatial\DBAL\Platform\SqlServer;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\DBAL\Types\Geography\LineStringType as GeographyLineStringType;
use LongitudeOne\Spatial\DBAL\Types\Geography\PointType as GeographyPointType;
use LongitudeOne\Spatial\DBAL\Types\Geography\PolygonType as GeographyPolygonType;
use LongitudeOne\Spatial\DBAL\Types\GeographyType;
use LongitudeOne\Spatial\DBAL\Types\Geometry\LineStringType;
use LongitudeOne\Spatial\DBAL\Types\Geometry\PointType;
use LongitudeOne\Spatial\DBAL\Types\GeometryType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\PHP\Types\Geography\Point as LegacyGeographyPoint;
use LongitudeOne\Spatial\PHP\Types\Geometry;
use LongitudeOne\Spatial\PHP\Types\SpatialInterface as LegacyValue;
use LongitudeOne\SpatialDecoder\Exception\InvalidArgumentException;
use LongitudeOne\SpatialDecoder\Strategy\EwktDecoderStrategy;
use LongitudeOne\SpatialTypes\Builder\SpatialBuilder;
use LongitudeOne\SpatialTypes\Interfaces\CollectionInterface;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PointImmutable as GeographyPoint;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension3z\Geometry\PointImmutable as PointZ;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * SQL Server mapping, driver transport and whole-value format selection.
 *
 * @internal
 */
#[CoversClass(AbstractSpatialType::class)]
#[CoversClass(SqlServer::class)]
#[CoversClass(SqlServerValueCodec::class)]
#[CoversClass(SqlServerWriteParameter::class)]
#[Group('php')]
class SqlServerSpatialProfileTest extends TestCase
{
    /**
     * @param AbstractSpatialType $type   Doctrine mapping
     * @param string              $family SQL Server column type
     */
    #[DataProvider('mappings')]
    public function testBinding(AbstractSpatialType $type, string $family): void
    {
        $platform = new SQLServerPlatform();
        static::assertSame(mb_strtoupper($family), $type->getSqlDeclaration([], $platform));
        static::assertSame(ParameterType::STRING, $type->getBindingType());
        static::assertNull($type->convertToDatabaseValue(null, $platform));
        static::assertNull($type->convertToPHPValue(null, $platform));
        static::assertSame('CAST(p.location AS varbinary(max))', $type->convertToPhpValueSql('p.location', $platform));

        $sql = $type->convertToDatabaseValueSql('?', $platform);
        static::assertSame(1, mb_substr_count($sql, '?'));
        static::assertStringContainsString("CAST(CONVERT(varbinary(max), payload, 2) AS {$family})", $sql);
        static::assertStringContainsString($family.'::STGeomFromText(payload, srid)', $sql);
        static::assertStringContainsString($family.'::STGeomFromWKB(CONVERT(varbinary(max), payload, 2), srid)', $sql);
    }

    /**
     * @return iterable<string, array{AbstractSpatialType, string}>
     */
    public static function mappings(): iterable
    {
        yield 'Geometry' => [new GeometryType(), 'geometry'];

        yield 'Point' => [new PointType(), 'geometry'];

        yield 'Geography' => [new GeographyType(), 'geography'];

        yield 'Geography Point' => [new GeographyPointType(), 'geography'];

        yield 'Geography LineString' => [new GeographyLineStringType(), 'geography'];

        yield 'Geography Polygon' => [new GeographyPolygonType(), 'geography'];
    }

    /**
     * A custom collection can contain a cycle, unlike the built-in Spatial Types collections.
     */
    public function testCycle(): void
    {
        $cycle = static::createStub(CollectionInterface::class);
        $collection = SpatialBuilder::create()->createCollection();
        $cycle->method('getFamily')->willReturn($collection->getFamily());
        $cycle->method('getType')->willReturn($collection->getType());
        $cycle->method('getDimension')->willReturn($collection->getDimension());
        $cycle->method('getSrid')->willReturn(0);
        $cycle->method('getElements')->willReturn([$cycle]);
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('cannot contain itself');

        (new GeometryType())->convertToDatabaseValue($cycle, new SQLServerPlatform());
    }

    /**
     * @param string $wkt      shape without an SRID prefix
     * @param string $expected complete private parameter
     */
    #[DataProvider('formats')]
    public function testFormat(string $wkt, string $expected): void
    {
        $shape = (new EwktDecoderStrategy())->decode('SRID=4326;'.$wkt);
        static::assertSame($expected, (new GeometryType())->convertToDatabaseValue($shape, new SQLServerPlatform()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function formats(): iterable
    {
        yield 'entirely empty' => [
            'GEOMETRYCOLLECTION(POINT EMPTY, LINESTRING EMPTY)',
            'N;e61000000104000000000000000003000000ffffffffffffffff0700000000ffffffff0100000000ffffffff02',
        ];

        yield 'mixed XYM' => ['MULTIPOINT M (EMPTY, (2 48 59))', 'T4326;MULTIPOINT (EMPTY, (2 48 NULL 59))'];

        yield 'nested Point' => [
            'GEOMETRYCOLLECTION(POINT(2 48), GEOMETRYCOLLECTION(POINT EMPTY))',
            'T4326;GEOMETRYCOLLECTION (POINT (2 48), GEOMETRYCOLLECTION (POINT EMPTY))',
        ];

        yield 'empty members without Point' => [
            'GEOMETRYCOLLECTION(POINT(2 48), POLYGON EMPTY, MULTIPOINT EMPTY)',
            'B4326;010700000003000000010100000000000000000000400000000000004840010300000000000000010400000000000000',
        ];
    }

    /**
     * @param AbstractSpatialType $type  Doctrine mapping
     * @param SpatialInterface    $value incompatible value
     */
    #[DataProvider('invalidValues')]
    public function testInvalidValue(AbstractSpatialType $type, SpatialInterface $value): void
    {
        $this->expectException(InvalidValueException::class);

        $type->convertToDatabaseValue($value, new SQLServerPlatform());
    }

    /**
     * @return iterable<string, array{AbstractSpatialType, SpatialInterface}>
     */
    public static function invalidValues(): iterable
    {
        $builder = SpatialBuilder::create();

        yield 'mapping family' => [new GeometryType(), new GeographyPoint(2, 48, 4326)];

        yield 'mapping type' => [new LineStringType(), new PointImmutable(2, 48)];

        yield 'negative SRID' => [new GeometryType(), new PointImmutable(2, 48, -1)];

        yield 'too large SRID' => [new GeometryType(), new PointImmutable(2, 48, 1000000)];

        yield 'omitted Geography SRID' => [new GeographyType(), new GeographyPoint(2, 48)];

        yield 'zero Geography SRID' => [new GeographyType(), new GeographyPoint(2, 48, 0)];

        yield 'projected Geography SRID' => [new GeographyType(), new GeographyPoint(2, 48, 2154)];

        yield 'missing Z' => [new GeometryType(), new PointZ(2, 48, null)];

        yield 'inexact integer' => [new GeometryType(), new PointImmutable(9007199254740993, 48)];

        yield 'empty vertex' => [new GeometryType(), $builder->createLineString([$builder->point(), $builder->point(2, 48)])];

        yield 'nested SRID' => [new GeometryType(), $builder->createCollection([new PointImmutable(2, 48, 4326)])];

        yield 'curve' => [new GeometryType(), $builder->createCircularString([[0, 0], [1, 1], [2, 0]])];
    }

    /**
     * A legacy Geography value also needs an explicit supported SRID.
     */
    public function testLegacyGeography(): void
    {
        $type = new GeographyType();
        $platform = new SQLServerPlatform();
        static::assertSame('B4269;010100000000000000000000400000000000004840', $type->convertToDatabaseValue(new LegacyGeographyPoint(2, 48, 4269), $platform));
        $this->expectException(InvalidValueException::class);
        $type->convertToDatabaseValue(new LegacyGeographyPoint(2, 48), $platform);
    }

    /**
     * @param LegacyValue $value legacy XY object
     */
    #[DataProvider('legacyShapes')]
    public function testLegacyWrites(LegacyValue $value): void
    {
        $parameter = (new GeometryType())->convertToDatabaseValue($value, new SQLServerPlatform());
        static::assertNotNull($parameter);
        static::assertStringStartsWith('B2154;', $parameter);
    }

    /**
     * @return iterable<string, array{LegacyValue}>
     */
    public static function legacyShapes(): iterable
    {
        $ring = [[0, 0], [1, 0], [0, 1], [0, 0]];

        yield 'Point' => [new Geometry\Point(1, 2, 2154)];

        yield 'LineString' => [new Geometry\LineString($ring, 2154)];

        yield 'Polygon' => [new Geometry\Polygon([$ring], 2154)];

        yield 'MultiPoint' => [new Geometry\MultiPoint($ring, 2154)];

        yield 'MultiLineString' => [new Geometry\MultiLineString([$ring], 2154)];

        yield 'MultiPolygon' => [new Geometry\MultiPolygon([[$ring]], 2154)];
    }

    /**
     * The little-endian SRID 30768 starts with the ASCII bytes "0x".
     */
    public function testNativeDriverValues(): void
    {
        $type = new PointType();
        $platform = new SQLServerPlatform();
        $native = pack('VCCee', 30768, 1, 12, -0.0, 48);
        $stream = fopen('php://memory', 'r+b');
        static::assertIsResource($stream);
        fwrite($stream, $native);
        rewind($stream);

        try {
            foreach ([$stream, $native] as $input) {
                $point = $type->convertToPHPValue($input, $platform);
                static::assertInstanceOf(PointImmutable::class, $point);
                static::assertSame(30768, $point->getSrid());
                static::assertSame(pack('E', -0.0), pack('E', $point->getX()));
                static::assertSame(48.0, $point->getY());
            }
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param string $projection driver bytes
     * @param string $exception  expected failure
     *
     * @phpstan-param class-string<\Throwable> $exception
     */
    #[DataProvider('invalidProjections')]
    public function testRejectedProjection(string $projection, string $exception): void
    {
        $this->expectException($exception);

        (new LineStringType())->convertToPHPValue($projection, new SQLServerPlatform());
    }

    /**
     * @return iterable<string, array{string, class-string<\Throwable>}>
     */
    public static function invalidProjections(): iterable
    {
        $point = pack('VCCee', 4326, 1, 12, 2, 48);

        yield 'empty buffer' => ['', InvalidValueException::class];

        yield 'hex' => ['0x'.bin2hex($point), InvalidArgumentException::class];

        yield 'wrong mapped type' => [$point, InvalidValueException::class];

        yield 'truncated' => [mb_substr($point, 0, -1), InvalidArgumentException::class];
    }

    /**
     * A custom legacy shape must not fall through to a text or NULL parameter.
     */
    public function testUnsupportedLegacyType(): void
    {
        $shape = static::createStub(LegacyValue::class);
        $shape->method('getType')->willReturn('CircularString');
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Unsupported legacy SQL Server spatial type');

        (new GeometryType())->convertToDatabaseValue($shape, new SQLServerPlatform());
    }
}
