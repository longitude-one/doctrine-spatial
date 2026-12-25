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

namespace LongitudeOne\Spatial\Tests\ORM\Query\AST\Functions\Standard;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use LongitudeOne\Spatial\ORM\Query\AST\Functions\Standard\StBoundary;
use LongitudeOne\Spatial\Tests\Helper\PersistantLineStringHelperTrait;
use LongitudeOne\Spatial\Tests\PersistOrmTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * ST_Boundary DQL function tests.
 *
 * @author  Derek J. Lambert <dlambert@dereklambert.com>
 * @author  Alexandre Tranchant <alexandre.tranchant@gmail.com>
 * @license https://dlambert.mit-license.org MIT
 *
 * @internal
 */
#[CoversClass(StBoundary::class)]
#[Group('dql')]
class StBoundaryTest extends PersistOrmTestCase
{
    use PersistantLineStringHelperTrait;

    /**
     * Set up the function type test.
     */
    protected function setUp(): void
    {
        $this->usesEntity(self::LINESTRING_ENTITY);
        $this->supportsPlatform(PostgreSQLPlatform::class);
        $this->supportsPlatform(SQLServerPlatform::class);
        // This function is not supported by mysql
        // TODO check if it's now supported by MySQL80

        parent::setUp();
    }

    /**
     * Test a DQL containing function to test in the select.
     */
    #[Group('geometry')]
    public function testFunction(): void
    {
        $straightLineString = $this->persistStraightLineString();
        $angularLineString = $this->persistAngularLineString();
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $query = $this->getEntityManager()->createQuery(
            'SELECT ST_AsText(ST_Boundary(l.lineString)), l.id AS fixtureId FROM LongitudeOne\Spatial\Tests\Fixtures\LineStringEntity l INDEX BY l.id'
        );
        $result = $query->getResult();

        $expected = [
            'MULTIPOINT((0 0),(5 5))',
            'MULTIPOINT((3 3),(5 22))',
        ];

        if ($this->getPlatform() instanceof SQLServerPlatform) {
            $expected = [
                'MULTIPOINT ((5 5), (0 0))',
                'MULTIPOINT ((5 22), (3 3))',
            ];
        }

        static::assertIsArray($result);
        static::assertCount(2, $result);
        $angularLineStringRow = $result[$angularLineString->getId()];
        static::assertIsArray($angularLineStringRow);
        $straightLineStringRow = $result[$straightLineString->getId()];
        static::assertIsArray($straightLineStringRow);
        static::assertCount(2, $straightLineStringRow);
        static::assertSame($expected[0], $straightLineStringRow[1]);
        static::assertCount(2, $angularLineStringRow);
        static::assertSame($expected[1], $angularLineStringRow[1]);
    }
}
