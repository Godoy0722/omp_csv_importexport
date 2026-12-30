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
 * @brief Class to validate all necessary requirements for a CSV row to be valid
 */

namespace APP\plugins\importexport\csv\classes\validations;

use APP\plugins\importexport\csv\classes\cachedAttributes\CachedEntities;
use APP\plugins\importexport\csv\classes\exceptions\RowValidationException;
use APP\plugins\importexport\csv\classes\processors\AuthorsProcessor;
use APP\plugins\importexport\csv\classes\processors\FundersProcessor;
use APP\plugins\importexport\csv\classes\processors\SectionsProcessor;
use APP\submission\Submission;
use PKP\context\Context;
use PKP\validation\ValidatorEmail;

class InvalidRowValidations
{
    /** @var string[] */
    public static array $coverImageAllowedTypes = ['gif', 'jpg', 'png', 'webp'];

    /**
     * Validates that a resolved file path stays within the source directory.
     * Prevents path traversal attacks via CSV filenames like "../../etc/passwd".
     *
     * @throws RowValidationException
     */
    public static function validatePathWithinSourceDir(string $filename, string $sourceDir): string
    {
        $resolvedSourceDir = realpath($sourceDir);
        if ($resolvedSourceDir === false) {
            throw new RowValidationException(__('plugins.importexport.csv.invalidSourceDir'));
        }

        $hasNullByte = str_contains($filename, "\0");
        $hasTraversal = preg_match('#(^|[\\\\/])\.\.([\\\\/]|$)#', $filename) === 1;
        $isAbsolute = preg_match('#^([a-zA-Z]:)?[\\\\/]#', $filename) === 1;

        if ($hasNullByte || $hasTraversal || $isAbsolute) {
            throw new RowValidationException(__('plugins.importexport.csv.filePathEscapesSourceDir', ['filename' => $filename]));
        }

        $candidatePath = "{$resolvedSourceDir}/{$filename}";
        $resolvedPath = realpath($candidatePath);

        if ($resolvedPath !== false && !str_starts_with($resolvedPath, $resolvedSourceDir . DIRECTORY_SEPARATOR)) {
            throw new RowValidationException(__('plugins.importexport.csv.filePathEscapesSourceDir', ['filename' => $filename]));
        }

        return $resolvedPath !== false ? $resolvedPath : $candidatePath;
    }

    /**
     * Validates whether the email is valid.
     *
     * @throws RowValidationException
     */
    public static function validateEmail(string $email): void
    {
        if (empty($email)) {
            return;
        }

        if (!(new ValidatorEmail())->isValid($email)) {
            throw new RowValidationException(__('plugins.importexport.csv.invalidEmail', ['email' => $email]));
        }
    }

    /**
     * Validates emails filled in the authors column.
     * An empty author email is left for the press contact fallback and is not checked.
     *
     * @throws RowValidationException
     */
    public static function validateAuthors(?string $authors): void
    {
        if (empty($authors)) {
            return;
        }

        $emailValidator = new ValidatorEmail();

        foreach (AuthorsProcessor::splitAuthorEntries($authors) as $index => $authorString) {
            if ($authorString === '') {
                continue;
            }

            [$givenName, $familyName, $capturedEmail] = AuthorsProcessor::parseAuthorString($authorString, '');

            if ($capturedEmail === '') {
                continue;
            }

            if (!$emailValidator->isValid($capturedEmail)) {
                $authorName = trim($givenName . ' ' . $familyName);

                throw new RowValidationException(__('plugins.importexport.csv.invalidAuthorEmail', [
                    'email' => $capturedEmail,
                    'authorName' => $authorName !== '' ? $authorName : (string) ($index + 1),
                    'authorIndex' => $index + 1,
                    'context' => __('context.context'),
                ]));
            }
        }
    }

    /**
     * Validates whether the CSV row contains all fields.
     *
     * @throws RowValidationException
     */
    public static function validateRowContainAllFields(array $fields, int $expectedSize): void
    {
        $fieldCount = count($fields);

        if ($fieldCount < $expectedSize) {
            throw new RowValidationException(__('plugins.importexport.csv.rowDoesntContainAllFields', [
                'count' => $fieldCount,
                'expected' => $expectedSize,
            ]));
        }

        if ($fieldCount > $expectedSize) {
            throw new RowValidationException(__('plugins.importexport.csv.rowContainsTooManyFields', [
                'count' => $fieldCount,
                'expected' => $expectedSize,
            ]));
        }
    }

