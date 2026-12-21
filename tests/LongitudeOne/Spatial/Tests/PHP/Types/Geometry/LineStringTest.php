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

namespace LongitudeOne\Spatial\Tests\PHP\Types\Geometry;

use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\PHP\Types\Geometry\LineString;
use LongitudeOne\Spatial\PHP\Types\Geometry\Point;
use LongitudeOne\Spatial\Tests\Helper\LineStringHelperTrait;
use LongitudeOne\Spatial\Tests\Helper\PointHelperTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * LineString object tests.
 *
 * @internal
 */
#[CoversClass(LineString::class)]
#[Group('php')]
class LineStringTest extends TestCase
{
    use LineStringHelperTrait;
    use PointHelperTrait;

    /**
     * Test LineString bad parameter.
     */
    public function testBadLineString(): void
    {
        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessage('Invalid LineString Point value of type "integer"');

        new LineString([1, 2, 3, 4]);
    }

    /**
     * Test an empty line string.
     */
    public function testEmptyLineString(): void
    {
        $lineString = $this->createEmptyLineString();

        static::assertEmpty($lineString->getPoints());
    }

    /**
     * Test isClosed method.
     *
     * @see https://github.com/longitude-one/doctrine-spatial/issues/88
     */
    public function testIsClosedIssue88(): void
    {
        $lineString = new LineString([
            new Point(0, 0),
            new Point(1, 0),
            new Point(1, 1),
            new Point(0, 1),
            new Point(0, 0),
        ]);

        static::assertTrue($lineString->isClosed());

        $lineString = new LineString([
            new Point(0, 0),
            new Point(1, 0),
            new Point(1, 1),
            new Point(0, 1),
        ]);

        static::assertFalse($lineString->isClosed());

        $lineString = new LineString([]);
        static::assertFalse($lineString->isClosed());

        $lineString = new LineString([
            new Point(0, 0),
        ]);
        static::assertFalse($lineString->isClosed());
    }

    /**
     * Test to convert line string to json.
     */
    public function testJson(): void
    {
        $expected = '{"type":"LineString","coordinates":[[0,0],[1,0],[1,1],[0,1],[0,0]],"srid":null}';
        $lineString = $this->createRingLineString();
        static::assertEquals($expected, $lineString->toJson());

        $expected = '{"type":"LineString","coordinates":[[0,0],[1,0],[1,1],[0,1],[0,0]],"srid":4326}';
        $lineString->setSrid(4326);
        static::assertEquals($expected, $lineString->toJson());
        static::assertEquals($expected, json_encode($lineString));
    }

    /**
     * Test to get last point.
     */
    public function testLineStringFromArraysGetLastPoint(): void
    {
        $expected = static::createPointE();
        $lineString = $this->createStraightLineString();
        $actual = $lineString->getPoint(-1);

        static::assertEquals($expected, $actual);
    }

    /**
     * Test to get all points of a line string.
     */
    public function testLineStringFromArraysGetPoints(): void
    {
        $expected = [
            static::createPointOrigin(),
            static::createPointB(),
            static::createPointE(),
        ];
        $lineString = $this->createStraightLineString();
        $actual = $lineString->getPoints();

        static::assertCount(3, $actual);
        static::assertEquals($expected, $actual);
    }

    /**
     * Test to get second point of a linestring.
     */
    public function testLineStringFromArraysGetSinglePoint(): void
    {
        $expected = static::createPointB();
        $lineString = $this->createStraightLineString();
        $actual = $lineString->getPoint(1);

        static::assertEquals($expected, $actual);
    }

    /**
     * Test to verify that a line is closed.
     */
    public function testLineStringFromArraysIsClosed(): void
    {
        $lineString = $this->createRingLineString();

        static::assertTrue($lineString->isClosed());
    }

    /**
     * Test to verify that a line is opened.
     */
    public function testLineStringFromArraysIsOpen(): void
    {
        $lineString = $this->createStraightLineString();

        static::assertFalse($lineString->isClosed());
    }

    /**
     * Test to convert line to string.
     */
    public function testLineStringFromArraysToString(): void
    {
        $expected = '0 0,1 0,1 1,0 1,0 0';
        $lineString = $this->createRingLineString();

        static::assertSame($expected, (string) $lineString);
    }

    /**
     * Test that numeric string coordinates are converted to numbers.
     */
    public function testLineStringFromNumericStringsToArray(): void
    {
        // @phpstan-ignore argument.type
        $lineString = new LineString([
            ['1.5', '2.5'],
            ['3', '4'],
            [5, 6.25],
        ]);

        static::assertSame(
            [[1.5, 2.5], [3, 4], [5, 6.25]],
            $lineString->toArray()
        );
    }

    /**
     * Test to convert line to array.
     */
    public function testLineStringFromObjectsToArray(): void
    {
        $expected = [
            ['0', '0'],
            ['2', '2'],
            ['5', '5'],
        ];
        $lineString = $this->createStraightLineString();

        static::assertCount(3, $lineString->getPoints());
        static::assertEquals($expected, $lineString->toArray());
    }

    /**
     * Test that a negative zero coordinate retains its sign.
     */
    public function testLineStringPreservesNegativeZeroCoordinate(): void
    {
        $lineString = new LineString([[-0.0, 1.0], [2, 3]]);
        $coordinate = $lineString->toArray()[0][0];

        static::assertSame(-INF, fdiv(1.0, $coordinate));
    }
}
