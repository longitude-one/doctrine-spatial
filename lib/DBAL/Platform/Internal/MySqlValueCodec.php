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
use LongitudeOne\SpatialCore\Enum\SpatialModelEnum;
use LongitudeOne\SpatialDecoder\Strategy\MySQLDecoderStrategy;
use LongitudeOne\SpatialEncoder\Strategy\MySQLBinaryStrategy;
use LongitudeOne\SpatialTypes\Interfaces\PointInterface as SpatialTypesPoint;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;

/**
 * Translate between Doctrine's mapped spatial values and MySQL's binary format.
 *
 * MySQL uses an SRID-prefixed binary value. This class applies the Spatial
 * Encoder and Decoder strategies, checks that decoded values match the mapped
 * type and family.
 *
 * @internal
 */
final class MySqlValueCodec
{
    /**
     * Decode a projected MySQL value in the family declared by the mapping.
     *
     * @param string $type   the mapped SQL type
     * @param string $family the mapped spatial family
     * @param string $binary the MySQL internal bytes
     */
    public function decodeGeometry(string $type, string $family, string $binary): SpatialInterface
    {
        $geometry = (new MySQLDecoderStrategy(['mode' => $this->getFamily($family)]))->decode($binary);

        $this->checkGeometryType($type, $geometry);
        $this->checkPoint($geometry);

        return $geometry;
    }

    /**
     * Decode the hexadecimal value projected by Doctrine.
     *
     * @param string $value hexadecimal column value prefixed with 0x
     * @param string $label label for conversion errors
     *
     * @throws InvalidValueException when the projection is malformed
     */
    public function decodeHex(string $value, string $label = 'geometry'): string
    {
        $hex = mb_substr($value, 2);
        $binary = ctype_xdigit($hex) && 0 === mb_strlen($hex) % 2 ? hex2bin($hex) : false;
        if (false === $binary) {
            throw new InvalidValueException(sprintf('Invalid hexadecimal MySQL %s.', $label));
        }

        return $binary;
    }

    /**
     * Decode a projected MySQL point through the original point helper.
     *
     * @param string $value hexadecimal column value prefixed with 0x
     *
     * @throws InvalidValueException when the projection does not represent a non-empty XY point
     */
    public function decodePoint(string $value): PointImmutable
    {
        $point = (new MySQLDecoderStrategy())->decode($this->decodeHex($value, 'point'));
        if (!$point instanceof PointImmutable || null === $point->getX() || null === $point->getY()) {
            throw new InvalidValueException('Expected a non-empty XY point in the MySQL column.');
        }

        return $point;
    }

    /**
     * Encode a Spatial Types value for a mapped MySQL column.
     *
     * @param string           $type   the mapped SQL type
     * @param string           $family the mapped spatial family
     * @param SpatialInterface $value  the spatial value
     *
     * @throws InvalidValueException when the value does not match the mapping
     */
    public function encodeGeometry(string $type, string $family, SpatialInterface $value): string
    {
        if ($value->getFamily() !== $this->getFamily($family)) {
            throw new InvalidValueException('The spatial value must match the mapped MySQL family.');
        }

        $this->checkGeometryType($type, $value);
        $this->checkPoint($value);

        return bin2hex((new MySQLBinaryStrategy())->encode($value));
    }

    /**
     * Encode a MySQL point through the original point helper.
     *
     * @param mixed $value PHP point to encode
     *
     * @throws InvalidValueException when the value is outside the original MySQL point contract
     */
    public function encodePoint(mixed $value): string
    {
        if (!$value instanceof SpatialTypesPoint || SpatialModelEnum::GEOMETRY !== $value->getFamily()) {
            throw new InvalidValueException('Expected a Spatial Types Geometry Point.');
        }

        return $this->encodeGeometry('Point', SpatialModelEnum::GEOMETRY->value, $value);
    }

    /**
     * Check the configured subtype for a dedicated MySQL column.
     *
     * @param string           $type     the mapped SQL type
     * @param SpatialInterface $geometry the spatial value
     *
     * @throws InvalidValueException when the value does not match the mapping
     */
    private function checkGeometryType(string $type, SpatialInterface $geometry): void
    {
        $expected = mb_strtolower($type);
        if (in_array($expected, ['geometry', 'geography'], true)) {
            return;
        }

        if ($expected !== mb_strtolower($geometry->getType()->value)) {
            throw new InvalidValueException(sprintf('Expected a MySQL %s value, received %s.', $expected, $geometry->getType()->value));
        }
    }

    /**
     * Reject points with missing ordinates explicitly.
     *
     * @param SpatialInterface $value the spatial value
     *
     * @throws InvalidValueException when a point has missing ordinates
     */
    private function checkPoint(SpatialInterface $value): void
    {
        if ($value instanceof SpatialTypesPoint && (null === $value->getX() || null === $value->getY())) {
            throw new InvalidValueException('MySQL does not support empty or incomplete points.');
        }
    }

    /**
     * Read the family from mapping metadata, which is absent from MySQL bytes.
     *
     * @param string $family the mapped spatial family
     */
    private function getFamily(string $family): SpatialModelEnum
    {
        return SpatialModelEnum::GEOGRAPHY->value === $family
            ? SpatialModelEnum::GEOGRAPHY
            : SpatialModelEnum::GEOMETRY;
    }
}
