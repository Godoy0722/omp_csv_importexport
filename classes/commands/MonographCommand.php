<?php

/**
 * @file plugins/importexport/csv/classes/commands/MonographCommand.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class MonographCommand
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Handles the monograph import when the user uses the monographs command
 */

namespace APP\plugins\importexport\csv\classes\commands;

use APP\core\Application;
use APP\facades\Repo;
use APP\file\PublicFileManager;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedDaos;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedEntities;
use APP\plugins\importexport\csv\classes\handlers\DoiUrlFile;
use APP\plugins\importexport\csv\classes\processors\ChaptersProcessor;
use APP\plugins\importexport\csv\classes\processors\PublicationFormatProcessor;
use APP\plugins\importexport\csv\classes\processors\PublicationProcessor;
use APP\plugins\importexport\csv\classes\processors\SectionsProcessor;
use APP\plugins\importexport\csv\classes\processors\SubmissionProcessor;
use APP\plugins\importexport\csv\classes\processors\VolumeEditorsProcessor;
use APP\plugins\importexport\csv\classes\validations\ChapterValidations;
use APP\plugins\importexport\csv\classes\validations\InvalidRowValidations;
use APP\plugins\importexport\csv\classes\validations\RequiredMonographHeaders;
use APP\plugins\importexport\csv\shared\exceptions\CsvEncodingException;
use APP\plugins\importexport\csv\shared\exceptions\RowValidationException;
use APP\plugins\importexport\csv\shared\handlers\CSVFileHandler;
use APP\plugins\importexport\csv\shared\handlers\DryModeReporter;
use APP\plugins\importexport\csv\shared\processors\AuthorsProcessor;
use APP\plugins\importexport\csv\shared\processors\CategoriesProcessor;
use APP\plugins\importexport\csv\shared\processors\CurrentPublicationSelector;
use APP\plugins\importexport\csv\shared\processors\FundersProcessor;
use APP\plugins\importexport\csv\shared\processors\HtmlGalleyProcessor;
use APP\plugins\importexport\csv\shared\processors\KeywordsProcessor;
use APP\plugins\importexport\csv\shared\processors\StatisticsProcessor;
use APP\plugins\importexport\csv\shared\processors\SubjectsProcessor;
use APP\plugins\importexport\csv\shared\processors\SubmissionFileProcessor;
use APP\press\Press;
use APP\publication\Publication;
use APP\submission\Submission;
use Illuminate\Support\Facades\DB;
use PKP\file\FileManager;
use PKP\services\PKPFileService;
use PKP\user\User;

class MonographCommand
{
    /** Expected row size for a CSV based on the command passed as argument */
    private int $expectedRowSize;

    /** The folder containing all CSV files that the command must go through */
    private string $sourceDir;

    private int $processedRows;

    private int $failedRows;

    private PublicFileManager $publicFileManager;

    private FileManager $fileManager;

    private PKPFileService $fileService;

    private User $user;

    /** @var string[] */
    private array $dirNames;

    private string $format;

    /**
     * Array to track processed monographs by identifier, version, and locale.
     *
     * @var array
     */
    private array $processedMonographs;

    /** @var array Track failed identifiers for cascaded failure detection */
    private array $failedIdentifiers;

    private bool $dryMode;

    /** @var string|null Current press path from GUI context. When set, rows with a different pressPath are rejected. */
    private ?string $currentPressPath;

    /** @var array<string,bool> DOIs imported during the current run for deduplication */
    private array $importedDois;

    private DoiUrlFile $doiUrlFile;

    public function __construct(string $sourceDir, User $user, bool $dryMode = false, ?string $currentPressPath = null)
    {
        $this->expectedRowSize = count(RequiredMonographHeaders::$monographHeaders);
        $this->sourceDir = $sourceDir;
        $this->user = $user;
        $this->dryMode = $dryMode;
        $this->currentPressPath = $currentPressPath;
        $this->processedMonographs = [];
        $this->failedIdentifiers = [];
        $this->importedDois = [];
        $this->doiUrlFile = new DoiUrlFile();
    }

