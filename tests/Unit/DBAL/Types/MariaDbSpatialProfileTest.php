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

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use LongitudeOne\Spatial\DBAL\Platform\Internal\MariaDbValueCodec;
use LongitudeOne\Spatial\DBAL\Platform\MariaDB;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\DBAL\Types\Geometry\PointType;
use LongitudeOne\Spatial\DBAL\Types\GeometryType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\PHP\Types\Geometry\Point as LegacyPoint;
use LongitudeOne\SpatialEncoder\Exception\UnsupportedDimensionException;
use LongitudeOne\SpatialEncoder\Exception\UnsupportedSpatialTypeException;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PointImmutable as GeographyPoint;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\CircularStringImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\LineStringImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension3m\Geometry\PointImmutable as PointM;
use LongitudeOne\SpatialTypes\Types\Dimension3z\Geometry\PointImmutable as PointZ;
use LongitudeOne\SpatialTypes\Types\Dimension4zm\Geometry\PointImmutable as PointZM;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The MariaDB XY profile and its compatibility with legacy DBAL values.
 *
 * @internal
 */
#[CoversClass(AbstractSpatialType::class)]
#[CoversClass(MariaDB::class)]
#[CoversClass(MariaDbValueCodec::class)]
#[Group('php')]
class MariaDbSpatialProfileTest extends TestCase
{
    /**
     * Require a Geography mapping for a Spatial Types Geography object.
     */
    public function testGeometryMappingRejectsGeographyValue(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('must match the mapped MariaDB family');

        (new GeometryType())->convertToDatabaseValue(new GeographyPoint(2, 48, 4326), new MariaDBPlatform());
    }

    /**
     * Reject an invalid hexadecimal result before passing it to the decoder.
     */
    public function testInvalidProjectionIsRejected(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid hexadecimal MariaDB geometry');

        (new GeometryType())->convertToPHPValue('0xzz', new MariaDBPlatform());
    }

    /**
     * Continue accepting standard WKT and WKB projections from existing queries.
     *
     * @param string $projection the legacy query result
     */
    #[DataProvider('legacyProjectionProvider')]
    public function testLegacyProjectionHydratesLegacyPoint(string $projection): void
    {
        $result = (new PointType())->convertToPHPValue($projection, new MariaDBPlatform());

        static::assertEquals(new LegacyPoint(2, 48), $result);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function legacyProjectionProvider(): iterable
    {
        yield 'WKT' => ['POINT(2 48)'];

        yield 'WKB' => [pack('CVee', 1, 1, 2.0, 48.0)];
    }

    /**
     * Legacy point writes still store a zero SRID and hydrate as a Spatial Types point.
     */
    public function testLegacyWriteRoundTripKeepsSridZero(): void
    {
        $type = new PointType();
        $platform = new MariaDBPlatform();
        $hex = $type->convertToDatabaseValue(new LegacyPoint(2, 48, 4326), $platform);

        static::assertSame('00000000010100000000000000000000400000000000004840', $hex);
        static::assertEquals(new PointImmutable(2, 48, 0), $type->convertToPHPValue('0x'.$hex, $platform));
    }

    /**
     * Reject a Spatial Types value whose type differs from the dedicated mapping.
     */
    public function testPointMappingRejectsLineString(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Expected a MariaDB point value');

        (new PointType())->convertToDatabaseValue(
            new LineStringImmutable([[2, 48], [3, 49]], 4326),
            new MariaDBPlatform(),
        );
    }

    /**
     * @param SpatialInterface $value     value outside the profile
     * @param string           $exception expected conversion exception
     *
     * @phpstan-param class-string<\Throwable> $exception
     */
    #[DataProvider('unsupportedValueProvider')]
    public function testUnsupportedMariaDbValue(SpatialInterface $value, string $exception): void
    {
        $this->expectException($exception);

        (new GeometryType())->convertToDatabaseValue($value, new MariaDBPlatform());
    }

    /**
     * @return iterable<string, array{SpatialInterface, class-string<\Throwable>}>
     */
    public static function unsupportedValueProvider(): iterable
    {
        yield 'XYZ' => [new PointZ(2, 48, 3, 4326), UnsupportedDimensionException::class];

        yield 'XYM' => [new PointM(2, 48, 3, 4326), UnsupportedDimensionException::class];

        yield 'XYZM' => [new PointZM(2, 48, 3, 4, 4326), UnsupportedDimensionException::class];

        yield 'CircularString' => [
            new CircularStringImmutable([[2, 48], [3, 49], [4, 48]], 4326),
            UnsupportedSpatialTypeException::class,
        ];

        yield 'empty Point' => [new PointImmutable(srid: 4326), InvalidValueException::class];

        yield 'empty LineString' => [new LineStringImmutable([], 4326), InvalidValueException::class];
    }
}
