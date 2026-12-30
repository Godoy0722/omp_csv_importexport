<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Validations/RequiredMonographHeadersTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RequiredMonographHeadersTest
 *
 * @brief Tests for the OMP monograph column layout and its required columns
 */

namespace APP\plugins\importexport\csv\tests\Unit\Validations;

use APP\plugins\importexport\csv\classes\validations\RequiredMonographHeaders;
use APP\plugins\importexport\csv\classes\exceptions\RowValidationException;
use APP\plugins\importexport\csv\tests\BaseTestCase;
use APP\plugins\importexport\csv\classes\validations\InvalidRowValidations;

/**
 * @covers \APP\plugins\importexport\csv\classes\validations\RequiredMonographHeaders
 */
class RequiredMonographHeadersTest extends BaseTestCase
{
    /**
     * There is no fileLocale or htmlGalleyLocale column: OMP formats and their files have no language of their own.
     */
    public function testLayoutHasFortySevenUniqueColumns(): void
    {
        $headers = RequiredMonographHeaders::$monographHeaders;

        $this->assertCount(47, $headers);
        $this->assertNotContains('monographPrefix', $headers);
        $this->assertNotContains('fileLocale', $headers);
        $this->assertNotContains('htmlGalleyLocale', $headers);
        $this->assertSame(count($headers), count(array_unique($headers)));
    }

    public function testHeadersMatchTheOmp35Columns(): void
    {
        $this->assertSame([
            'pressPath',
            'locale',
            'versionIdentifier',
            'version',
            'monographTitle',
            'monographSubtitle',
            'monographAbstract',
            'authors',
            'submissionFiles',
            'filename',
            'formatLabels',
            'formatViews',
            'suppFilenames',
            'suppLabels',
            'suppDescriptions',
            'keywords',
            'subjects',
            'coverage',
            'categories',
            'doi',
            'coverImageFilename',
            'coverImageAltText',
            'seriesTitle',
            'seriesPath',
            'seriesPosition',
            'seriesDescription',
            'seriesCoverImage',
            'year',
            'isEditedVolume',
            'volumeEditors',
            'submissionStatus',
            'datePublished',
            'monographViews',
            'copyrightYear',
            'copyrightHolder',
            'licenseUrl',
            'references',
            'htmlGalley',
            'username',
            'funders',
            'supportingAgencies',
            'chapterTitle',
            'chapterPages',
            'chapterFiles',
            'chapterSubtitle',
            'chapterAbstract',
            'chapterContributors',
        ], RequiredMonographHeaders::$monographHeaders);
    }

    /**
     * The CSV of the plugin that OMP 3.4 ships with is not read into the wrong columns.
     */
    public function testOldTenColumnCsvIsRejectedWithAColumnMessage(): void
    {
        $oldHeaders = ['pressPath', 'authorString', 'title', 'abstract', 'seriesPath', 'year', 'isEditedVolume', 'locale', 'filename', 'doi'];

        $this->expectException(RowValidationException::class);
        $this->expectExceptionMessage('rowDoesntContainAllFields');

        InvalidRowValidations::validateRowContainAllFields($oldHeaders, count(RequiredMonographHeaders::$monographHeaders));
    }

    /**
     * Failed rows read versionIdentifier from $fields[2], so it must stay at index 2.
     */
    public function testVersionIdentifierStaysAtIndexTwo(): void
    {
        $this->assertSame('versionIdentifier', RequiredMonographHeaders::$monographHeaders[2]);
    }

    public function testRelatedColumnsArePlacedTogether(): void
    {
        $headers = RequiredMonographHeaders::$monographHeaders;
        $position = array_flip($headers);

        $this->assertSame($position['filename'] - 1, $position['submissionFiles']);
        $this->assertSame($position['datePublished'] - 1, $position['submissionStatus']);
        $this->assertSame($position['filename'] + 1, $position['formatLabels']);
        $this->assertSame($position['filename'] + 2, $position['formatViews']);
        $this->assertSame($position['seriesPath'] + 1, $position['seriesPosition']);
        $this->assertSame($position['isEditedVolume'] + 1, $position['volumeEditors']);
        $this->assertSame($position['chapterTitle'] + 1, $position['chapterPages']);
    }

    /**
     * Only the five required columns are reported, in header order.
     */
    public function testMissingRequiredFieldsListsOnlyTheRequiredColumns(): void
    {
        $row = (object) array_fill_keys(RequiredMonographHeaders::$monographHeaders, '');

        $this->assertSame(
            ['pressPath', 'locale', 'monographTitle', 'authors', 'datePublished'],
            RequiredMonographHeaders::missingRequiredFields($row)
        );
    }