    public function run(): array
    {
        $totalFiles = 0;
        $totalPassed = 0;
        $totalFailed = 0;
        $results = [
            'filesProcessed' => 0,
            'totalRows' => 0,
            'successfulRows' => 0,
            'failedRows' => 0,
            'perFile' => [],
            'doiUrlCount' => 0,
            'doiUrlFile' => null,
        ];

        foreach (new \DirectoryIterator($this->sourceDir) as $fileInfo) {
            if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'csv') {
                continue;
            }

            $basename = $fileInfo->getBasename();

            // Skip invalid_*.csv files created by previous failed imports
            if (str_starts_with($basename, 'invalid_')) {
                continue;
            }

            $filePath = $fileInfo->getPathname();
            try {
                $file = CSVFileHandler::createReadableCSVFile($filePath);
            } catch (CsvEncodingException $e) {
                echo $e->getMessage() . "\n";
                $results['perFile'][] = [
                    'filename' => $basename,
                    'rows' => 0,
                    'successful' => 0,
                    'failed' => 1,
                    'errors' => [['row' => 0, 'reason' => $e->getMessage()]],
                    'invalidFile' => null,
                ];
                $results['filesProcessed']++;
                $results['failedRows']++;
                continue;
            }

            if (is_null($file)) {
                continue;
            }
            $invalidCsvFile = null;

            $this->processedRows = 0;
            $this->failedRows = 0;
            $fileFailedRows = [];

            if ($this->dryMode) {
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
                DB::beginTransaction();
            }

            foreach ($file as $index => $fields) {
                if (!$index || empty(array_filter($fields))) {
                    continue; // Skip headers or end of file
                }

                ++$this->processedRows;

                // In dry mode this is a savepoint inside the file transaction, so a failed row's writes don't leak into later rows.
                DB::beginTransaction();
                try {
                    InvalidRowValidations::validateRowContainAllFields($fields, $this->expectedRowSize);

                    $data = (object) array_combine(
                        RequiredMonographHeaders::$monographHeaders,
                        array_pad(array_map('trim', $fields), $this->expectedRowSize, null)
                    );

                    $data->resolvedStatus = InvalidRowValidations::resolveSubmissionStatus($data->submissionStatus ?? null);
                    $storedStatus = $this->storedStatusForExtraLocale($data);
                    if ($storedStatus !== null) {
                        $data->resolvedStatus = $storedStatus;
                    }

                    if (
                        !empty($data->versionIdentifier)
                        && !empty($data->version)
                        && !isset($this->processedMonographs[$data->versionIdentifier])
                        && isset($this->failedIdentifiers[$data->versionIdentifier])
                    ) {
                        throw new RowValidationException(
                            __('plugins.importexport.csv.baseRowFailedForIdentifier', [
                                'identifier' => $data->versionIdentifier,
                            ])
                        );
                    }

                    InvalidRowValidations::validateRowHasAllRequiredFieldsCommons($data, function($row) {
                        return RequiredMonographHeaders::missingRequiredFields($row, $this->processedMonographs);
                    });

                    InvalidRowValidations::validateContextVersioningFields($data);
                    InvalidRowValidations::validateAuthors($data->authors ?? null);

                    if (!empty($data->versionIdentifier)) {
                        InvalidRowValidations::validateNoDuplicateVersion($data, $this->processedMonographs);
                    }

                    // Checked up front so dry mode, which never copies the file, still reports a missing one.
                    InvalidRowValidations::validateFormatFiles($data, $this->sourceDir);
                    InvalidRowValidations::validatePublicationViews($data->monographViews, 'monographViews');

                    if (!empty($data->submissionFiles)) {
                        InvalidRowValidations::validateSubmissionFiles($data->submissionFiles, $this->sourceDir);
                    }

                    if ($data->references) {
                        InvalidRowValidations::validateReferencesFile($data->references, $this->sourceDir);
                    }

                    if ($data->funders) {
                        InvalidRowValidations::validateFunders($data->funders);
                    }

                    $fileUploadUser = $this->user;
                    $csvUser = null;
                    $usedDefaultUser = false;
                    if (!empty($data->username)) {
                        $csvUser = CachedEntities::getCachedUserByUsername($data->username, true);
                        $csvUser
                            ? $fileUploadUser = $csvUser
                            : $usedDefaultUser = true;
                    }
                    $hasValidCsvUser = !empty($data->username) && !$usedDefaultUser && isset($csvUser);

                    $press = CachedEntities::getCachedPress($data->pressPath);
                    $contextName = __('context.context');

                    InvalidRowValidations::validateContextIsValid($press, $data->pressPath, $contextName);

                    if ($this->currentPressPath !== null && $data->pressPath !== $this->currentPressPath) {
                        throw new RowValidationException(
                            __('plugins.importexport.csv.contextPathMismatch', [
                                'contextColumn' => 'pressPath',
                                'context' => $contextName,
                                'csvContextPath' => $data->pressPath,
                                'currentContextPath' => $this->currentPressPath,
                            ])
                        );
                    }

                    InvalidRowValidations::validateContextLocale($press, $data->locale, $contextName);

                    // Dates accept YYYY-MM-DD or DD/MM/YYYY and are stored as YYYY-MM-DD.
                    // A queued or scheduled row has no publication date: its datePublished cell becomes the submission date.
                    if ((int) $data->resolvedStatus !== Submission::STATUS_PUBLISHED) {
                        $data->dateSubmitted = InvalidRowValidations::submissionDateFromPublicationCell($data->datePublished);
                    }
                    $data->datePublished = InvalidRowValidations::normalizePublicationDate((int) $data->resolvedStatus, $data->datePublished);

                    // The year becomes the ONIX publication date of the format, stored with format code 05 (YYYY).
                    if (!empty($data->year) && !preg_match('/^\d{4}$/', $data->year)) {
                        throw new RowValidationException(__('plugins.importexport.csv.invalidYear', ['year' => $data->year]));
                    }

                    InvalidRowValidations::validateDoiNotDuplicate(
                        $data->doi ?? null,
                        CachedEntities::getExistingDois($press->getId()),
                        $this->importedDois,
                        $this->doiOfVersionInAnotherLocale($data)
                    );

                    $genreName = 'MANUSCRIPT';
                    $genreId = CachedEntities::getCachedGenreId($genreName, $press->getId());

                    InvalidRowValidations::validateGenreIdValid($genreId, $genreName);

                    $userGroupId = CachedEntities::getCachedAuthorUserGroupId($data->pressPath, $press->getId());

                    InvalidRowValidations::validateUserGroupId($userGroupId, $data->pressPath, $contextName);

                    if ($data->funders) {
                        InvalidRowValidations::validateFundingPluginEnabled($data->funders, $press->getId(), $contextName);
                        InvalidRowValidations::validateFundersCrossrefRegistry($data->funders, $press->getId());
                    }

                    ChapterValidations::validateChapterFields($data, $this->sourceDir);

                    if ($data->htmlGalley) {
                        InvalidRowValidations::validateHtmlGalley($data->htmlGalley, $this->sourceDir, $press, $contextName);
                    }

                    if ($data->seriesCoverImage) {
                        InvalidRowValidations::validateSeriesCoverImage($data->seriesCoverImage, $this->sourceDir);
                    }

                    $this->initializeStaticVariables();

                    $coverImageUploadName = null;
                    if ($data->coverImageFilename) {
                        InvalidRowValidations::validateCoverImageIsValid($data->coverImageFilename, $this->sourceDir);

                        if (!$this->dryMode) {
                            $sanitizedCoverImageName = str_replace([' ', '_', ':'], '-', mb_strtolower($data->coverImageFilename));
                            $sanitizedCoverImageName = preg_replace('/[^a-z0-9\.\-]+/', '', $sanitizedCoverImageName);
                            $coverImageUploadName = uniqid() . '-' . basename($sanitizedCoverImageName);

                            $destFilePath = $this->publicFileManager->getContextFilesPath($press->getId()) . '/' . $coverImageUploadName;
                            $srcFilePath = "{$this->sourceDir}/{$data->coverImageFilename}";
                            $bookCoverImageSaved = $this->fileManager->copyFile($srcFilePath, $destFilePath);

                            if (!$bookCoverImageSaved) {
                                throw new RowValidationException(__('plugins.importexport.csv.erroWhileSavingBookCoverImage', [
                                    'filename' => $data->coverImageFilename,
                                ]));
                            }

                            Repo::publication()->makeThumbnail(
                                $destFilePath,
                                Repo::publication()->getThumbnailFileName($coverImageUploadName),
                                (int) $press->getData('coverThumbnailsMaxWidth'),
                                (int) $press->getData('coverThumbnailsMaxHeight')
                            );
                        }
                    }

                    $existingSubmission = null; /** @var null|Submission */
                    $basePublication = null; /** @var null|Publication */
                    $isMultiLocaleImport = false;

                    if (
                            !empty($data->versionIdentifier)
                            && InvalidRowValidations::versionExistsInAnyLocale($data, $this->processedMonographs)
                        ) {
                        $version = (int)$data->version;
                        $versionData = $this->processedMonographs[$data->versionIdentifier][$version];

                        $firstLocaleData = reset($versionData);
                        $existingSubmission = $firstLocaleData['submission'];
                        $basePublication = $firstLocaleData['publication'];

                        if (!isset($versionData[$data->locale])) {
                            $isMultiLocaleImport = true;
                        }
                    } elseif (!empty($data->versionIdentifier) && isset($this->processedMonographs[$data->versionIdentifier])) {
                        // Handle new version (not multi-locale)
                        $versions = $this->processedMonographs[$data->versionIdentifier];
                        $lastVersion = end($versions);
                        $lastVersionData = reset($lastVersion);
                        $existingSubmission = $lastVersionData['submission'];
                        // Reload it: the tracked object lacks its vocabularies and the texts of the locales added after it.
                        $basePublication = Repo::publication()->get($lastVersionData['publication']->getId());
                    }

                    if ($isMultiLocaleImport) {
                        $submission = $existingSubmission;
                        $publication = $basePublication;

                        $publication = PublicationProcessor::processMultiLocalePublication($publication, $data);
                    } elseif ($existingSubmission && $basePublication) {
                        // New version import
                        $submission = $existingSubmission;
                        $publication = PublicationProcessor::createPublicationVersion($basePublication, $data);

                        $publication = PublicationProcessor::processVersionedPublication($publication, $data, $basePublication, $this->sourceDir);
                    } else {
                        // New submission import
                        $initialPublication = PublicationProcessor::createInitialPublication($data);
                        $submission = SubmissionProcessor::process($data, $initialPublication, $press);
                        $publication = PublicationProcessor::process($submission, $data, $press, $this->sourceDir);
                    }

                    if (!$publication) {
                        throw new RowValidationException(__('plugins.importexport.csv.errorWhileCreatingPublication'));
                    }

                    if (!$this->dryMode && $data->coverImageFilename) {
                        PublicationProcessor::updateCoverImage($publication, $data, $coverImageUploadName);
                    }

                    // Formats and files are the same in every locale, so a row that only adds a locale creates none.
                    $isNewVersion = $basePublication && !$isMultiLocaleImport;
                    $year = $data->year ?: ($basePublication ? PublicationFormatProcessor::getYear($basePublication) : null);
                    $inheritedFormatIds = $isMultiLocaleImport
                        ? []
                        : $this->importFilesAndViews($data, $press, $submission, $publication, $basePublication, $genreId, $fileUploadUser, $year);

                    if ($isMultiLocaleImport) {
                        if ($hasValidCsvUser) {
                            AuthorsProcessor::updateUsernameAuthorLocale($csvUser, $publication, $data->locale);
                        }
                        AuthorsProcessor::processMultiLocale($data, $press->getContactEmail(), $submission->getId(), $publication, $userGroupId);
                        KeywordsProcessor::processMultiLocale($data, $publication);
                        SubjectsProcessor::processMultiLocale($data, $publication);
                        FundersProcessor::processMultiLocale($data, $submission, $press->getId());
                        PublicationProcessor::processSupportingAgenciesMultiLocale($data, $publication);
                    } else {
                        $usernameAuthorId = null;
                        if ($hasValidCsvUser && (!empty($data->authors) || is_null($basePublication))) {
                            $usernameAuthorId = AuthorsProcessor::addAuthorFromUser($csvUser, $submission, $publication, $press, $userGroupId);
                        }

                        AuthorsProcessor::process($data, $press->getContactEmail(), $submission->getId(), $publication, $userGroupId, $basePublication, $usernameAuthorId ? $csvUser : null, $usernameAuthorId);
                        KeywordsProcessor::process($data, $publication, $basePublication);
                        SubjectsProcessor::process($data, $publication, $basePublication);
                        FundersProcessor::process($data, $submission, $press->getId(), $basePublication);
                        PublicationProcessor::processSupportingAgencies($data, $publication, $basePublication);
                    }

                    VolumeEditorsProcessor::process($data, $submission, $publication, $basePublication);

                    SectionsProcessor::process($data, $press->getId(), $publication, $basePublication, $isMultiLocaleImport);
                    if (!$this->dryMode && $data->seriesCoverImage) {
                        SectionsProcessor::addCoverImage($publication->getData('seriesId'), $press, "{$this->sourceDir}/{$data->seriesCoverImage}");
                    }

                    $chapterFileContext = [
                        'fileManager' => $this->fileManager,
                        'fileService' => $this->fileService,
                        'submissionId' => $submission->getId(),
                        'pressId' => $press->getId(),
                        'genreId' => $genreId,
                        'user' => $fileUploadUser,
                        'locale' => $data->locale,
                        'format' => $this->format,
                        'year' => $year,
                    ];
                    if ($isNewVersion && !ChaptersProcessor::hasChapterData($data)) {
                        ChaptersProcessor::cloneChapters($basePublication, $publication, $inheritedFormatIds, $chapterFileContext);
                    } else {
                        ChaptersProcessor::process($data, $publication, $this->sourceDir, $this->dryMode, $chapterFileContext, $isMultiLocaleImport);
                    }

                    if ($data->categories || $basePublication) {
                        if ($isMultiLocaleImport) {
                            CategoriesProcessor::processMultiLocale($data->categories, $data->locale, $press->getId(), $publication->getId());
                        } elseif ($existingSubmission && $basePublication) {
                            CategoriesProcessor::processForVersion($data->categories, $data->locale, $press->getId(), $publication->getId(), $basePublication);
                        } else {
                            CategoriesProcessor::process($data->categories, $data->locale, $press->getId(), $publication->getId());
                        }
                    }

                    // Refresh publication to retrieve all its data correctly
                    $publication = Repo::publication()->get($publication->getId());

                    if (!empty($data->versionIdentifier)) {
                        $this->trackProcessedMonograph($data, $submission, $publication);
                    }

                    DB::commit();

                    $normalizedDoi = InvalidRowValidations::normalizeVorDoi($data->doi ?? null);
                    if ($normalizedDoi !== null) {
                        $this->importedDois[$normalizedDoi] = true;
                        $this->doiUrlFile->add($data->pressPath, $submission, $publication);
                    }
                } catch (RowValidationException $e) {
                    $this->rollBackRow();
                    $failedIdentifier = $fields[2] ?? null;
                    if (!empty($failedIdentifier)) {
                        $this->failedIdentifiers[$failedIdentifier] = true;
                    }

                    if (is_null($invalidCsvFile)) {
                        $invalidCsvFile = CSVFileHandler::createCSVFileInvalidRows(
                            $this->sourceDir,
                            "invalid_{$basename}",
                            RequiredMonographHeaders::$monographHeaders
                        );
                        if (is_null($invalidCsvFile)) {
                            continue 2;
                        }
                    }

                    CSVFileHandler::processFailedRow(
                        $invalidCsvFile,
                        $fields,
                        $this->expectedRowSize,
                        $e->getMessage(),
                        $this->failedRows
                    );
                    if ($this->dryMode) {
                        $fileFailedRows[] = ['row' => $this->processedRows + 1, 'reason' => $e->getMessage()];
                    }

                    continue;
                } catch (\Throwable $e) {
                    $this->rollBackRow();

                    $failedIdentifier = $fields[2] ?? null;
                    if (!empty($failedIdentifier)) {
                        $this->failedIdentifiers[$failedIdentifier] = true;
                    }

                    if (is_null($invalidCsvFile)) {
                        $invalidCsvFile = CSVFileHandler::createCSVFileInvalidRows(
                            $this->sourceDir,
                            "invalid_{$basename}",
                            RequiredMonographHeaders::$monographHeaders
                        );
                        if (is_null($invalidCsvFile)) {
                            continue 2;
                        }
                    }

                    $message = __('plugins.importexport.csv.rowImportFailed', ['message' => $e->getMessage()]);

                    CSVFileHandler::processFailedRow(
                        $invalidCsvFile,
                        $fields,
                        $this->expectedRowSize,
                        $message,
                        $this->failedRows
                    );
                    if ($this->dryMode) {
                        $fileFailedRows[] = ['row' => $this->processedRows + 1, 'reason' => $message];
                    }

                    continue;
                }
            }

            if ($this->dryMode) {
                $passed = $this->processedRows - $this->failedRows;
                DryModeReporter::printFileHeader($basename);
                if (!empty($fileFailedRows)) {
                    DryModeReporter::printTableHeader();
                    foreach ($fileFailedRows as $failedRow) {
                        DryModeReporter::printFailedRow($failedRow['row'], $failedRow['reason']);
                    }
                }
                DryModeReporter::printFileSummary($passed, $this->failedRows, $this->processedRows);
                $totalFiles++;
                $totalPassed += $passed;
                $totalFailed += $this->failedRows;

                DB::rollBack();
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
                CachedEntities::reset();
                $this->processedMonographs = [];
                $this->failedIdentifiers = [];
            }

            echo __('plugins.importexport.csv.submissionFileProcessFinished', [
                'filename' => $fileInfo->getFilename(),
                'processedRows' => $this->processedRows,
                'failedRows' => $this->failedRows,
            ]) . "\n";

            $fileResult = [
                'filename' => $basename,
                'rows' => $this->processedRows,
                'successful' => $this->processedRows - $this->failedRows,
                'failed' => $this->failedRows,
                'errors' => $fileFailedRows,
                'invalidFile' => $this->failedRows > 0 ? "invalid_{$basename}" : null,
            ];
            $results['perFile'][] = $fileResult;
            $results['filesProcessed']++;
            $results['totalRows'] += $this->processedRows;
            $results['successfulRows'] += $this->processedRows - $this->failedRows;
            $results['failedRows'] += $this->failedRows;
        }

