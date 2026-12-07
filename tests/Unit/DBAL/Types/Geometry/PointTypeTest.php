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
use LongitudeOne\Spatial\PHP\Types\SpatialInterface;
use LongitudeOne\SpatialEncoder\Strategy\MySQLBinaryStrategy;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\LineStringImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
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
     * The point type rejects a malformed hexadecimal MySQL projection.
     *
     * @throws UnsupportedPlatformException the expected exception
     */
    public function testRejectsMalformedMySqlPointProjection(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Invalid hexadecimal MySQL point.');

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
        $this->expectExceptionMessageIsOrContains('Expected a non-empty XY point in the MySQL column.');

        $this->type->convertToPHPValue($projection, new MySQLPlatform());
    }

    /**
     * A Spatial Types point on this MySQL path must provide a nonzero SRID.
     *
     * @throws InvalidValueException the expected exception
     */
    public function testRejectsSpatialTypesPointWithDefaultSridOnMySql(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Expected a non-empty Spatial Types XY Geometry Point with an explicit SRID.');

        $this->type->convertToDatabaseValue(new PointImmutable(2, 48), new MySQLPlatform());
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
        static::assertSame(SpatialInterface::GEOMETRY, $this->type->getTypeFamily());
    }
}