    /**
     * Validates whether the CSV row contains all required fields.
     *
     * @throws RowValidationException
     */
    public static function validateRowHasAllRequiredFieldsCommons(object $data, callable $requiredFieldsValidation): void
    {
        $missingFields = $requiredFieldsValidation($data);

        if ($missingFields !== []) {
            throw new RowValidationException(__('plugins.importexport.csv.verifyRequiredFieldsForThisRow', [
                'fields' => implode(', ', $missingFields),
            ]));
        }
    }

    /**
     * Validates the publication cover image.
     *
     * @throws RowValidationException
     */
    public static function validateCoverImageIsValid(string $coverImageFilename, string $sourceDir): void
    {
        static::validatePathWithinSourceDir($coverImageFilename, $sourceDir);
        $publicationCoverImagePath = "{$sourceDir}/{$coverImageFilename}";

        if (!is_readable($publicationCoverImagePath)) {
            throw new RowValidationException(__('plugins.importexport.csv.invalidCoverImage', [
                'filename' => $coverImageFilename,
            ]));
        }

        $coverImgExtension = mb_strtolower(pathinfo($coverImageFilename, PATHINFO_EXTENSION));

        if (!in_array($coverImgExtension, static::$coverImageAllowedTypes)) {
            throw new RowValidationException(__('plugins.importexport.csv.invalidFileExtension', [
                'filename' => $coverImageFilename,
                'extension' => $coverImgExtension,
            ]));
        }
    }

    /**
     * Words only. An empty cell is published. Numbers and any other word are rejected.
     *
     * @throws RowValidationException
     */
    public static function resolveSubmissionStatus(?string $status): int
    {
        $status = strtolower(trim((string) $status));

        return match ($status) {
            '', 'published' => Submission::STATUS_PUBLISHED,
            'queued' => Submission::STATUS_QUEUED,
            'scheduled' => Submission::STATUS_SCHEDULED,
            default => throw new RowValidationException(__('plugins.importexport.csv.invalidSubmissionStatus')),
        };
    }

    /**
     * A published row keeps a valid publication date. A queued or scheduled row
     * stores no publication date. A filled cell on those rows is kept separately
     * as the submission date.
     *
     * @throws RowValidationException
     */
    public static function normalizePublicationDate(int $status, ?string $date): ?string
    {
        if ($status !== Submission::STATUS_PUBLISHED) {
            return null;
        }

        return static::validateDateFormat($date ?? '', 'datePublished', true);
    }

    /**
     * Validates the publication date and the view counts, which only a published row stores.
     * On a queued or scheduled row, the date becomes the submission date and the view counts are ignored.
     *
     * @throws RowValidationException
     */
    public static function validateDateAndViews(object $data): void
    {
        $status = (int) $data->resolvedStatus;
        $csvDate = $data->datePublished ?? null;
        $data->datePublished = static::normalizePublicationDate($status, $csvDate);

        if ($status !== Submission::STATUS_PUBLISHED) {
            $data->dateSubmitted = static::submissionDateFromPublicationCell($csvDate);
            $data->monographViews = null;
            $data->formatViews = null;
            return;
        }

        static::validatePublicationViews($data->monographViews ?? null, 'monographViews');
    }

    /**
     * The datePublished cell of a queued or scheduled row, used only as dateSubmitted.
     * The publication date stays empty. An empty cell returns null.
     *
     * @throws RowValidationException
     */
    public static function submissionDateFromPublicationCell(?string $date): ?string
    {
        return static::validateDateFormat($date, 'datePublished', false);
    }

    /**
     * Private submission files, separated by semicolons. An empty cell is skipped by the caller.
     *
     * @throws RowValidationException
     */
    public static function validateSubmissionFiles(string $filenames, string $sourceDir): void
    {
        foreach (array_map('trim', explode(';', $filenames)) as $filename) {
            if ($filename === '') {
                continue;
            }

            static::validatePathWithinSourceDir($filename, $sourceDir);
            if (!is_readable("{$sourceDir}/{$filename}")) {
                throw new RowValidationException(__('plugins.importexport.csv.invalidSubmissionFile', ['filename' => $filename]));
            }
        }
    }

