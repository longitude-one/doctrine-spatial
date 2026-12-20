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

namespace LongitudeOne\Spatial\Tests\Unit\DBAL\Types\Geometry;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use LongitudeOne\Spatial\DBAL\Platform\MySql;
use LongitudeOne\Spatial\DBAL\Platform\PostgreSql;
use LongitudeOne\Spatial\DBAL\Types\Geometry\PointType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Exception\UnsupportedPlatformException;
use LongitudeOne\SpatialCore\Enum\SpatialModelEnum;
use LongitudeOne\SpatialEncoder\Exception\UnsupportedDimensionException;
use LongitudeOne\SpatialEncoder\Strategy\MySQLBinaryStrategy;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PointImmutable as GeographyPoint;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\LineStringImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable as Point;
use LongitudeOne\SpatialTypes\Types\Dimension2\Point as MutablePoint;
use LongitudeOne\SpatialTypes\Types\Dimension3z\Geometry\PointImmutable as PointZ;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for the geometric point type.
 *
 * @internal
 *
 * @covers \LongitudeOne\Spatial\DBAL\Types\Geometry\PointType
 */
#[Group('php')]
class PointTypeTest extends TestCase
{
    /**
     * Point type.
     */
    private PointType $type;

    /**
     * Set up the type for the test.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->type = new PointType();
    }

    /**
     * Tear down the type.
     */
    protected function tearDown(): void
    {
        unset($this->type);
        parent::tearDown();
    }

    /**
     * The MySQL point encoder accepts Geometry points.
     */
    public function testMySqlPointHelperRejectsGeographyPoint(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Expected a Spatial Types Geometry Point.');

        (new MySql())->encodePoint(new GeographyPoint(2.25, 48.5, 4326));
    }

    /**
     * Raw MySQL projections passed to the point helper must contain points.
     */
    public function testMySqlPointHelperRejectsLineStringProjection(): void
    {
        $line = new LineStringImmutable([[2, 48], [3, 49]], 4326);
        $projection = '0x'.bin2hex((new MySQLBinaryStrategy())->encode($line));

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Expected a non-empty XY point in the MySQL column.');

        (new MySql())->decodePoint($projection);
    }

    /**
     * The point helpers hydrate immutable points for default and explicit SRIDs.
     */
    public function testMySqlPointHelpersPreserveHydrationContract(): void
    {
        $platform = new MySql();
        $default = new Point(2.25, 48.5);
        $withSrid = new MutablePoint(2.25, 48.5, 4326);

        static::assertEquals($default, $platform->decodePoint('0x'.$platform->encodePoint($default)));
        static::assertEquals(
            new PointImmutable(2.25, 48.5, 4326),
            $platform->decodePoint('0x'.$platform->encodePoint($withSrid)),
        );
    }

    /**
     * The point type rejects a malformed hexadecimal MySQL projection.
     *
     * @throws UnsupportedPlatformException the expected exception
     */
    public function testRejectsMalformedMySqlPointProjection(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid hexadecimal MySQL geometry.');

        $this->type->convertToPHPValue('0xZZ', new MySQLPlatform());
    }

    /**
     * A valid MySQL geometry payload must still match the mapped point type.
     *
     * @throws InvalidValueException the expected exception
     */
    public function testRejectsNonPointMySqlProjection(): void
    {
        $line = new LineStringImmutable([new PointImmutable(2, 48, 4326), new PointImmutable(3, 49, 4326)], 4326);
        $projection = '0x'.bin2hex((new MySQLBinaryStrategy())->encode($line));

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Expected a MySQL point value');

        $this->type->convertToPHPValue($projection, new MySQLPlatform());
    }

    /**
     * A point with an extra ordinate must fail before binding on MySQL.
     */
    public function testRejectsSpatialTypesPointWithExtraOrdinateOnMySql(): void
    {
        $this->expectException(UnsupportedDimensionException::class);

        $this->type->convertToDatabaseValue(new PointZ(2, 48, 3, 4326), new MySQLPlatform());
    }

    /**
     * Does this type requires SQL comment hint?
     */
    public function testRequiresSqlCommentHint(): void
    {
        static::assertTrue($this->type->requiresSQLCommentHint(new MySQLPlatform()));
        static::assertTrue($this->type->requiresSQLCommentHint(new PostgreSQLPlatform()));
    }

    /**
     * Test each supported platform.
     */
    public function testSupportedPlatform(): void
    {
        static::assertTrue($this->type->supportsPlatform(new MySql()));
        static::assertTrue($this->type->supportsPlatform(new PostgreSql()));
    }

    /**
     * Test the family type.
     */
    public function testTypeFamily(): void
    {
        static::assertSame(SpatialModelEnum::GEOMETRY->value, $this->type->getTypeFamily());
    }
}
