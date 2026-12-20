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
use LongitudeOne\Spatial\Tests\Fixtures\MultiPointEntity;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\MultiPointImmutable as MultiPoint;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable as Point;

/**
 * MultipointPointHelperTrait Trait.
 *
 * This helper provides some methods to generates multipoint entities.
 * All of these points are defined in test documentation.
 *
 * Methods beginning with create will store a geo* entity in database.
 *
 * @see /docs/Test.rst
 *
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://alexandre-tranchant.mit-license.org MIT
 *
 * @method EntityManagerInterface getEntityManager()
 *
 * @internal
 */
trait PersistantMultiPointHelperTrait
{
    /**
     * Create A Multipoint entity composed of four points and persist it in database.
     */
    protected function persistFourPoints(): MultiPointEntity
    {
        $multipoint = new MultiPoint([
            new Point('0', '0'),
            new Point('0', '1'),
            new Point('1', '0'),
            new Point('0', '1'),
        ]);

        return $this->persistMultiPoint($multipoint);
    }

    /**
     * Create A Multipoint entity composed of one point and persist it in database.
     */
    protected function persistSinglePoint(): MultiPointEntity
    {
        $multipoint = new MultiPoint([
            new Point('0', '0'),
        ]);

        return $this->persistMultiPoint($multipoint);
    }

    /**
     * Persist a geometric MultiPoint entity from an array of geometric points.
     *
     * @param MultiPoint $multipoint Each point could be an array of X, Y or an instance of Point class
     */
    private function persistMultiPoint(MultiPoint $multipoint): MultiPointEntity
    {
        $multiPointEntity = new MultiPointEntity();
        $multiPointEntity->setMultiPoint($multipoint);
        $this->getEntityManager()->persist($multiPointEntity);
        $this->getEntityManager()->flush();

        return $multiPointEntity;
    }
}
