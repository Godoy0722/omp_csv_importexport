<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Commands/MonographMetadataImportTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class MonographMetadataImportTest
 *
 * @brief Tests that monograph rows keep their metadata, DOI, categories and covers
 */

namespace APP\plugins\importexport\csv\tests\Unit\Commands;

use APP\core\Services;
use APP\facades\Repo;
use APP\file\PublicFileManager;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedEntities;
use APP\plugins\importexport\csv\tests\MonographImportTestCase;
use APP\publication\Publication;
use PKP\core\Registry;

/**
 * @covers \APP\plugins\importexport\csv\classes\commands\MonographCommand
 * @covers \APP\plugins\importexport\csv\classes\processors\CategoriesProcessor
 * @covers \APP\plugins\importexport\csv\classes\processors\PublicationProcessor
 */
class MonographMetadataImportTest extends MonographImportTestCase
{
    private const VERSION_1 = ['versionIdentifier' => 'b', 'version' => '1'];
    private const TRANSLATION = ['locale' => 'pt_BR', 'monographTitle' => 'Um livro', 'authors' => ''] + self::VERSION_1;

    /** @return string[] */
    private function categoryPaths(Publication $publication): array
    {
        $paths = array_map(
            fn (int $id) => Repo::category()->get($id)->getPath(),
            $publication->getData('categoryIds')
        );
        sort($paths);

        return $paths;
    }

    public function testTranslatedRowKeepsTheFirstLanguagesVocabularies(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + ['keywords' => 'cities;design', 'subjects' => 'architecture', 'supportingAgencies' => 'PKP'],
            self::TRANSLATION,
        ]);

        [$publication] = $this->publications();
        $this->assertSame(['cities', 'design'], $publication->getData('keywords', 'en'));
        $this->assertSame(['architecture'], $publication->getData('subjects', 'en'));
        $this->assertSame(['PKP'], $publication->getData('supportingAgencies', 'en'));
        $this->assertSame('Um livro', $publication->getData('title', 'pt_BR'));
    }

    public function testImportedDoiIsADoiRecordAndCannotBeImportedTwice(): void
    {
        $row = ['doi' => '10.9999/csv-import-test'];
        $this->importSuccessfully([$row]);

        [$publication] = $this->publications();
        $this->assertSame('10.9999/csv-import-test', $publication->getData('doiObject')->getData('doi'));

        CachedEntities::reset();
        $this->assertSame(1, $this->import([$row])['failedRows']);
        $this->assertStringContainsString('10.9999/csv-import-test', $this->failureReasons()[0]);
        $this->assertCount(1, $this->publications());
    }

    public function testCoverImageIsStoredWithoutACurrentPressInTheRequest(): void
    {
        $this->givenPng('cover.png');
        $this->assertNull(Registry::get('request')->getContext());

        $this->importSuccessfully([
            ['coverImageFilename' => 'cover.png', 'coverImageAltText' => 'A cover', 'keywords' => 'cities'],
        ]);

        [$publication] = $this->publications();
        $cover = $publication->getData('coverImage', 'en');
        $this->assertSame('A cover', $cover['altText']);

        $directory = (new PublicFileManager())->getContextFilesPath($this->press->getId());
        $this->assertFileExists("{$directory}/{$cover['uploadName']}");
        $this->assertFileExists($directory . '/' . Repo::publication()->getThumbnailFileName($cover['uploadName']));
    }

    public function testTranslatedRowKeepsItsOwnCover(): void
    {
        $this->givenPng('cover.png');
        $this->givenPng('capa.png');

        $this->importSuccessfully([
            self::VERSION_1 + ['coverImageFilename' => 'cover.png', 'keywords' => 'cities'],
            self::TRANSLATION + ['coverImageFilename' => 'capa.png'],
        ]);

        [$publication] = $this->publications();
        $this->assertStringEndsWith('cover.png', $publication->getData('coverImage', 'en')['uploadName']);
        $this->assertStringEndsWith('capa.png', $publication->getData('coverImage', 'pt_BR')['uploadName']);
        $this->assertSame(['cities'], $publication->getData('keywords', 'en'));
    }

    public function testTranslatedRowWithoutACoverGetsTheOneOfThePrimaryLanguage(): void
    {
        $this->givenPng('cover.png');

        $this->importSuccessfully([
            self::VERSION_1 + ['coverImageFilename' => 'cover.png', 'coverImageAltText' => 'A cover'],
            self::TRANSLATION,
        ]);

        [$publication] = $this->publications();
        $this->assertStringEndsWith('cover.png', $publication->getData('coverImage', 'en')['uploadName']);
        $this->assertSame($publication->getData('coverImage', 'en'), $publication->getData('coverImage', 'pt_BR'));
    }

    public function testCategoriesOfEveryLanguageRowAreKept(): void
    {
        $this->press->setData('supportedSubmissionLocales', ['en', 'pt_BR', 'fr_FR']);
        Services::get('context')->edit($this->press, ['supportedSubmissionLocales' => ['en', 'pt_BR', 'fr_FR']], Registry::get('request'));

        $this->importSuccessfully([
            self::VERSION_1 + ['categories' => 'Csv test one'],
            self::TRANSLATION + ['categories' => 'Csv test two', 'keywords' => 'cidades'],
            ['locale' => 'fr_FR', 'monographTitle' => 'Un livre', 'keywords' => 'villes'] + self::TRANSLATION,
            ['version' => '2', 'authors' => ''] + self::VERSION_1,
        ]);

        [$first, $second] = $this->publications();
        $this->assertSame(['csv test one', 'csv test two'], $this->categoryPaths($first));
        $this->assertSame(['csv test one', 'csv test two'], $this->categoryPaths($second));
    }

    public function testFailedTranslationLeavesNothingForTheNextOne(): void
    {
        $this->press->setData('supportedSubmissionLocales', ['en', 'pt_BR', 'fr_FR']);
        Services::get('context')->edit($this->press, ['supportedSubmissionLocales' => ['en', 'pt_BR', 'fr_FR']], Registry::get('request'));

        $result = $this->import([
            self::VERSION_1 + ['seriesTitle' => 'Csv test series', 'seriesPath' => 'csv-test'],
            self::TRANSLATION + ['seriesPath' => 'another-series'],
            ['locale' => 'fr_FR', 'monographTitle' => 'Un livre'] + self::TRANSLATION,
        ]);

        $this->assertSame(1, $result['failedRows']);
        [$publication] = $this->publications();
        $this->assertSame(['en' => 'A Book', 'fr_FR' => 'Un livre'], $publication->getData('title'));
    }
}
