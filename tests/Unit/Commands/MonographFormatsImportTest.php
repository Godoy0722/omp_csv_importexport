<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Commands/MonographFormatsImportTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class MonographFormatsImportTest
 *
 * @brief Formats, supplementary files, chapter files and view counts created by the monograph import
 */

namespace APP\plugins\importexport\csv\tests\Unit\Commands;

use APP\core\Application;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedDaos;
use APP\plugins\importexport\csv\classes\commands\MonographCommand;
use APP\plugins\importexport\csv\tests\MonographImportTestCase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PKP\db\DAORegistry;
use PKP\submissionFile\SubmissionFile;

#[CoversClass(MonographCommand::class)]
class MonographFormatsImportTest extends MonographImportTestCase
{
    public function testFormatIsNamedAfterItsFileWhenNoLabelIsGiven(): void
    {
        $this->givenFiles('book.epub');
        $this->importSuccessfully([['filename' => 'book.epub']]);

        $this->assertSame(['EPUB' => ['book.epub']], $this->fileNamesByFormat($this->publications()[0]));
    }

    public function testEveryFileBecomesAFormatWithItsLabelAndYearInCsvOrder(): void
    {
        $this->givenFiles('book.pdf', 'book.epub', 'book.mobi');
        $this->importSuccessfully([[
            'filename' => 'book.pdf; book.epub;book.mobi',
            'formatLabels' => 'Print-ready PDF;;Kindle',
            'year' => '2023',
        ]]);

        $publication = $this->publications()[0];
        $this->assertSame(
            ['Print-ready PDF' => ['book.pdf'], 'EPUB' => ['book.epub'], 'Kindle' => ['book.mobi']],
            $this->fileNamesByFormat($publication)
        );
        foreach ($this->formats($publication) as $format) {
            $dates = CachedDaos::getPublicationDateDao()->getByPublicationFormatId($format->getId())->toArray();
            $this->assertSame(['2023'], array_values(array_map(fn ($date) => $date->getDate(), $dates)));
        }
        $this->assertSame('content of book.epub', $this->storedContent($this->filesOf($this->formats($publication)[1])[0]));
    }

    public function testHtmlOnlyRowGetsOneNamedFormatThatCarriesTheYear(): void
    {
        $this->givenFiles('book.html', 'style.css');
        $this->importSuccessfully([['htmlGalley' => 'book.html;style.css', 'year' => '2023']]);

        $publication = $this->publications()[0];
        $this->assertSame(['HTML' => ['book.html']], $this->fileNamesByFormat($publication));
        $this->assertCount(1, CachedDaos::getPublicationDateDao()->getByPublicationFormatId($this->formats($publication)[0]->getId())->toArray());
    }

    public function testRowWithoutFilesKeepsOneNamedFormat(): void
    {
        $this->importSuccessfully([['year' => '2023']]);

        $this->assertSame(['PDF' => []], $this->fileNamesByFormat($this->publications()[0]));
    }

    #[DataProvider('invalidFormatCells')]
    public function testInvalidFormatCellsRejectTheRowInImportAndDryMode(array $cells, string $expectedReason): void
    {
        $this->givenFiles('book.pdf', 'book.epub', 'data.csv.txt');

        foreach ([false, true] as $dryMode) {
            $result = $this->import([$cells], $dryMode);

            $this->assertSame(1, $result['failedRows']);
            $this->assertStringContainsString($expectedReason, $this->failureReasons()[0]);
        }
        $this->assertSame([], $this->publications());
    }

    public static function invalidFormatCells(): array
    {
        return [
            'fewer labels than files' => [['filename' => 'book.pdf;book.epub', 'formatLabels' => 'PDF'], 'filename has 2 files, but formatLabels has 1'],
            'labels without files' => [['formatLabels' => 'PDF'], 'formatLabels'],
            'missing second file' => [['filename' => 'book.pdf;gone.epub'], 'gone.epub'],
            'file outside the folder' => [['filename' => '../book.pdf'], '../book.pdf'],
            'empty file position' => [['filename' => 'book.pdf;;book.epub'], 'position 2'],
            'views count' => [['filename' => 'book.pdf;book.epub', 'formatViews' => '10'], 'filename has 2 files, but formatViews has 1'],
            'views without files' => [['formatViews' => '10'], 'formatViews'],
            'views not a number' => [['filename' => 'book.pdf', 'formatViews' => '-3'], 'formatViews'],
            'monograph views not a number' => [['monographViews' => '1.5'], 'monographViews'],
            'supplementary labels count' => [['suppFilenames' => 'data.csv.txt', 'suppLabels' => 'A;B'], 'suppLabels'],
            'supplementary without label' => [['suppFilenames' => 'data.csv.txt'], 'suppLabels'],
            'supplementary descriptions count' => [['suppFilenames' => 'data.csv.txt', 'suppLabels' => 'A', 'suppDescriptions' => 'a;b'], 'suppDescriptions'],
            'supplementary file missing' => [['suppFilenames' => 'gone.zip', 'suppLabels' => 'A'], 'gone.zip'],
            'supplementary label without file' => [['suppLabels' => 'A'], 'suppFilenames'],
        ];
    }

    public function testSupplementaryFilesGetTheirOwnFormatGenreAndDescription(): void
    {
        $this->givenFiles('book.pdf', 'data.txt', 'code.zip');
        $this->importSuccessfully([[
            'filename' => 'book.pdf',
            'suppFilenames' => 'data.txt;code.zip',
            'suppLabels' => 'Dataset;Source code',
            'suppDescriptions' => 'Raw data;',
        ]]);

        $publication = $this->publications()[0];
        $this->assertSame(['PDF' => ['book.pdf'], 'Dataset' => ['data.txt'], 'Source code' => ['code.zip']], $this->fileNamesByFormat($publication));

        $dataset = $this->filesOf($this->formats($publication)[1])[0];
        $this->assertSame('Raw data', $dataset->getData('description', 'en'));
        $genre = DAORegistry::getDAO('GenreDAO')->getById($dataset->getData('genreId'));
        $this->assertTrue((bool) $genre->getSupplementary());
    }

