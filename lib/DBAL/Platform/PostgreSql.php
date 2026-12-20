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

use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\DBAL\Types\GeographyType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Exception\MissingArgumentException;
use LongitudeOne\Spatial\Exception\UnsupportedTypeException;
use LongitudeOne\SpatialCore\Enum\GeometryTypeEnum;
use LongitudeOne\SpatialCore\Enum\SpatialModelEnum;
use LongitudeOne\SpatialEncoder\Strategy\EwktTextStrategy;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;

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
     * Encode the mapped value as EWKT for the PostGIS constructor.
     *
     * @param AbstractSpatialType $type  Doctrine mapping
     * @param SpatialInterface    $value spatial value to encode
     */
    public function convertToDatabaseValue(AbstractSpatialType $type, SpatialInterface $value): string
    {
        $family = $this->getSpatialModel($type);
        $this->checkMapping($type, $family, $value);

        $ewkt = (new EwktTextStrategy())->encode($value);

        if (SpatialModelEnum::GEOGRAPHY === $family && 0 === $value->getSrid()) {
            return sprintf('SRID=%d;%s', self::DEFAULT_SRID, $ewkt);
        }

        return $ewkt;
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
    public function decodeGeometry(AbstractSpatialType $type, $value): SpatialInterface
    {
        if (is_resource($value)) {
            $value = stream_get_contents($value);
        }

        if (!is_string($value) || '' === $value) {
            throw new InvalidValueException('Expected a non-empty PostGIS projection.');
        }

        $family = $this->getSpatialModel($type);
        $geometry = parent::decodeGeometry($type, $value);
        $this->checkMapping($type, $family, $geometry);

        return $geometry;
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
     * @param SpatialInterface    $value  spatial value to check
     */
    private function checkMapping(AbstractSpatialType $type, SpatialModelEnum $family, SpatialInterface $value): void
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
}
