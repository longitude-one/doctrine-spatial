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
 * Two independent nullable spatial parameters on the same SQL Server row.
 *
 * @internal
 */
#[Entity]
class SqlServerSpatialEntity implements SingleEntityInterface
{
    #[Column(type: 'geography', nullable: true)]
    public ?SpatialInterface $geodetic = null;

    #[Column(type: 'geometry', nullable: true)]
    public ?SpatialInterface $planar = null;

    #[Id]
    #[GeneratedValue]
    #[Column(type: 'integer')]
    private int $id;

    /**
     * Return the generated identifier.
     */
    public function getId(): int
    {
        return $this->id;
    }
}
