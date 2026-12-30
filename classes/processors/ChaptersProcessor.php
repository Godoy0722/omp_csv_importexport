<?php

/**
 * @file plugins/importexport/csv/classes/processors/ChaptersProcessor.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class ChaptersProcessor
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Processes the chapter data (title, pages, subtitle, abstract, files,
 * and contributors) into the database.
 */

namespace APP\plugins\importexport\csv\classes\processors;

use APP\facades\Repo;
use APP\monograph\Chapter;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedDaos;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedEntities;
use APP\plugins\importexport\csv\shared\exceptions\RowValidationException;
use APP\plugins\importexport\csv\shared\processors\AuthorsProcessor;
use APP\publication\Publication;
use PKP\file\FileManager;
use PKP\services\PKPFileService;
use PKP\submissionFile\SubmissionFile;

class ChaptersProcessor
{
    /**
     * Processes chapter data for a CSV row.
     *
     * All chapter columns are positional lists: one row can define several
     * chapters, and chapterPages/chapterSubtitle/chapterAbstract/chapterFiles entries land
     * on the chapter at the same position. chapterContributors groups chapters
     * on `#`. Every field other than chapterTitle requires a chapterTitle on
     * the same position (enforced by validateChapterFields).
     *
     * A row that adds a locale to a publication translates its chapters: the n-th
     * non-empty chapterTitle names the n-th existing chapter (by sequence) in the
     * row locale, and that row's other chapter fields go to the same chapter. Only
     * titles past the last existing chapter create new chapters.
     *
     * @param array $fileContext File handling dependencies:
     *        fileManager, fileService, submissionId, pressId, genreId, user,
     *        locale, format, year
     * @param bool $isExtraLocale Whether the row adds a locale to an already imported publication
     */
    public static function process(object $data, Publication $publication, string $sourceDir, bool $dryMode, array $fileContext, bool $isExtraLocale = false): ?Chapter
    {
        if (!static::hasChapterData($data)) {
            return null;
        }

        [$titles, $subtitles, $abstracts, $files, $contributorGroups, $pages] = static::parseChapterData($data);

        $chapterDao = CachedDaos::getChapterDao();
        $lastChapter = null;
        $chaptersToTranslate = $isExtraLocale
            ? array_values($chapterDao->getByPublicationId($publication->getId())->toArray())
            : [];
        $titlePosition = 0;

        foreach ($titles as $index => $title) {
            if ($title === '') {
                continue;
            }

            $needsUpdate = false;
            $chapterToTranslate = $chaptersToTranslate[$titlePosition++] ?? null;

            if ($chapterToTranslate !== null) {
                $chapter = $chapterToTranslate;
                $isNewChapter = false;
                $chapter->setTitle($title, $data->locale);
                $needsUpdate = true;
                CachedEntities::cacheChapter($chapter, $title, $data->locale, $publication->getId());
            } else {
                $cachedChapter = CachedEntities::getCachedChapter($title, $data->locale, $publication->getId());
                $isNewChapter = $cachedChapter === null;
                $chapter = $isNewChapter
                    ? static::findOrCreateChapter($title, $data->locale, $publication)
                    : $cachedChapter;
            }

            $subtitle = $subtitles[$index] ?? '';
            if ($subtitle !== '') {
                $chapter->setSubtitle($subtitle, $data->locale);
                $needsUpdate = true;
            }

            if (($pages[$index] ?? '') !== '') {
                $chapter->setPages($pages[$index]);
                $needsUpdate = true;
            }

            $abstract = $abstracts[$index] ?? '';
            if ($isNewChapter) {
                // Chapter::getAbstract() has a strict string|array return type, so a
                // newly created chapter always carries an abstract, even when empty.
                $chapter->setAbstract($abstract, $data->locale);
                $needsUpdate = $needsUpdate || $abstract !== '';
            } elseif ($abstract !== '') {
                $chapter->setAbstract($abstract, $data->locale);
                $needsUpdate = true;
            }

            if ($needsUpdate) {
                $chapterDao->updateObject($chapter);
            }

            if (!$dryMode && ($files[$index] ?? '') !== '') {
                static::processChapterFiles($files[$index], $chapter, $publication, $sourceDir, $fileContext);
            }

            if (!empty($contributorGroups[$index])) {
                static::processChapterContributors($contributorGroups[$index], $chapter);
            }

            $lastChapter = $chapter;
        }

        return $lastChapter;
    }