    /**
     * A filled row has no missing fields, even with every optional column empty.
     */
    public function testMissingRequiredFieldsIsEmptyForACompleteRow(): void
    {
        $row = (object) array_fill_keys(RequiredMonographHeaders::$monographHeaders, '');
        $row->pressPath = 'press';
        $row->locale = 'en';
        $row->monographTitle = 'Title';
        $row->authors = 'Ana,Silva,ana@example.com,,,';
        $row->datePublished = '2024-01-15';

        $this->assertSame([], RequiredMonographHeaders::missingRequiredFields($row));
        $this->assertSame([], RequiredMonographHeaders::missingRequiredFields($row));
    }

    /**
     * As in OJS, a queued or scheduled row still needs datePublished: the cell becomes its submission date.
     */
    public function testQueuedRowStillRequiresDatePublished(): void
    {
        $row = $this->row(['datePublished' => '', 'submissionStatus' => 'queued']);

        $this->assertSame(['datePublished'], RequiredMonographHeaders::missingRequiredFields($row));
    }

    public function testLaterVersionIsMultiVersionWithoutProcessedRows(): void
    {
        $row = $this->row(['versionIdentifier' => 'climate-study', 'version' => '2']);

        $this->assertTrue(RequiredMonographHeaders::isMultiVersionOrLocale($row, []));
    }

    public function testExtraLocaleOfAnImportedVersionSkipsRequiredFields(): void
    {
        $processed = ['ml-book-001' => [1 => ['en' => ['submission' => 1]]]];
        $row = $this->row([
            'versionIdentifier' => 'ml-book-001',
            'version' => '1',
            'locale' => 'pt_BR',
            'monographTitle' => '',
            'authors' => '',
            'datePublished' => '',
        ]);

        $this->assertTrue(RequiredMonographHeaders::isMultiVersionOrLocale($row, $processed));
        $this->assertSame([], RequiredMonographHeaders::missingRequiredFields($row, $processed));
    }

    /**
     * A duplicate row for a version and locale already imported must still have its required fields.
     */
    public function testSameVersionAndLocaleStillRequiresFields(): void
    {
        $processed = ['ml-book-001' => [1 => ['en' => ['submission' => 1]]]];
        $row = $this->row(['versionIdentifier' => 'ml-book-001', 'version' => '1', 'monographTitle' => '']);

        $this->assertFalse(RequiredMonographHeaders::isMultiVersionOrLocale($row, $processed));
        $this->assertSame(['monographTitle'], RequiredMonographHeaders::missingRequiredFields($row, $processed));
    }

    public function testVersionOneIsNotWaivedBecauseAnotherVersionOfTheIdentifierExists(): void
    {
        $processed = ['climate-study' => [2 => ['en' => ['submission' => 1]]]];
        $row = $this->row(['versionIdentifier' => 'climate-study', 'version' => '1']);

        $this->assertFalse(RequiredMonographHeaders::isMultiVersionOrLocale($row, $processed));
    }

    public function testFirstVersionOneRowRequiresFields(): void
    {
        $row = $this->row(['versionIdentifier' => 'climate-study', 'version' => '1', 'authors' => '']);

        $this->assertFalse(RequiredMonographHeaders::isMultiVersionOrLocale($row, []));
        $this->assertNotSame([], RequiredMonographHeaders::missingRequiredFields($row, []));
    }

    public function testLaterVersionRowMayOmitRequiredFields(): void
    {
        $row = $this->row([
            'versionIdentifier' => 'climate-study',
            'version' => '3',
            'monographTitle' => '',
            'authors' => '',
            'datePublished' => '',
        ]);

        $this->assertSame([], RequiredMonographHeaders::missingRequiredFields($row, []));
    }

    public function testVersionWithoutIdentifierIsNotMultiVersion(): void
    {
        $row = $this->row(['versionIdentifier' => '', 'version' => '2']);

        $this->assertFalse(RequiredMonographHeaders::isMultiVersionOrLocale($row, []));
    }

    /**
     * A CSV in another layout is rejected instead of reading values into the wrong columns.
     */
    /**
     * @dataProvider otherLayouts
     */
    public function testRowInAnotherLayoutIsRejected(int $columnCount, string $expectedMessage): void
    {
        $this->expectException(RowValidationException::class);
        $this->expectExceptionMessage($expectedMessage);

        InvalidRowValidations::validateRowContainAllFields(
            array_fill(0, $columnCount, ''),
            count(RequiredMonographHeaders::$monographHeaders)
        );
    }

    public static function otherLayouts(): array
    {
        return [
            'previous 36-column layout' => [36, 'rowDoesntContainAllFields'],
            'one column too many' => [48, 'rowContainsTooManyFields'],
        ];
    }

    private function row(array $values): object
    {
        $row = (object) array_fill_keys(RequiredMonographHeaders::$monographHeaders, '');
        foreach (array_merge([
            'pressPath' => 'press',
            'locale' => 'en',
            'monographTitle' => 'Title',
            'authors' => 'Ana,Silva,ana@example.com,,,',
            'datePublished' => '2024-01-15',
        ], $values) as $key => $value) {
            $row->{$key} = $value;
        }

        return $row;
    }
}
