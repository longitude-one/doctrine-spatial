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

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use LongitudeOne\Spatial\DBAL\Platform\PlatformInterface;
use LongitudeOne\Spatial\DBAL\Platform\PostgreSql;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\DBAL\Types\GeographyType;
use LongitudeOne\Spatial\DBAL\Types\Geometry\PointType;
use LongitudeOne\Spatial\DBAL\Types\GeometryType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Exception\UnsupportedTypeException;
use LongitudeOne\SpatialCore\Enum\SpatialModelEnum;
use LongitudeOne\SpatialDecoder\Strategy\EwktDecoderStrategy;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PointImmutable as GeographyPoint;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Test invalid values at the PostGIS Doctrine mapping boundary.
 *
 * @internal
 */
#[CoversClass(AbstractSpatialType::class)]
#[CoversClass(PostgreSql::class)]
#[Group('php')]
final class PostGisSpatialProfileTest extends TestCase
{
    /**
     * Bind the default Geography SRID without modifying the caller's point.
     */
    public function testEncodeDefaultGeographySrid(): void
    {
        $point = new GeographyPoint(2, 48);
        $encoded = (new GeographyType())->convertToDatabaseValue($point, new PostgreSQLPlatform());

        self::assertSame('SRID=4326;POINT (2 48)', $encoded);
        self::assertSame(0, $point->getSrid());
    }

    /**
     * Decode the raw EWKB stream returned by drivers for a binary column.
     */
    public function testReadBinaryStream(): void
    {
        $resource = fopen('php://temp', 'r+');
        self::assertIsResource($resource);
        fwrite($resource, pack('CVVee', 1, 0x20000001, 3857, 12.0, 345.0));
        rewind($resource);

        try {
            self::assertEquals(new PointImmutable(12, 345, 3857), (new PointType())->convertToPHPValue($resource, new PostgreSQLPlatform()));
        } finally {
            fclose($resource);
        }
    }

    /**
     * Reject missing binary data before dispatching to a decoder.
     */
    public function testRejectEmptyProjection(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Expected a non-empty PostGIS projection.');

        (new PointType())->convertToPHPValue('', new PostgreSQLPlatform());
    }

    /**
     * Reject Spatial Types values that do not match the mapping.
     *
     * @param string $kind    spatial fixture selector
     * @param string $message expected diagnostic
     */
    #[DataProvider('incompatibleValueProvider')]
    public function testRejectIncompatibleWrite(string $kind, string $message): void
    {
        $value = 'geography' === $kind
            ? new GeographyPoint(2, 48, 4326)
            : (new EwktDecoderStrategy())->decode('LINESTRING(2 48,3 49)');
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage($message);

        (new PointType())->convertToDatabaseValue($value, new PostgreSQLPlatform());
    }

    /** @return iterable<string, array{string, string}> */
    public static function incompatibleValueProvider(): iterable
    {
        yield 'wrong family' => ['geography', 'Expected a PostGIS Geometry value.'];

        yield 'wrong subtype' => ['linestring', 'Expected a PostGIS point value, received LineString.'];
    }

    /**
     * The generic Geography mapping keeps the existing set of supported shapes.
     */
    public function testRejectUnsupportedGeographyShape(): void
    {
        $decoder = new EwktDecoderStrategy(['mode' => SpatialModelEnum::GEOGRAPHY]);
        $value = $decoder->decode('MULTIPOINT(2 48,3 49)');
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Unsupported PostGIS Geography type MultiPoint.');

        (new GeographyType())->convertToDatabaseValue($value, new PostgreSQLPlatform());
    }

    /**
     * Do not enable a shape solely because the PostGIS encoder can serialize it.
     */
    public function testRejectUnsupportedGeometryShape(): void
    {
        $value = (new EwktDecoderStrategy())->decode('CIRCULARSTRING(2 48,3 49,4 48)');
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Unsupported PostGIS Geometry type CircularString.');

        (new GeometryType())->convertToDatabaseValue($value, new PostgreSQLPlatform());
    }

    /**
     * Keep rejecting types whose declared platform support excludes PostGIS.
     */
    public function testRejectUnsupportedMapping(): void
    {
        $type = new class extends AbstractSpatialType {
            /**
             * @return class-string<PlatformInterface>[]
             */
            protected function getSupportedPlatforms(): array
            {
                return [];
            }
        };
        $this->expectException(UnsupportedTypeException::class);

        $type->convertToDatabaseValue(new PointImmutable(2, 48), new PostgreSQLPlatform());
    }
}
