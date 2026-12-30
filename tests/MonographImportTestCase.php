<?php

/**
 * @file plugins/importexport/csv/tests/MonographImportTestCase.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class MonographImportTestCase
 *
 * @brief Runs the real monograph import on the test database, inside a transaction that is rolled back, with files in a temp directory
 */

namespace APP\plugins\importexport\csv\tests;

use APP\core\Application;
use APP\core\Services;
use APP\facades\Repo;
use APP\monograph\Chapter;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedDaos;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedEntities;
use APP\plugins\importexport\csv\classes\commands\MonographCommand;
use APP\plugins\importexport\csv\classes\validations\RequiredMonographHeaders;
use APP\plugins\importexport\csv\classes\handlers\ZipExtractor;
use APP\plugins\importexport\csv\tests\BaseTestCase;
use APP\press\Press;
use APP\publication\Publication;
use APP\publicationFormat\PublicationFormat;
use Illuminate\Support\Facades\DB;
use League\Flysystem\Filesystem;
use PKP\config\Config;
use PKP\core\Registry;
use PKP\facades\Locale;
use PKP\i18n\interfaces\LocaleInterface;
use PKP\plugins\Hook;
use PKP\security\Role;
use PKP\services\PKPFileService;
use PKP\session\Session;
use PKP\submissionFile\SubmissionFile;
use PKP\user\User;

abstract class MonographImportTestCase extends BaseTestCase
{
    protected const AUTHOR = 'Ana,Silva,ana@example.org,,Uni A';
    protected const SECOND_AUTHOR = 'Bruno,Costa,bruno@example.org,,Uni B';

    protected Press $press;
    protected User $admin;
    protected string $sourceDir;
    protected int $searchIndexRebuilds = 0;

    private string $storageDir;
    private array $configBackup;
    private Filesystem $filesystemBackup;
    private LocaleInterface $locale;
    private int $lastPublicationId;

