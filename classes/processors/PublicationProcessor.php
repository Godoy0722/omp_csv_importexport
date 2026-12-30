<?php

/**
 * @file plugins/importexport/csv/classes/processors/PublicationProcessor.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class PublicationProcessor
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Processes the publication data into the database.
 */

namespace APP\plugins\importexport\csv\classes\processors;

use APP\facades\Repo;
use APP\publication\Publication;
use APP\submission\Submission;

class PublicationProcessor
{
    private const LOCALIZED_FIELDS = [
        'title' => 'monographTitle',
        'subtitle' => 'monographSubtitle',
        'abstract' => 'monographAbstract',
        'coverage' => 'coverage',
        'copyrightHolder' => 'copyrightHolder',
    ];

    private const NON_LOCALIZED_FIELDS = ['copyrightYear', 'licenseUrl', 'seriesPosition'];

    /**
     * Create a temporary Publication without association with Submission.
     * This Publication will be used to create the Submission and then updated.
     */
    public static function createInitialPublication(object $data): Publication
    {
        $status = (int) ($data->resolvedStatus ?? Submission::STATUS_PUBLISHED);
        $publication = Repo::publication()->newDataObject();
        $publication->setData('version', (int) ($data->version ?: 1));
        $publication->setData('status', $status);

        if ($status === Submission::STATUS_PUBLISHED) {
            $publication->setData('datePublished', $data->datePublished);
        }
        $publication->setData('title', $data->monographTitle, $data->locale);

        return $publication;
    }

    /** Update the Publication with all necessary data after the Submission is created. */
    public static function process(Submission $submission, object $data, string $sourceDir): Publication
    {
        /** @var Publication */
        $submissionPublication = $submission->getCurrentPublication();

        if (!empty($data->references)) {
            $referencesString = static::getReferencesContent($data->references, $sourceDir);

            if (!empty($referencesString)) {
                $submissionPublication->setData('citationsRaw', $referencesString);
            }
        }

        if (!empty($data->copyrightHolder)) {
            $submissionPublication->setData('copyrightHolder', $data->copyrightHolder, $data->locale);
        }

        if (!empty($data->copyrightYear)) {
            $submissionPublication->setData('copyrightYear', $data->copyrightYear);
        }

        if (!empty($data->licenseUrl)) {
            $submissionPublication->setData('licenseUrl', $data->licenseUrl);
        }

        if (!empty($data->doi)) {
            $submissionPublication->setStoredPubId('doi', $data->doi);
        }

        if (!empty($data->monographSubtitle)) {
            $submissionPublication->setData('subtitle', $data->monographSubtitle, $data->locale);
        }

        if (!empty($data->monographAbstract)) {
            $normalizedAbstract = static::normalizeAbstractToHtml($data->monographAbstract);
            $submissionPublication->setData('abstract', $normalizedAbstract, $data->locale);
        }

        if (!empty($data->coverage)) {
            $submissionPublication->setData('coverage', $data->coverage, $data->locale);
        }

        if (!empty($data->seriesPosition)) {
            $submissionPublication->setData('seriesPosition', $data->seriesPosition);
        }

        $oldPublication = Repo::publication()->get($submissionPublication->getId());
        Repo::publication()->dao->update($submissionPublication, $oldPublication);

        return $submissionPublication;
    }

    /** Update the series (section) ID on the publication. */
    public static function updateSeriesId(Publication $publication, int $seriesId): void
    {
        $publication->setData('seriesId', $seriesId);
        Repo::publication()->dao->update($publication);
    }

    public static function updatePublicationAttribute(Publication $publication, string $attribute, mixed $value, ?string $locale = null): void
    {
        $publication->setData($attribute, $value, $locale);
        Repo::publication()->dao->update($publication);
    }

