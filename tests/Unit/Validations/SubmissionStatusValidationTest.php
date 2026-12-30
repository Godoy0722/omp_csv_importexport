<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Validations/SubmissionStatusValidationTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class SubmissionStatusValidationTest
 *
 * @brief Status words, publication dates and private submission files
 */

namespace APP\plugins\importexport\csv\tests\Unit\Validations;

use APP\plugins\importexport\csv\classes\exceptions\RowValidationException;
use APP\plugins\importexport\csv\tests\BaseTestCase;
use APP\plugins\importexport\csv\classes\validations\InvalidRowValidations;
use APP\submission\Submission;

/**
 * @covers \APP\plugins\importexport\csv\classes\validations\InvalidRowValidations
 */
class SubmissionStatusValidationTest extends BaseTestCase
{
    public function testEmptyAndPublishedWordsResolveToPublished(): void
    {
        $this->assertSame(Submission::STATUS_PUBLISHED, InvalidRowValidations::resolveSubmissionStatus(null));
        $this->assertSame(Submission::STATUS_PUBLISHED, InvalidRowValidations::resolveSubmissionStatus(''));
        $this->assertSame(Submission::STATUS_PUBLISHED, InvalidRowValidations::resolveSubmissionStatus('published'));
        $this->assertSame(Submission::STATUS_PUBLISHED, InvalidRowValidations::resolveSubmissionStatus('Published'));
        $this->assertSame(Submission::STATUS_PUBLISHED, InvalidRowValidations::resolveSubmissionStatus('PUBLISHED'));
    }

    public function testQueuedAndScheduledResolveInAnyCase(): void
    {
        $this->assertSame(Submission::STATUS_QUEUED, InvalidRowValidations::resolveSubmissionStatus('queued'));
        $this->assertSame(Submission::STATUS_QUEUED, InvalidRowValidations::resolveSubmissionStatus('Queued'));
        $this->assertSame(Submission::STATUS_SCHEDULED, InvalidRowValidations::resolveSubmissionStatus('scheduled'));
        $this->assertSame(Submission::STATUS_SCHEDULED, InvalidRowValidations::resolveSubmissionStatus('SCHEDULED'));
    }

    public function testUnknownStatusWordsAreRejected(): void
    {
        foreach (['1', '3', '5', 'declined', 'schedule', 'published article'] as $value) {
            try {
                InvalidRowValidations::resolveSubmissionStatus($value);
                $this->fail("Expected rejection for {$value}");
            } catch (RowValidationException $exception) {
                $this->assertSame(__('plugins.importexport.csv.invalidSubmissionStatus'), $exception->getMessage());
            }
        }
    }

    public function testPublishedDateIsKeptAndABadDateIsRejected(): void
    {
        $this->assertSame(
            '2024-01-15',
            InvalidRowValidations::normalizePublicationDate(Submission::STATUS_PUBLISHED, '2024-01-15')
        );

        try {
            InvalidRowValidations::normalizePublicationDate(Submission::STATUS_PUBLISHED, 'not-a-date');
            $this->fail('Expected an invalid date');
        } catch (RowValidationException $exception) {
            $this->assertSame(
                __('plugins.importexport.csv.invalidDateFormat', ['fieldName' => 'datePublished']),
                $exception->getMessage()
            );
        }
    }

    public function testQueuedAndScheduledRowsStoreNoPublicationDate(): void
    {
        $this->assertNull(InvalidRowValidations::normalizePublicationDate(Submission::STATUS_QUEUED, ''));
        $this->assertNull(InvalidRowValidations::normalizePublicationDate(Submission::STATUS_QUEUED, '2024-01-15'));
        $this->assertNull(InvalidRowValidations::normalizePublicationDate(Submission::STATUS_SCHEDULED, ''));
        $this->assertNull(InvalidRowValidations::normalizePublicationDate(Submission::STATUS_SCHEDULED, 'not-a-date'));
    }

    public function testAPublishedRowKeepsItsDateAndViews(): void
    {
        $row = $this->rowWithStatus(Submission::STATUS_PUBLISHED, '15/01/2024', '10');
        InvalidRowValidations::validateDateAndViews($row);

        $this->assertSame(['2024-01-15', '10', '5'], [$row->datePublished, $row->monographViews, $row->formatViews]);
        $this->assertFalse(property_exists($row, 'dateSubmitted'));
    }

    public function testAPublishedRowWithABadViewCountIsRejected(): void
    {
        $this->expectException(RowValidationException::class);
        InvalidRowValidations::validateDateAndViews($this->rowWithStatus(Submission::STATUS_PUBLISHED, '2024-01-15', 'many'));
    }

    public function testAnUnpublishedRowKeepsOnlyItsSubmissionDate(): void
    {
        foreach ([Submission::STATUS_QUEUED, Submission::STATUS_SCHEDULED] as $status) {
            $row = $this->rowWithStatus($status, '15/01/2024', 'many');
            InvalidRowValidations::validateDateAndViews($row);

            $this->assertSame('2024-01-15', $row->dateSubmitted);
            $this->assertSame([null, null, null], [$row->datePublished, $row->monographViews, $row->formatViews]);
        }
    }

    private function rowWithStatus(int $status, string $date, string $views): object
    {
        return (object) ['resolvedStatus' => $status, 'datePublished' => $date, 'monographViews' => $views, 'formatViews' => '5'];
    }

    public function testUnpublishedPublicationCellBecomesTheSubmissionDate(): void
    {
        $this->assertNull(InvalidRowValidations::submissionDateFromPublicationCell(''));
        $this->assertNull(InvalidRowValidations::submissionDateFromPublicationCell(null));
        $this->assertSame('2024-01-15', InvalidRowValidations::submissionDateFromPublicationCell('2024-01-15'));
        $this->assertSame('2024-01-15', InvalidRowValidations::submissionDateFromPublicationCell('15/01/2024'));

        try {
            InvalidRowValidations::submissionDateFromPublicationCell('not-a-date');
            $this->fail('Expected an invalid submission date');
        } catch (RowValidationException $exception) {
            $this->assertSame(
                __('plugins.importexport.csv.invalidDateFormat', ['fieldName' => 'datePublished']),
                $exception->getMessage()
            );
        }
    }

    public function testSubmissionFilesCheck(): void
    {
        $sourceDir = sys_get_temp_dir() . '/csv-status-' . uniqid();
        mkdir($sourceDir);
        file_put_contents($sourceDir . '/a.pdf', 'a');
        file_put_contents($sourceDir . '/b.pdf', 'b');

        try {
            InvalidRowValidations::validateSubmissionFiles('a.pdf', $sourceDir);
            InvalidRowValidations::validateSubmissionFiles('a.pdf;b.pdf', $sourceDir);

            try {
                InvalidRowValidations::validateSubmissionFiles('a.pdf;missing.pdf', $sourceDir);
                $this->fail('Expected a missing file');
            } catch (RowValidationException $exception) {
                $this->assertSame(
                    __('plugins.importexport.csv.invalidSubmissionFile', ['filename' => 'missing.pdf']),
                    $exception->getMessage()
                );
            }

            try {
                InvalidRowValidations::validateSubmissionFiles('../secret.pdf', $sourceDir);
                $this->fail('Expected a path escape');
            } catch (RowValidationException $exception) {
                $this->assertSame(
                    __('plugins.importexport.csv.filePathEscapesSourceDir', ['filename' => '../secret.pdf']),
                    $exception->getMessage()
                );
            }
        } finally {
            @unlink($sourceDir . '/a.pdf');
            @unlink($sourceDir . '/b.pdf');
            @rmdir($sourceDir);
        }
    }
}
