<?php

/**
 * @file plugins/importexport/csv/classes/processors/HtmlGalleyProcessor.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class HtmlGalleyProcessor
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Processes HTML galley data with dependent files into the database.
 */

namespace APP\plugins\importexport\csv\classes\processors;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\importexport\csv\classes\exceptions\RowValidationException;
use PKP\core\Core;
use PKP\core\PKPString;
use PKP\services\PKPFileService;
use PKP\submissionFile\SubmissionFile;
use PKP\user\User;

class HtmlGalleyProcessor
{
    /**
     * Create dependent submission files linked to an HTML galley's primary submission file.
     *
     * Dependent files (CSS, images, JS, fonts, etc.) are stored with:
     *  - fileStage = SubmissionFile::SUBMISSION_FILE_DEPENDENT
     *  - assocType = Application::ASSOC_TYPE_SUBMISSION_FILE
     *  - assocId  = $parentSubmissionFileId
     *
     * This is the same association pattern used by the grid-based dependent
     * file uploader and the book viewer (CatalogBookHandler::download).
     *
     * @return int[] Array of created submission file IDs
     */
    public static function createDependentFiles(
        array $dependentFiles,
        int $parentSubmissionFileId,
        string $sourceDir,
        string $destinationDir,
        object $data,
        int $submissionId,
        int $genreId,
        User $fileUploadUser,
        PKPFileService $fileService
    ): array {
        $dependentFileIds = [];
        $storedFileIds = [];

        foreach ($dependentFiles as $dependentFile) {
            $sourcePath = "{$sourceDir}/{$dependentFile}";
            $extension = pathinfo($dependentFile, PATHINFO_EXTENSION);
            $destPath = $destinationDir . '/' . uniqid() . '.' . $extension;

            try {
                $fileId = $fileService->add($sourcePath, $destPath);
                $storedFileIds[] = $fileId;
            } catch (\Exception $e) {
                static::deleteStoredFiles($storedFileIds, $fileService);
                throw new RowValidationException(__('plugins.importexport.csv.errorWhileSavingHtmlDependentFile', [
                    'filename' => $dependentFile,
                    'message' => $e->getMessage(),
                ]));
            }

            $submissionFile = Repo::submissionFile()->newDataObject();
            $submissionFile->setData('submissionId', $submissionId);
            $submissionFile->setData('uploaderUserId', $fileUploadUser->getId());
            $submissionFile->setData('fileId', $fileId);
            $submissionFile->setData('genreId', $genreId);
            $submissionFile->setData('fileStage', SubmissionFile::SUBMISSION_FILE_DEPENDENT);
            $submissionFile->setData('assocType', Application::ASSOC_TYPE_SUBMISSION_FILE);
            $submissionFile->setData('assocId', $parentSubmissionFileId);
            $submissionFile->setData('createdAt', Core::getCurrentDate());
            $submissionFile->setData('updatedAt', Core::getCurrentDate());
            $submissionFile->setData('mimetype', PKPString::mime_content_type($sourcePath));
            $submissionFile->setData('locale', $data->locale);
            $submissionFile->setData('name', pathinfo($dependentFile, PATHINFO_BASENAME), $data->locale);
            $submissionFile->setDirectSalesPrice(0);
            $submissionFile->setSalesType('openAccess');

            $dependentFileId = Repo::submissionFile()->add($submissionFile);
            $dependentFileIds[] = $dependentFileId;
        }

        return $dependentFileIds;
    }

    /** A file that cannot be deleted is only logged, so the error that stopped the row is the one reported. */
    private static function deleteStoredFiles(array $storedFileIds, PKPFileService $fileService): void
    {
        foreach ($storedFileIds as $storedFileId) {
            try {
                $fileService->delete($storedFileId);
            } catch (\Exception $cleanupError) {
                error_log('Failed to cleanup dependent file ' . $storedFileId . ': ' . $cleanupError->getMessage());
            }
        }
    }
}