        if ($this->dryMode) {
            DryModeReporter::printGrandTotal($totalFiles, $totalPassed, $totalFailed);
            $results['doiUrlCount'] = $this->doiUrlFile->count();
            echo ($results['doiUrlCount']
                ? __('plugins.importexport.csv.doiUrlFile.dryMode', ['directory' => $this->sourceDir, 'count' => $results['doiUrlCount']])
                : __('plugins.importexport.csv.doiUrlFile.dryModeNone')) . "\n";
            $results['exitCode'] = $totalFailed > 0 ? 1 : 0;
            return $results;
        }

        $this->syncCoverImagesForProcessedMonographs();
        $this->setCurrentVersionsForProcessedMonographs();

        if ($results['successfulRows'] > 0) {
            $this->rebuildSearchIndex();
        }

        $results['doiUrlCount'] = $this->doiUrlFile->count();
        $results['doiUrlFile'] = $this->doiUrlFile->write($this->sourceDir);
        echo match (true) {
            !$results['doiUrlCount'] => __('plugins.importexport.csv.doiUrlFile.none'),
            !$results['doiUrlFile'] => __('plugins.importexport.csv.doiUrlFile.notWritable', ['directory' => $this->sourceDir]),
            default => __('plugins.importexport.csv.doiUrlFile.created', ['filePath' => "{$this->sourceDir}/{$results['doiUrlFile']}", 'count' => $results['doiUrlCount']]),
        } . "\n";

