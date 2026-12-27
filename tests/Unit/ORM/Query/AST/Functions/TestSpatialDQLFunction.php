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

namespace LongitudeOne\Spatial\Tests\Unit\ORM\Query\AST\Functions;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use LongitudeOne\Spatial\ORM\Query\AST\Functions\AbstractSpatialDQLFunction;

final class TestSpatialDQLFunction extends AbstractSpatialDQLFunction
{
    public const DEPRECATION_LINK = 'test://deprecated-spatial-platform';

    /**
     * Add an expression through the protected API.
     *
     * @param string $expression Expression to add
     */
    public function addExpression(string $expression): void
    {
        $this->addGeometryExpression($expression);
    }

    /**
     * Check a platform through the protected API.
     *
     * @param AbstractPlatform $platform Platform to check
     */
    public function checkPlatform(AbstractPlatform $platform): true
    {
        return $this->validatePlatform($platform);
    }

    /** Test helper method. */
    protected function getDeprecatedPlatforms(): array
    {
        return [MySQLPlatform::class => [
            'link' => self::DEPRECATION_LINK,
            'message' => 'Test spatial function is deprecated on MySQL.',
        ]];
    }

    /** Test helper method. */
    protected function getFunctionName(): string
    {
        return 'ST_Test';
    }

    /** Test helper method. */
    protected function getMaxParameter(): int
    {
        return 1;
    }

    /** Test helper method. */
    protected function getMinParameter(): int
    {
        return 1;
    }

    /** Test helper method. */
    protected function getPlatforms(): array
    {
        return [MySQLPlatform::class];
    }
}
