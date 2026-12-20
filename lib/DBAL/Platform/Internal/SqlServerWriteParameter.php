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

namespace LongitudeOne\Spatial\DBAL\Platform\Internal;

use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\SpatialCore\Enum\GeometryTypeEnum;
use LongitudeOne\SpatialEncoder\Strategy\SqlServerGeographyEncoderStrategy;
use LongitudeOne\SpatialEncoder\Strategy\SqlServerGeometryEncoderStrategy;
use LongitudeOne\SpatialEncoder\Strategy\SqlServerWktEncoderStrategy;
use LongitudeOne\SpatialEncoder\Strategy\WkbBinaryStrategy;
use LongitudeOne\SpatialTypes\Interfaces\CollectionInterface;
use LongitudeOne\SpatialTypes\Interfaces\LineStringInterface;
use LongitudeOne\SpatialTypes\Interfaces\PointInterface;
use LongitudeOne\SpatialTypes\Interfaces\PolygonInterface;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;

/**
 * Inspect the complete graph before selecting one representation for a single SQL parameter.
 *
 * @internal
 */
final class SqlServerWriteParameter
{
    /** @var array<int, true> Collections on the current path. A sibling may reuse the same instance. */
    private array $ancestors = [];

    private bool $hasEmptyPoint = false;

    private bool $hasPosition = false;

    /**
     * @param SpatialInterface $root mapped spatial object
     */
    public function __construct(private readonly SpatialInterface $root)
    {
    }

    /**
     * Native bytes preserve dimensions without positions. SQL Server WKT handles mixed empty Points.
     */
    public function encode(): string
    {
        $this->inspect($this->root);
        if (!$this->hasPosition) {
            $encoder = $this->root->getFamily()->isGeography()
                ? new SqlServerGeographyEncoderStrategy()
                : new SqlServerGeometryEncoderStrategy();

            return 'N;'.bin2hex($encoder->encode($this->root));
        }
        if ($this->hasEmptyPoint) {
            return 'T'.$this->root->getSrid().';'.(new SqlServerWktEncoderStrategy())->encode($this->root);
        }

        return 'B'.$this->root->getSrid().';'.bin2hex((new WkbBinaryStrategy())->encode($this->root));
    }

    /**
     * SQL Server stores one family, SRID and layout for all members, rings and vertices.
     *
     * @param SpatialInterface $member spatial component
     */
    private function checkMember(SpatialInterface $member): void
    {
        if ($member->getFamily() !== $this->root->getFamily()
            || $member->getDimension() !== $this->root->getDimension()
            || $member->getSrid() !== $this->root->getSrid()) {
            throw new InvalidValueException('SQL Server spatial members must share their root family, dimension and SRID.');
        }
    }

    /**
     * @param SpatialInterface $shape root or descendant
     */
    private function inspect(SpatialInterface $shape): void
    {
        if ($shape instanceof PointInterface) {
            $this->inspectPoint($shape, false);

            return;
        }

        if ($shape instanceof CollectionInterface) {
            $this->inspectCollection($shape);

            return;
        }

        $lines = match (true) {
            $shape instanceof LineStringInterface => [$shape],
            $shape instanceof PolygonInterface && GeometryTypeEnum::POLYGON === $shape->getType() => $shape->getRings(),
            default => throw new InvalidValueException('Unsupported SQL Server spatial type.'),
        };
        foreach ($lines as $line) {
            $this->checkMember($line);
            foreach ($line->getPoints() as $vertex) {
                $this->checkMember($vertex);
                $this->inspectPoint($vertex, true);
            }
        }
    }

    /**
     * @param CollectionInterface $collection nested or root collection
     */
    private function inspectCollection(CollectionInterface $collection): void
    {
        $identity = spl_object_id($collection);
        if (isset($this->ancestors[$identity])) {
            throw new InvalidValueException('A SQL Server spatial collection cannot contain itself.');
        }

        $this->ancestors[$identity] = true;
        foreach ($collection->getElements() as $member) {
            $this->checkMember($member);
            $this->inspect($member);
        }
        unset($this->ancestors[$identity]);
    }

    /**
     * Reject missing ordinates and values that would silently lose precision when packed as doubles.
     *
     * @param PointInterface $point  point to inspect
     * @param bool           $vertex whether the point belongs to a line or ring
     */
    private function inspectPoint(PointInterface $point, bool $vertex): void
    {
        $ordinates = $point->toArray();
        if ([] === $ordinates) {
            if ($vertex) {
                throw new InvalidValueException('An empty vertex is invalid in a line or ring.');
            }
            $this->hasEmptyPoint = true;

            return;
        }

        foreach ($ordinates as $ordinate) {
            if (null === $ordinate || !is_finite($ordinate) || (is_int($ordinate) && (int) (float) $ordinate !== $ordinate)) {
                throw new InvalidValueException('SQL Server requires every declared ordinate to be representable as a finite double.');
            }
        }
        $this->hasPosition = true;
    }
}