    /**
     * Create a new publication version by copying the base publication's data.
     * Bypasses Repo::publication()->version() to avoid CLI context dependency.
     */
    public static function createPublicationVersion(Publication $basePublication, object $data): Publication
    {
        $status = (int) ($data->resolvedStatus ?? Submission::STATUS_PUBLISHED);
        $newPublication = Repo::publication()->newDataObject();
        $newPublication->setData('submissionId', $basePublication->getData('submissionId'));
        $newPublication->setData('version', (int)$data->version);
        $newPublication->setData('status', $status);
        $newPublication->setData('datePublished', null);
        $newPublication->setData('authors', []);
        $newPublication->setData('primaryContactId', null);
        $newPublication->stampModified();

        // Localized fields are copied in every locale, as when a version is created in the application.
        $inheritedFields = ['title', 'subtitle', 'abstract', 'prefix', 'coverage', 'copyrightHolder', 'copyrightYear', 'licenseUrl'];
        foreach ($inheritedFields as $inheritedField) {
            if ($basePubValue = $basePublication->getData($inheritedField)) {
                $newPublication->setData($inheritedField, $basePubValue);
            }
        }

        if ($citationsRaw = $basePublication->getData('citationsRaw')) {
            $newPublication->setData('citationsRaw', (string) $citationsRaw);
        }

        $publicationId = Repo::publication()->dao->insert($newPublication);
        $newPublication = Repo::publication()->get($publicationId);

        $coverImage = $basePublication->getData('coverImage');
        if (!empty($coverImage)) {
            $updatedPublication = Repo::publication()->newDataObject(array_merge($newPublication->_data, ['coverImage' => $coverImage]));
            $updatedPublication->stampModified();
            Repo::publication()->dao->update($updatedPublication, $newPublication);
            $newPublication = Repo::publication()->get($newPublication->getId());
        }

        Repo::publication()->dao->update($newPublication);

        return Repo::publication()->get($newPublication->getId());
    }

    /**
     * Process a versioned publication with CSV data. An empty localized field keeps what the new version
     * inherited, and is never filled with the text of another locale.
     */
    public static function processVersionedPublication(
        Publication $publication,
        object $data,
        Publication $basePublication,
        string $sourceDir
    ): Publication {
        foreach (self::LOCALIZED_FIELDS as $field => $csvField) {
            if (!empty($data->{$csvField})) {
                $value = $field === 'abstract' ? static::normalizeAbstractToHtml($data->{$csvField}) : $data->{$csvField};
                $publication->setData($field, $value, $data->locale);
            }
        }

        foreach (self::NON_LOCALIZED_FIELDS as $field) {
            if (!empty($data->{$field})) {
                $publication->setData($field, $data->{$field});
            } elseif ($basePublication->getData($field)) {
                $publication->setData($field, $basePublication->getData($field));
            }
        }

        if (!empty($data->doi)) {
            $publication->setStoredPubId('doi', $data->doi);
        }

        if (!empty($data->references)) {
            $referencesString = static::getReferencesContent($data->references, $sourceDir);

            if (!empty($referencesString)) {
                $publication->setData('citationsRaw', $referencesString);
            }
        } elseif (!empty($basePublication->getData('citationsRaw'))) {
            $citationsRaw = (string) $basePublication->getData('citationsRaw');
            $publication->setData('citationsRaw', $citationsRaw);
        }

        $publication->setData('version', (int)$data->version);
        $status = (int) ($data->resolvedStatus ?? Submission::STATUS_PUBLISHED);
        $publication->setData('status', $status);

        if ($status === Submission::STATUS_PUBLISHED) {
            $datePublished = !empty($data->datePublished) ? $data->datePublished : $basePublication->getData('datePublished');
            $publication->setData('datePublished', $datePublished);
        } else {
            $publication->setData('datePublished', null);
        }

        $oldPublication = Repo::publication()->get($publication->getId());
        Repo::publication()->dao->update($publication, $oldPublication);

        return $publication;
    }

    /**
     * Process multi-locale publication data (adds new locale to existing publication).
     */
    public static function processMultiLocalePublication(Publication $publication, object $data): Publication
    {
        foreach (self::LOCALIZED_FIELDS as $field => $csvField) {
            if (!empty($data->{$csvField})) {
                $value = $field === 'abstract' ? static::normalizeAbstractToHtml($data->{$csvField}) : $data->{$csvField};
                $publication->setData($field, $value, $data->locale);
            }
        }

        foreach (self::NON_LOCALIZED_FIELDS as $nonLocaleField) {
            if (!empty($data->{$nonLocaleField})) {
                $publication->setData($nonLocaleField, $data->{$nonLocaleField});
            }
        }

        if (!empty($data->doi) && empty($publication->getData('doiId'))) {
            $publication->setStoredPubId('doi', trim($data->doi));
        }

        Repo::publication()->dao->update($publication);

        // The DAO strips keywords, subjects and the other vocabularies from the object it saves.
        // Reload it so the multi-locale processors that follow add their locale to the stored values instead of replacing them.
        return Repo::publication()->get($publication->getId()) ?? $publication;
    }

