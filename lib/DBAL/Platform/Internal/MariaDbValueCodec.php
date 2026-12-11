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

use LongitudeOne\Core\Enum\GeometryTypeEnum;
use LongitudeOne\Core\Enum\SpatialModelEnum;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\PHP\Types\SpatialInterface;
use LongitudeOne\SpatialDecoder\Strategy\MariaDbDecoderStrategy;
use LongitudeOne\SpatialDecoder\Strategy\WktDecoderStrategy;
use LongitudeOne\SpatialEncoder\Strategy\MariaDbEncoderStrategy;
use LongitudeOne\SpatialTypes\Interfaces\CollectionInterface;
use LongitudeOne\SpatialTypes\Interfaces\LineStringInterface;
use LongitudeOne\SpatialTypes\Interfaces\PointInterface;
use LongitudeOne\SpatialTypes\Interfaces\PolygonInterface;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface as SpatialTypesValue;

/**
 * Translate MariaDB spatial values between Doctrine mappings and the MariaDB strategies.
 *
 * @internal
 */
final class MariaDbValueCodec
{
    /**
     * Hydrate MariaDB's SRID-prefixed bytes using the mapped family.
     *
     * @param AbstractSpatialType $type  the mapped type
     * @param string              $value the hexadecimal projection prefixed with 0x
     */
    public function decodeGeometry(AbstractSpatialType $type, string $value): SpatialTypesValue
    {
        $hex = mb_substr($value, 2);
        if (!ctype_xdigit($hex) || 0 !== mb_strlen($hex) % 2) {
            throw new InvalidValueException('Invalid hexadecimal MariaDB geometry.');
        }

        $geometry = (new MariaDbDecoderStrategy(['mode' => $this->getFamily($type)]))->decode((string) hex2bin($hex));
        $this->checkGeometryType($type, $geometry);
        $this->checkGeometryContents($geometry);

        return $geometry;
    }

    /**
     * Encode the mapped value as MariaDB's SRID-prefixed bytes.
     *
     * @param AbstractSpatialType $type  the mapped type
     * @param SpatialTypesValue   $value the value to store
     */
    public function encodeGeometry(AbstractSpatialType $type, SpatialTypesValue $value): string
    {
        if ($value->getFamily() !== $this->getFamily($type)) {
            throw new InvalidValueException('The spatial value must match the mapped MariaDB family.');
        }

        $this->checkGeometryType($type, $value);

        return $this->encodeHex($value);
    }

    /**
     * Encode legacy values with the default SRID used by the former MariaDB write path.
     *
     * @param SpatialInterface $value the legacy spatial value
     */
    public function encodeLegacy(SpatialInterface $value): string
    {
        $wkt = sprintf('%s(%s)', mb_strtoupper($value->getType()), $value);

        return $this->encodeHex((new WktDecoderStrategy())->decode($wkt));
    }

    /**
     * Reject unsupported EMPTY values, including those nested within a shape.
     *
     * @param SpatialTypesValue $value the shape to validate
     */
    private function checkGeometryContents(SpatialTypesValue $value): void
    {
        if ($value instanceof PointInterface) {
            if (null === $value->getX() || null === $value->getY()) {
                throw new InvalidValueException('MariaDB does not support empty or incomplete points.');
            }

            return;
        }

        $components = match (true) {
            $value instanceof CollectionInterface => $value->getElements(),
            $value instanceof PolygonInterface => $value->getRings(),
            $value instanceof LineStringInterface => $value->getPoints(),
            default => null,
        };
        if (null === $components) {
            return;
        }

        if ([] === $components && GeometryTypeEnum::GEOMETRYCOLLECTION !== $value->getType()) {
            throw new InvalidValueException(sprintf('MariaDB does not support empty %s values.', $value->getType()->value));
        }

        foreach ($components as $component) {
            $this->checkGeometryContents($component);
        }
    }

    /**
     * Match the SQL type for dedicated spatial columns.
     *
     * @param AbstractSpatialType $type  the mapped type
     * @param SpatialTypesValue   $value the geometry to validate
     */
    private function checkGeometryType(AbstractSpatialType $type, SpatialTypesValue $value): void
    {
        $mappedType = mb_strtolower($type->getSQLType());
        if (in_array($mappedType, ['geometry', 'geography'], true)) {
            return;
        }

        if ($mappedType !== mb_strtolower($value->getType()->value)) {
            throw new InvalidValueException(sprintf('Expected a MariaDB %s value, received %s.', $mappedType, $value->getType()->value));
        }
    }

    /**
     * Encode a checked spatial value for a DBAL string parameter.
     *
     * @param SpatialTypesValue $value the shape to encode
     */
    private function encodeHex(SpatialTypesValue $value): string
    {
        $this->checkGeometryContents($value);

        return bin2hex((new MariaDbEncoderStrategy())->encode($value));
    }

    /**
     * Read the family from mapping metadata, which is absent from MariaDB bytes.
     *
     * @param AbstractSpatialType $type the mapped type
     */
    private function getFamily(AbstractSpatialType $type): SpatialModelEnum
    {
        return SpatialInterface::GEOGRAPHY === $type->getTypeFamily()
            ? SpatialModelEnum::GEOGRAPHY
            : SpatialModelEnum::GEOMETRY;
    }
}
