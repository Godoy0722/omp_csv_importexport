<?php

/**
 * @file plugins/importexport/csv/classes/validations/RequiredMonographHeaders.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class RequiredMonographHeaders
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Class to validate headers in the monograph CSV files
 */

namespace APP\plugins\importexport\csv\classes\validations;

class RequiredMonographHeaders
{
    public static $monographHeaders = [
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
    ];

    public static $monographRequiredHeaders = [
        'pressPath',
        'locale',
        'monographTitle',
        'authors',
        'datePublished',
    ];

    /**
     * Whether the row may inherit its required fields: it is a later version (version > 1),
     * or it adds a new locale to a version already imported in this run.
     */
    public static function isMultiVersionOrLocale(object $row, array $processedMonographs = []): bool
    {
        if (empty($row->versionIdentifier) || empty($row->version)) {
            return false;
        }

        $version = (int) $row->version;
        if ($version > 1) {
            return true;
        }

        $importedLocales = $processedMonographs[$row->versionIdentifier][$version] ?? [];

        return $importedLocales && !isset($importedLocales[$row->locale]);
    }

    /**
     * @return string[] Required column names that are empty on this row
     */
    public static function missingRequiredFields(object $row, array $processedMonographs = []): array
    {
        if (self::isMultiVersionOrLocale($row, $processedMonographs)) {
            return [];
        }

        $missing = [];
        foreach (self::$monographRequiredHeaders as $requiredHeader) {
            if (!$row->{$requiredHeader}) {
                $missing[] = $requiredHeader;
            }
        }

        return $missing;
    }
}
