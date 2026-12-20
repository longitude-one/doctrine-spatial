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

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\TypeNotRegistered;
use Doctrine\DBAL\Types\Type;
use LongitudeOne\Spatial\DBAL\Types\GeographyType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Tests\Fixtures\GeographyEntity;
use LongitudeOne\Spatial\Tests\PersistOrmTestCase;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\LineStringImmutable as LineString;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PointImmutable as Point;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PolygonImmutable as Polygon;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Doctrine GeographyType tests.
 *
 * @internal
 */
#[CoversClass(GeographyType::class)]
#[Group('geography')]
class GeographyTypeTest extends PersistOrmTestCase
{
    /**
     * Set up the geography type test.
     */
    protected function setUp(): void
    {
        $this->usesEntity(self::GEOGRAPHY_ENTITY);
        $this->supportsPlatform(PostgreSQLPlatform::class);

        parent::setUp();
    }

    /**
     * Test to store and retrieve a geography composed by a linestring.
     *
     * @throws InvalidValueException when geometries are not valid
     */
    public function testLineStringGeography(): void
    {
        $entity = new GeographyEntity();

        $entity->setGeography(new LineString([
            new Point(0, 0),
            new Point(1, 1),
        ]));
        $this->assertIsRetrievableById($this->getEntityManager(), $entity);
    }

    /**
     * Unit test the getName, getSQLType and getBindingType methods.
     *
     * @throws TypeNotRegistered It shall not happen
     */
    public function testName(): void
    {
        if (!Type::hasType('geography')) {
            Type::addType('geography', GeographyType::class);
        }

        $spatialInstance = new GeographyType();
        static::assertSame('geography', $spatialInstance->getName());
        static::assertSame(ParameterType::STRING, $spatialInstance->getBindingType());
        static::assertSame('Geography', $spatialInstance->getSQLType());
    }

    /**
     * Test to store and retrieve a null geography.
     */
    public function testNullGeography(): void
    {
        $entity = new GeographyEntity();
        $this->assertIsRetrievableById($this->getEntityManager(), $entity);
    }

    /**
     * Test to store and retrieve a geography composed by a single point.
     *
     * @throws InvalidValueException when geometries are not valid
     */
    public function testPointGeography(): void
    {
        $entity = new GeographyEntity();

        $entity->setGeography(new Point(1, 1));
        $this->assertIsRetrievableById($this->getEntityManager(), $entity);
    }

    /**
     * Test to store and retrieve a geography composed by a polygon.
     *
     * @throws InvalidValueException when geometries are not valid
     */
    public function testPolygonGeography(): void
    {
        $entity = new GeographyEntity();

        $rings = [
            new LineString([
                new Point(0, 0),
                new Point(10, 0),
                new Point(10, 10),
                new Point(0, 10),
                new Point(0, 0),
            ]),
        ];

        $entity->setGeography(new Polygon($rings));
        $this->assertIsRetrievableById($this->getEntityManager(), $entity);
    }
}
