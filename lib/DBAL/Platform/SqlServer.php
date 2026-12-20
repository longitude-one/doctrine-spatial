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

use LongitudeOne\Spatial\DBAL\Platform\Internal\SqlServerValueCodec;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Exception\MissingArgumentException;
use LongitudeOne\Spatial\Exception\UnsupportedTypeException;
use LongitudeOne\SpatialCore\Enum\SpatialModelEnum;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface;

/**
 * SqlServer spatial platform.
 *
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 */
class SqlServer extends AbstractPlatform
{
    /**
     * Default SRID for SQL Server.
     */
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

        return (new SqlServerValueCodec())->encodeGeometry($type, $value);
    }

    /**
     * Convert to database value to SQL.
     *
     * @param AbstractSpatialType $type    The spatial type
     * @param string              $sqlExpr The SQL expression
     */
    public function convertToDatabaseValueSql(AbstractSpatialType $type, $sqlExpr): string
    {
        $family = SpatialModelEnum::GEOGRAPHY->value === $type->getTypeFamily() ? 'geography' : 'geometry';

        // A constructor can return an invalid shape or a valid V2 shape. Reject both in the
        // statement itself. A scalar expression cannot THROW, so force a conversion error
        // on the rejected branch, without including the user's coordinates in the error.
        return <<<SQL
            (SELECT CASE
                WHEN token IS NULL THEN NULL
                WHEN shape.STIsValid() = 1 AND SUBSTRING(CAST(shape AS varbinary(max)), 5, 1) = 0x01 THEN shape
                ELSE CAST(CONCAT('InvalidOrUnsupportedSpatialValue', LEFT(token, 1)) AS {$family})
            END
            FROM (VALUES (CONVERT(varchar(max), {$sqlExpr}))) AS binding(token)
            CROSS APPLY (VALUES (CHARINDEX(';', token))) AS delimiter(pos)
            CROSS APPLY (VALUES (CONVERT(int, SUBSTRING(token, 2, pos - 2)),
                SUBSTRING(token, pos + 1, 2147483647))) AS parts(srid, payload)
            CROSS APPLY (VALUES (CASE LEFT(token, 1)
                WHEN 'N' THEN CAST(CONVERT(varbinary(max), payload, 2) AS {$family})
                WHEN 'T' THEN {$family}::STGeomFromText(payload, srid)
                WHEN 'B' THEN {$family}::STGeomFromWKB(CONVERT(varbinary(max), payload, 2), srid)
            END)) AS candidate(shape))
            SQL;
    }

    /**
     * Convert to php value to SQL.
     *
     * @param AbstractSpatialType $type    The spatial type
     * @param string              $sqlExpr The SQL expression
     */
    public function convertToPhpValueSql(AbstractSpatialType $type, $sqlExpr): string
    {
        return sprintf('CAST(%s AS varbinary(max))', $sqlExpr);
    }

    /**
     * Decode the raw SQL Server native projection.
     *
     * @param AbstractSpatialType $type  mapped type
     * @param resource|string     $value native projection returned by the driver
     */
    public function decodeGeometry(AbstractSpatialType $type, $value): SpatialInterface
    {
        return (new SqlServerValueCodec())->decodeGeometry($type, $value);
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
        $sqlServerFunctionName = str_replace('_', '', $functionName);

        // SQL Server requires an SRID for geography constructors, so we add the default one when it is omitted.
        if ('ST_GeographyFromText' === $functionName && 1 === count($parameters)) {
            $parameters[] = self::DEFAULT_SRID;
        }

        // SQL Server also expects an explicit SRID for geometry constructors, so we provide zero when it is missing.
        if ('ST_GeomFromText' === $functionName && 1 === count($parameters)) {
            $parameters[] = 0;
        }

        return match ($sqlServerFunctionName) {
            // These are properties, not methods, so we don't add parentheses
            'Lat', 'Long', 'STX', 'STY' => sprintf('(%s).%s', $parameters[0], $sqlServerFunctionName),

            // These are functions, so we add parentheses after the function name
            'STGeomFromText', 'STGeomFromWKB', 'STMLineFromWKB', 'STMPointFromWKB',
            'STMPolyFromWKB', 'STPointFromWKB',
            'STPolyFromWKB' => sprintf('geometry::%s(%s)', $sqlServerFunctionName, implode(', ', $parameters)),
            'STLineStringFromWKB' => sprintf('geometry::STLineFromWKB(%s)', implode(', ', $parameters)),
            'STGeographyFromText' => sprintf('geography::STGeomFromText(%s)', implode(', ', $parameters)),

            // STPerimeter doesn't exists on SQLServer, but you can use STLength
            'STPerimeter' => sprintf('(%s).%s', $parameters[0], 'STLength()'),
            'STSRID' => sprintf('(%s).STSrid', $parameters[0]),

            // These are methods, so we add parentheses
            default => sprintf('(%s).%s(%s)', $parameters[0], $sqlServerFunctionName, implode(', ', array_slice($parameters, 1))),
        };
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

        if (SpatialModelEnum::GEOGRAPHY->value === $type->getTypeFamily()) {
            return 'GEOGRAPHY';
        }

        // SQL Server only supports GEOMETRY and GEOGRAPHY as column types:
        // there are no distinct POINT, LINESTRING, POLYGON, etc. at the schema level.

        return 'GEOMETRY';
    }
}
