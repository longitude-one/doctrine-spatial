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
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;

/**
 * Entity with a nullable MySQL geometry that can change SRID.
 *
 * @internal
 */
#[Entity]
class SpatialTypesGeometryEntity implements SingleEntityInterface
{
    #[Id]
    #[GeneratedValue(strategy: 'AUTO')]
    #[Column(type: 'integer')]
    private int $id;

    #[Column(type: 'geometry', nullable: true)]
    private ?SpatialInterface $shape = null;

    /**
     * Return the entity identifier.
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * Return the spatial value.
     */
    public function getShape(): ?SpatialInterface
    {
        return $this->shape;
    }

    /**
     * Replace the stored value.
     *
     * @param ?SpatialInterface $shape the new spatial value
     */
    public function setShape(?SpatialInterface $shape): void
    {
        $this->shape = $shape;
    }
}
