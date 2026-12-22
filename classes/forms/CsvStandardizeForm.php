<?php

/**
 * @file plugins/importexport/csv/classes/forms/CsvStandardizeForm.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CsvStandardizeForm
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief OMP-specific CSV standardize form with Monographs and Users import types.
 */

namespace APP\plugins\importexport\csv\classes\forms;

use APP\plugins\importexport\csv\shared\forms\CsvStandardizeForm as SharedCsvStandardizeForm;

class CsvStandardizeForm extends SharedCsvStandardizeForm
{
    public function __construct(string $action, string $uploadUrl)
    {
        parent::__construct($action, $uploadUrl, [
            ['value' => 'monographs', 'label' => __('plugins.importexport.csv.form.importType.monographs')],
            ['value' => 'users', 'label' => __('plugins.importexport.csv.form.importType.users')],
        ], 'monographs');
    }
}
