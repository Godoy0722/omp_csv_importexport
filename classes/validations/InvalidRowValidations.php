<?php

/**
 * @file plugins/importexport/csv/classes/validations/InvalidRowValidations.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class InvalidRowValidations
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief OMP row validations: the shared ones, the OMP forms of those that take values OMP cannot store, and those of
 * the publication format and series columns.
 */

namespace APP\plugins\importexport\csv\classes\validations;

use APP\plugins\importexport\csv\classes\processors\SectionsProcessor;
use APP\plugins\importexport\csv\shared\exceptions\RowValidationException;
use APP\plugins\importexport\csv\shared\validations\InvalidRowValidations as SharedInvalidRowValidations;
use APP\press\Press;

class InvalidRowValidations extends SharedInvalidRowValidations
{
    /**
     * Validates the htmlGalley column: the first file is .html or .htm, and every file exists inside the source directory.
     *
     * OMP form of validateHtmlGalleys(), without its htmlGalleyLocale: OMP publication formats and their files have
     * no language of their own, so the monograph CSV has no htmlGalleyLocale column. (PHP does not allow an override
     * to drop a parameter, hence the separate name.)
     *
     * @throws RowValidationException
     */
    public static function validateHtmlGalley(?string $htmlGalley, string $sourceDir, Press $press, string $contextName): void
    {
        parent::validateHtmlGalleys($htmlGalley, null, $sourceDir, $press, $contextName);
    }

    /**
     * Validates the columns that describe the files of the publication formats: filename with its formatLabels and
     * formatViews, and suppFilenames with its suppLabels and suppDescriptions. Each column has one value per file.
     *
     * @throws RowValidationException
     */
    public static function validateFormatFiles(object $data, string $sourceDir): void
    {
        foreach (['filename', 'suppFilenames'] as $filesField) {
            static::validateSubmissionFiles((string) $data->{$filesField}, $sourceDir);
            static::validateNoEmptyPosition($filesField, static::splitList($data->{$filesField}));
        }

        foreach (['formatLabels', 'formatViews'] as $field) {
            static::validateOneValuePerFile($data, 'filename', $field);
        }
        foreach (static::splitList($data->formatViews) as $views) {
            static::validatePublicationViews($views, 'formatViews');
        }

        foreach (['suppLabels', 'suppDescriptions'] as $field) {
            static::validateOneValuePerFile($data, 'suppFilenames', $field);
        }
        if ($data->suppFilenames) {
            static::validateNoEmptyPosition('suppLabels', static::splitList($data->suppLabels) ?: ['']);
        }
    }

    /**
     * Validates the series cover: a file inside the source directory, in a type the series form accepts.
     *
     * @throws RowValidationException
     */
    public static function validateSeriesCoverImage(string $filename, string $sourceDir): void
    {
        static::validateCoverImageIsValid($filename, $sourceDir);

        $type = getimagesize("{$sourceDir}/{$filename}")[2] ?? null;
        if (!isset(SectionsProcessor::COVER_IMAGE_EXTENSIONS[$type])) {
            throw new RowValidationException(__('plugins.importexport.csv.invalidSeriesCoverImage', ['filename' => $filename]));
        }
    }

    /**
     * Splits a cell into its semicolon-separated values, keeping the empty ones so positions match between columns.
     *
     * @return string[] No value for an empty cell
     */
    public static function splitList(?string $cell): array
    {
        return trim((string) $cell) === '' ? [] : array_map('trim', explode(';', $cell));
    }

    /**
     * @throws RowValidationException
     */
    private static function validateOneValuePerFile(object $data, string $filesField, string $field): void
    {
        $fileCount = count(static::splitList($data->{$filesField}));
        $valueCount = count(static::splitList($data->{$field}));

        if ($valueCount && $valueCount !== $fileCount) {
            throw new RowValidationException(__('plugins.importexport.csv.fileValuesCountMismatch', [
                'filesField' => $filesField,
                'fileCount' => $fileCount,
                'field' => $field,
                'valueCount' => $valueCount,
            ]));
        }
    }

    /**
     * @param string[] $values
     *
     * @throws RowValidationException
     */
    private static function validateNoEmptyPosition(string $field, array $values): void
    {
        $emptyPosition = array_search('', $values, true);

        if ($emptyPosition !== false) {
            throw new RowValidationException(__('plugins.importexport.csv.emptyListPosition', [
                'field' => $field,
                'position' => $emptyPosition + 1,
            ]));
        }
    }
}
