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

use LongitudeOne\SpatialTypes\Types\Dimension2\Geography\PointImmutable as GeographyPoint;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable as GeometryPoint;

/**
 * PointHelperTrait Trait.
 *
 * This helper provides some methods to generate point entities.
 *
 * TODO All of these points will be defined in test documentation.
 *
 * Point Origin (0 0)
 * Point A (1 1)
 * Point B (2 2)
 * Point C (3 3)
 * Point D (4 4)
 * Point E (5 5)
 *
 * Methods beginning with create will create a geo* entity in database, but won't store it in database.
 * Methods beginning with persist will store a geo* entity in database.
 *
 * @see /docs/Test.rst
 *
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://alexandre-tranchant.mit-license.org MIT
 *
 * @internal
 */
trait PointHelperTrait
{
    /**
     * Create Los Angeles geography Point entity.
     */
    protected static function createLosAngelesGeography(): GeographyPoint
    {
        return new GeographyPoint('-118.2430', '34.0522');
    }

    /**
     * Create Los Angeles geometry Point entity.
     */
    protected static function createLosAngelesGeometry(): GeometryPoint
    {
        return new GeometryPoint('-118.2430', '34.0522');
    }

    /**
     * Create Point A (1 1).
     */
    protected static function createPointA(): GeometryPoint
    {
        return new GeometryPoint('1', '1');
    }

    /**
     * Create Point B (2 2).
     */
    protected static function createPointB(): GeometryPoint
    {
        return new GeometryPoint('2', '2');
    }

    /**
     * Create Point C (3 3).
     */
    protected static function createPointC(): GeometryPoint
    {
        return new GeometryPoint('3', '3');
    }

    /**
     * Create Point D (4 4).
     */
    protected static function createPointD(): GeometryPoint
    {
        return new GeometryPoint('4', '4');
    }

    /**
     * Create Point E (5 5).
     */
    protected static function createPointE(): GeometryPoint
    {
        return new GeometryPoint('5', '5');
    }

    /**
     * Create Point Origin O (0 0).
     */
    protected static function createPointOrigin(): GeometryPoint
    {
        return new GeometryPoint('0', '0');
    }

    /**
     * Create Point E (5 5) with SRID.
     *
     * @param int $srid SRID of geometry point E
     */
    protected static function createPointWithSrid(int $srid): GeometryPoint
    {
        return new GeometryPoint('5', '5', $srid);
    }

    /**
     * Create New York geography point.
     */
    private static function createNewYorkGeography(): GeographyPoint
    {
        return new GeographyPoint('-73.938611', '40.664167');
    }

    /**
     * Create New York geometry point.
     */
    private static function createNewYorkGeometry(): GeometryPoint
    {
        return new GeometryPoint('-73.938611', '40.664167');
    }
}
