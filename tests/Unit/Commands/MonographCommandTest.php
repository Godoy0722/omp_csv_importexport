<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Commands/MonographCommandTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class MonographCommandTest
 *
 * @brief DOI URL file, volume editors, chapter pages and search index of the monograph import
 */

namespace APP\plugins\importexport\csv\tests\Unit\Commands;

use APP\facades\Repo;
use APP\plugins\importexport\csv\classes\commands\MonographCommand;
use APP\plugins\importexport\csv\tests\MonographImportTestCase;
use APP\publication\Publication;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(MonographCommand::class)]
class MonographCommandTest extends MonographImportTestCase
{
    private const BOOK = ['versionIdentifier' => 'b', 'version' => '1'];
    private const TWO_AUTHORS = ['authors' => self::AUTHOR . ';' . self::SECOND_AUTHOR];

    /** @return array<string, string> URLs keyed by DOI */
    private function readDoiUrlFile(array $result): array
    {
        $urls = [];
        $file = fopen("{$this->sourceDir}/{$result['doiUrlFile']}", 'r');
        while (($fields = fgetcsv($file, escape: '')) !== false) {
            $urls[$fields[0]] = $fields[1];
        }
        fclose($file);

        return $urls;
    }

    public function testDoiUrlFileListsEachVersionWithItsCatalogPage(): void
    {
        $prefix = '10.5555/' . bin2hex(random_bytes(6));
        $result = $this->importSuccessfully([
            self::BOOK + ['doi' => "{$prefix}.v1"],
            ['locale' => 'pt_BR'] + self::BOOK + ['doi' => "{$prefix}.v1"],
            ['version' => '2', 'doi' => "{$prefix}.v2"] + self::BOOK,
            ['monographTitle' => 'No DOI'],
        ]);

        [$first, $second] = $this->publications();
        $urls = $this->readDoiUrlFile($result);
        $this->assertSame(2, $result['doiUrlCount']);
        $this->assertSame(["{$prefix}.v1", "{$prefix}.v2"], array_keys($urls));

        $page = "/{$this->press->getPath()}/catalog/book/{$first->getData('submissionId')}";
        $this->assertStringEndsWith("{$page}/version/{$first->getId()}", $urls["{$prefix}.v1"]);
        $this->assertStringEndsWith($page, $urls["{$prefix}.v2"]);
        $this->assertNotSame($first->getId(), $second->getId());
    }

    public function testNoDoiUrlFileWithoutDois(): void
    {
        $result = $this->importSuccessfully([[]]);

        $this->assertSame(0, $result['doiUrlCount']);
        $this->assertNull($result['doiUrlFile']);
        $this->assertSame([], glob("{$this->sourceDir}/doi_urls_*"));
    }

    public function testDryModeCountsDoisAndSkipsRejectedRowsWithoutWritingTheFile(): void
    {
        $prefix = '10.5555/' . bin2hex(random_bytes(6));
        $result = $this->import([['doi' => "{$prefix}.a"], ['doi' => "{$prefix}.b", 'year' => 'soon']], true);

        $this->assertSame(1, $result['failedRows']);
        $this->assertSame(1, $result['doiUrlCount']);
        $this->assertSame([], glob("{$this->sourceDir}/doi_urls_*"));
    }

    public function testSearchIndexIsRebuiltOnceAfterAnImport(): void
    {
        $this->importSuccessfully([[], ['monographTitle' => 'Second']]);

        $this->assertSame(1, $this->searchIndexRebuilds);
    }

    public function testSearchIndexIsLeftAloneWhenNothingIsImported(): void
    {
        $this->import([['year' => 'soon']]);
        $this->import([[]], true);

        $this->assertSame(0, $this->searchIndexRebuilds);
    }

    public function testChapterPagesGoToTheChapterAtTheSamePosition(): void
    {
        $this->importSuccessfully([
            self::BOOK + ['chapterTitle' => 'One;Two;Three', 'chapterPages' => 'i-x;;11-20'],
            ['locale' => 'pt_BR', 'chapterTitle' => 'Um;Dois;Três'] + self::BOOK,
        ]);

        $pages = array_map(fn ($chapter) => (string) $chapter->getPages(), $this->chapters($this->publications()[0]));
        $this->assertSame(['i-x', '', '11-20'], $pages);
    }