    protected function getMockedRegistryKeys(): array
    {
        return [...parent::getMockedRegistryKeys(), 'session', 'user'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $press = Application::getContextDAO()->getAll()->next();
        $admin = Repo::user()->getCollector()->filterByRoleIds([Role::ROLE_ID_SITE_ADMIN])->getMany()->first();
        if (!$press || !$admin) {
            $this->markTestSkipped('Needs an install with a press and a site administrator.');
        }
        $this->press = $press;
        $this->admin = $admin;

        $this->sourceDir = $this->createTempDirectory();
        $this->storageDir = $this->createTempDirectory();

        // Everything the import stores goes to the temp directory, never to the install's files.
        $config = & Config::getData();
        $this->configBackup = $config['files'];
        $config['files']['files_dir'] = "{$this->storageDir}/files";
        $config['files']['public_files_dir'] = "{$this->storageDir}/public";
        $fileService = Services::get('file');
        $this->filesystemBackup = $fileService->fs;
        $fileService->fs = (new PKPFileService())->fs;

        $this->searchIndexRebuilds = 0;
        Hook::add('MonographSearchIndex::rebuildIndex', function () {
            $this->searchIndexRebuilds++;
            return Hook::ABORT;
        });

        // A copy, so the plugin strings do not reach tests that expect message keys.
        $this->locale = Locale::getFacadeRoot();
        Locale::swap(clone $this->locale);
        Locale::registerPath(dirname(__DIR__) . '/locale');

        CachedEntities::reset();
        CachedDaos::$cachedDaos = [];
        // The PHPUnit bootstrap turns sessions off, so the request gets one that is never stored.
        $session = new Session();
        Registry::set('session', $session);
        Registry::set('user', $admin);
        $this->mockRequest(userId: $admin->getId());

        DB::beginTransaction();
        $press->setData('supportedSubmissionLocales', ['en', 'pt_BR']);
        Application::getContextDAO()->updateObject($press);
        $this->lastPublicationId = (int) DB::table('publications')->max('publication_id');
    }

    protected function tearDown(): void
    {
        if (isset($this->configBackup)) {
            DB::rollBack();
            Hook::clear('MonographSearchIndex::rebuildIndex');
            $config = & Config::getData();
            $config['files'] = $this->configBackup;
            Services::get('file')->fs = $this->filesystemBackup;
            Locale::swap($this->locale);
            ZipExtractor::deleteDirectory($this->sourceDir);
            ZipExtractor::deleteDirectory($this->storageDir);
        }
        CachedEntities::reset();
        CachedDaos::$cachedDaos = [];
        parent::tearDown();
    }

    /**
     * Imports the rows, given as column => value. Columns left out are empty, except the required ones.
     *
     * @return array MonographCommand::run() summary
     */
    protected function import(array $rows, bool $dryMode = false): array
    {
        $this->writeCsv($rows);

        ob_start();
        try {
            return (new MonographCommand($this->sourceDir, $this->admin, $dryMode))->run();
        } finally {
            ob_end_clean();
        }
    }

    protected function importSuccessfully(array $rows): array
    {
        $result = $this->import($rows);
        $this->assertSame(0, $result['failedRows'], implode("\n", $this->failureReasons()));

        return $result;
    }

    protected function writeCsv(array $rows): void
    {
        $defaults = [
            'pressPath' => $this->press->getPath(),
            'locale' => 'en',
            'monographTitle' => 'A Book',
            'authors' => self::AUTHOR,
            'datePublished' => '2024-01-15',
        ];

        $csv = fopen("{$this->sourceDir}/monographs.csv", 'w');
        fputcsv($csv, RequiredMonographHeaders::$monographHeaders, escape: '');
        foreach ($rows as $row) {
            $this->assertSame([], array_diff(array_keys($row), RequiredMonographHeaders::$monographHeaders), 'Unknown columns');
            $row += $defaults;
            fputcsv($csv, array_map(fn (string $header) => $row[$header] ?? '', RequiredMonographHeaders::$monographHeaders), escape: '');
        }
        fclose($csv);
    }

    /** @return string[] The reason column of the rejected rows */
    protected function failureReasons(): array
    {
        $path = "{$this->sourceDir}/invalid_monographs.csv";
        if (!is_file($path)) {
            return [];
        }

        $reasons = [];
        $csv = fopen($path, 'r');
        fgetcsv($csv, escape: '');
        while (($fields = fgetcsv($csv, escape: '')) !== false) {
            $reasons[] = end($fields);
        }
        fclose($csv);

        return $reasons;
    }

    protected function givenFiles(string ...$names): void
    {
        foreach ($names as $name) {
            file_put_contents("{$this->sourceDir}/{$name}", "content of {$name}");
        }
    }

    protected function givenPng(string $name, int $width = 300, int $height = 400): void
    {
        imagepng(imagecreatetruecolor($width, $height), "{$this->sourceDir}/{$name}");
    }

    /** @return Publication[] Publications created by the test, oldest first */
    protected function publications(): array
    {
        return DB::table('publications')
            ->where('publication_id', '>', $this->lastPublicationId)
            ->orderBy('publication_id')
            ->pluck('publication_id')
            ->map(fn ($id) => Repo::publication()->get((int) $id))
            ->all();
    }

    /** @return PublicationFormat[] */
    protected function formats(Publication $publication): array
    {
        return array_values(CachedDaos::getPublicationFormatDao()->getByPublicationId($publication->getId()));
    }

    /** @return SubmissionFile[] Oldest first */
    protected function filesOf(PublicationFormat $format): array
    {
        return Repo::submissionFile()->getCollector()
            ->filterByAssoc(Application::ASSOC_TYPE_PUBLICATION_FORMAT, [$format->getId()])
            ->getMany()
            ->sortBy(fn (SubmissionFile $file) => $file->getId())
            ->values()
            ->all();
    }

    /** @return array<string, string[]> File names by format name */
    protected function fileNamesByFormat(Publication $publication): array
    {
        $names = [];
        foreach ($this->formats($publication) as $format) {
            $names[(string) $format->getName('en')] = array_map(
                fn (SubmissionFile $file) => current((array) $file->getData('name')),
                $this->filesOf($format)
            );
        }

        return $names;
    }

    /** @return Chapter[] */
    protected function chapters(Publication $publication): array
    {
        return array_values(CachedDaos::getChapterDao()->getByPublicationId($publication->getId())->toArray());
    }

    protected function storedContent(SubmissionFile $file): string
    {
        return Services::get('file')->fs->read($file->getData('path'));
    }
}
