<?php

/**
 * @file plugins/importexport/csv/classes/processors/PublicationFormatProcessor.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class PublicationFormatProcessor
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Processes OMP-specific publication format data (ONIX codes, publication dates, files).
 */

namespace APP\plugins\importexport\csv\classes\processors;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedDaos;
use APP\publication\Publication;
use APP\publicationFormat\PublicationDate;
use PKP\db\DAORegistry;
use PKP\submissionFile\SubmissionFile;
use PKP\user\User;

class PublicationFormatProcessor
{
    /** List163: Publication Date */
    private const ROLE_PUBLICATION_DATE = '01';

    /** List55: YYYY */
    private const DATE_FORMAT_YEAR = '05';

    /**
     * Create a digital publication format with ONIX codes. Its name is the text of the download link.
     * The format gets no DOI: the row DOI belongs to the publication only.
     *
     * @param string|null $year Becomes the publication date of the format
     *
     * @return int The publication format ID
     */
    public static function createPublicationFormat(int $publicationId, string $name, string $locale, ?string $year = null): int
    {
        $publicationFormatDao = CachedDaos::getPublicationFormatDao();

        $publicationFormat = $publicationFormatDao->newDataObject();
        $publicationFormat->setData('publicationId', $publicationId);
        $publicationFormat->setName($name, $locale);
        $publicationFormat->setPhysicalFormat(false);
        $publicationFormat->setIsApproved(true);
        $publicationFormat->setIsAvailable(true);
        $publicationFormat->setProductAvailabilityCode('20'); // ONIX code for Available
        $publicationFormat->setEntryKey('DA'); // ONIX code for Digital
        $publicationFormat->setSequence(REALLY_BIG_NUMBER);
        $publicationFormatDao->insertObject($publicationFormat);

        if ($year) {
            static::createPublicationDate($publicationFormat->getId(), $year);
        }

        return $publicationFormat->getId();
    }

    /** Name of a format the CSV gives no label for: the type of its file, such as PDF or EPUB. */
    public static function defaultName(string $filename): string
    {
        return mb_strtoupper(pathinfo($filename, PATHINFO_EXTENSION)) ?: 'PDF';
    }

    /** Year an earlier import stored as the publication date of the publication's formats. */
    public static function getYear(Publication $publication): ?string
    {
        foreach (CachedDaos::getPublicationFormatDao()->getByPublicationId($publication->getId()) as $format) {
            $dates = CachedDaos::getPublicationDateDao()->getByPublicationFormatId($format->getId())->toArray();
            $years = array_filter($dates, static::isYearOfPublication(...));
            if ($years) {
                return reset($years)->getDate();
            }
        }

        return null;
    }

    /**
     * Copy the formats of a publication to a new version of it, as OMP does when an editor creates a version: with
     * their metadata and files, which point to the same stored files. Chapter files are left to ChaptersProcessor.
     *
     * @param string|null $year Replaces the year of the copied formats
     *
     * @return array<int,int> New format IDs keyed by the ID of the format they copy
     */
    public static function cloneFormats(Publication $basePublication, Publication $newPublication, ?string $year = null): array
    {
        $formatIds = [];
        foreach (CachedDaos::getPublicationFormatDao()->getByPublicationId($basePublication->getId()) as $format) {
            $newFormat = clone $format;
            $newFormat->setData('id', null);
            $newFormat->setData('publicationId', $newPublication->getId());
            CachedDaos::getPublicationFormatDao()->insertObject($newFormat);
            $formatIds[$format->getId()] = $newFormat->getId();

            static::cloneMetadata($format->getId(), $newFormat->getId(), $year);

            $files = static::getFormatFiles($basePublication, [$format->getId()]);
            foreach (array_filter($files, fn (SubmissionFile $file) => !$file->getData('chapterId')) as $file) {
                static::cloneSubmissionFile($file, $newFormat->getId());
            }
        }

        return $formatIds;
    }

    /** Copy the ONIX metadata of a format. A $year replaces the year among its publication dates. */
    private static function cloneMetadata(int $formatId, int $newFormatId, ?string $year): void
    {
        foreach (['IdentificationCodeDAO', 'MarketDAO', 'PublicationDateDAO', 'SalesRightsDAO'] as $metadataDaoName) {
            $metadataDao = DAORegistry::getDAO($metadataDaoName);
            $metadataToCopy = array_filter(
                $metadataDao->getByPublicationFormatId($formatId)->toArray(),
                fn ($metadata) => !($year && $metadata instanceof PublicationDate && static::isYearOfPublication($metadata))
            );
            foreach ($metadataToCopy as $metadata) {
                $newMetadata = clone $metadata;
                $newMetadata->setData('id', null);
                $newMetadata->setData('publicationFormatId', $newFormatId);
                $metadataDao->insertObject($newMetadata);
            }
        }

        if ($year) {
            static::createPublicationDate($newFormatId, $year);
        }
    }

