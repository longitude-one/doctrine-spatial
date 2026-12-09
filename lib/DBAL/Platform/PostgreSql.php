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

use LongitudeOne\Core\Enum\GeometryTypeEnum;
use LongitudeOne\Core\Enum\SpatialModelEnum;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\DBAL\Types\GeographyType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Exception\MissingArgumentException;
use LongitudeOne\Spatial\Exception\UnsupportedTypeException;
use LongitudeOne\Spatial\PHP\Types\SpatialInterface;
use LongitudeOne\SpatialDecoder\Strategy\EwkbDecoderStrategy;
use LongitudeOne\SpatialDecoder\Strategy\EwktDecoderStrategy;
use LongitudeOne\SpatialEncoder\Strategy\EwktTextStrategy;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface as SpatialTypesValue;

/**
 * PostgreSql spatial platform.
 *
 * @author  Derek J. Lambert <dlambert@dereklambert.com>
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://dlambert.mit-license.org MIT
 */
class PostgreSql extends AbstractPlatform
{
    public const DEFAULT_SRID = 4326;

    /**
     * Convert to database value.
     *
     * @param AbstractSpatialType $type  The spatial type
     * @param SpatialInterface    $value The geometry interface
     *
     * @throws UnsupportedTypeException when the provided type is not supported
     */
    public function convertToDatabaseValue(AbstractSpatialType $type, SpatialInterface $value): string
    {
        if (!$type->supportsPlatform($this)) {
            throw new UnsupportedTypeException(sprintf('Platform %s is not currently supported.', $this::class));
        }

        $sridSQL = null;

        if ($type instanceof GeographyType && null === $value->getSrid()) {
            $value->setSrid(self::DEFAULT_SRID);
        }

        $srid = $value->getSrid();

        if (null !== $srid) {
            $sridSQL = sprintf('SRID=%d;', $srid);
        }

        // the unused variable $type is used by overriding method
        return sprintf('%s%s(%s)', $sridSQL, mb_strtoupper($value->getType()), $value);
    }

    /**
     * Convert to database value to SQL.
     *
     * @param AbstractSpatialType $type    The spatial type
     * @param string              $sqlExpr The SQL expression
     */
    public function convertToDatabaseValueSql(AbstractSpatialType $type, $sqlExpr): string
    {
        if ($type instanceof GeographyType) {
            return sprintf('ST_GeographyFromText(%s)', $sqlExpr);
        }

        return sprintf('ST_GeomFromEWKT(%s)', $sqlExpr);
    }

    /**
     * Convert to php value to SQL.
     *
     * @param AbstractSpatialType $type    The spatial type
     * @param string              $sqlExpr The SQL expression
     */
    public function convertToPhpValueSql(AbstractSpatialType $type, $sqlExpr): string
    {
        if ($type instanceof GeographyType) {
            return sprintf('ST_AsEWKT(%s)', $sqlExpr);
        }

        return sprintf('ST_AsEWKB(%s)', $sqlExpr);
    }

    /**
     * Decode the PostGIS projection with the family specified by Doctrine.
     *
     * @param AbstractSpatialType $type  Doctrine mapping
     * @param resource|string     $value projected EWKB or EWKT
     *
     * @internal
     */
    public function decodeGeometry(AbstractSpatialType $type, $value): SpatialTypesValue
    {
        if (is_resource($value)) {
            $value = stream_get_contents($value);
        }

        if (!is_string($value) || '' === $value) {
            throw new InvalidValueException('Expected a non-empty PostGIS projection.');
        }

        $family = $this->getFamily($type);
        $strategy = ctype_alpha($value[0]) ? new EwktDecoderStrategy(['mode' => $family]) : new EwkbDecoderStrategy(['mode' => $family]);
        $geometry = $strategy->decode($value);
        $this->checkMapping($type, $family, $geometry);

        return $geometry;
    }

