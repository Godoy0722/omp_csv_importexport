<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Processors/CategoriesProcessorTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CategoriesProcessorTest
 *
 * @brief Tests for CategoriesProcessor class - testing category parsing and processing logic
 */

namespace APP\plugins\importexport\csv\tests\Unit\Processors;

use APP\plugins\importexport\csv\classes\cachedAttributes\CachedEntities;
use APP\plugins\importexport\csv\classes\processors\CategoriesProcessor;
use APP\plugins\importexport\csv\tests\BaseTestCase;
use APP\plugins\importexport\csv\tests\Fixtures\CsvTestDataBuilder;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\MockInterface;
use PKP\category\Category;

/**
 * @covers \APP\plugins\importexport\csv\classes\processors\CategoriesProcessor
 */
class CategoriesProcessorTest extends BaseTestCase
{
    /** Ids no real publication of the test database has */
    private const PUBLICATION_ID = 900010;
    private const BASE_PUBLICATION_ID = 900011;

    protected function setUp(): void
    {
        parent::setUp();
        $this->beginDatabaseTransaction();
    }

    protected function tearDown(): void
    {
        $this->rollbackDatabaseTransaction();
        parent::tearDown();
    }

    /** Category repository whose assignments reach the database, inside the test's transaction. */
    private function mockCategories(): MockInterface
    {
        $repository = $this->mockCategoryRepository();
        $repository->dao->shouldReceive('insertPublicationAssignment')->passthru();
        $repository->dao->shouldReceive('deletePublicationAssignments')->passthru();

        return $repository;
    }

    private function assign(int $publicationId, int ...$categoryIds): void
    {
        foreach ($categoryIds as $categoryId) {
            DB::table('categories')->insertOrIgnore(['category_id' => $categoryId, 'context_id' => 1, 'path' => "test-{$categoryId}"]);
            DB::table('publication_categories')->insert(['publication_id' => $publicationId, 'category_id' => $categoryId]);
        }
    }

    /** @return int[] */
    private function assignedCategoryIds(): array
    {
        return DB::table('publication_categories')
            ->where('publication_id', self::PUBLICATION_ID)
            ->orderBy('category_id')
            ->pluck('category_id')
            ->all();
    }

    public function testParsesSingleCategory(): void
    {
        $categoriesString = 'Research Article';
        $categories = array_map('trim', explode(';', $categoriesString));

        $this->assertCount(1, $categories);
        $this->assertEquals('Research Article', $categories[0]);
    }

    public function testParsesMultipleCategories(): void
    {
        $categoriesString = 'Research Article;Review Paper;Case Study';
        $categories = array_map('trim', explode(';', $categoriesString));

        $this->assertCount(3, $categories);
        $this->assertEquals('Research Article', $categories[0]);
        $this->assertEquals('Review Paper', $categories[1]);
        $this->assertEquals('Case Study', $categories[2]);
    }

    public function testTrimsCategoryWhitespace(): void
    {
        $categoriesString = '  Research Article  ;  Review Paper  ';
        $categories = array_map('trim', explode(';', $categoriesString));

        $this->assertEquals('Research Article', $categories[0]);
        $this->assertEquals('Review Paper', $categories[1]);
    }

    public function testHandlesEmptyCategoriesString(): void
    {
        $categoriesString = '';
        $categories = array_filter(array_map('trim', explode(';', $categoriesString)));

        $this->assertEmpty($categories);
    }

    public function testCategoryPathGeneration(): void
    {
        $categoryTitle = 'Research Article';
        $path = mb_strtolower($categoryTitle);

        $this->assertEquals('research article', $path);
    }

    public function testCategoryPathPreservesUnicode(): void
    {
        $categoryTitle = 'Artigo de Pesquisa';
        $path = mb_strtolower($categoryTitle);

        $this->assertEquals('artigo de pesquisa', $path);
    }

    public function testCategoriesFromDataObject(): void
    {
        $data = CsvTestDataBuilder::submission()
            ->withCategories('Research Article;Review')
            ->buildObject();

        $this->assertEquals('Research Article;Review', $data->categories);
    }

    public function testEmptyCategoriesFromDataObject(): void
    {
        $data = CsvTestDataBuilder::submission()
            ->withCategories('')
            ->buildObject();

        $this->assertTrue(empty($data->categories));
    }

    public function testHandlesUnicodeCategories(): void
    {
        $categoriesString = 'Artigo de Pesquisa;研究论文';
        $categories = array_map('trim', explode(';', $categoriesString));

        $this->assertCount(2, $categories);
        $this->assertEquals('Artigo de Pesquisa', $categories[0]);
        $this->assertEquals('研究论文', $categories[1]);
    }

    public function testCategoryDataStructure(): void
    {
        $categoryData = [
            'id' => 1,
            'contextId' => 1,
            'title' => ['en' => 'Research Article'],
            'path' => 'research article',
        ];

        $this->assertArrayHasKey('id', $categoryData);
        $this->assertArrayHasKey('contextId', $categoryData);
        $this->assertArrayHasKey('title', $categoryData);
        $this->assertArrayHasKey('path', $categoryData);
    }

