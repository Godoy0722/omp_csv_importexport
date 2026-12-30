<?php

/**
 * @file plugins/importexport/csv/tests/Unit/CachedAttributes/ContextScopedCacheTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class ContextScopedCacheTest
 *
 * @brief A CSV may cover several presses, so the genre and category caches must not mix them
 */

namespace APP\plugins\importexport\csv\tests\Unit\CachedAttributes;

use APP\plugins\importexport\csv\classes\cachedAttributes\CachedEntities;
use APP\plugins\importexport\csv\shared\tests\BaseTestCase;
use Illuminate\Support\LazyCollection;
use Mockery;
use PHPUnit\Framework\Attributes\CoversClass;
use PKP\category\Collector;
use PKP\db\DAORegistry;
use PKP\submission\Genre;
use PKP\submission\GenreDAO;

#[CoversClass(CachedEntities::class)]
class ContextScopedCacheTest extends BaseTestCase
{
    protected function getMockedDAOs(): array
    {
        return [...parent::getMockedDAOs(), 'GenreDAO'];
    }

    public function testGenreOfOnePressIsNotReusedForAnother(): void
    {
        $genreDao = Mockery::mock(GenreDAO::class);
        $genreDao->shouldReceive('getByKey')->andReturnUsing(function (string $key, int $contextId) {
            if ($contextId === 3) {
                return null;
            }
            $genre = new Genre();
            $genre->setId($contextId * 10);
            return $genre;
        });
        DAORegistry::registerDAO('GenreDAO', $genreDao);

        $this->assertSame(10, CachedEntities::getCachedGenreId('MANUSCRIPT', 1));
        $this->assertSame(20, CachedEntities::getCachedGenreId('MANUSCRIPT', 2));
        $this->assertNull(CachedEntities::getCachedGenreId('MANUSCRIPT', 3), 'A press without the genre gets the row error, not a crash');
    }

    public function testCategoryOfOnePressIsNotReusedForAnother(): void
    {
        $repository = $this->mockCategoryRepository();
        $repository->shouldReceive('getCollector')->andReturnUsing(function () {
            $contextId = null;
            $collector = Mockery::mock(Collector::class);
            $collector->shouldReceive('filterByContextIds')->andReturnUsing(function (array $contextIds) use (&$contextId, $collector) {
                $contextId = $contextIds[0];
                return $collector;
            });
            $collector->shouldReceive('getMany')->andReturnUsing(
                function () use (&$contextId) {
                    return LazyCollection::make([$this->createMockCategory(['id' => $contextId * 10, 'path' => 'history'])]);
                }
            );
            return $collector;
        });

        $this->assertSame(10, CachedEntities::getCachedCategory('history', 1)->getId());
        $this->assertSame(20, CachedEntities::getCachedCategory('history', 2)->getId());
    }
}
