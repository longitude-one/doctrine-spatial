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

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\Deprecations\Deprecation;
use LongitudeOne\Spatial\Exception\InvalidValueException;
use LongitudeOne\Spatial\Exception\UnsupportedPlatformException;
use LongitudeOne\Spatial\ORM\Query\AST\Functions\AbstractSpatialDQLFunction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversClass(AbstractSpatialDQLFunction::class)]
#[Group('php')]
class AbstractSpatialDQLFunctionTest extends TestCase
{
    /** Test a previously uncovered branch. */
    public function testRejectsStringGeometryExpression(): void
    {
        $function = new TestSpatialDQLFunction('ST_Test');

        $this->expectException(InvalidValueException::class);
        $this->expectExceptionMessageIsOrContains('Expression must be a node.');

        $function->addExpression('point');
    }

    /** Test a previously uncovered branch. */
    public function testRejectsUnsupportedPlatform(): void
    {
        $function = new TestSpatialDQLFunction('ST_Test');

        $this->expectException(UnsupportedPlatformException::class);
        $this->expectExceptionMessageIsOrContains('PostgreSQLPlatform');

        $function->checkPlatform(new PostgreSQLPlatform());
    }

    /** Test a previously uncovered branch. */
    public function testReportsDeprecatedSupportedPlatform(): void
    {
        Deprecation::enableTrackingDeprecations();

        $function = new TestSpatialDQLFunction('ST_Test');

        $function->checkPlatform(new MySQLPlatform());
        static::assertArrayHasKey(TestSpatialDQLFunction::DEPRECATION_LINK, Deprecation::getTriggeredDeprecations());
    }
}