    /**
     * Validates whether the context is valid for the CSV row.
     *
     * @throws RowValidationException
     */
    public static function validateContextIsValid(?Context $context, string $contextPath, string $contextMessage): void
    {
        if (!$context) {
            throw new RowValidationException(__('plugins.importexport.csv.unknownContext', ['context' => $contextMessage, 'contextPath' => $contextPath]));
        }
    }

    /**
     * Validates if the context supports the locale provided in the CSV row.
     *
     * @throws RowValidationException
     */
    public static function validateContextLocale(Context $context, string $locale, string $contextMessage): void
    {
        $supportedLocales = $context->getSupportedSubmissionLocales();
        if (!is_array($supportedLocales) || count($supportedLocales) < 1) {
            $supportedLocales = [$context->getPrimaryLocale()];
        }
        if (!in_array($locale, $supportedLocales)) {
            throw new RowValidationException(__('plugins.importexport.csv.unknownLocale', [
                'context' => $contextMessage,
                'locale' => $locale,
                'supportedLocales' => implode(', ', $supportedLocales)
            ]));
        }
    }

    /**
     * Validates if a genre exists for the name provided in the CSV row.
     *
     * @throws RowValidationException
     */
    public static function validateGenreIdValid(?int $genreId, string $genreName): void
    {
        if (!$genreId) {
            throw new RowValidationException(__('plugins.importexport.csv.noGenre', ['genreName' => $genreName]));
        }
    }

    /**
     * Validates if the user group ID is valid.
     *
     * @throws RowValidationException
     */
    public static function validateUserGroupId(?int $userGroupId, string $contextPath, string $contextMessage): void
    {
        if (!$userGroupId) {
            throw new RowValidationException(__('plugins.importexport.csv.noAuthorGroup', [
                'context' => $contextMessage,
                'contextPath' => $contextPath,
            ]));
        }
    }

    /**
     * Validates if all user groups are valid.
     *
     * @throws RowValidationException
     */
    public static function validateAllUserGroupsAreValid(array $roles, int $contextId, string $locale): void
    {
        $userGroups = CachedEntities::getCachedUserGroupsByContextId($contextId);

        foreach ($roles as $role) {
            $matchingGroups = array_filter(
                $userGroups,
                fn ($userGroup) => mb_strtolower((string) $userGroup->getName($locale)) === mb_strtolower($role)
            );

            if (count($matchingGroups) === 0) {
                throw new RowValidationException(__('plugins.importexport.csv.roleDoesntExist', [
                    'role' => $role,
                    'context' => __('context.context'),
                ]));
            }
        }
    }

    /**
     * Validates publication versioning fields.
     *
     * @throws RowValidationException
     */
    public static function validateContextVersioningFields(object $data): void
    {
        if (!empty($data->versionIdentifier) && empty($data->version)) {
            throw new RowValidationException(__('plugins.importexport.csv.versionRequiredWhenIdentifierProvided'));
        }

        if (!empty($data->version) && (!is_numeric($data->version) || (int)$data->version < 1)) {
            throw new RowValidationException(__('plugins.importexport.csv.versionMustBePositiveInteger'));
        }
    }

    /**
     * Validates that no duplicate version exists for the same publication identifier,
     * version, and locale combination in the current import session
     *
     * @throws RowValidationException
     */
    public static function validateNoDuplicateVersion(object $data, array $processedRows): void
    {
        $identifier = $data->versionIdentifier;
        $version = (int)$data->version;
        $locale = $data->locale;

        if (isset($processedRows[$identifier][$version][$locale])) {
            throw new RowValidationException(__('plugins.importexport.csv.duplicatePublicationVersionLocaleFound', [
                'identifier' => $identifier,
                'version' => $version,
                'locale' => $locale
            ]));
        }
    }

    /**
     * Checks if a version exists in any locale (used for multi-locale imports)
     */
    public static function versionExistsInAnyLocale(object $data, array $processedRows): bool
    {
        $identifier = $data->versionIdentifier;
        $version = (int)$data->version;

        return !empty($processedRows[$identifier][$version]);
    }

    /**
     * Validates the references file.
     *
     * @throws RowValidationException
     */
    public static function validateReferencesFile(?string $referencesFilename, string $sourceDir): void
    {
        if (empty($referencesFilename)) {
            return;
        }

        static::validatePathWithinSourceDir($referencesFilename, $sourceDir);
        $referencesFilePath = "{$sourceDir}/{$referencesFilename}";

        if (!is_readable($referencesFilePath)) {
            throw new RowValidationException(__('plugins.importexport.csv.invalidReferencesFile', ['filename' => $referencesFilename]));
        }

        $extension = pathinfo(mb_strtolower($referencesFilename), PATHINFO_EXTENSION);
        if ($extension !== 'txt') {
            throw new RowValidationException(__('plugins.importexport.csv.invalidReferencesFileExtension'));
        }
    }

