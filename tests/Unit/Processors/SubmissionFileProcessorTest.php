<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Processors/SubmissionFileProcessorTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class SubmissionFileProcessorTest
 *
 * @brief Tests for SubmissionFileProcessor class - testing file processing logic
 */

namespace APP\plugins\importexport\csv\tests\Unit\Processors;

use APP\core\Application;
use APP\plugins\importexport\csv\classes\processors\SubmissionFileProcessor;
use APP\plugins\importexport\csv\tests\BaseTestCase;
use PKP\submissionFile\SubmissionFile;

/**
 * @covers \APP\plugins\importexport\csv\classes\processors\SubmissionFileProcessor
 */
class SubmissionFileProcessorTest extends BaseTestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = $this->createTempDirectory();
    }

    protected function tearDown(): void
    {
        $this->cleanupTempDirectory($this->tempDir);
        parent::tearDown();
    }

    public function testProcessPrivateStoresASubmissionFileWithoutAGalley(): void
    {
        $capturedFile = null;
        $subFileRepoMock = $this->mockSubmissionFileRepository();

        $subFileRepoMock->shouldReceive('add')
            ->andReturnUsing(function ($submissionFile) use (&$capturedFile) {
                $capturedFile = $submissionFile;
                return 11;
            });

        $returnedFile = new SubmissionFile();
        $returnedFile->setId(11);
        $subFileRepoMock->shouldReceive('get')->with(11)->andReturn($returnedFile);

        $filePath = $this->createTestFile($this->tempDir, 'notes.pdf', '%PDF-1.4 notes');

        SubmissionFileProcessor::processPrivate('en', 5, 42, $filePath, 3, 200);

        $this->assertEquals(SubmissionFile::SUBMISSION_FILE_SUBMISSION, $capturedFile->getData('fileStage'));
        $this->assertTrue((bool) $capturedFile->getData('viewable'));
        $this->assertNull($capturedFile->getData('assocType'));
        $this->assertNull($capturedFile->getData('assocId'));
        $this->assertSame('notes.pdf', $capturedFile->getData('name', 'en'));
    }
}