    #[DataProvider('invalidPages')]
    public function testChapterPagesWithoutAChapterRejectTheRow(string $titles, string $pages): void
    {
        $result = $this->import([['chapterTitle' => $titles, 'chapterPages' => $pages]]);

        $this->assertSame(1, $result['failedRows']);
        $this->assertStringContainsString('chapterPages', $this->failureReasons()[0]);
    }

    public static function invalidPages(): array
    {
        return ['no titles' => ['', '1-2'], 'more pages than titles' => ['One', '1-2;3-4'], 'empty title at the position' => [';Two', '1-2;3-4']];
    }

    /** @return string[] */
    private function volumeEditors(Publication $publication): array
    {
        $authors = Repo::author()->getCollector()->filterByPublicationIds([$publication->getId()])->getMany();

        return array_values($authors->filter(fn ($author) => $author->getIsVolumeEditor())->map(fn ($author) => $author->getGivenName('en'))->all());
    }

    public function testVolumeEditorsAreMarkedAndKeptByTranslationsAndVersions(): void
    {
        $this->importSuccessfully([
            self::BOOK + self::TWO_AUTHORS + ['isEditedVolume' => '1', 'volumeEditors' => self::SECOND_AUTHOR],
            ['locale' => 'pt_BR'] + self::BOOK + self::TWO_AUTHORS,
            ['version' => '2', 'authors' => ''] + self::BOOK,
            ['version' => '3'] + self::BOOK + self::TWO_AUTHORS,
            ['version' => '4', 'volumeEditors' => self::AUTHOR] + self::BOOK + self::TWO_AUTHORS,
        ]);

        $this->assertSame([['Bruno'], ['Bruno'], ['Bruno'], ['Ana']], array_map($this->volumeEditors(...), $this->publications()));
    }

    #[DataProvider('invalidVolumeEditors')]
    public function testInvalidVolumeEditorsRejectTheRow(array $cells, string $expectedReason): void
    {
        foreach ([false, true] as $dryMode) {
            $result = $this->import([$cells], $dryMode);
            $this->assertSame(1, $result['failedRows']);
            $this->assertStringContainsString($expectedReason, $this->failureReasons()[0]);
        }
    }

    public static function invalidVolumeEditors(): array
    {
        return [
            'not an author' => [['isEditedVolume' => '1', 'volumeEditors' => self::SECOND_AUTHOR], 'bruno@example.org'],
            'not an edited volume' => [['volumeEditors' => self::AUTHOR], 'isEditedVolume'],
        ];
    }

    /**
     * The author made from the username column replaces an identical authors entry. That entry must point to
     * this row's author, not to the one an earlier row created from the same text.
     */
    public function testEntryOfTheUsernameAuthorIsUsableAsEditorAndChapterContributor(): void
    {
        $givenName = $this->admin->getGivenName('en') ?: $this->admin->getGivenName($this->admin->getDefaultLocale());
        $familyName = $this->admin->getFamilyName('en') ?: $this->admin->getFamilyName($this->admin->getDefaultLocale());
        $entry = "{$givenName},{$familyName},{$this->admin->getEmail()},,";
        $cells = ['authors' => $entry, 'isEditedVolume' => '1', 'volumeEditors' => $entry, 'chapterTitle' => 'One', 'chapterContributors' => $entry];

        $this->importSuccessfully([$cells, ['username' => $this->admin->getUsername()] + $cells]);

        foreach ($this->publications() as $publication) {
            $this->assertCount(1, $this->volumeEditors($publication));
            $chapterAuthors = Repo::author()->getCollector()
                ->filterByChapterId($this->chapters($publication)[0]->getId())
                ->getMany();
            $this->assertSame([$publication->getId()], array_values($chapterAuthors->map(fn ($author) => $author->getData('publicationId'))->all()));
        }
    }
}