    /**
     * Normalizes a VOR DOI value to the full URL format.
     */
    public static function normalizeVorDoi(?string $vorDoi): ?string
    {
        if (empty($vorDoi)) {
            return null;
        }

        $vorDoi = trim($vorDoi);

        // Already a valid DOI URL (https://doi.org/... or http://doi.org/... or https://dx.doi.org/...)
        if (preg_match('/^https?:\/\/(dx\.)?doi\.org\/10\.\d{4,}(\.\d+)*\/\S+$/i', $vorDoi)) {
            // Normalize to https://doi.org format
            return preg_replace('/^https?:\/\/(dx\.)?doi\.org\//i', 'https://doi.org/', $vorDoi);
        }

        // DOI with doi: prefix (doi:10.1234/example)
        if (preg_match('/^doi:(10\.\d{4,}(\.\d+)*\/\S+)$/i', $vorDoi, $matches)) {
            return 'https://doi.org/' . $matches[1];
        }

        // Just the DOI identifier (10.1234/example)
        if (preg_match('/^10\.\d{4,}(\.\d+)*\/\S+$/', $vorDoi)) {
            return 'https://doi.org/' . $vorDoi;
        }

        return null;
    }

    /**
     * Validates the funders string format.
     *
     * Funder format: "FunderName,FunderIdentification,Award1|Award2;FunderName2,FunderIdentification2,Award3"
     * - Each funder is separated by `;`
     * - Funder fields are separated by `,`
     * - Multiple awards for the same funder are separated by `|`
     *
     * @throws RowValidationException
     */
    public static function validateFunders(?string $fundersString): void
    {
        if (empty($fundersString)) {
            return;
        }

        $fundersArray = array_map('trim', explode(';', $fundersString));

        foreach ($fundersArray as $index => $funderString) {
            if (empty($funderString)) {
                continue;
            }

            $funderParts = array_map('trim', explode(',', $funderString));
            $funderName = $funderParts[0] ?? '';

            if (empty($funderName)) {
                throw new RowValidationException(__('plugins.importexport.csv.invalidFunderFormat', ['index' => $index + 1]));
            }
        }
    }

    /**
     * Validates that the Funding plugin is enabled when funders data is provided.
     *
     * @throws RowValidationException
     */
    public static function validateFundingPluginEnabled(?string $fundersString, int $contextId, string $contextMessage): void
    {
        if (empty($fundersString)) {
            return;
        }

        if (!FundersProcessor::isFundingPluginEnabled($contextId)) {
            throw new RowValidationException(__('plugins.importexport.csv.fundingPluginNotEnabled', ['context' => $contextMessage]));
        }
    }

    /**
     * Validates that all funders have valid Crossref registry identifications.
     * This validation is only applied when the Funding plugin's 'enableGrantIdValidation'
     * setting is enabled for the context.
     *
     * @throws RowValidationException
     */
    public static function validateFundersCrossrefRegistry(?string $fundersString, int $contextId): void
    {
        if (empty($fundersString)) {
            return;
        }

        if (!FundersProcessor::isCrossrefValidationEnabled($contextId)) {
            return;
        }

        $fundersArray = array_map('trim', explode(';', $fundersString));

        foreach ($fundersArray as $index => $funderString) {
            if (empty($funderString)) {
                continue;
            }

            $funderParts = array_map('trim', explode(',', $funderString));
            $funderName = $funderParts[0] ?? '';
            $funderIdentification = $funderParts[1] ?? '';

            if (empty($funderName)) {
                continue;
            }

            if (empty($funderIdentification)) {
                throw new RowValidationException(__('plugins.importexport.csv.funderMissingCrossrefId', [
                    'funderName' => $funderName,
                    'index' => $index + 1
                ]));
            }

            // Valid formats: https://doi.org/10.13039/... or http://dx.doi.org/10.13039/...
            if (!preg_match('/https?:\/\/(dx\.)?doi\.org\/10\.13039\//i', $funderIdentification)) {
                throw new RowValidationException(__('plugins.importexport.csv.funderNotInCrossrefRegistry', [
                    'funderName' => $funderName,
                    'index' => $index + 1
                ]));
            }
        }
    }

