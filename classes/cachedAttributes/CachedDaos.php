<?php

/**
 * @file plugins/importexport/csv/classes/cachedAttributes/CachedDaos.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CachedDaos
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief This class is responsible for retrieving cached DAOs.
 */

namespace APP\plugins\importexport\csv\classes\cachedAttributes;

use APP\monograph\ChapterDAO;
use APP\press\PressDAO;
use APP\publicationFormat\PublicationDateDAO;
use APP\publicationFormat\PublicationFormatDAO;
use PKP\db\DAO;
use PKP\db\DAORegistry;
use PKP\user\InterestDAO;

class CachedDaos
{
    /** @var array<string,DAO> */
    public static array $cachedDaos = [];

    /** Retrieves the cached PressDAO instance. */
    public static function getPressDao(): PressDAO
    {
        return self::$cachedDaos['PressDAO'] ??= DAORegistry::getDAO('PressDAO');
    }

    /** Retrieves the cached PublicationFormatDAO instance. */
    public static function getPublicationFormatDao(): PublicationFormatDAO
    {
        return self::$cachedDaos['PublicationFormatDAO'] ??= DAORegistry::getDAO('PublicationFormatDAO');
    }

    /** Retrieves the cached PublicationDateDAO instance. */
    public static function getPublicationDateDao(): PublicationDateDAO
    {
        return self::$cachedDaos['PublicationDateDAO'] ??= DAORegistry::getDAO('PublicationDateDAO');
    }

    /** Retrieves the cached ChapterDAO instance. */
    public static function getChapterDao(): ChapterDAO
    {
        return self::$cachedDaos['ChapterDAO'] ??= DAORegistry::getDAO('ChapterDAO');
    }

    /** Retrieves the cached InterestDAO instance, which keeps the reviewing interests of the users. */
    public static function getUserInterestDao(): InterestDAO
    {
        return self::$cachedDaos['InterestDAO'] ??= DAORegistry::getDAO('InterestDAO');
    }
}
