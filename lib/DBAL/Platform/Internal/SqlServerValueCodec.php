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

use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\SpatialCore\Enum\SpatialModelEnum;
use LongitudeOne\SpatialDecoder\Strategy\SqlServerGeographyDecoderStrategy;
use LongitudeOne\SpatialDecoder\Strategy\SqlServerGeometryDecoderStrategy;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;

/**
 * Check the Doctrine mapping around SQL Server's native reads and single-parameter writes.
 *
 * @internal
 */
final class SqlServerValueCodec
{
    /**
     * Decode the raw varbinary projection, even if its SRID starts with ASCII letters or "0x".
     *
     * @param AbstractSpatialType $type  mapped type
     * @param resource|string     $value driver result
     */
    public function decodeGeometry(AbstractSpatialType $type, $value): SpatialInterface
    {
        if (is_resource($value)) {
            $value = stream_get_contents($value);
        }
        if (!is_string($value) || '' === $value) {
            throw new InvalidValueException('Expected a non-empty SQL Server native spatial value.');
        }

        $decoder = SpatialModelEnum::GEOGRAPHY->value === $type->getTypeFamily()
            ? new SqlServerGeographyDecoderStrategy()
            : new SqlServerGeometryDecoderStrategy();
        $shape = $decoder->decode($value);
        $this->checkMapping($type, $shape);

        return $shape;
    }

    /**
     * Encode one value in the family declared by the mapping.
     *
     * @param AbstractSpatialType $type  mapped type
     * @param SpatialInterface    $value value to store
     */
    public function encodeGeometry(AbstractSpatialType $type, SpatialInterface $value): string
    {
        $this->checkMapping($type, $value);

        return (new SqlServerWriteParameter($value))->encode();
    }

    /**
     * SQL Server exposes only two column types, even for dedicated Doctrine mappings.
     *
     * @param AbstractSpatialType $type  mapped type
     * @param SpatialInterface    $value value to check
     */
    private function checkMapping(AbstractSpatialType $type, SpatialInterface $value): void
    {
        $family = $type->getTypeFamily();
        if ($family !== $value->getFamily()->value || !in_array($type->getSQLType(), [$family, $value->getType()->value], true)) {
            throw new InvalidValueException('The spatial value must match the mapped SQL Server family and type.');
        }

        // SQL Server constructors and the native encoder also check Geography catalog membership.
        $srid = $value->getSrid();
        if ($srid < 0 || $srid > 999_999 || ($value->getFamily()->isGeography() && ($srid < 4120 || $srid > 4999))) {
            throw new InvalidValueException('Unsupported SQL Server spatial reference identifier.');
        }
    }
}
