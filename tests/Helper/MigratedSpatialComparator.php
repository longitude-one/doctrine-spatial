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

use LongitudeOne\Core\Enum\CoordinateDimensionEnum;
use LongitudeOne\Core\Enum\SpatialModelEnum;
use LongitudeOne\Spatial\PHP\Types\Geography\GeographyInterface;
use LongitudeOne\Spatial\PHP\Types\SpatialInterface as LegacySpatialValue;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;
use SebastianBergmann\Comparator\ArrayComparator;

/**
 * Compare existing ORM fixture expectations to hydrated Spatial Types values.
 *
 * @internal
 */
final class MigratedSpatialComparator extends ArrayComparator
{
    /**
     * @param bool $storeLegacySrid whether legacy writes include an SRID
     */
    public function __construct(private readonly bool $storeLegacySrid = true)
    {
    }

    /**
     * Apply only to a comparison between the legacy expectation and a migrated value.
     *
     * @param mixed $expected expected fixture value
     * @param mixed $actual   hydrated value
     */
    public function accepts(mixed $expected, mixed $actual): bool
    {
        return $expected instanceof LegacySpatialValue && $actual instanceof SpatialInterface;
    }

    /**
     * Compare family, SRID, type, dimension and ordered coordinates.
     *
     * @param mixed        $expected     expected fixture value
     * @param mixed        $actual       hydrated value
     * @param float        $delta        tolerance for numeric values
     * @param bool         $canonicalize whether to canonicalize values
     * @param bool         $ignoreCase   whether to ignore case
     * @param array<mixed> $processed    the object pairs already compared
     */
    public function assertEquals(mixed $expected, mixed $actual, float $delta = 0.0, bool $canonicalize = false, bool $ignoreCase = false, array &$processed = []): void
    {
        assert($expected instanceof LegacySpatialValue && $actual instanceof SpatialInterface);
        $family = $expected instanceof GeographyInterface ? SpatialModelEnum::GEOGRAPHY : SpatialModelEnum::GEOMETRY;
        $defaultSrid = SpatialModelEnum::GEOGRAPHY === $family ? 4326 : 0;
        $expectedSrid = $this->storeLegacySrid ? $expected->getSrid() ?? $defaultSrid : 0;

        parent::assertEquals(
            [$family, $expectedSrid, mb_strtoupper($expected->getType()), CoordinateDimensionEnum::XY, $expected->toArray()],
            [$actual->getFamily(), $actual->getSrid(), mb_strtoupper($actual->getType()->value), $actual->getDimension(), $actual->toArray()],
            $delta,
            $canonicalize,
            $ignoreCase,
            $processed,
        );
    }
}
