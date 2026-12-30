<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Commands/MonographSeriesImportTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class MonographSeriesImportTest
 *
 * @brief Series in several locales, their description and cover, and the position of a monograph in them
 */

namespace APP\plugins\importexport\csv\tests\Unit\Commands;

use APP\facades\Repo;
use APP\plugins\importexport\csv\classes\commands\MonographCommand;
use APP\plugins\importexport\csv\tests\MonographImportTestCase;
use APP\publication\Publication;
use APP\section\Section;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PKP\file\ContextFileManager;

#[CoversClass(MonographCommand::class)]
class MonographSeriesImportTest extends MonographImportTestCase
{
    private const BOOK = ['versionIdentifier' => 'b', 'version' => '1'];
    private const PT = ['locale' => 'pt_BR', 'monographTitle' => 'Um Livro'];

    private int $seriesBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seriesBefore = $this->countSeries();
    }

    private function countSeries(): int
    {
        return Repo::section()->getCollector()->filterByContextIds([$this->press->getId()])->getMany()->count();
    }

    private function assertCreatedSeries(int $expected): void
    {
        $this->assertSame($expected, $this->countSeries() - $this->seriesBefore);
    }

    private function seriesOf(Publication $publication): ?Section
    {
        $seriesId = $publication->getData('seriesId');

        return $seriesId ? Repo::section()->get($seriesId, $this->press->getId()) : null;
    }

    #[DataProvider('translatedSeriesCells')]
    public function testTranslatedRowAddsItsTitleToTheSeriesOfTheMonograph(array $cells): void
    {
        $this->importSuccessfully([
            self::BOOK + ['seriesTitle' => 'Test History', 'seriesPath' => 'test-history'],
            self::BOOK + self::PT + $cells,
        ]);

        $this->assertCreatedSeries(1);
        $series = $this->seriesOf($this->publications()[0]);
        $this->assertSame('test-history', $series->getPath());
        $this->assertSame(['en' => 'Test History', 'pt_BR' => 'História'], $series->getData('title'));
    }

    public static function translatedSeriesCells(): array
    {
        return [
            'title and path' => [['seriesTitle' => 'História', 'seriesPath' => 'test-history']],
            'path in another case' => [['seriesTitle' => 'História', 'seriesPath' => 'Test-History']],
            'title only' => [['seriesTitle' => 'História']],
        ];
    }

    public function testTranslatedRowWithoutSeriesKeepsTheSeries(): void
    {
        $this->importSuccessfully([
            self::BOOK + ['seriesTitle' => 'Test History', 'seriesPath' => 'test-history'],
            self::BOOK + self::PT,
        ]);

        $this->assertSame(['en' => 'Test History'], $this->seriesOf($this->publications()[0])->getData('title'));
    }

    public function testAnotherMonographInAnotherLocaleTranslatesTheSeriesOfItsPath(): void
    {
        $this->importSuccessfully([
            ['seriesTitle' => 'Test History', 'seriesPath' => 'test-history'],
            self::PT + ['seriesTitle' => 'História', 'seriesPath' => 'test-history'],
        ]);

        $this->assertCreatedSeries(1);
        [$first, $second] = $this->publications();
        $this->assertSame($first->getData('seriesId'), $second->getData('seriesId'));
        $this->assertSame(['en' => 'Test History', 'pt_BR' => 'História'], $this->seriesOf($first)->getData('title'));
    }

    public function testExistingTranslationOfASeriesIsNotOverwritten(): void
    {
        $this->importSuccessfully([
            ['seriesTitle' => 'Test History', 'seriesPath' => 'test-history'],
            ['seriesTitle' => 'Other name', 'seriesPath' => 'test-history'],
        ]);

        $this->assertSame(['en' => 'Test History'], $this->seriesOf($this->publications()[1])->getData('title'));
    }

    public function testTranslatedRowNamingAnotherSeriesIsRejectedAndTheMonographStays(): void
    {
        foreach ([false, true] as $dryMode) {
            $result = $this->import([
                ['seriesTitle' => 'Other', 'seriesPath' => 'test-other'],
                self::BOOK + ['seriesTitle' => 'Test History', 'seriesPath' => 'test-history'],
                self::BOOK + self::PT + ['seriesTitle' => 'Outra', 'seriesPath' => 'test-other'],
            ], $dryMode);

            $this->assertSame(1, $result['failedRows']);
            $reason = $this->failureReasons()[0];
            $this->assertStringContainsString('"test-other"', $reason);
            $this->assertStringContainsString('"test-history"', $reason);
            if (!$dryMode) {
                $this->assertSame('test-history', $this->seriesOf($this->publications()[1])->getPath());
            }
        }
    }

    public function testTranslatedRowMayAddASeriesToAMonographWithoutOne(): void
    {
        $this->importSuccessfully([self::BOOK, self::BOOK + self::PT + ['seriesTitle' => 'História', 'seriesPath' => 'test-history']]);

        $this->assertSame(['pt_BR' => 'História'], $this->seriesOf($this->publications()[0])->getData('title'));
    }

    public function testNewVersionMayMoveToAnotherSeries(): void
    {
        $this->importSuccessfully([
            self::BOOK + ['seriesTitle' => 'Test History', 'seriesPath' => 'test-history'],
            ['version' => '2', 'seriesTitle' => 'Other', 'seriesPath' => 'test-other'] + self::BOOK,
            ['version' => '3'] + self::BOOK,
        ]);

        $paths = array_map(fn ($publication) => $this->seriesOf($publication)->getPath(), $this->publications());
        $this->assertSame(['test-history', 'test-other', 'test-other'], $paths);
    }

    /** The series created by a row that fails afterwards is rolled back, so the next row must not reuse it. */
    public function testRowAfterAFailedRowCreatesTheSeriesAgain(): void
    {
        $result = $this->import([
            ['seriesTitle' => 'Test History', 'seriesPath' => 'test-history', 'categories' => str_repeat('c', 300)],
            ['monographTitle' => 'Good', 'seriesTitle' => 'Test History', 'seriesPath' => 'test-history'],
        ]);

        $this->assertSame(1, $result['failedRows'], implode($this->failureReasons()));
        $this->assertSame('test-history', $this->seriesOf($this->publications()[0])?->getPath());
    }

    public function testPositionIsStoredAndInheritedByTheNextVersion(): void
    {
        $this->importSuccessfully([
            self::BOOK + ['seriesPath' => 'test-history', 'seriesPosition' => 'Volume 2'],
            self::BOOK + self::PT,
            ['version' => '2'] + self::BOOK,
            ['version' => '3', 'seriesPosition' => 'Volume 3'] + self::BOOK,
        ]);

        $this->assertSame(
            ['Volume 2', 'Volume 2', 'Volume 3'],
            array_map(fn ($publication) => $publication->getData('seriesPosition'), $this->publications())
        );
    }

    public function testDescriptionIsSanitizedAndStoredPerLocaleWithoutReplacingAnExistingOne(): void
    {
        $this->importSuccessfully([
            self::BOOK + ['seriesPath' => 'test-history', 'seriesDescription' => '<p>About</p><script>alert(1)</script>'],
            self::BOOK + self::PT + ['seriesTitle' => 'História', 'seriesDescription' => '<p>Sobre</p>'],
            ['seriesPath' => 'test-history', 'seriesDescription' => '<p>Changed</p>'],
        ]);

        $this->assertSame(['en' => '<p>About</p>', 'pt_BR' => '<p>Sobre</p>'], $this->seriesOf($this->publications()[0])->getData('description'));
    }

    public function testCoverIsStoredWithAThumbnailAsTheSeriesFormDoes(): void
    {
        $this->givenPng('series.png', 1000, 500);
        $this->givenPng('other.png', 50, 50);
        $this->importSuccessfully([
            ['seriesPath' => 'test-history', 'seriesCoverImage' => 'series.png'],
            ['seriesPath' => 'test-history', 'seriesCoverImage' => 'other.png'],
        ]);

        $series = $this->seriesOf($this->publications()[0]);
        $image = $series->getImage();
        $this->assertSame($series->getId() . '-series.png', $image['name']);
        $this->assertSame([1000, 500], [(int) $image['width'], (int) $image['height']]);
        $this->assertSame('series.png', $image['uploadName'], 'The cover the series already has is kept');

        $directory = (new ContextFileManager($this->press->getId()))->getBasePath() . '/series/';
        $this->assertFileEquals("{$this->sourceDir}/series.png", $directory . $image['name']);
        [$width, $height] = getimagesize($directory . $image['thumbnailName']);
        $this->assertSame([$width, $height], [(int) $image['thumbnailWidth'], (int) $image['thumbnailHeight']]);
        $this->assertLessThanOrEqual((int) $this->press->getData('coverThumbnailsMaxWidth'), $width);
        $this->assertEqualsWithDelta(2, $width / $height, 0.1);
    }

    #[DataProvider('invalidSeriesCells')]
    public function testInvalidSeriesCellsRejectTheRow(array $cells, string $expectedReason): void
    {
        $this->givenFiles('fake.png', 'cover.webp');

        foreach ([false, true] as $dryMode) {
            $result = $this->import([$cells], $dryMode);
            $this->assertSame(1, $result['failedRows']);
            $this->assertStringContainsString($expectedReason, $this->failureReasons()[0]);
        }
        $this->assertCreatedSeries(0);
    }

    public static function invalidSeriesCells(): array
    {
        return [
            'position without series' => [['seriesPosition' => '1'], 'seriesPosition'],
            'description without series' => [['seriesDescription' => 'x'], 'seriesDescription'],
            'cover without series' => [['seriesCoverImage' => 'fake.png'], 'fake.png'],
            'cover missing' => [['seriesPath' => 'test-s', 'seriesCoverImage' => 'gone.png'], 'gone.png'],
            'cover is not an image' => [['seriesPath' => 'test-s', 'seriesCoverImage' => 'fake.png'], 'fake.png'],
            'cover type the series form refuses' => [['seriesPath' => 'test-s', 'seriesCoverImage' => 'cover.webp'], 'cover.webp'],
            'cover outside the folder' => [['seriesPath' => 'test-s', 'seriesCoverImage' => '../fake.png'], '../fake.png'],
        ];
    }
}