    /** Copy a file and its dependent files (images and stylesheets of an HTML file) to a format. */
    public static function cloneSubmissionFile(SubmissionFile $submissionFile, int $publicationFormatId, ?int $chapterId = null): void
    {
        $newSubmissionFile = clone $submissionFile;
        $newSubmissionFile->setData('id', null);
        $newSubmissionFile->setData('assocId', $publicationFormatId);
        $newSubmissionFile->setData('chapterId', $chapterId);
        $newSubmissionFileId = Repo::submissionFile()->add($newSubmissionFile);

        $dependentFiles = Repo::submissionFile()->getCollector()
            ->filterBySubmissionIds([$submissionFile->getData('submissionId')])
            ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_DEPENDENT])
            ->filterByAssoc(Application::ASSOC_TYPE_SUBMISSION_FILE, [$submissionFile->getId()])
            ->includeDependentFiles()
            ->getMany();

        foreach ($dependentFiles as $dependentFile) {
            $newDependentFile = clone $dependentFile;
            $newDependentFile->setData('id', null);
            $newDependentFile->setData('assocId', $newSubmissionFileId);
            Repo::submissionFile()->add($newDependentFile);
        }
    }

    /**
     * The format of the publication that holds its $filename type: the one whose main files have that extension, or a
     * format with no files named after it. A new one is created when there is none.
     */
    public static function findOrCreateFormatFor(string $filename, Publication $publication, int $genreId, string $locale, ?string $year): int
    {
        $extension = mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $emptyFormatId = null;

        foreach (CachedDaos::getPublicationFormatDao()->getByPublicationId($publication->getId()) as $format) {
            $files = static::getFormatFiles($publication, [$format->getId()]);
            $mainFilesOfType = array_filter($files, fn (SubmissionFile $file) => $file->getData('genreId') === $genreId
                && mb_strtolower(pathinfo($file->getData('path'), PATHINFO_EXTENSION)) === $extension);
            if ($mainFilesOfType) {
                return $format->getId();
            }
            if (!$files && in_array(static::defaultName($filename), (array) $format->getName(null), true)) {
                $emptyFormatId ??= $format->getId();
            }
        }

        return $emptyFormatId ?? static::createPublicationFormat($publication->getId(), static::defaultName($filename), $locale, $year);
    }

    /**
     * @param int[] $publicationFormatIds
     *
     * @return SubmissionFile[]
     */
    public static function getFormatFiles(Publication $publication, array $publicationFormatIds): array
    {
        if (!$publicationFormatIds) {
            return [];
        }

        return array_values(Repo::submissionFile()->getCollector()
            ->filterBySubmissionIds([$publication->getData('submissionId')])
            ->filterByAssoc(Application::ASSOC_TYPE_REPRESENTATION, $publicationFormatIds)
            ->getMany()
            ->all());
    }

    private static function isYearOfPublication(PublicationDate $date): bool
    {
        return $date->getRole() === self::ROLE_PUBLICATION_DATE && $date->getDateFormat() === self::DATE_FORMAT_YEAR;
    }

    /**
     * Create a publication date entry for a publication format.
     */
    public static function createPublicationDate(int $publicationFormatId, string $year): void
    {
        $publicationDateDao = CachedDaos::getPublicationDateDao();

        $publicationDate = $publicationDateDao->newDataObject();
        $publicationDate->setDateFormat(self::DATE_FORMAT_YEAR);
        $publicationDate->setRole(self::ROLE_PUBLICATION_DATE);
        $publicationDate->setDate($year);
        $publicationDate->setPublicationFormatId($publicationFormatId);
        $publicationDateDao->insertObject($publicationDate);
    }

    /**
     * Create and associate a submission file with a publication format.
     * The file is named $fileName in $locale, the row locale (a file has no language of its own in OMP).
     * Assumes open access with no price.
     *
     * @return int The new submission file ID
     */
    public static function createSubmissionFile(
        int $submissionId,
        int $publicationFormatId,
        int $fileId,
        int $genreId,
        string $locale,
        User $user,
        string $fileName,
        ?string $mimeType = null,
        ?string $description = null,
        ?int $chapterId = null
    ): int {
        $submissionFile = Repo::submissionFile()->newDataObject();
        $submissionFile->setData('submissionId', $submissionId);
        $submissionFile->setData('uploaderUserId', $user->getId());
        $submissionFile->setData('genreId', $genreId);
        $submissionFile->setData('fileStage', SubmissionFile::SUBMISSION_FILE_PROOF);
        $submissionFile->setData('assocType', Application::ASSOC_TYPE_REPRESENTATION);
        $submissionFile->setData('assocId', $publicationFormatId);
        $submissionFile->setData('mimetype', $mimeType ?? 'application/pdf');
        $submissionFile->setData('fileId', $fileId);
        $submissionFile->setData('name', $fileName, $locale);

        if ($description) {
            $submissionFile->setData('description', $description, $locale);
        }
        if ($chapterId) {
            $submissionFile->setData('chapterId', $chapterId);
        }

        // Assume open access, no price, viewable
        $submissionFile->setDirectSalesPrice(0);
        $submissionFile->setSalesType('openAccess');
        $submissionFile->setData('viewable', true);

        return Repo::submissionFile()->add($submissionFile);
    }
}
