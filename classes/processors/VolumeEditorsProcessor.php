<?php

/**
 * @file plugins/importexport/csv/classes/processors/VolumeEditorsProcessor.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class VolumeEditorsProcessor
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Marks the authors who are volume editors of an edited volume
 */

namespace APP\plugins\importexport\csv\classes\processors;

use APP\facades\Repo;
use APP\plugins\importexport\csv\shared\exceptions\RowValidationException;
use APP\plugins\importexport\csv\shared\processors\AuthorsProcessor;
use APP\publication\Publication;
use APP\submission\Submission;

class VolumeEditorsProcessor
{
    /**
     * Marks the authors listed in volumeEditors, each one an exact copy of an authors entry, and unmarks the others.
     * Runs after AuthorsProcessor, which records the author created from each entry. A new version with an empty
     * volumeEditors keeps the editors of the version before it.
     *
     * @throws RowValidationException
     */
    public static function process(object $data, Submission $submission, Publication $publication, ?Publication $basePublication): void
    {
        $entries = array_filter(AuthorsProcessor::splitAuthorEntries((string) $data->volumeEditors), fn (string $entry) => $entry !== '');

        if (!$entries) {
            if ($basePublication && $basePublication->getId() !== $publication->getId()) {
                static::markEditors($publication, static::getInheritedEditorIds($basePublication, $publication));
            }
            return;
        }

        if ((int) $submission->getData('workType') !== Submission::WORK_TYPE_EDITED_VOLUME) {
            throw new RowValidationException(__('plugins.importexport.csv.volumeEditorsWithoutEditedVolume'));
        }

        $editorIds = [];
        foreach ($entries as $entry) {
            $editorIds[] = AuthorsProcessor::$csvAuthorEntryToId[$entry]
                ?? throw new RowValidationException(__('plugins.importexport.csv.invalidVolumeEditor', ['editor' => $entry]));
        }
        static::markEditors($publication, $editorIds);
    }

    /** @return int[] */
    private static function getInheritedEditorIds(Publication $basePublication, Publication $publication): array
    {
        $baseEditors = array_filter(AuthorMatcher::getAuthors($basePublication), fn ($author) => $author->getIsVolumeEditor());
        $baseEditorIds = array_map(fn ($author) => $author->getId(), $baseEditors);

        return array_values(array_intersect_key(AuthorMatcher::match($basePublication, $publication), array_flip($baseEditorIds)));
    }

    /** @param int[] $editorIds */
    private static function markEditors(Publication $publication, array $editorIds): void
    {
        foreach (AuthorMatcher::getAuthors($publication) as $author) {
            $isEditor = in_array($author->getId(), $editorIds, true);
            if ((bool) $author->getIsVolumeEditor() !== $isEditor) {
                $author->setIsVolumeEditor($isEditor);
                Repo::author()->dao->update($author);
            }
        }
    }
}
