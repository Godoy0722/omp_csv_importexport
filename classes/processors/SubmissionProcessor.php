<?php

/**
 * @file plugins/importexport/csv/classes/processors/SubmissionProcessor.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class SubmissionProcessor
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Processes the submission data into the database.
 */

namespace APP\plugins\importexport\csv\classes\processors;

use APP\facades\Repo;
use APP\press\Press;
use APP\publication\Publication;
use APP\submission\Submission;

class SubmissionProcessor
{
    public static function process(object $data, Publication $publication, Press $press): Submission
    {
        $normalizedAbstract = PublicationProcessor::normalizeAbstractToHtml($data->monographAbstract ?? '');
        $status = (int) ($data->resolvedStatus ?? Submission::STATUS_PUBLISHED);
        // A queued or scheduled row has no publication date; its datePublished cell was kept as dateSubmitted.
        $dateSubmitted = $status === Submission::STATUS_PUBLISHED
            ? (string) $data->datePublished
            : (string) ($data->dateSubmitted ?? '');

        $submission = Repo::submission()->newDataObject();
        $submission->setData('contextId', $press->getId());
        $submission->setData('status', $status);
        $submission->setData('locale', $data->locale);
        $submission->setData('stageId', WORKFLOW_STAGE_ID_PRODUCTION);
        $submission->setData('submissionProgress', '');
        $submission->setData('abstract', $normalizedAbstract, $data->locale);
        $submission->setData('dateSubmitted', $dateSubmitted);
        $submission->setData('workType', $data->isEditedVolume == 1
            ? Submission::WORK_TYPE_EDITED_VOLUME
            : Submission::WORK_TYPE_AUTHORED_WORK);

        $submissionId = Repo::submission()->add($submission, $publication, $press);

        return Repo::submission()->get($submissionId);
    }
}
