<?php

/**
 * @file plugins/importexport/csv/classes/handlers/CSVFileHandler.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CSVFileHandler
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Handles the Publication imports
 */

namespace APP\plugins\importexport\csv\classes\handlers;

use APP\plugins\importexport\csv\classes\exceptions\CsvEncodingException;
use Exception;

class CSVFileHandler
{
    /** Open a CSV file for reading, converted to UTF-8 when it is in another encoding. */
    public static function createReadableCSVFile(string $filePath): \SplFileObject
    {
        try {
            $encodingResult = CsvEncodingHandler::ensureUtf8File($filePath);
            if ($encodingResult['converted']) {
                echo __('plugins.importexport.csv.fileConvertedToUtf8', [
                    'filePath' => $filePath,
                    'sourceEncoding' => $encodingResult['sourceEncoding'],
                ]) . "\n";
            } elseif ($encodingResult['bomRemoved']) {
                echo __('plugins.importexport.csv.fileUtf8BomRemoved', ['filePath' => $filePath]) . "\n";
            }

            $file = new \SplFileObject($filePath, 'r');
            $file->setFlags(\SplFileObject::READ_CSV);
            // Disable PHP's backslash escape so quoted fields match what spreadsheets show.
            // With the default escape, a value ending in "\" swallows the following columns.
            $file->setCsvControl(',', '"', '');
            return $file;
        } catch (CsvEncodingException $e) {
            throw $e;
        } catch (\Exception $e) {
            $errorMessage = __('plugins.importexport.csv.couldNotOpenFile', [
                'filePath' => $filePath,
                'errorMessage' => $e->getMessage(),
            ]);

            throw new Exception($errorMessage);
        }
    }

    /** Create the CSV file that collects the rejected rows, with their error in the last column. */
    public static function createCSVFileInvalidRows(string $sourceDir, string $filename, array $requiredHeaders): \SplFileObject
    {
        try {
            $invalidRowsFile = new \SplFileObject($sourceDir . '/' . $filename, 'a+');
            $invalidRowsFile->setCsvControl(',', '"', '');
            $invalidRowsFile->fputcsv(array_merge($requiredHeaders, ['error']));

            return $invalidRowsFile;
        } catch (\Exception $e) {
            throw new Exception(__('plugins.importexport.csv.couldNotCreateFile', ['filename' => $sourceDir . '/' . $filename]));
        }
    }

    /** Add a new row on the invalid csv file */
    public static function processFailedRow(
        \SplFileObject $invalidRowsCsvFile,
        array $fields,
        int $rowSize,
        string $reason,
        int &$failedRows
    ): void {
        if (!$invalidRowsCsvFile->fputcsv(array_merge(array_pad($fields, $rowSize, null), [$reason]))) {
            throw new Exception(__('plugins.importexport.csv.couldNotWriteFile', ['filename' => $invalidRowsCsvFile->getFilename()]));
        }
        ++$failedRows;
    }
}
