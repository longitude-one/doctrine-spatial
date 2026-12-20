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
use LongitudeOne\Spatial\DBAL\Types\DoctrineSpatialTypeInterface;
use LongitudeOne\Spatial\DBAL\Types\GeographyType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Exception\MissingArgumentException;
use LongitudeOne\Spatial\Exception\UnsupportedTypeException;
use LongitudeOne\SpatialCore\Enum\SpatialModelEnum;
use LongitudeOne\SpatialDecoder\Strategy\EwkbDecoderStrategy;
use LongitudeOne\SpatialDecoder\Strategy\EwktDecoderStrategy;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;

/**
 * Abstract spatial platform.
 *
 * @author  Derek J. Lambert <dlambert@dereklambert.com>
 * @author  Alexandre Tranchant <alexandre-tranchant@gmail.com>
 * @license https://dlambert.mit-license.org MIT
 */
abstract class AbstractPlatform implements PlatformInterface
{
    /**
     * Check both arguments and return srid when possible.
     *
     * @param array<string, mixed> $column array MAY contain 'srid' key
     * @param ?int                 $srid   srid MAY be provided
     *
     * @throws InvalidValueException when SRID is not null nor an integer
     */
    protected static function checkSrid(array $column, ?int $srid): ?int
    {
        $srid ??= $column['srid'] ?? null;

        if (null !== $srid && !is_int($srid)) {
            $message = sprintf(
                'SRID SHALL be an integer, but a %s is provided',
                gettype($srid)
            );

            throw new InvalidValueException($message);
        }

        return $srid;
    }

    /**
     * Check both argument and return AbstractSpatialType when possible.
     *
     * @param array<string, mixed> $column array SHOULD contain 'type' key
     * @param ?AbstractSpatialType $type   type is now provided
     *
     * @throws MissingArgumentException when $column doesn't contain 'type' and AbstractSpatialType is null
     */
    protected static function checkType(array $column, ?AbstractSpatialType $type): AbstractSpatialType
    {
        $type ??= $column['type'] ?? null;

        if (!$type instanceof AbstractSpatialType) {
            throw new MissingArgumentException('Arguments aren\'t well defined. Please provide a type.');
        }

        return $type;
    }

    /**
     * Convert binary data to a php value.
     *
     * @param DoctrineSpatialTypeInterface $type    The abstract spatial type
     * @param resource|string              $sqlExpr the SQL expression
     *
     * @throws InvalidValueException when the projection cannot be read
     */
    public function convertBinaryToPhpValue(DoctrineSpatialTypeInterface $type, $sqlExpr): SpatialInterface
    {
        if (is_resource($sqlExpr)) {
            $sqlExpr = stream_get_contents($sqlExpr);
        }

        if (!is_string($sqlExpr)) {
            throw new InvalidValueException('Invalid resource value.');
        }

        return (new EwkbDecoderStrategy(['mode' => $this->getSpatialModel($type)]))->decode($sqlExpr);
    }

    /**
     * Convert string data to a php value.
     *
     * @param AbstractSpatialType $type    The abstract spatial type
     * @param string              $sqlExpr the SQL expression
     */
    public function convertStringToPhpValue(AbstractSpatialType $type, $sqlExpr): SpatialInterface
    {
        return (new EwktDecoderStrategy(['mode' => $this->getSpatialModel($type)]))->decode($sqlExpr);
    }

    /**
     * Hydrate WKT or WKB results returned by a direct DBAL projection.
     *
     * @param AbstractSpatialType $type  mapped type
     * @param resource|string     $value projected value
     */
    public function decodeGeometry(AbstractSpatialType $type, $value): SpatialInterface
    {
        if (is_string($value) && '' !== $value && ctype_alpha($value[0])) {
            return $this->convertStringToPhpValue($type, $value);
        }

        return $this->convertBinaryToPhpValue($type, $value);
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
        // This is a default implementation, but it can be overridden by specific platforms if needed.
        // The default implementation assumes that the format is function_name(parameters).
        // And the parameters are separated by commas.
        return sprintf('%s(%s)', $functionName, implode(', ', $parameters));
    }

    /**
     * Get an array of database types that map to this Doctrine type.
     *
     * @param AbstractSpatialType $type the spatial type
     *
     * @return string[]
     *
     * @throws UnsupportedTypeException when the provided type is not supported
     */
    public function getMappedDatabaseTypes(AbstractSpatialType $type): array
    {
        if (!$type->supportsPlatform($this)) {
            throw new UnsupportedTypeException(sprintf('Platform %s does not currently supported the type %s.', $this::class, $type::class));
        }

        $sqlType = mb_strtolower($type->getSQLType());

        if ($type instanceof GeographyType && 'geography' !== $sqlType) {
            $sqlType = sprintf('geography(%s)', $sqlType);
        }

        return [$sqlType];
    }

    /**
     * Resolve the spatial family declared by a Doctrine mapping.
     *
     * @param DoctrineSpatialTypeInterface $type Doctrine mapping
     */
    protected function getSpatialModel(DoctrineSpatialTypeInterface $type): SpatialModelEnum
    {
        return SpatialModelEnum::GEOGRAPHY->value === $type->getTypeFamily()
            ? SpatialModelEnum::GEOGRAPHY
            : SpatialModelEnum::GEOMETRY;
    }
}
