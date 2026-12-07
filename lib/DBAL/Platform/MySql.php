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

namespace LongitudeOne\Spatial\DBAL\Platform;

use LongitudeOne\Spatial\DBAL\Platform\Internal\MySqlValueCodec;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Exception\MissingArgumentException;
use LongitudeOne\Spatial\Exception\UnsupportedTypeException;
use LongitudeOne\Spatial\PHP\Types\Geometry\Point;
use LongitudeOne\Spatial\PHP\Types\SpatialInterface;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface as SpatialTypesValue;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;

/**
 * MySql spatial platform.
 *
 * @author  Derek J. Lambert <dlambert@dereklambert.com>
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://dlambert.mit-license.org MIT
 */
class MySql extends AbstractPlatform
{
    /**
     * Convert a legacy spatial object to a hexadecimal MySQL parameter.
     *
     * @param AbstractSpatialType $type  the mapped Doctrine type
     * @param SpatialInterface    $value the legacy geometry object
     *
     * @throws UnsupportedTypeException when the mapped type does not support MySQL
     */
    public function convertToDatabaseValue(AbstractSpatialType $type, SpatialInterface $value): string
    {
        $this->checkSupportedType($type);

        return (new MySqlValueCodec())->encodeLegacy($value);
    }

    /**
     * Convert to database value.
     *
     * @param AbstractSpatialType $type    The spatial type
     * @param string              $sqlExpr The SQL expression
     */
    public function convertToDatabaseValueSql(AbstractSpatialType $type, $sqlExpr): string
    {
        return sprintf('UNHEX(%s)', $sqlExpr);
    }

    /**
     * Convert to php value to SQL.
     *
     * @param AbstractSpatialType $type    The spatial type
     * @param string              $sqlExpr The SQL expression
     */
    public function convertToPhpValueSql(AbstractSpatialType $type, $sqlExpr): string
    {
        return sprintf("CONCAT('0x', HEX(%s))", $sqlExpr);
    }

    /**
     * Hydrate the MySQL internal binary value projected by Doctrine.
     *
     * @param AbstractSpatialType $type  the mapped Doctrine type
     * @param string              $value hexadecimal column value prefixed with 0x
     *
     * @internal
     */
    public function decodeGeometry(AbstractSpatialType $type, string $value): SpatialInterface|SpatialTypesValue
    {
        $codec = new MySqlValueCodec();
        $binary = $codec->decodeHex($value);
        $geometry = $codec->decodeGeometry($type->getSQLType(), $type->getTypeFamily(), $binary);

        if ($codec->shouldUseLegacyType($geometry)) {
            return $this->convertBinaryToPhpValue($type, mb_substr($binary, 4, encoding: '8bit'));
        }

        return $geometry;
    }

    /**
     * Convert a projected MySQL point to its corresponding PHP object.
     *
     * @param string $value hexadecimal column value prefixed with 0x
     *
     * @throws InvalidValueException when the projection does not represent a non-empty XY point
     */
    public function decodePoint(string $value): Point|PointImmutable
    {
        return (new MySqlValueCodec())->decodePoint($value);
    }

    /**
     * Convert a Spatial Types value to a hexadecimal MySQL parameter.
     *
     * @param AbstractSpatialType $type  the mapped Doctrine type
     * @param SpatialTypesValue   $value the Spatial Types value to encode
     *
     * @throws UnsupportedTypeException when the mapped type does not support MySQL
     *
     * @internal
     */
    public function encodeGeometry(AbstractSpatialType $type, SpatialTypesValue $value): string
    {
        $this->checkSupportedType($type);

        return (new MySqlValueCodec())->encodeGeometry($type->getSQLType(), $type->getTypeFamily(), $value);
    }

    /**
     * Convert a PHP point to a hexadecimal MySQL binary parameter.
     *
     * @param mixed $value PHP point to encode
     *
     * @throws InvalidValueException when the value is outside the supported MySQL point contract
     */
    public function encodePoint(mixed $value): string
    {
        return (new MySqlValueCodec())->encodePoint($value);
    }

    /**
     * Gets the SQL declaration snippet for a spatial function.
     *
     * @param string   $functionName the function name
     * @param string[] $parameters   the function parameters
     *
     * @return string the SQL declaration snippet
     */
    public function getFunctionSqlDeclaration(string $functionName, array $parameters): string
    {
        return match ($functionName) {
            // ST_SetSRID doesn't exists on MySQL, but you can use ST_SRID
            'ST_SetSRID' => parent::getFunctionSqlDeclaration('ST_SRID', $parameters),

            // These are methods, so we add parentheses
            default => parent::getFunctionSqlDeclaration($functionName, $parameters),
        };
    }

    /**
     * Gets the SQL declaration snippet for a field of this type.
     *
     * @param array<string, mixed> $column array SHOULD contain 'type' key
     * @param ?AbstractSpatialType $type   type is now provided
     * @param ?int                 $srid   the srid SHOULD be forwarded when known
     *
     * @throws MissingArgumentException when $column doesn't contain 'type' and AbstractSpatialType is null
     */
    public function getSqlDeclaration(array $column, ?AbstractSpatialType $type = null, ?int $srid = null): string
    {
        $type = parent::checkType($column, $type);

        if (SpatialInterface::GEOGRAPHY === $type->getSQLType()) {
            return 'GEOMETRY';
        }

        return mb_strtoupper($type->getSQLType());
    }

    /**
     * Confirm the mapped type is available on MySQL.
     *
     * @param AbstractSpatialType $type the mapped Doctrine type
     *
     * @throws UnsupportedTypeException when the mapped type does not support MySQL
     */
    private function checkSupportedType(AbstractSpatialType $type): void
    {
        if (!$type->supportsPlatform($this)) {
            throw new UnsupportedTypeException(sprintf('Type %s is not currently supported on platform %s.', $type::class, $this::class));
        }
    }
}
