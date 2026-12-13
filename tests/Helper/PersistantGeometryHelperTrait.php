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

namespace LongitudeOne\Spatial\Tests\Helper;

use Doctrine\ORM\EntityManagerInterface;
use LongitudeOne\Spatial\Tests\Fixtures\GeometryEntity;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\LineStringImmutable as LineString;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable as Point;

/**
 * GeometryHelperTrait Trait.
 *
 * This helper provides some methods to generate geometric entities.
 *
 * @see /docs/Test.rst
 *
 * @method EntityManagerInterface getEntityManager()
 */
trait PersistantGeometryHelperTrait
{
    /**
     * Create a geometric Point entity from an array of points.
     *
     * @param SpatialInterface $geometry object implementing Geometry interface
     */
    protected function persistGeometry(SpatialInterface $geometry): GeometryEntity
    {
        $entity = new GeometryEntity();
        $entity->setGeometry($geometry);
        $this->getEntityManager()->persist($entity);
        $this->getEntityManager()->flush();

        return $entity;
    }

    /**
     * Create a geometric point at A (1 1).
     *
     * @param null|int $srid Spatial Reference System Identifier
     */
    protected function persistGeometryA(?int $srid = null): GeometryEntity
    {
        return $this->persistGeometry(new Point(1, 1, $srid ?? 0));
    }

    /**
     * Create a geometric point E (5 5).
     *
     * @param null|int $srid Spatial Reference System Identifier
     */
    protected function persistGeometryE(?int $srid = null): GeometryEntity
    {
        return $this->persistGeometry(new Point(5, 5, $srid ?? 0));
    }

    /**
     * Create a geometric point at origin.
     *
     * @param null|int $srid Spatial Reference System Identifier
     */
    protected function persistGeometryO(?int $srid = null): GeometryEntity
    {
        return $this->persistGeometry(new Point(0, 0, $srid ?? 0));
    }

    /**
     * Create a straight linestring in a geometry entity.
     */
    protected function persistGeometryStraightLine(): GeometryEntity
    {
        $straightLineString = new LineString([
            [1, 1],
            [2, 2],
            [5, 5],
        ]);

        return $this->persistGeometry($straightLineString);
    }

    /**
     * Persist an entity with null as geometry.
     */
    protected function persistNullGeometry(): GeometryEntity
    {
        $entity = new GeometryEntity();
        $this->getEntityManager()->persist($entity);
        $this->getEntityManager()->flush();

        return $entity;
    }
}
