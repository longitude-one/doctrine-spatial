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

use LongitudeOne\Core\Enum\SpatialModelEnum;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\DBAL\Types\Geometry\PointType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Exception\MissingArgumentException;
use LongitudeOne\Spatial\Exception\UnsupportedTypeException;
use LongitudeOne\Spatial\PHP\Types\Geometry\Point;
use LongitudeOne\Spatial\PHP\Types\SpatialInterface;
use LongitudeOne\SpatialDecoder\Strategy\MySQLDecoderStrategy;
use LongitudeOne\SpatialEncoder\Strategy\MySQLBinaryStrategy;
use LongitudeOne\SpatialTypes\Types\Dimension2\Geometry\PointImmutable;
use LongitudeOne\SpatialTypes\Types\Dimension2\Point as MutablePoint;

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
     * Convert binary data to a php value.
     *
     * @param AbstractSpatialType $type  The spatial type
     * @param SpatialInterface    $value The geometry object
     *
     * @throws UnsupportedTypeException when the provided type is not supported
     */
    public function convertToDatabaseValue(AbstractSpatialType $type, SpatialInterface $value): string
    {
        if (!$type->supportsPlatform($this)) {
            throw new UnsupportedTypeException(sprintf('Platform %s is not currently supported.', $this::class));
        }

        if ($type instanceof PointType) {
            return $this->encodePoint($value);
        }

        return sprintf('%s(%s)', mb_strtoupper($value->getType()), $value);
    }

    /**
     * Convert to database value.
     *
     * @param AbstractSpatialType $type    The spatial type
     * @param string              $sqlExpr The SQL expression
     */
    public function convertToDatabaseValueSql(AbstractSpatialType $type, $sqlExpr): string
    {
        if ($type instanceof PointType) {
            return sprintf('UNHEX(%s)', $sqlExpr);
        }

        return sprintf('ST_GeomFromText(%s)', $sqlExpr);
    }

    /**
     * Convert to php value to SQL.
     *
     * @param AbstractSpatialType $type    The spatial type
     * @param string              $sqlExpr The SQL expression
     */
    public function convertToPhpValueSql(AbstractSpatialType $type, $sqlExpr): string
    {
        if ($type instanceof PointType) {
            return sprintf("CONCAT('0x', HEX(%s))", $sqlExpr);
        }

        return sprintf('ST_AsBinary(%s)', $sqlExpr);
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
        $hex = mb_substr($value, 2);
        $binary = ctype_xdigit($hex) && 0 === mb_strlen($hex) % 2 ? hex2bin($hex) : false;
        if (false === $binary) {
            throw new InvalidValueException('Invalid hexadecimal MySQL point.');
        }

        $point = (new MySQLDecoderStrategy())->decode($binary);
        if (!$point instanceof PointImmutable || null === $point->getX() || null === $point->getY()) {
            throw new InvalidValueException('Expected a non-empty XY point in the MySQL column.');
        }

        if (0 === $point->getSrid()) {
            return new Point($point->getX(), $point->getY());
        }

        return $point;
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
        if ($value instanceof Point) {
            // The legacy MySQL write path stored all legacy points with SRID zero.
            $value = new PointImmutable($value->getX(), $value->getY());
        } elseif ((!$value instanceof PointImmutable && !$value instanceof MutablePoint)
            || SpatialModelEnum::GEOMETRY !== $value->getFamily() || 0 === $value->getSrid()
            || null === $value->getX() || null === $value->getY()) {
            throw new InvalidValueException('Expected a non-empty Spatial Types XY Geometry Point with an explicit SRID.');
        }

        return bin2hex((new MySQLBinaryStrategy())->encode($value));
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
}
