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

namespace LongitudeOne\Spatial\Tests\Fixtures;

use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\Mapping\GeneratedValue;
use Doctrine\ORM\Mapping\Id;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;

/**
 * Entity with a Spatial Types point.
 *
 * @internal
 */
#[Entity]
class SpatialTypesPointEntity implements SingleEntityInterface
{
    #[Id]
    #[GeneratedValue(strategy: 'AUTO')]
    #[Column(type: 'integer')]
    private int $id;

    /**
     * @param PointImmutable $point the XY Geometry Point to persist
     */
    public function __construct(#[Column(type: 'point')] private PointImmutable $point)
    {
    }

    /**
     * Return the entity identifier.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Return the embedded point.
     */
    public function getPoint(): PointImmutable
    {
        return $this->point;
    }
}
