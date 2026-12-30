<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Commands/MonographValidationOrderTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class MonographValidationOrderTest
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief A row with several mistakes reports the same one first as the OJS CSV import plugin
 */

namespace APP\plugins\importexport\csv\tests\Unit\Commands;

use APP\plugins\importexport\csv\classes\cachedAttributes\CachedEntities;
use APP\plugins\importexport\csv\tests\MonographImportTestCase;

/**
 * @covers \APP\plugins\importexport\csv\classes\commands\MonographCommand
 */
class MonographValidationOrderTest extends MonographImportTestCase
{
    /** @dataProvider rowsWithTwoMistakes */
    public function testTheFirstMistakeInTheSequenceIsReported(array $row, string $expectedInReason): void
    {
        $this->assertSame(1, $this->import([$row])['failedRows']);
        $this->assertStringContainsString($expectedInReason, $this->failureReasons()[0]);
    }

    public static function rowsWithTwoMistakes(): array
    {
        $badAuthor = ['authors' => 'Ana,Souza,not-an-email'];
        $badVersion = ['versionIdentifier' => 'b', 'version' => 'x'];
        $badDate = ['datePublished' => 'not-a-date'];
        $badViews = ['monographViews' => '1.5'];
        $badFunder = ['funders' => ',,'];
        $missingPrivateFile = ['submissionFiles' => 'private-gone.pdf'];
        $badLocale = ['locale' => 'xx_XX'];
        $missingMainFile = ['filename' => 'main-gone.pdf'];
        $missingHtml = ['htmlGalley' => 'gone.html'];
        $chapterWithoutTitle = ['chapterAbstract' => 'Text'];

        return [
            'author before version' => [$badAuthor + $badVersion, 'not-an-email'],
            'date before views' => [$badDate + $badViews, 'datePublished'],
            'date before funders' => [$badDate + $badFunder, 'datePublished'],
            'views before private files' => [$badViews + $missingPrivateFile, 'monographViews'],
            'date before private files' => [$badDate + $missingPrivateFile, 'datePublished'],
            'date before locale' => [$badDate + $badLocale, 'datePublished'],
            'private files before main file' => [$missingPrivateFile + $missingMainFile, 'private-gone.pdf'],
            'locale before main file' => [$badLocale + $missingMainFile, 'xx_XX'],
            'main file before HTML file' => [$missingMainFile + $missingHtml, 'main-gone.pdf'],
            'HTML file before chapters' => [$missingHtml + $chapterWithoutTitle, 'gone.html'],
        ];
    }

    public function testFundersAreCheckedBeforeThePrivateFiles(): void
    {
        $this->import([['funders' => ',,', 'submissionFiles' => 'private-gone.pdf']]);
        $this->assertStringNotContainsString('private-gone.pdf', $this->failureReasons()[0]);
    }

    public function testAnExistingDoiIsReportedBeforeAnUnsupportedLocale(): void
    {
        $this->importSuccessfully([['doi' => '10.9999/csv-order-test']]);
        CachedEntities::reset();
        $this->import([['doi' => '10.9999/csv-order-test', 'locale' => 'xx_XX']]);
        $this->assertStringContainsString('10.9999/csv-order-test', $this->failureReasons()[0]);
    }

    /** @dataProvider unpublishedStatuses */
    public function testAnUnpublishedRowIgnoresItsViewCounts(string $status): void
    {
        $this->givenFiles('book.pdf');
        $this->importSuccessfully([[
            'submissionStatus' => $status, 'filename' => 'book.pdf', 'monographViews' => 'many', 'formatViews' => '1;2;x',
        ]]);

        $this->assertNull($this->publications()[0]->getData('datePublished'));
    }

    public static function unpublishedStatuses(): array
    {
        return ['queued' => ['queued'], 'scheduled' => ['scheduled']];
    }

    public function testAnAuthorEmailFollowsTheRuleOfTheAuthorForm(): void
    {
        $this->importSuccessfully([['authors' => 'Ana,Souza,ana@localhost']]);
        $this->assertCount(1, $this->publications());
    }
}
