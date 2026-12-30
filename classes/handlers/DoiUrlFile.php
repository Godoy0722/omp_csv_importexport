<?php

/**
 * @file plugins/importexport/csv/classes/handlers/DoiUrlFile.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class DoiUrlFile
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Lists the imported DOIs with the catalog page of the monograph version each one belongs to
 */

namespace APP\plugins\importexport\csv\classes\handlers;

use APP\core\Application;
use APP\facades\Repo;
use APP\publication\Publication;
use APP\submission\Submission;

class DoiUrlFile
{
    /** @var array<string,array{pressPath: string, submissionId: int, publicationId: int}> Keyed by DOI */
    private array $publications = [];

    /** Remembers the monograph version an imported DOI belongs to. */
    public function add(string $pressPath, Submission $submission, Publication $publication): void
    {
        $this->publications[$publication->getDoi()] = [
            'pressPath' => $pressPath,
            'submissionId' => $submission->getId(),
            'publicationId' => $publication->getId(),
        ];
    }

    public function count(): int
    {
        return count($this->publications);
    }

    /**
     * Writes one "DOI,URL" line per DOI. The .txt extension keeps the next import from reading it as a monographs CSV.
     *
     * @return string|null The file name, or null when there is no DOI or the directory is not writable
     */
    public function write(string $directory): ?string
    {
        if (!$this->publications || !is_writable($directory)) {
            return null;
        }

        $fileName = 'doi_urls_' . date('Y-m-d_His') . '.txt';
        $file = fopen("{$directory}/{$fileName}", 'w');
        foreach ($this->publications as $doi => $publication) {
            fputcsv($file, [$doi, $this->monographUrl(...$publication)], escape: '');
        }
        fclose($file);

        return $fileName;
    }

    /**
     * The page of the version, so older versions get their own version page. The host comes from the web request,
     * or from base_url in config.inc.php on the command line.
     */
    private function monographUrl(string $pressPath, int $submissionId, int $publicationId): string
    {
        $submission = Repo::submission()->get($submissionId);
        $path = [$submission->getBestId()];
        if ($publicationId !== $submission->getData('currentPublicationId')) {
            array_push($path, 'version', $publicationId);
        }

        $request = Application::get()->getRequest();
        $dispatcher = $request->getDispatcher() ?? Application::get()->getDispatcher();

        return $dispatcher->url($request, Application::ROUTE_PAGE, $pressPath, 'catalog', 'book', $path, urlLocaleForPage: '');
    }
}