    public function testMultiLocaleCategoryTitle(): void
    {
        $titles = [
            'en' => 'Research Article',
            'pt_BR' => 'Artigo de Pesquisa',
        ];

        $this->assertArrayHasKey('en', $titles);
        $this->assertArrayHasKey('pt_BR', $titles);
        $this->assertEquals('Research Article', $titles['en']);
        $this->assertEquals('Artigo de Pesquisa', $titles['pt_BR']);
    }

    public function testProcessReturnsEarlyWhenEmpty(): void
    {
        CategoriesProcessor::process('', 'en', 1, self::PUBLICATION_ID);

        $this->assertSame([], $this->assignedCategoryIds());
    }

    public function testProcessReturnsEarlyWhenWhitespaceOnly(): void
    {
        CategoriesProcessor::process('   ', 'en', 1, self::PUBLICATION_ID);

        $this->assertSame([], $this->assignedCategoryIds());
    }

    public function testProcessUsesCachedCategory(): void
    {
        $this->mockCategories();

        $category = $this->createMockCategory(['id' => 5, 'path' => 'research article']);
        CachedEntities::$categories[1]['research article'] = $category;

        CategoriesProcessor::process('Research Article', 'en', 1, self::PUBLICATION_ID);

        $this->assertSame([5], $this->assignedCategoryIds());
    }

