<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Commands/MonographVersionImportTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class MonographVersionImportTest
 *
 * @brief What a later version of a monograph inherits from the version before it
 */

namespace APP\plugins\importexport\csv\tests\Unit\Commands;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedDaos;
use APP\plugins\importexport\csv\classes\commands\MonographCommand;
use APP\plugins\importexport\csv\tests\MonographImportTestCase;
use APP\publication\Publication;
use PHPUnit\Framework\Attributes\CoversClass;
use PKP\submissionFile\SubmissionFile;

#[CoversClass(MonographCommand::class)]
class MonographVersionImportTest extends MonographImportTestCase
{
    private const LOCALIZED_FIELDS = ['title', 'subtitle', 'abstract', 'coverage', 'copyrightHolder', 'keywords', 'subjects', 'supportingAgencies'];
    private const VERSION_1 = ['versionIdentifier' => 'b', 'version' => '1'];
    private const VERSION_2 = ['versionIdentifier' => 'b', 'version' => '2', 'monographTitle' => 'A Book, second edition', 'authors' => ''];

    protected function setUp(): void
    {
        parent::setUp();
        $this->givenFiles('book.pdf', 'book2.pdf', 'book.html', 'style.css', 'data.txt', 'one.pdf', 'two.pdf');
    }

    private function years(Publication $publication): array
    {
        return array_map(
            fn ($format) => array_values(array_map(
                fn ($date) => $date->getDate(),
                CachedDaos::getPublicationDateDao()->getByPublicationFormatId($format->getId())->toArray()
            )),
            $this->formats($publication)
        );
    }

    /** @return string[] */
    private function chapterAuthorNames(Publication $publication, int $chapterIndex): array
    {
        $authors = Repo::author()->getCollector()
            ->filterByChapterId($this->chapters($publication)[$chapterIndex]->getId())
            ->filterByPublicationIds([$publication->getId()])
            ->getMany();

        return array_values($authors->map(fn ($author) => $author->getGivenName('en'))->all());
    }

    /** @return array<string,string> The text columns of a row, each value ending in the given suffix */
    private function texts(string $suffix): array
    {
        return [
            'monographTitle' => "Title {$suffix}", 'monographSubtitle' => "Subtitle {$suffix}", 'monographAbstract' => "<p>Abstract {$suffix}</p>",
            'coverage' => "Coverage {$suffix}", 'copyrightHolder' => "Holder {$suffix}", 'keywords' => "Keyword {$suffix}",
            'subjects' => "Subject {$suffix}", 'supportingAgencies' => "Agency {$suffix}",
        ];
    }

    /** @return array<string,array> The stored texts by field and locale */
    private function storedTexts(Publication $publication): array
    {
        $texts = [];
        foreach (self::LOCALIZED_FIELDS as $field) {
            $texts[$field] = array_map(
                fn ($value) => is_array($value) ? array_column($value, 'name') : $value,
                array_filter($publication->getData($field) ?? [])
            );
            ksort($texts[$field]);
        }
        return $texts;
    }

