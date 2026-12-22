<?php

/**
 * @file plugins/importexport/csv/classes/handlers/CsvColumnStandardizer.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CsvColumnStandardizer
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Standardizes CSVs against the OMP monograph and user header lists.
 */

namespace APP\plugins\importexport\csv\classes\handlers;

use APP\plugins\importexport\csv\classes\validations\RequiredMonographHeaders;
use APP\plugins\importexport\csv\classes\validations\RequiredUserHeaders;
use APP\plugins\importexport\csv\shared\handlers\CsvColumnStandardizer as SharedCsvColumnStandardizer;

class CsvColumnStandardizer extends SharedCsvColumnStandardizer
{
    /**
     * @return array<string, self> Keyed by import type
     */
    public static function byImportType(): array
    {
        return [
            'monographs' => new self(RequiredMonographHeaders::$monographHeaders, RequiredMonographHeaders::$monographRequiredHeaders),
            'users' => new self(RequiredUserHeaders::$userHeaders, RequiredUserHeaders::$userRequiredHeaders),
        ];
    }
}