    /** Readers only get files that belong to an available format (CatalogBookHandler::book() and ::download()). */
    public function testChapterFilesAreAvailableToReadersInTheFormatOfTheirType(): void
    {
        $this->givenFiles('book.pdf', 'one.pdf', 'one.epub');
        $this->importSuccessfully([['filename' => 'book.pdf', 'chapterTitle' => 'One', 'chapterFiles' => 'one.pdf,one.epub']]);

        $publication = $this->publications()[0];
        $this->assertSame(['PDF' => ['book.pdf', 'one.pdf'], 'EPUB' => ['one.epub']], $this->fileNamesByFormat($publication));

        [$bookFile, $chapterFile] = $this->filesOf($this->formats($publication)[0]);
        $this->assertSame(SubmissionFile::SUBMISSION_FILE_PROOF, $chapterFile->getData('fileStage'));
        $this->assertNotNull($chapterFile->getDirectSalesPrice());
        $this->assertSame($this->chapters($publication)[0]->getId(), (int) $chapterFile->getData('chapterId'));
        $this->assertEmpty($bookFile->getData('chapterId'));
    }

    public function testChapterFilesGoToTheChapterAtTheSamePosition(): void
    {
        $this->givenFiles('two.pdf');
        $this->importSuccessfully([['chapterTitle' => 'One;Two', 'chapterFiles' => ';two.pdf', 'year' => '2023']]);

        $publication = $this->publications()[0];
        $this->assertSame(['PDF' => ['two.pdf']], $this->fileNamesByFormat($publication));
        $format = $this->formats($publication)[0];
        $this->assertSame($this->chapters($publication)[1]->getId(), (int) $this->filesOf($format)[0]->getData('chapterId'));
        $this->assertCount(1, CachedDaos::getPublicationDateDao()->getByPublicationFormatId($format->getId())->toArray());
    }

    public function testTranslatedRowRepeatingTheChapterFileDoesNotDuplicateIt(): void
    {
        $this->givenFiles('book.pdf', 'one.pdf', 'um.pdf');
        $row = ['versionIdentifier' => 'b', 'version' => '1', 'filename' => 'book.pdf'];
        $this->importSuccessfully([
            $row + ['chapterTitle' => 'One', 'chapterFiles' => 'one.pdf'],
            $row + ['locale' => 'pt_BR', 'chapterTitle' => 'Um', 'chapterFiles' => 'one.pdf,um.pdf'],
        ]);

        $publication = $this->publications()[0];
        $this->assertCount(1, $this->chapters($publication));
        $files = $this->filesOf($this->formats($publication)[0]);
        $this->assertCount(3, $files);
        $chapterId = $this->chapters($publication)[0]->getId();
        // A file that lost its chapter would be offered as a whole-book download
        $this->assertCount(2, array_filter($files, fn ($file) => (int) $file->getData('chapterId') === $chapterId));
    }

    public function testViewsOfAPublishedRowAreStoredPerMonographAndPerFile(): void
    {
        $this->givenFiles('book.pdf', 'book.epub');
        $this->importSuccessfully([['filename' => 'book.pdf;book.epub', 'formatViews' => '40;', 'monographViews' => '150']]);

        $publication = $this->publications()[0];
        $metrics = DB::table('metrics_submission')->where('submission_id', $publication->getData('submissionId'))->orderBy('metric')->get();

        $this->assertSame([40, 150], $metrics->pluck('metric')->map(fn ($metric) => (int) $metric)->all());
        $this->assertSame(Application::ASSOC_TYPE_SUBMISSION_FILE, (int) $metrics[0]->assoc_type);
        $this->assertSame($this->formats($publication)[0]->getId(), (int) $metrics[0]->representation_id);
        $this->assertSame($this->filesOf($this->formats($publication)[0])[0]->getId(), (int) $metrics[0]->submission_file_id);
        $this->assertSame(Application::ASSOC_TYPE_SUBMISSION, (int) $metrics[1]->assoc_type);
    }

    public function testQueuedRowAndTranslatedRowAddNoViews(): void
    {
        $this->givenFiles('book.pdf');
        $row = ['versionIdentifier' => 'b', 'version' => '1', 'monographViews' => '10', 'filename' => 'book.pdf', 'formatViews' => '5'];
        $this->importSuccessfully([
            ['monographTitle' => 'Queued', 'submissionStatus' => 'queued'] + ['versionIdentifier' => ''] + $row,
            $row,
            ['locale' => 'pt_BR'] + $row,
        ]);

        [$queued, $published] = $this->publications();
        $total = fn ($publication) => (int) DB::table('metrics_submission')->where('submission_id', $publication->getData('submissionId'))->sum('metric');
        $this->assertSame(0, $total($queued));
        $this->assertSame(15, $total($published));
    }

    public function testDryModeStoresNothing(): void
    {
        $this->givenFiles('book.pdf', 'data.txt', 'one.pdf');
        $result = $this->import([[
            'filename' => 'book.pdf', 'monographViews' => '10', 'formatViews' => '5',
            'suppFilenames' => 'data.txt', 'suppLabels' => 'Data',
            'chapterTitle' => 'One', 'chapterFiles' => 'one.pdf',
        ]], true);

        $this->assertSame(0, $result['failedRows'], implode($this->failureReasons()));
        $this->assertSame([], $this->publications());
        $this->assertSame([], app()->get('file')->fs->listContents('', true)->toArray());
    }
}