    /**
     * Encode the mapped value as EWKT for the PostGIS constructor.
     *
     * @param AbstractSpatialType $type  Doctrine mapping
     * @param SpatialTypesValue   $value spatial value to encode
     *
     * @internal
     */
    public function encodeGeometry(AbstractSpatialType $type, SpatialTypesValue $value): string
    {
        $family = $this->getFamily($type);
        $this->checkMapping($type, $family, $value);

        $ewkt = (new EwktTextStrategy())->encode($value);

        if (SpatialModelEnum::GEOGRAPHY === $family && 0 === $value->getSrid()) {
            return sprintf('SRID=%d;%s', self::DEFAULT_SRID, $ewkt);
        }

        return $ewkt;
    }

    /**
     * Gets the SQL declaration snippet for a field of this type.
     *
     * @param array<string,mixed>  $column array SHOULD contain 'type' as key
     * @param ?AbstractSpatialType $type   type is now provided
     * @param ?int                 $srid   the srid SHOULD be forwarded when known
     *
     * @throws MissingArgumentException when $column doesn't contain 'type' and AbstractSpatialType is null
     * @throws InvalidValueException    when SRID is not null nor an integer
     */
    public function getSqlDeclaration(array $column, ?AbstractSpatialType $type = null, ?int $srid = null): string
    {
        $type = parent::checkType($column, $type);
        $srid = parent::checkSrid($column, $srid);
        $typeFamily = $type->getTypeFamily();
        $sqlType = $type->getSQLType();

        if ($typeFamily === $sqlType) {
            return $sqlType;
        }

        if (null === $srid && key_exists('srid', $column) && is_int($column['srid'])) {
            $srid = $column['srid']; // @codeCoverageIgnore
        }

        if (!empty($srid)) {
            return sprintf('%s(%s,%d)', $typeFamily, $sqlType, $srid);
        }

        return sprintf('%s(%s)', $typeFamily, $sqlType);
    }

    /**
     * Check that the mapped column accepts the spatial value.
     *
     * @param AbstractSpatialType $type   Doctrine mapping
     * @param SpatialModelEnum    $family mapped spatial family
     * @param SpatialTypesValue   $value  spatial value to check
     */
    private function checkMapping(AbstractSpatialType $type, SpatialModelEnum $family, SpatialTypesValue $value): void
    {
        if (!$type->supportsPlatform($this)) {
            throw new UnsupportedTypeException(sprintf('Type %s is not supported on platform %s.', $type::class, $this::class));
        }

        if ($value->getFamily() !== $family) {
            throw new InvalidValueException(sprintf('Expected a PostGIS %s value.', $type->getTypeFamily()));
        }

        $supported = match ($value->getType()) {
            GeometryTypeEnum::POINT, GeometryTypeEnum::LINESTRING, GeometryTypeEnum::POLYGON => true,
            GeometryTypeEnum::MULTIPOINT, GeometryTypeEnum::MULTILINESTRING, GeometryTypeEnum::MULTIPOLYGON => SpatialModelEnum::GEOMETRY === $family,
            default => false,
        };
        if (!$supported) {
            throw new InvalidValueException(sprintf('Unsupported PostGIS %s type %s.', $type->getTypeFamily(), $value->getType()->value));
        }

        $expected = mb_strtolower($type->getSQLType());
        if ($expected !== mb_strtolower($type->getTypeFamily()) && $expected !== mb_strtolower($value->getType()->value)) {
            throw new InvalidValueException(sprintf('Expected a PostGIS %s value, received %s.', $expected, $value->getType()->value));
        }
    }

    /**
     * Select the family from mapping metadata, which the projection does not carry.
     *
     * @param AbstractSpatialType $type Doctrine mapping
     */
    private function getFamily(AbstractSpatialType $type): SpatialModelEnum
    {
        return $type instanceof GeographyType ? SpatialModelEnum::GEOGRAPHY : SpatialModelEnum::GEOMETRY;
    }
}