    public function testProcessCreatesNewCategoryWhenNotCached(): void
    {
        $addCallCount = 0;

        $catRepoMock = $this->mockCategories();
        $catRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return 42;
        });

        CategoriesProcessor::process('New Category', 'en', 1, self::PUBLICATION_ID);

        $this->assertEquals(1, $addCallCount);
        $this->assertSame([42], $this->assignedCategoryIds());
    }

    public function testProcessMixesCachedAndNewCategories(): void
    {
        $addCallCount = 0;

        $catRepoMock = $this->mockCategories();
        $catRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return 99;
        });

        $cachedCategory = $this->createMockCategory(['id' => 5, 'path' => 'existing']);
        CachedEntities::$categories[1]['existing'] = $cachedCategory;

        CategoriesProcessor::process('Existing;New One', 'en', 1, self::PUBLICATION_ID);

        $this->assertEquals(1, $addCallCount);
        $this->assertSame([5, 99], $this->assignedCategoryIds());
    }

    public function testProcessSkipsEmptyCategoryPaths(): void
    {
        $catRepoMock = $this->mockCategories();
        $catRepoMock->shouldReceive('add')->andReturn(42, 43);

        CategoriesProcessor::process('Valid;;Also Valid;', 'en', 1, self::PUBLICATION_ID);

        $this->assertSame([42, 43], $this->assignedCategoryIds());
    }

    public function testProcessSetsCorrectCategoryProperties(): void
    {
        $capturedCategory = null;

        $catRepoMock = $this->mockCategories();
        $catRepoMock->shouldReceive('add')->andReturnUsing(function ($cat) use (&$capturedCategory) {
            $capturedCategory = $cat;
            return 1;
        });

        CategoriesProcessor::process('Research Article', 'en', 5, self::PUBLICATION_ID);

        $this->assertEquals(5, $capturedCategory->getContextId());
        $this->assertEquals('Research Article', $capturedCategory->getTitle('en'));
        $this->assertNull($capturedCategory->getParentId());
        $this->assertEquals(REALLY_BIG_NUMBER, $capturedCategory->getSequence());
        $this->assertEquals('research article', $capturedCategory->getPath());
    }

    public function testProcessDoesNotAssignWhenAllPathsEmpty(): void
    {
        $this->mockCategories();

        CategoriesProcessor::process(';;', 'en', 1, self::PUBLICATION_ID);

        $this->assertSame([], $this->assignedCategoryIds());
    }

    public function testProcessForVersionDeletesExistingAndCreatesNew(): void
    {
        $this->mockCategories();

        $this->assign(self::PUBLICATION_ID, 900099);

        CategoriesProcessor::processForVersion('New Category', 'en', 1, self::PUBLICATION_ID);

        $this->assertSame([1], $this->assignedCategoryIds());
    }

    public function testProcessForVersionClonesBaseWhenEmpty(): void
    {
        $this->mockCategories();

        $this->assign(self::BASE_PUBLICATION_ID, 900010, 900020);

        $basePublication = new \APP\publication\Publication();
        $basePublication->setId(self::BASE_PUBLICATION_ID);

        CategoriesProcessor::processForVersion('', 'en', 1, self::PUBLICATION_ID, $basePublication);

        $this->assertSame([900010, 900020], $this->assignedCategoryIds());
    }

    public function testProcessForVersionCallsProcessWhenEmptyAndNoBase(): void
    {
        $this->mockCategories();

        CategoriesProcessor::processForVersion('', 'en', 1, self::PUBLICATION_ID);

        // process('') returns early, no assignment
        $this->assertSame([], $this->assignedCategoryIds());
    }

    public function testProcessForVersionCallsProcessWhenBaseHasNoCategories(): void
    {
        $this->mockCategories();

        $basePublication = new \APP\publication\Publication();
        $basePublication->setId(self::BASE_PUBLICATION_ID);

        // No categories for base publication in DB
        CategoriesProcessor::processForVersion('', 'en', 1, self::PUBLICATION_ID, $basePublication);

        // Empty base categories → falls through to process('') which returns early
        $this->assertSame([], $this->assignedCategoryIds());
    }

    public function testProcessForVersionWithCachedCategory(): void
    {
        $this->mockCategories();

        $cachedCategory = $this->createMockCategory(['id' => 7, 'path' => 'research']);
        CachedEntities::$categories[1]['research'] = $cachedCategory;

        CategoriesProcessor::processForVersion('Research', 'en', 1, self::PUBLICATION_ID);

        $this->assertSame([7], $this->assignedCategoryIds());
    }

    public function testProcessMultiLocaleReturnsEarlyWhenEmpty(): void
    {
        $addCallCount = 0;
        $catRepoMock = $this->mockCategories();
        $catRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return 1;
        });

        CategoriesProcessor::processMultiLocale('', 'pt_BR', 1, self::PUBLICATION_ID);

        $this->assertEquals(0, $addCallCount);
    }

    public function testProcessMultiLocaleReturnsEarlyWhenWhitespaceOnly(): void
    {
        $addCallCount = 0;
        $catRepoMock = $this->mockCategories();
        $catRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return 1;
        });

        CategoriesProcessor::processMultiLocale('   ', 'pt_BR', 1, self::PUBLICATION_ID);

        $this->assertEquals(0, $addCallCount);
    }

    public function testProcessMultiLocaleUpdatesExistingCategoryTitle(): void
    {
        $this->mockCategories();

        $categoryMock = Mockery::mock(Category::class)->makePartial();
        $categoryMock->shouldReceive('getLocalizedData')->with('title', 'pt_BR')->andReturn(null);
        $categoryMock->shouldReceive('setTitle')->with('Artigo de Pesquisa', 'pt_BR')->once();

        CachedEntities::$categories[1]['artigo de pesquisa'] = $categoryMock;

        CategoriesProcessor::processMultiLocale('Artigo de Pesquisa', 'pt_BR', 1, self::PUBLICATION_ID);

        $this->assertTrue(true);
    }

    public function testProcessMultiLocaleSkipsUpdateWhenTitleMatches(): void
    {
        $updateCallCount = 0;
        $catRepoMock = $this->mockCategories();
        $catRepoMock->dao->shouldReceive('update')->andReturnUsing(function () use (&$updateCallCount) {
            $updateCallCount++;
            return true;
        });

        $categoryMock = Mockery::mock(Category::class)->makePartial();
        $categoryMock->shouldReceive('getLocalizedData')->with('title', 'pt_BR')->andReturn('Artigo de Pesquisa');

        CachedEntities::$categories[1]['artigo de pesquisa'] = $categoryMock;

        CategoriesProcessor::processMultiLocale('Artigo de Pesquisa', 'pt_BR', 1, self::PUBLICATION_ID);

        $this->assertEquals(0, $updateCallCount);
    }

    public function testProcessMultiLocaleSkipsEmptyPaths(): void
    {
        $this->mockCategories();

        $categoryMock = Mockery::mock(Category::class)->makePartial();
        $categoryMock->shouldReceive('getLocalizedData')->with('title', 'pt_BR')->andReturn(null);
        $categoryMock->shouldReceive('setTitle')->once();

        CachedEntities::$categories[1]['valid'] = $categoryMock;

        // ";;" contains only empty paths plus one valid
        CategoriesProcessor::processMultiLocale('Valid;;', 'pt_BR', 1, 10);

        $this->assertTrue(true);
    }

    public function testProcessMultiLocaleCreatesNewCategoryWhenNotCached(): void
    {
        $catRepoMock = $this->mockCategories();
        $catRepoMock->shouldReceive('add')->andReturn(42);

        CategoriesProcessor::processMultiLocale('New Category', 'pt_BR', 1, self::PUBLICATION_ID);

        $this->assertSame([42], $this->assignedCategoryIds());
    }

    public function testProcessMultiLocaleDoesNotDuplicateExistingAssignment(): void
    {
        $catRepoMock = $this->mockCategories();
        $catRepoMock->shouldReceive('add')->andReturn(900042);

        $this->assign(self::PUBLICATION_ID, 900042);

        CategoriesProcessor::processMultiLocale('New Category', 'pt_BR', 1, self::PUBLICATION_ID);

        $this->assertSame([900042], $this->assignedCategoryIds());
    }

    public function testCategoryNamedTwiceIsAssignedOnce(): void
    {
        $this->mockCategories();
        CachedEntities::$categories[1]['history'] = $this->createMockCategory(['id' => 5, 'path' => 'history']);

        CategoriesProcessor::process('History;history', 'en', 1, self::PUBLICATION_ID);

        $this->assertSame([5], $this->assignedCategoryIds());
    }
}
