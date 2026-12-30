<?php

/**
 * @file plugins/importexport/csv/tests/Unit/CSVImportPluginTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CSVImportPluginTest
 *
 * @brief The answer the import page gets, which shows the DOI URL file message and downloads the file
 */

namespace APP\plugins\importexport\csv\tests\Unit;

use APP\plugins\importexport\csv\CSVImportPlugin;
use APP\plugins\importexport\csv\tests\MonographImportTestCase;
use PKP\db\DAORegistry;
use PKP\file\TemporaryFileManager;

/**
 * @covers \APP\plugins\importexport\csv\CSVImportPlugin
 */
class CSVImportPluginTest extends MonographImportTestCase
{
    private function importThroughThePage(array $rows, bool $dryMode): array
    {
        $this->writeCsv($rows);
        $temporaryFileManager = new TemporaryFileManager();
        $uploadedPath = $temporaryFileManager->getBasePath() . 'monographs.csv';
        $temporaryFileManager->copyFile("{$this->sourceDir}/monographs.csv", $uploadedPath);
        $temporaryFileId = $temporaryFileManager->createTempFileFromExisting($uploadedPath, $this->admin->getId());
        $temporaryFile = $temporaryFileManager->getFile($temporaryFileId, $this->admin->getId());
        $temporaryFile->setOriginalFileName('monographs.csv');
        DAORegistry::getDAO('TemporaryFileDAO')->updateObject($temporaryFile);

        $request = $this->mockRequest("{$this->press->getPath()}/management/importexport", $this->admin->getId());
        $request->_requestVars = [
            'importType' => 'monographs',
            'dryMode' => $dryMode,
            'temporaryFileId' => $temporaryFileId,
        ];

        $plugin = new CSVImportPlugin();
        $call = fn (string $method) => (new \ReflectionMethod($plugin, $method))->invoke($plugin, $request);
        $call('handleImport');
        $response = json_decode((new \ReflectionProperty($plugin, 'result'))->getValue($plugin), true);

        $request->_requestVars = ['uuid' => $response['uuid']];
        $call('handleCleanup');

        return $response;
    }

    public function testImportWithADoiDownloadsTheDoiUrlFile(): void
    {
        $doi = '10.5555/' . bin2hex(random_bytes(6));
        $response = $this->importThroughThePage([['doi' => $doi]], false);

        $this->assertSame(1, $response['resultSuccessfulRows']);
        $this->assertMatchesRegularExpression('/^doi_urls_.+\.txt$/', $response['resultDoiUrlFile']['name']);
        $this->assertStringStartsWith("{$doi},http", $response['resultDoiUrlFile']['content']);
        $this->assertStringContainsString($response['resultDoiUrlFile']['name'], $response['resultDoiUrlMessage']);
    }

    public function testDryModeAnnouncesTheFileWithoutDownloadingIt(): void
    {
        $response = $this->importThroughThePage([['doi' => '10.5555/' . bin2hex(random_bytes(6))]], true);

        $this->assertNull($response['resultDoiUrlFile']);
        $this->assertStringContainsString('1 DOI', $response['resultDoiUrlMessage']);
    }

    public function testImportWithoutDoisSaysThatNoFileWasCreated(): void
    {
        $response = $this->importThroughThePage([[]], false);

        $this->assertNull($response['resultDoiUrlFile']);
        $this->assertStringContainsString('No DOI URL file', $response['resultDoiUrlMessage']);
    }

    public function testPluginIsLoadedUnderItsNewName(): void
    {
        $plugin = include dirname(__DIR__, 2) . '/index.php';

        $this->assertSame('CSVImportPlugin', $plugin->getName());
        $this->assertInstanceOf(CSVImportPlugin::class, $plugin);
    }

    /** @dataProvider checkboxValues */
    public function testCheckboxIsReadAsThePageSendsIt(mixed $sent, bool $expected): void
    {
        $request = $this->mockRequest();
        $request->_requestVars = ['dryMode' => $sent];
        $plugin = new CSVImportPlugin();
        $method = new \ReflectionMethod($plugin, 'getCheckboxValue');
        $method->setAccessible(true);

        $this->assertSame($expected, $method->invoke($plugin, $request, 'dryMode'));
    }

    public static function checkboxValues(): array
    {
        return [
            'checked' => [['true'], true],
            'checked as text' => ['true', true],
            'unchecked' => ['', false],
            'unchecked as text' => ['false', false],
            'absent' => [null, false],
        ];
    }
}
