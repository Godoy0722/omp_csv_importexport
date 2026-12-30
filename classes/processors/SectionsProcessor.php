<?php

/**
 * @file plugins/importexport/csv/classes/processors/SectionsProcessor.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class SectionsProcessor
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Processes the section (series) data into the database.
 */

namespace APP\plugins\importexport\csv\classes\processors;

use APP\facades\Repo;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedEntities;
use APP\plugins\importexport\csv\shared\exceptions\RowValidationException;
use APP\plugins\importexport\csv\shared\processors\SectionsProcessor as SharedSectionsProcessor;
use APP\press\Press;
use APP\publication\Publication;
use APP\section\Section;
use Illuminate\Support\Str;
use PKP\core\Core;
use PKP\core\PKPString;
use PKP\file\ContextFileManager;

class SectionsProcessor extends SharedSectionsProcessor
{
    /** Cover types the series form accepts */
    public const COVER_IMAGE_EXTENSIONS = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];

    /**
     * Path for a new series named $title: its slug, with "-2", "-3"… appended when the press already uses it.
     *
     * @param string[] $existingPaths Lower-cased paths already used in the press
     */
    public static function generateUniqueSeriesPath(string $title, array $existingPaths): string
    {
        $base = Str::slug($title) ?: 'series';
        $existing = array_fill_keys($existingPaths, true);

        $candidate = $base;
        $suffix = 1;
        while (isset($existing[$candidate])) {
            $candidate = $base . '-' . ++$suffix;
        }

        return $candidate;
    }

    /**
     * Create a series from the row's seriesTitle and seriesPath, and assign it to the publication.
     * An empty title takes the path; an empty path is generated from the title, so no series has an empty path.
     *
     * @overrides shared method
     */
    public static function newSectionToPublication(object $data, int $contextId, Publication $publication): void
    {
        $seriesPath = mb_strtolower(trim($data->seriesPath ?? ''));
        $seriesTitle = trim($data->seriesTitle ?? '') ?: $seriesPath;

        if ($seriesTitle === '') {
            return;
        }

        if ($seriesPath === '') {
            $seriesPath = static::generateUniqueSeriesPath($seriesTitle, CachedEntities::getSectionPaths($contextId));
        }

        $section = Repo::section()->newDataObject();

        $section->setContextId($contextId);
        $section->setSequence(REALLY_BIG_NUMBER);
        $section->setEditorRestricted(false);
        $section->setIsInactive(false);
        $section->setTitle($seriesTitle, $data->locale);
        $section->setPath($seriesPath);
        if (!empty($data->seriesDescription)) {
            $section->setDescription(PKPString::stripUnsafeHtml($data->seriesDescription), $data->locale);
        }

        $sectionId = Repo::section()->add($section);

        $createdSection = Repo::section()->get($sectionId, $contextId);
        CachedEntities::indexSection($createdSection, $contextId);

        PublicationProcessor::updateSeriesId($publication, $sectionId);
    }

    /**
     * Assign the row's series to the publication, creating it when the press has none that matches.
     *
     * The path is unique in a press, so a row with a seriesPath is matched by path alone (its title may be
     * in another locale). A row with only a seriesTitle is matched by title in the row locale.
     * A row with neither inherits the series of the base publication, if any.
     *
     * A row that adds a locale to a monograph already in a series always means that series.
     * The title and description of the matched series are filled in the row locale when they are missing there.
     *
     * @param bool $isExtraLocale Whether the row adds a locale to an already imported publication
     *
     * @throws RowValidationException
     */
    public static function process(object $data, int $pressId, Publication $publication, ?Publication $basePublication = null, bool $isExtraLocale = false): void
    {
        $seriesTitle = trim($data->seriesTitle ?? '');
        $seriesPath = trim($data->seriesPath ?? '');
        $baseSeriesId = $basePublication?->getData('seriesId');
        $namesSeries = $seriesTitle !== '' || $seriesPath !== '';

        if (!$namesSeries && is_null($baseSeriesId)) {
            static::validateNoSeriesDetails($data);
            return;
        }

        if (!$namesSeries || ($isExtraLocale && !is_null($baseSeriesId))) {
            $section = CachedEntities::getCachedSectionById($baseSeriesId, $pressId, $basePublication->getData('locale') ?? $data->locale);
            if ($seriesPath !== '' && $section && mb_strtolower($seriesPath) !== mb_strtolower((string) $section->getPath())) {
                throw new RowValidationException(__('plugins.importexport.csv.seriesPathMismatch', [
                    'seriesPath' => $seriesPath,
                    'monographSeriesPath' => $section->getPath(),
                ]));
            }
        } else {
            $section = CachedEntities::getCachedSection(
                $seriesPath === '' ? $seriesTitle : '',
                $seriesPath,
                $data->locale,
                $pressId
            );
        }

        if (!is_null($section)) {
            static::addMissingTranslations($section, $data);
            PublicationProcessor::updateSeriesId($publication, $section->getId());
        } elseif ($namesSeries) {
            static::newSectionToPublication($data, $pressId, $publication);
        }
    }

    /** Store the cover of a series that has none, with the names and thumbnail the series form would give it. */
    public static function addCoverImage(int $seriesId, Press $press, string $filePath): void
    {
        $series = CachedEntities::getCachedSectionById($seriesId, $press->getId(), $press->getPrimaryLocale());
        if (!$series || $series->getImage()) {
            return;
        }

        [$width, $height, $type] = getimagesize($filePath);
        $extension = self::COVER_IMAGE_EXTENSIONS[$type];
        $name = "{$seriesId}-series.{$extension}";
        $thumbnailName = "{$seriesId}-series-thumbnail.{$extension}";

        $fileManager = new ContextFileManager($press->getId());
        $directory = $fileManager->getBasePath() . '/series/';
        if (!$fileManager->copyFile($filePath, $directory . $name)) {
            throw new RowValidationException(__('plugins.importexport.csv.errorWhileSavingSeriesCoverImage', ['filename' => basename($filePath)]));
        }
        Repo::publication()->makeThumbnail(
            $directory . $name,
            $thumbnailName,
            (int) $press->getData('coverThumbnailsMaxWidth'),
            (int) $press->getData('coverThumbnailsMaxHeight')
        );
        [$thumbnailWidth, $thumbnailHeight] = getimagesize($directory . $thumbnailName);

        $series->setImage([
            'name' => $name,
            'width' => $width,
            'height' => $height,
            'thumbnailName' => $thumbnailName,
            'thumbnailWidth' => $thumbnailWidth,
            'thumbnailHeight' => $thumbnailHeight,
            'uploadName' => basename($filePath),
            'dateUploaded' => Core::getCurrentDate(),
        ]);
        Repo::section()->edit($series, []);
    }

    private static function addMissingTranslations(Section $series, object $data): void
    {
        $seriesTitle = trim($data->seriesTitle ?? '');
        $description = trim($data->seriesDescription ?? '');
        $needsTitle = $seriesTitle !== '' && !$series->getData('title', $data->locale);
        $needsDescription = $description !== '' && !$series->getData('description', $data->locale);

        if ($needsTitle) {
            $series->setTitle($seriesTitle, $data->locale);
        }
        if ($needsDescription) {
            $series->setDescription(PKPString::stripUnsafeHtml($description), $data->locale);
        }
        if ($needsTitle || $needsDescription) {
            Repo::section()->edit($series, []);
        }
    }

    /**
     * @throws RowValidationException when the row describes a series, but the monograph is in none
     */
    private static function validateNoSeriesDetails(object $data): void
    {
        foreach (['seriesPosition', 'seriesDescription', 'seriesCoverImage'] as $field) {
            if (!empty($data->{$field})) {
                throw new RowValidationException(__('plugins.importexport.csv.seriesFieldWithoutSeries', ['field' => $field]));
            }
        }
    }
}