    /**
     * Validates whether a user already exists with the given username.
     *
     * @throws RowValidationException
     */
    public static function validateUserAlreadyExistsWithThisUsername(string $username): void
    {
        $existingUserByUsername = CachedEntities::getCachedUserByUsername($username);
        if (!is_null($existingUserByUsername)) {
            throw new RowValidationException(__('plugins.importexport.csv.userAlreadyExistsWithUsername', ['username' => $username]));
        }
    }

    /**
     * Validates the publicationViews field.
     * Must be empty or a non-negative integer.
     *
     * @throws RowValidationException
     */
    public static function validatePublicationViews(?string $submissionViews, string $fieldName): void
    {
        if (empty($submissionViews)) {
            return;
        }

        if (!ctype_digit($submissionViews)) {
            throw new RowValidationException(__('plugins.importexport.csv.invalidSubmissionViews', ['fieldName' => $fieldName]));
        }
    }

    /**
     * Accepts Y-m-d, or d/m/Y which is converted to Y-m-d.
     * Empty values pass only when the field is optional.
     *
     * @throws RowValidationException
     */
    public static function validateDateFormat(?string $date, string $fieldName, bool $required = true): ?string
    {
        $date = trim((string) $date);

        if ($date === '') {
            if ($required) {
                throw new RowValidationException(__('plugins.importexport.csv.invalidDateFormat', ['fieldName' => $fieldName]));
            }

            return null;
        }

        $normalized = static::convertCsvDate($date);
        if ($normalized === null) {
            throw new RowValidationException(__('plugins.importexport.csv.invalidDateFormat', ['fieldName' => $fieldName]));
        }

        return $normalized;
    }

    /**
     * Converts a CSV date to Y-m-d. Accepts Y-m-d and d/m/Y.
     */
    private static function convertCsvDate(string $date): ?string
    {
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $dateObj = \DateTime::createFromFormat('!' . $format, $date);
            $errors = \DateTime::getLastErrors();
            $hasErrors = is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0);

            if ($dateObj && !$hasErrors) {
                return $dateObj->format('Y-m-d');
            }
        }

        return null;
    }

    /**
     * Validates that a DOI does not already exist in the press (database or current import session).
     * An empty DOI is valid.
     *
     * @param string|null $doi The raw DOI from the CSV row
     * @param array<string,bool> $existingDois Preloaded DB DOIs keyed by normalized DOI
     * @param array<string,bool> $importedDois DOIs already imported in this run
     * @param string|null $ownDoi DOI the row's own publication already has. An extra-locale row may repeat it.
     *
     * @throws RowValidationException
     */
    public static function validateDoiNotDuplicate(?string $doi, array $existingDois, array $importedDois, ?string $ownDoi = null): void
    {
        if (empty(trim($doi ?? ''))) {
            return;
        }

        $normalized = static::normalizeVorDoi($doi);

        if ($normalized === null || $normalized === static::normalizeVorDoi($ownDoi)) {
            return;
        }

        if (isset($importedDois[$normalized]) || isset($existingDois[$normalized])) {
            throw new RowValidationException(__('plugins.importexport.csv.duplicateDoi', ['doi' => $doi]));
        }
    }

    /**
     * Validates the htmlGalley column: the first file is .html or .htm, and every file exists inside the source directory.
     *
     * @throws RowValidationException
     */
    public static function validateHtmlGalley(?string $htmlGalley, string $sourceDir): void
    {
        $htmlGalleyFiles = array_filter(static::splitList($htmlGalley), fn (string $file) => $file !== '');

        if (empty($htmlGalleyFiles)) {
            return;
        }

        $firstFile = $htmlGalleyFiles[0] ?? '';
        $firstExtension = mb_strtolower(pathinfo($firstFile, PATHINFO_EXTENSION));

        if (!in_array($firstExtension, ['html', 'htm'])) {
            throw new RowValidationException(__('plugins.importexport.csv.invalidHtmlGalleyFirstFile', ['filename' => $firstFile]));
        }

        foreach ($htmlGalleyFiles as $file) {
            static::validatePathWithinSourceDir($file, $sourceDir);
            if (!is_readable("{$sourceDir}/{$file}")) {
                throw new RowValidationException(__('plugins.importexport.csv.invalidHtmlGalleyFile', ['filename' => $file]));
            }
        }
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
