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

use LongitudeOne\Spatial\DBAL\Platform\Internal\MariaDbValueCodec;
use LongitudeOne\Spatial\DBAL\Types\AbstractSpatialType;
use LongitudeOne\Spatial\Exception\MissingArgumentException;
use LongitudeOne\Spatial\Exception\UnsupportedTypeException;
use LongitudeOne\Spatial\PHP\Types\SpatialInterface;
use LongitudeOne\SpatialTypes\Interfaces\SpatialInterface as SpatialTypesValue;

/**
 * MariaDB spatial platform.
 *
 * @author  Derek J. Lambert <dlambert@dereklambert.com>
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://dlambert.mit-license.org MIT
 */
class MariaDB extends AbstractPlatform
{
    /**
     * Convert a legacy spatial value to a hexadecimal MariaDB parameter.
     *
     * @param AbstractSpatialType $type  The spatial type
     * @param SpatialInterface    $value The geometry object
     *
     * @throws UnsupportedTypeException when the provided type is not supported
     */
    public function convertToDatabaseValue(AbstractSpatialType $type, SpatialInterface $value): string
    {
        $this->checkSupportedType($type);

        return (new MariaDbValueCodec())->encodeLegacy($value);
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
     * Hydrate MariaDB's SRID-prefixed bytes using the mapped family.
     *
     * @param AbstractSpatialType $type  the mapped type
     * @param string              $value the hexadecimal projection prefixed with 0x
     *
     * @internal
     */
    public function decodeGeometry(AbstractSpatialType $type, string $value): SpatialTypesValue
    {
        return (new MariaDbValueCodec())->decodeGeometry($type, $value);
    }

    /**
     * Encode the mapped value as MariaDB's SRID-prefixed bytes.
     *
     * @param AbstractSpatialType $type  the mapped type
     * @param SpatialTypesValue   $value the value to store
     *
     * @internal
     */
    public function encodeGeometry(AbstractSpatialType $type, SpatialTypesValue $value): string
    {
        $this->checkSupportedType($type);

        return (new MariaDbValueCodec())->encodeGeometry($type, $value);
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
     * Confirm the mapped type is available on MariaDB.
     *
     * @param AbstractSpatialType $type the mapped type
     */
    private function checkSupportedType(AbstractSpatialType $type): void
    {
        if (!$type->supportsPlatform($this)) {
            throw new UnsupportedTypeException(sprintf('Type %s is not currently supported on platform %s.', $type::class, $this::class));
        }
    }
}