    /** Set the primary contact author on the publication and persist. */
    public static function updatePrimaryContactId(Publication $publication, int $authorId): void
    {
        $publication->setData('primaryContactId', $authorId);
        Repo::publication()->dao->update($publication);
    }

    /** Build cover image metadata and set it on the publication for the row's locale. */
    public static function updateCoverImage(Publication $publication, object $data, string $uploadName): void
    {
        $coverImage = [
            'dateUploaded' => date('Y-m-d H:i:s'),
            'uploadName' => $uploadName,
            'altText' => $data->coverImageAltText ?? '',
        ];

        $publication->setData('coverImage', $coverImage, $data->locale);
    }

    /** Read the contents of a references file from the source directory. */
    public static function getReferencesContent(string $referencesFilename, string $sourceDir): string|false
    {
        return file_get_contents("{$sourceDir}/{$referencesFilename}");
    }

    /** Set supporting agencies from CSV data, keeping those of the base publication if versioning. */
    public static function processSupportingAgencies(object $data, Publication $publication, ?Publication $basePublication = null): void
    {
        $supportingAgencies = static::mergeVocabulary('supportingAgencies', $data, $basePublication);
        if (!$supportingAgencies) {
            return;
        }

        Repo::publication()->edit($publication, ['supportingAgencies' => $supportingAgencies]);
    }

    /**
     * Read a vocabulary column (keywords, subjects, supporting agencies) on top of the base publication's entries.
     * The row replaces only the entries of its own locale, and only when its column is filled.
     *
     * @return array<string,array> Entries by locale
     */
    public static function mergeVocabulary(string $vocabulary, object $data, ?Publication $basePublication): array
    {
        $isFilled = fn ($entry) => !is_null($entry) && $entry !== '';

        $entriesByLocale = array_map(
            fn (array $entries) => array_values(array_filter($entries, $isFilled)),
            $basePublication?->getData($vocabulary) ?? []
        );

        $rowEntries = array_values(array_filter(array_map('trim', explode(';', $data->{$vocabulary} ?? '')), $isFilled));
        if ($rowEntries) {
            $entriesByLocale[$data->locale] = $rowEntries;
        }

        return array_filter($entriesByLocale);
    }

    /** Merge supporting agencies for a new locale into the existing agencies array. */
    public static function processSupportingAgenciesMultiLocale(object $data, Publication $publication): void
    {
        if (empty($data->supportingAgencies)) {
            return;
        }

        $existingAgencies = $publication->getData('supportingAgencies') ?? [];

        $newAgencies = array_map('trim', explode(';', $data->supportingAgencies));
        $existingAgencies[$data->locale] = $newAgencies;

        Repo::publication()->edit($publication, ['supportingAgencies' => $existingAgencies]);
        // edit() saves every vocabulary the object holds, so keep it current for the next multi-locale step.
        $publication->setData('supportingAgencies', $existingAgencies);
    }

    /**
     * Normalize a plain-text abstract into HTML paragraphs.
     *
     * If the text already contains HTML block tags (<p> or <br), it is returned as-is.
     * Otherwise the text is split on literal "\n" sequences and real newlines,
     * and each non-empty segment is wrapped in <p>…</p>.
     */
    public static function normalizeAbstractToHtml(string $abstract): string
    {
        if (preg_match('/<(p|br)\b/i', $abstract)) {
            return $abstract;
        }

        $abstract = str_replace('\n', "\n", $abstract);

        $paragraphs = preg_split('/\r?\n/', $abstract);
        $paragraphs = array_filter(array_map('trim', $paragraphs), fn(string $p) => $p !== '');

        if (empty($paragraphs)) {
            return '';
        }

        return implode('', array_map(fn(string $p) => "<p>{$p}</p>", $paragraphs));
    }
}