    /** Whether the row fills any chapter column. */
    public static function hasChapterData(object $data): bool
    {
        foreach (['chapterTitle', 'chapterPages', 'chapterSubtitle', 'chapterAbstract', 'chapterFiles', 'chapterContributors'] as $field) {
            if (trim((string) ($data->{$field} ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Copies the chapters of a publication to a new version of it, as OMP does when an editor creates a version:
     * with their contributors and files.
     *
     * @param array<int,int> $formatIds New format IDs keyed by the format they copy. A chapter file whose format was
     *        not copied goes to the new version's format for its type.
     * @param array $fileContext See process().
     */
    public static function cloneChapters(Publication $basePublication, Publication $newPublication, array $formatIds, array $fileContext): void
    {
        $chapterDao = CachedDaos::getChapterDao();
        $chapters = $chapterDao->getByPublicationId($basePublication->getId())->toArray();
        if (!$chapters) {
            return;
        }

        $authorIds = AuthorMatcher::match($basePublication, $newPublication);
        foreach ($chapters as $chapter) {
            $newChapter = clone $chapter;
            $newChapter->setData('id', null);
            $newChapter->setData('publicationId', $newPublication->getId());
            $newChapterId = $chapterDao->insertChapter($newChapter);

            static::cloneChapterContributors($chapter, $basePublication, $newChapterId, $authorIds);

            foreach (static::getChapterFiles($chapter, $basePublication) as $file) {
                $formatId = $formatIds[$file->getData('assocId')] ?? PublicationFormatProcessor::findOrCreateFormatFor(
                    $file->getData('path'),
                    $newPublication,
                    $fileContext['genreId'],
                    $fileContext['locale'],
                    $fileContext['year']
                );
                PublicationFormatProcessor::cloneSubmissionFile($file, $formatId, $newChapterId);
            }
        }
    }

    /** @param array<int,int> $authorIds Author IDs of the new version keyed by the author they match. Others are left out. */
    private static function cloneChapterContributors(Chapter $chapter, Publication $basePublication, int $newChapterId, array $authorIds): void
    {
        $contributors = Repo::author()->getCollector()
            ->filterByChapterId($chapter->getId())
            ->filterByPublicationIds([$basePublication->getId()])
            ->getMany();

        $sequence = 0;
        foreach ($contributors as $contributor) {
            if (isset($authorIds[$contributor->getId()])) {
                Repo::author()->addToChapter($authorIds[$contributor->getId()], $newChapterId, false, $sequence++);
            }
        }
    }

    /**
     * Finds a chapter of the publication by title and locale, creating one when missing.
     * The result is cached in CachedEntities so repeated rows reuse it.
     */
    public static function findOrCreateChapter(string $chapterTitle, string $locale, Publication $publication): Chapter
    {
        $chapter = CachedEntities::getCachedChapter($chapterTitle, $locale, $publication->getId());

        if ($chapter !== null) {
            return $chapter;
        }

        $chapterDao = CachedDaos::getChapterDao();

        $chapter = $chapterDao->newDataObject();
        $chapter->setData('publicationId', $publication->getId());
        $chapter->setTitle($chapterTitle, $locale);
        // Chapter::getAbstract() has a strict string|array return type, so an
        // imported chapter needs an (empty) abstract for the edit form to load.
        $chapter->setAbstract('', $locale);
        $chapter->setSequence(REALLY_BIG_NUMBER);
        $chapterDao->insertChapter($chapter);
        $chapterDao->resequenceChapters($publication->getId());
        // Resequencing renumbers the stored chapters only; reload so a later updateObject() doesn't write the placeholder back.
        $chapter = $chapterDao->getChapter($chapter->getId(), $publication->getId()) ?? $chapter;

        CachedEntities::cacheChapter($chapter, $chapterTitle, $locale, $publication->getId());

        return $chapter;
    }

    /**
     * Adds each comma-separated file to the publication format of its type and assigns it to the chapter.
     * OMP only offers readers the files of a format. A file the chapter already has, by name, is not added again.
     *
     * @param array $fileContext See process().
     */
    public static function processChapterFiles(string $chapterFiles, Chapter $chapter, Publication $publication, string $sourceDir, array $fileContext): void
    {
        /** @var FileManager $fileManager */
        $fileManager = $fileContext['fileManager'];
        /** @var PKPFileService $fileService */
        $fileService = $fileContext['fileService'];

        $filenames = array_filter(
            array_map('trim', explode(',', $chapterFiles)),
            fn (string $filename) => $filename !== ''
        );
        $submissionDir = sprintf($fileContext['format'], $fileContext['pressId'], $fileContext['submissionId']);

        foreach (array_diff($filenames, static::getChapterFileNames($chapter, $publication)) as $filename) {
            try {
                $fileId = $fileService->add(
                    "{$sourceDir}/{$filename}",
                    $submissionDir . '/' . uniqid() . '.' . $fileManager->parseFileExtension($filename)
                );
            } catch (\Exception $e) {
                throw new RowValidationException(__('plugins.importexport.csv.errorWhileSavingChapterFile', [
                    'filename' => $filename,
                    'message' => $e->getMessage(),
                ]));
            }

            PublicationFormatProcessor::createSubmissionFile(
                $fileContext['submissionId'],
                PublicationFormatProcessor::findOrCreateFormatFor(
                    $filename,
                    $publication,
                    $fileContext['genreId'],
                    $fileContext['locale'],
                    $fileContext['year']
                ),
                $fileId,
                $fileContext['genreId'],
                $fileContext['locale'],
                $fileContext['user'],
                $filename,
                $fileManager->getDocumentType($filename) ?? 'application/octet-stream',
                null,
                $chapter->getId()
            );
        }
    }

    /** @return SubmissionFile[] */
    private static function getChapterFiles(Chapter $chapter, Publication $publication): array
    {
        $formatIds = array_map(
            fn ($format) => $format->getId(),
            array_values(CachedDaos::getPublicationFormatDao()->getByPublicationId($publication->getId()))
        );

        return array_filter(
            PublicationFormatProcessor::getFormatFiles($publication, $formatIds),
            fn (SubmissionFile $file) => (int) $file->getData('chapterId') === $chapter->getId()
        );
    }

    /** @return string[] Names, in every locale, of the files the chapter already has */
    private static function getChapterFileNames(Chapter $chapter, Publication $publication): array
    {
        $names = [];
        foreach (static::getChapterFiles($chapter, $publication) as $file) {
            array_push($names, ...array_values((array) $file->getData('name')));
        }

        return $names;
    }

    /**
     * Links the authors of each contributor entry to the chapter, replacing its
     * current contributors (mirrors ChapterForm::execute). Contributors are matched
     * strictly against the CSV authors column via the entry-to-author map built by
     * AuthorsProcessor while it processed the authors column.
     *
     * @param string[] $contributors Raw contributor entries
     *
     * @throws RowValidationException When an entry has no matching author entry
     */
    public static function processChapterContributors(array $contributors, Chapter $chapter): void
    {
        $authorIds = [];
        foreach ($contributors as $contributor) {
            $authorId = AuthorsProcessor::$csvAuthorEntryToId[$contributor] ?? null;
            if ($authorId === null) {
                throw new RowValidationException(__('plugins.importexport.csv.invalidChapterContributor', ['contributor' => $contributor]));
            }
            $authorIds[] = $authorId;
        }

        Repo::author()->removeChapterAuthors($chapter);
        foreach ($authorIds as $sequence => $authorId) {
            Repo::author()->addToChapter($authorId, $chapter->getId(), false, $sequence);
        }
    }

    /**
     * Splits the chapter columns into positional lists. Empty positions are
     * kept so entries land on the chapter at the same position.
     *
     * Contributor groups are split on `#` (one group per chapter), and each group
     * is split on `;` into author entries, both outside quotes only. `|` is not a
     * separator here: inside an author entry it divides several affiliations.
     * Empty entries inside a group are dropped.
     */
    public static function parseChapterData(object $data): array
    {
        $titles = array_map('trim', explode(';', (string) ($data->chapterTitle ?? '')));
        $subtitles = array_map('trim', explode(';', (string) ($data->chapterSubtitle ?? '')));
        $abstracts = array_map('trim', explode(';', (string) ($data->chapterAbstract ?? '')));
        $files = array_map('trim', explode(';', (string) ($data->chapterFiles ?? '')));
        $pages = array_map('trim', explode(';', (string) ($data->chapterPages ?? '')));

        $groups = AuthorsProcessor::splitRespectingQuotes((string) ($data->chapterContributors ?? ''), '#');
        $contributorGroups = array_map(
            fn(string $group) => array_values(array_filter(
                AuthorsProcessor::splitAuthorEntries($group),
                fn(string $entry) => $entry !== ''
            )),
            $groups
        );

        return [$titles, $subtitles, $abstracts, $files, $contributorGroups, $pages];
    }
}