        $results['exitCode'] = $results['failedRows'] > 0 ? 1 : 0;
        return $results;
    }

    /** Insert static data that will be used for the submission processing */
    private function initializeStaticVariables(): void
    {
        $this->dirNames ??= Application::getFileDirectories();
        $this->format ??= trim($this->dirNames['context'], '/') . '/%d/' . trim($this->dirNames['submission'], '/') . '/%d';
        $this->fileManager ??= new FileManager();
        $this->publicFileManager ??= new PublicFileManager();
        $this->fileService ??= app()->get('file');
    }

    /**
     * Undo the row in the database, and forget the entities it cached: a series, category or chapter it created
     * no longer exists.
     */
    private function rollBackRow(): void
    {
        DB::rollBack();
        CachedEntities::reset();
    }

    /**
     * Store the formats, files and views of a new monograph or version. A version whose row has no main file keeps
     * the formats of the version before it.
     *
     * @return array<int,int> New format IDs keyed by the inherited format they copy
     */
    private function importFilesAndViews(
        object $data,
        Press $press,
        Submission $submission,
        Publication $publication,
        ?Publication $basePublication,
        int $genreId,
        User $user,
        ?string $year
    ): array {
        $inheritedFormatIds = $basePublication && !$data->filename && !$data->htmlGalley
            ? PublicationFormatProcessor::cloneFormats($basePublication, $publication, $data->year)
            : [];
        $this->createFormats($data, $press, $submission, $publication, $genreId, $user, $year, $inheritedFormatIds !== []);
        $this->savePrivateFiles($data, $press, $submission, $genreId, $user);

        if ((int) $data->resolvedStatus === Submission::STATUS_PUBLISHED && $data->monographViews) {
            StatisticsProcessor::insertSubmissionViews($submission->getId(), $press->getId(), (int) $data->monographViews);
        }

        return $inheritedFormatIds;
    }

    /**
     * Create the publication formats of the row, each with its file: one per filename, one for the HTML file and one
     * per supplementary file. A monograph without any file gets an empty format, which keeps its year.
     */
    private function createFormats(
        object $data,
        Press $press,
        Submission $submission,
        Publication $publication,
        int $genreId,
        User $user,
        ?string $year,
        bool $hasInheritedFormats
    ): void {
        $filenames = InvalidRowValidations::splitList($data->filename);
        $labels = InvalidRowValidations::splitList($data->formatLabels);
        $views = InvalidRowValidations::splitList($data->formatViews);
        foreach ($filenames as $index => $filename) {
            $label = ($labels[$index] ?? '') ?: PublicationFormatProcessor::defaultName($filename);
            $formatId = PublicationFormatProcessor::createPublicationFormat($publication->getId(), $label, $data->locale, $year);
            if ($this->dryMode) {
                continue;
            }

            $submissionFileId = $this->saveFormatFile($filename, $data->locale, $press, $submission, $formatId, $genreId, $user);
            if ((int) $data->resolvedStatus === Submission::STATUS_PUBLISHED && !empty($views[$index])) {
                StatisticsProcessor::insertGalleyViews(
                    $submission->getId(),
                    $press->getId(),
                    $formatId,
                    $submissionFileId,
                    StatisticsProcessor::resolveFileType($filename),
                    (int) $views[$index]
                );
            }
        }

        if ($data->htmlGalley) {
            $formatId = PublicationFormatProcessor::createPublicationFormat($publication->getId(), 'HTML', $data->locale, $year);
            if (!$this->dryMode) {
                $this->saveHtmlFile($data, $press, $submission, $formatId, $genreId, $user);
            }
        }

        $suppFilenames = InvalidRowValidations::splitList($data->suppFilenames);
        $suppLabels = InvalidRowValidations::splitList($data->suppLabels);
        $suppDescriptions = InvalidRowValidations::splitList($data->suppDescriptions);
        foreach ($suppFilenames as $index => $filename) {
            $formatId = PublicationFormatProcessor::createPublicationFormat($publication->getId(), $suppLabels[$index], $data->locale, $year);
            if (!$this->dryMode) {
                $suppGenreId = CachedEntities::getCachedSupplementaryGenreId($press->getId()) ?? $genreId;
                $this->saveFormatFile($filename, $data->locale, $press, $submission, $formatId, $suppGenreId, $user, $suppDescriptions[$index] ?? null);
            }
        }

        $hasFiles = $filenames || $data->htmlGalley || $suppFilenames || $data->chapterFiles;
        if (!$hasFiles && !$hasInheritedFormats) {
            PublicationFormatProcessor::createPublicationFormat($publication->getId(), PublicationFormatProcessor::defaultName(''), $data->locale, $year);
        }
    }

    /** @return int The new submission file ID */
    private function saveFormatFile(
        string $filename,
        string $locale,
        Press $press,
        Submission $submission,
        int $publicationFormatId,
        int $genreId,
        User $user,
        ?string $description = null
    ): int {
        $fileId = $this->saveSubmissionFile(
            "{$this->sourceDir}/{$filename}",
            $this->fileManager->parseFileExtension($filename),
            $press->getId(),
            $submission->getId(),
            'plugins.importexport.csv.errorWhileSavingSubmissionFile',
            ['filename' => $filename]
        );

        return PublicationFormatProcessor::createSubmissionFile(
            $submission->getId(),
            $publicationFormatId,
            $fileId,
            $genreId,
            $locale,
            $user,
            basename($filename),
            $this->fileManager->getDocumentType($filename) ?: null,
            $description
        );
    }

    /** Store the HTML file of the row in its format, with the images and stylesheets it depends on. */
    private function saveHtmlFile(object $data, Press $press, Submission $submission, int $publicationFormatId, int $genreId, User $user): void
    {
        $filenames = array_values(array_filter(InvalidRowValidations::splitList($data->htmlGalley), fn (string $filename) => $filename !== ''));
        $htmlFilename = array_shift($filenames);

        $fileId = $this->saveSubmissionFile(
            "{$this->sourceDir}/{$htmlFilename}",
            'html',
            $press->getId(),
            $submission->getId(),
            'plugins.importexport.csv.errorWhileSavingHtmlGalley',
            ['filename' => $htmlFilename]
        );
        $htmlSubmissionFileId = PublicationFormatProcessor::createSubmissionFile(
            $submission->getId(),
            $publicationFormatId,
            $fileId,
            $genreId,
            $data->locale,
            $user,
            basename($htmlFilename),
            'text/html'
        );

        $dependentFilesByGenre = [];
        foreach ($filenames as $filename) {
            $dependentGenreId = CachedEntities::getCachedDependentGenreId($press->getId(), $filename) ?? $genreId;
            $dependentFilesByGenre[$dependentGenreId][] = $filename;
        }

        foreach ($dependentFilesByGenre as $dependentGenreId => $dependentFiles) {
            HtmlGalleyProcessor::createDependentFiles(
                $dependentFiles,
                $htmlSubmissionFileId,
                $this->sourceDir,
                sprintf($this->format, $press->getId(), $submission->getId()),
                $data,
                $submission->getId(),
                $dependentGenreId,
                $user,
                $this->fileService
            );
        }
    }

    /** Store the files for the editorial team in the submission stage, not linked to a format. */
    private function savePrivateFiles(object $data, Press $press, Submission $submission, int $genreId, User $user): void
    {
        if ($this->dryMode) {
            return;
        }

        foreach (array_filter(InvalidRowValidations::splitList($data->submissionFiles)) as $filename) {
            $fileId = $this->saveSubmissionFile(
                "{$this->sourceDir}/{$filename}",
                $this->fileManager->parseFileExtension($filename),
                $press->getId(),
                $submission->getId(),
                'plugins.importexport.csv.errorWhileSavingSubmissionFile',
                ['filename' => $filename]
            );

            SubmissionFileProcessor::processPrivate(
                $data->locale,
                $user->getId(),
                $submission->getId(),
                "{$this->sourceDir}/{$filename}",
                $genreId,
                $fileId
            );
        }
    }

    /**
     * Store a file in the submission's files directory and return its file id.
     * A storage failure becomes a row error that names the file; the row transaction is then rolled back.
     *
     * @throws RowValidationException
     */
    private function saveSubmissionFile(
        string $sourcePath,
        string $extension,
        int $pressId,
        int $submissionId,
        string $errorKey,
        array $errorParams
    ): int {
        $submissionDir = sprintf($this->format, $pressId, $submissionId);

        try {
            return $this->fileService->add($sourcePath, $submissionDir . '/' . uniqid() . '.' . $extension);
        } catch (\Exception $e) {
            throw new RowValidationException(__($errorKey, $errorParams + ['message' => $e->getMessage()]));
        }
    }

    /**
     * DOI of the publication an extra-locale row adds its locale to, or null when the row is not one.
     * That row may repeat the DOI: it describes the same publication.
     */
    private function doiOfVersionInAnotherLocale(object $data): ?string
    {
        if (empty($data->versionIdentifier) || empty($data->version)) {
            return null;
        }

        $localeRows = $this->processedMonographs[$data->versionIdentifier][(int) $data->version] ?? [];
        if ($localeRows === [] || isset($localeRows[$data->locale])) {
            return null;
        }

        return reset($localeRows)['publication']->getDoi();
    }

    /**
     * Tracks a processed monograph for version management.
     */
    private function trackProcessedMonograph(object $data, Submission $submission, Publication $publication): void
    {
        $identifier = $data->versionIdentifier;
        $version = (int)$data->version;
        $locale = $data->locale;

        if (!isset($this->processedMonographs[$identifier])) {
            $this->processedMonographs[$identifier] = [];
        }

        if (!isset($this->processedMonographs[$identifier][$version])) {
            $this->processedMonographs[$identifier][$version] = [];
        }

        $this->processedMonographs[$identifier][$version][$locale] = [
            'data' => $data,
            'submission' => $submission,
            'publication' => $publication
        ];
    }

    private function syncCoverImagesForProcessedMonographs(): void
    {
        foreach ($this->processedMonographs as $identifier => $versions) {
            foreach ($versions as $versionNumber => $localeData) {
                $firstLocaleData = reset($localeData);
                $publication = $firstLocaleData['publication'];
                $publicationId = $publication->getId();

                $serverId = Repo::submission()->get($publication->getData('submissionId'))->getData('contextId');
                $pressDao = CachedDaos::getPressDao();
                $press = $pressDao->getById($serverId);
                if (!$press) {
                    continue;
                }
                $defaultLocale = $press->getPrimaryLocale();

                $coverImageSettings = DB::table('publication_settings')
                    ->where('publication_id', $publicationId)
                    ->where('setting_name', 'coverImage')
                    ->get();

                if ($coverImageSettings->isEmpty()) {
                    continue;
                }

                $coverImagesByLocale = [];
                foreach ($coverImageSettings as $setting) {
                    if (empty($setting->setting_value)) {
                        continue;
                    }

                    $coverImageData = json_decode($setting->setting_value, true);
                    if (!empty($coverImageData)) {
                        $coverImagesByLocale[$setting->locale] = $coverImageData;
                    }
                }

                if (empty($coverImagesByLocale)) {
                    continue;
                }

                $sourceCoverImage = null;

                if (isset($coverImagesByLocale[$defaultLocale])) {
                    $sourceCoverImage = $coverImagesByLocale[$defaultLocale];
                } else {
                    foreach ($coverImagesByLocale as $locale => $coverImageData) {
                        if (!empty($coverImageData) && isset($coverImageData['uploadName'])) {
                            $sourceCoverImage = $coverImageData;
                            break;
                        }
                    }
                }

                if (!$sourceCoverImage) {
                    continue;
                }

                $allPublicationLocales = DB::table('publication_settings')
                    ->where('publication_id', $publicationId)
                    ->whereNotNull('locale')
                    ->whereNot('locale', '')
                    ->distinct()
                    ->pluck('locale')
                    ->toArray();

                foreach ($allPublicationLocales as $locale) {
                    if (isset($coverImagesByLocale[$locale])) {
                        continue;
                    }

                    $reloadedPublication = Repo::publication()->get($publicationId);
                    if ($reloadedPublication) {
                        PublicationProcessor::updatePublicationAttribute($reloadedPublication, 'coverImage', $sourceCoverImage, $locale);
                    }
                }
            }
        }
    }

    /**
     * Imported monographs are never published through Repo::publication()->publish(), so OMP does not
     * index them. Do what tools/rebuildSearchIndex.php does. OMP cannot rebuild a single press, so the
     * whole site is re-indexed.
     */
    private function rebuildSearchIndex(): void
    {
        Application::getSubmissionSearchIndex()->rebuildIndex(true);
    }

    /**
     * Point each multi-version monograph at its current publication: the latest published version,
     * or the latest version when none is published. The submission status follows it.
     */
    private function setCurrentVersionsForProcessedMonographs(): void
    {
        foreach ($this->processedMonographs as $versions) {
            CurrentPublicationSelector::apply($versions);
        }
    }

    /**
     * A later locale of a version already imported in this run keeps the status
     * from the row that created that version.
     */
    private function storedStatusForExtraLocale(object $data): ?int
    {
        if (empty($data->versionIdentifier) || empty($data->version)) {
            return null;
        }

        $locales = $this->processedMonographs[$data->versionIdentifier][(int) $data->version] ?? [];
        if ($locales === [] || isset($locales[$data->locale])) {
            return null;
        }

        return (int) reset($locales)['publication']->getData('status');
    }
}