    public function testVersionInheritsTheTextsOfEveryLanguage(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + $this->texts('en'),
            ['locale' => 'pt_BR'] + self::VERSION_1 + $this->texts('pt'),
            ['monographTitle' => 'Second edition'] + self::VERSION_2,
            ['version' => '3', 'monographTitle' => 'Third edition'] + self::VERSION_2,
        ]);

        [$first, $second, $third] = $this->publications();
        $expected = $this->storedTexts($first);
        foreach ($expected as $field => $texts) {
            $this->assertSame(['en', 'pt_BR'], array_keys($texts), $field);
        }

        $expected['title']['en'] = 'Second edition';
        $this->assertSame($expected, $this->storedTexts($second));
        $expected['title']['en'] = 'Third edition';
        $this->assertSame($expected, $this->storedTexts($third));
    }

    public function testVersionReplacesOnlyTheTextsOfItsOwnLanguage(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + $this->texts('en'),
            ['locale' => 'pt_BR'] + self::VERSION_1 + $this->texts('pt'),
            $this->texts('en 2') + self::VERSION_2,
            ['locale' => 'pt_BR', 'monographTitle' => 'Segunda', 'keywords' => 'Palavra'] + self::VERSION_2,
        ]);

        [$first, $second] = $this->publications();
        $expected = $this->storedTexts($first);
        foreach ($expected as $field => $texts) {
            $expected[$field]['en'] = str_replace(' en', ' en 2', $texts['en']);
        }
        $expected['title']['pt_BR'] = 'Segunda';
        $expected['keywords']['pt_BR'] = ['Palavra'];
        $this->assertSame($expected, $this->storedTexts($second));
    }

    public function testVersionInAnotherLanguageKeepsTheTextsOfTheFirst(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + $this->texts('en'),
            ['locale' => 'pt_BR'] + $this->texts('pt') + self::VERSION_2,
        ]);

        [$first, $second] = array_map($this->storedTexts(...), $this->publications());
        foreach ($first as $field => $texts) {
            $this->assertSame($texts['en'], $second[$field]['en'] ?? null, $field);
            $this->assertStringEndsWith('pt', strip_tags(implode((array) $second[$field]['pt_BR'])), $field);
        }
    }

    public function testEmptyFieldsOfAVersionInANewLanguageAreNotFilledWithAnotherLanguage(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + $this->texts('en'),
            ['locale' => 'pt_BR', 'monographTitle' => 'Segunda'] + self::VERSION_2,
        ]);

        [$first, $second] = $this->publications();
        $expected = $this->storedTexts($first);
        $expected['title']['pt_BR'] = 'Segunda';
        $this->assertSame($expected, $this->storedTexts($second));
    }

    public function testVersionWithoutFilesInheritsFormatsFilesAndYear(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + [
                'filename' => 'book.pdf', 'formatLabels' => 'Full book', 'htmlGalley' => 'book.html;style.css',
                'suppFilenames' => 'data.txt', 'suppLabels' => 'Dataset', 'year' => '2020',
            ],
            self::VERSION_2,
        ]);

        [$first, $second] = $this->publications();
        $expected = ['Full book' => ['book.pdf'], 'HTML' => ['book.html'], 'Dataset' => ['data.txt']];
        $this->assertSame($expected, $this->fileNamesByFormat($first), 'The first version keeps its files');
        $this->assertSame($expected, $this->fileNamesByFormat($second));
        $this->assertSame($this->years($first), $this->years($second));

        $htmlFile = $this->filesOf($this->formats($second)[1])[0];
        $dependentFiles = Repo::submissionFile()->getCollector()
            ->filterByAssoc(Application::ASSOC_TYPE_SUBMISSION_FILE, [$htmlFile->getId()])
            ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_DEPENDENT])
            ->includeDependentFiles()
            ->getMany();
        $this->assertSame(['style.css'], array_values($dependentFiles->map(fn ($file) => $file->getData('name', 'en'))->all()));
        $this->assertSame('content of book.pdf', $this->storedContent($this->filesOf($this->formats($second)[0])[0]));
    }

    public function testVersionWithOnlyAYearUpdatesTheYearOfTheInheritedFormats(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + ['filename' => 'book.pdf', 'year' => '2020'],
            self::VERSION_2 + ['year' => '2022'],
        ]);

        [$first, $second] = $this->publications();
        $this->assertSame([['2020']], $this->years($first));
        $this->assertSame([['2022']], $this->years($second));
    }

    public function testVersionWithANewFileReplacesTheFormatsAndInheritsTheYear(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + ['filename' => 'book.pdf', 'year' => '2020'],
            self::VERSION_2 + ['filename' => 'book2.pdf'],
        ]);

        $second = $this->publications()[1];
        $this->assertSame(['PDF' => ['book2.pdf']], $this->fileNamesByFormat($second));
        $this->assertSame([['2020']], $this->years($second));
    }

    public function testVersionWithOnlySupplementaryFilesAddsThemToTheInheritedFormats(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + ['filename' => 'book.pdf'],
            self::VERSION_2 + ['suppFilenames' => 'data.txt', 'suppLabels' => 'Dataset'],
        ]);

        $this->assertSame(['PDF' => ['book.pdf'], 'Dataset' => ['data.txt']], $this->fileNamesByFormat($this->publications()[1]));
    }

    public function testVersionWithoutChaptersInheritsChaptersContributorsAndFiles(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + [
                'authors' => self::AUTHOR . ';' . self::SECOND_AUTHOR,
                'filename' => 'book.pdf',
                'chapterTitle' => 'One;Two', 'chapterSubtitle' => 'Sub;', 'chapterPages' => '1-10;11-20', 'chapterFiles' => 'one.pdf;two.pdf',
                'chapterContributors' => self::SECOND_AUTHOR . '#' . self::AUTHOR,
            ],
            self::VERSION_2,
        ]);

        [$first, $second] = $this->publications();
        [$one, $two] = $this->chapters($second);
        $this->assertSame(['One', 'Two'], [$one->getTitle('en'), $two->getTitle('en')]);
        $this->assertSame('Sub', $one->getSubtitle('en'));
        $this->assertSame('11-20', $two->getPages());
        $this->assertSame(['Bruno'], $this->chapterAuthorNames($second, 0));
        $this->assertSame(['Ana'], $this->chapterAuthorNames($second, 1));
        $this->assertSame(['Bruno'], $this->chapterAuthorNames($first, 0));

        $files = $this->filesOf($this->formats($second)[0]);
        $this->assertSame([0, $one->getId(), $two->getId()], array_map(fn ($file) => (int) $file->getData('chapterId'), $files));
        $this->assertCount(3, $this->filesOf($this->formats($first)[0]));
    }

    public function testInheritedChapterFilesFollowTheNewFormats(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + ['filename' => 'book.pdf', 'chapterTitle' => 'One', 'chapterFiles' => 'one.pdf'],
            self::VERSION_2 + ['filename' => 'book2.pdf'],
        ]);

        $this->assertSame(['PDF' => ['book2.pdf', 'one.pdf']], $this->fileNamesByFormat($this->publications()[1]));
    }

    public function testVersionWithChaptersReplacesThemAndLeavesNoOldChapterFile(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + ['filename' => 'book.pdf', 'chapterTitle' => 'One', 'chapterFiles' => 'one.pdf'],
            self::VERSION_2 + ['chapterTitle' => 'Two', 'chapterFiles' => 'two.pdf'],
        ]);

        $second = $this->publications()[1];
        $this->assertSame(['Two'], array_map(fn ($chapter) => $chapter->getTitle('en'), $this->chapters($second)));
        $this->assertSame(['PDF' => ['book.pdf', 'two.pdf']], $this->fileNamesByFormat($second));
    }

    public function testChapterContributorsAreDroppedWhenTheNewVersionNoLongerHasThem(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + [
                'authors' => self::AUTHOR . ';' . self::SECOND_AUTHOR,
                'chapterTitle' => 'One', 'chapterContributors' => self::AUTHOR . ';' . self::SECOND_AUTHOR,
            ],
            ['authors' => self::SECOND_AUTHOR] + self::VERSION_2,
        ]);

        $this->assertSame(['Bruno'], $this->chapterAuthorNames($this->publications()[1], 0));
    }

    public function testTranslationsOfInheritedChaptersReachTheThirdVersion(): void
    {
        $this->importSuccessfully([
            self::VERSION_1 + ['filename' => 'book.pdf', 'chapterTitle' => 'One'],
            ['locale' => 'pt_BR', 'monographTitle' => 'Um Livro', 'authors' => '', 'chapterTitle' => 'Um'] + self::VERSION_1,
            self::VERSION_2,
            ['version' => '3'] + self::VERSION_2,
        ]);

        $third = $this->publications()[2];
        $this->assertSame(['PDF' => ['book.pdf']], $this->fileNamesByFormat($third));
        $this->assertCount(1, $this->chapters($third));
        $this->assertSame('Um', $this->chapters($third)[0]->getTitle('pt_BR'));
    }

    public function testDryModeAcceptsAnInheritingVersionAndStoresNothing(): void
    {
        $result = $this->import([
            self::VERSION_1 + ['filename' => 'book.pdf', 'year' => '2020', 'chapterTitle' => 'One', 'chapterFiles' => 'one.pdf'],
            self::VERSION_2,
        ], true);

        $this->assertSame(0, $result['failedRows'], implode($this->failureReasons()));
        $this->assertSame([], $this->publications());
    }
}
