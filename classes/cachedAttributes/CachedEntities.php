<?php

/**
 * @file plugins/importexport/csv/classes/cachedAttributes/CachedEntities.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CachedEntities
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief This class is responsible for retrieving cached entities such as
 * presses, user groups, genres, categories, and sections.
 */

namespace APP\plugins\importexport\csv\classes\cachedAttributes;

use APP\facades\Repo;
use APP\monograph\Chapter;
use APP\plugins\importexport\csv\classes\validations\InvalidRowValidations;
use APP\press\Press;
use APP\section\Section;
use Illuminate\Support\Facades\DB;
use PKP\category\Category;
use PKP\db\DAORegistry;
use PKP\security\Role;
use PKP\submission\GenreDAO;
use PKP\userGroup\UserGroup;
use PKP\user\User;

class CachedEntities
{
    /** @var array<string,Press|null> */
    public static array $presses = [];

    /** @var array<string,int|null> */
    public static array $userGroupIds = [];

    /** @var array<int,array<int,UserGroup>> */
    public static array $userGroups = [];

    /** @var array<int,array<string,int|null>> Genre IDs of a context, keyed by genre key */
    public static array $genreIds = [];

    /** @var array<int,array<string,Category>> Categories of a context, keyed by path */
    public static array $categories = [];

    /** @var array<string,Section|null> */
    public static array $sections = [];

    /** @var array<int,array<int,Section>> Sections of a context, keyed by section ID. Absent key means "not loaded yet". */
    public static array $sectionsByContext = [];

    /** @var array<string,User|null> */
    public static array $users = [];

    /** @var array<string,bool> Press-scoped cache of existing DOIs from the database */
    public static array $existingDoisByPress = [];

    /** @var array<string,Chapter> Cache of chapters keyed by publicationId, title, and locale */
    public static array $chapters = [];

    /** @var array<int,array<string,int>> Enabled dependent genre IDs per press, keyed by genre key in display order */
    public static array $dependentGenreIds = [];

    /** @var array<int,int|null> First enabled supplementary genre ID per press */
    public static array $supplementaryGenreIds = [];

    /** File extensions whose dependent files get the Style genre; every other dependent file gets Image */
    private const STYLE_EXTENSIONS = ['css', 'woff', 'woff2', 'ttf', 'otf', 'eot'];

    /** Resets all cached entities. Used after dry-mode rollback to clear stale IDs. */
    public static function reset(): void
    {
        static::$presses = [];
        static::$userGroupIds = [];
        static::$userGroups = [];
        static::$genreIds = [];
        static::$categories = [];
        static::$sections = [];
        static::$sectionsByContext = [];
        static::$users = [];
        static::$existingDoisByPress = [];
        static::$chapters = [];
        static::$dependentGenreIds = [];
        static::$supplementaryGenreIds = [];
    }

    /**
     * Retrieves the dependent genre for an HTML file's dependent file, as an editor would pick it:
     * Style for stylesheets and fonts, Image for anything else. Falls back to the press's first
     * enabled dependent genre, or null when the press has none.
     * OMP only serves an HTML file's dependent files when their genre is a dependent one.
     */
    public static function getCachedDependentGenreId(int $pressId, string $filename): ?int
    {
        if (!isset(static::$dependentGenreIds[$pressId])) {
            $genreDao = DAORegistry::getDAO('GenreDAO'); /** @var GenreDAO $genreDao */
            $genres = $genreDao->getByDependenceAndContextId(true, $pressId);
            static::$dependentGenreIds[$pressId] = [];
            while ($genre = $genres->next()) {
                static::$dependentGenreIds[$pressId][$genre->getKey()] = $genre->getId();
            }
        }

        $genreIds = static::$dependentGenreIds[$pressId];
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $genreKey = in_array($extension, self::STYLE_EXTENSIONS, true) ? 'STYLE' : 'IMAGE';

        return $genreIds[$genreKey] ?? (reset($genreIds) ?: null);
    }

    /** Retrieves the first enabled supplementary genre of the press, or null when it has none. */
    public static function getCachedSupplementaryGenreId(int $pressId): ?int
    {
        if (!array_key_exists($pressId, static::$supplementaryGenreIds)) {
            $genreDao = DAORegistry::getDAO('GenreDAO'); /** @var GenreDAO $genreDao */
            static::$supplementaryGenreIds[$pressId] = $genreDao->getBySupplementaryAndContextId(true, $pressId)->next()?->getId();
        }

        return static::$supplementaryGenreIds[$pressId];
    }

    /**
     * Retrieves all existing DOIs for a given press from the database.
     * Results are cached statically per press ID.
     *
     * @return array<string,bool> Associative map keyed by normalized DOI
     */
    public static function getExistingDois(int $pressId): array
    {
        if (isset(static::$existingDoisByPress[$pressId])) {
            return static::$existingDoisByPress[$pressId];
        }

        $dois = DB::table('dois')
            ->where('context_id', $pressId)
            ->whereNotNull('doi')
            ->distinct()
            ->pluck('doi');

        $doiMap = [];
        foreach ($dois as $rawDoi) {
            $normalized = InvalidRowValidations::normalizeVorDoi($rawDoi);
            if ($normalized !== null) {
                $doiMap[$normalized] = true;
            }
        }

        return static::$existingDoisByPress[$pressId] = $doiMap;
    }

    /**
     * Retrieves a cached Chapter of a publication by its title in a given locale.
     * Returns null if no chapter of that publication has that title in that locale.
     */
    public static function getCachedChapter(string $chapterTitle, string $locale, int $publicationId): ?Chapter
    {
        $cacheKey = "{$publicationId}_{$chapterTitle}_{$locale}";

        if (isset(static::$chapters[$cacheKey])) {
            return static::$chapters[$cacheKey];
        }

        $chapters = CachedDaos::getChapterDao()->getByPublicationId($publicationId)->toArray();

        foreach ($chapters as $chapter) {
            if ($chapter->getData('title', $locale) === $chapterTitle) {
                return static::$chapters[$cacheKey] = $chapter;
            }
        }

        return null;
    }

    /** Stores a Chapter in the cache so subsequent rows reuse it without a database scan. */
    public static function cacheChapter(Chapter $chapter, string $chapterTitle, string $locale, int $publicationId): void
    {
        static::$chapters["{$publicationId}_{$chapterTitle}_{$locale}"] = $chapter;
    }

    /** Retrieves a cached Press by its path. Returns null if not found. */
    public static function getCachedPress(string $pressPath): ?Press
    {
        $pressDao = CachedDaos::getPressDao();
        return self::$presses[$pressPath] ?? self::$presses[$pressPath] = $pressDao->getByPath($pressPath);
    }

    /**
     * Paths of the press's series, lower-cased (paths are unique per press).
     *
     * @return string[]
     */
    public static function getSectionPaths(int $contextId): array
    {
        return array_values(array_filter(array_map(
            fn (Section $section) => mb_strtolower(trim((string) $section->getPath())),
            static::getSectionsForContext($contextId)
        )));
    }

    /** Retrieves a cached userGroup ID by contextId. Returns null if not found. */
    public static function getCachedAuthorUserGroupId(string $contextPath, int $contextId): ?int
    {
        return static::$userGroupIds[$contextPath] ??= Repo::userGroup()->getByRoleIds([Role::ROLE_ID_AUTHOR], $contextId)->first()?->getId();
    }

    /** Retrieves a cached User by email. Returns null if not found. */
    public static function getCachedUserByEmail(string $email): ?User
    {
        if (!isset(static::$users[$email])) {
            $user = Repo::user()->getByEmail($email);

            if (!is_null($user)) {
                static::$users[$user->getUsername()] = $user;
            }

            static::$users[$email] = $user;
        }

        return static::$users[$email];
    }

    /** Retrieves a cached User by username. Returns null if not found. */
    public static function getCachedUserByUsername(string $username, bool $allowDisabled = false): ?User
    {
        if (!isset(static::$users[$username])) {
            $user = Repo::user()->getByUsername($username, $allowDisabled);

            if ($user) {
                static::$users[$user->getEmail()] = $user;
            }

            static::$users[$username] = $user;
        }

        return static::$users[$username];
    }

    /**
     * Retrieves the cached user groups of a context, keyed by ID.
     *
     * @return UserGroup[]
     */
    public static function getCachedUserGroupsByContextId(int $contextId): array
    {
        if (isset(static::$userGroups[$contextId])) {
            return static::$userGroups[$contextId];
        }

        $userGroups = [];
        $userGroupsCollection = Repo::userGroup()->getCollector()
            ->filterByContextIds([$contextId])
            ->getMany();

        foreach ($userGroupsCollection as $userGroup) {
            $userGroups[$userGroup->getId()] = $userGroup;
        }

        return static::$userGroups[$contextId] = $userGroups;
    }

    /** Retrieves a cached UserGroup by name and contextId. Returns null if not found. */
    public static function getCachedUserGroupByName(string $name, int $contextId, string $locale): ?UserGroup
    {
        $userGroups = static::getCachedUserGroupsByContextId($contextId);

        foreach ($userGroups as $userGroup) {
            if (mb_strtolower((string) $userGroup->getName($locale)) === mb_strtolower($name)) {
                return $userGroup;
            }
        }

        return null;
    }

    /** Retrieves a cached genre ID by genreName and contextId. Returns null if not found. */
    public static function getCachedGenreId(string $genreName, int $contextId): ?int
    {
        $genreDao = DAORegistry::getDAO('GenreDAO'); /** @var GenreDAO $genreDao */
        return static::$genreIds[$contextId][$genreName] ??= $genreDao->getByKey($genreName, $contextId)?->getId();
    }

    /** Retrieves a cached Category by categoryName and contextId. Returns null if not found. */
    public static function getCachedCategory(string $categoryName, int $contextId): ?Category
    {
        if (isset(static::$categories[$contextId][$categoryName])) {
            return static::$categories[$contextId][$categoryName];
        }

        $categories = Repo::category()->getCollector()
            ->filterByContextIds([$contextId])
            ->getMany();

        foreach ($categories as $category) {
            if ($category->getPath() === $categoryName) {
                return static::$categories[$contextId][$categoryName] = $category;
            }
        }

        return null;
    }

    /**
     * Retrieves a Section of the context matching the fields the CSV row provides.
     * A row may carry the title, the abbreviation or both; whichever it carries has to match.
     * When more than one section matches, the one with the lowest ID wins.
     */
    public static function getCachedSection(string $sectionTitle, string $sectionAbbrev, string $locale, int $contextId): ?Section
    {
        $sectionTitle = static::normalizeSectionTitle($sectionTitle);
        $sectionAbbrev = static::normalizeSectionAbbrev($sectionAbbrev);

        if ($sectionTitle === '' && $sectionAbbrev === '') {
            return null;
        }

        foreach (static::getSectionsForContext($contextId) as $section) {
            $titleMatches = $sectionTitle === '' || static::normalizeSectionTitle($section->getTitle($locale)) === $sectionTitle;
            $abbrevMatches = $sectionAbbrev === '' || static::normalizeSectionAbbrev($section->getPath()) === $sectionAbbrev;

            if ($titleMatches && $abbrevMatches) {
                return $section;
            }
        }

        return null;
    }

    public static function getCachedSectionById(int $baseSectionId, int $contextId, string $locale): ?Section
    {
        // Cache by ID first to avoid redundant lookups
        if (isset(static::$sections["sectionId_{$baseSectionId}"])) {
            return static::$sections["sectionId_{$baseSectionId}"];
        }

        $section = Repo::section()->get($baseSectionId, $contextId);
        if (!$section) {
            return null;
        }

        static::indexSection($section, $contextId);

        return $section;
    }

    /** Makes a Section reachable by the lookups without hitting the database again. */
    public static function indexSection(Section $section, int $contextId): void
    {
        static::$sections["sectionId_{$section->getId()}"] = $section;

        // Only extend an already loaded list: a list loaded later reads the section from the database anyway.
        if (isset(static::$sectionsByContext[$contextId])) {
            static::$sectionsByContext[$contextId][$section->getId()] = $section;
            ksort(static::$sectionsByContext[$contextId]);
        }
    }

    /**
     * Every section of the context, keyed and ordered by ID. Read from the database once per context.
     *
     * @return array<int,Section>
     */
    protected static function getSectionsForContext(int $contextId): array
    {
        if (isset(static::$sectionsByContext[$contextId])) {
            return static::$sectionsByContext[$contextId];
        }

        $sections = Repo::section()->getCollector()
            ->filterByContextIds([$contextId])
            ->getMany();

        static::$sectionsByContext[$contextId] = [];

        foreach ($sections as $section) {
            static::$sections["sectionId_{$section->getId()}"] = $section;
            static::$sectionsByContext[$contextId][$section->getId()] = $section;
        }

        ksort(static::$sectionsByContext[$contextId]);

        return static::$sectionsByContext[$contextId];
    }

    /** Titles are compared as stored, minus the surrounding whitespace the CSV may carry. */
    private static function normalizeSectionTitle(string|array|null $sectionTitle): string
    {
        return is_string($sectionTitle) ? trim($sectionTitle) : '';
    }

    /** Abbreviations are stored uppercased, so comparisons uppercase both sides. */
    private static function normalizeSectionAbbrev(string|array|null $sectionAbbrev): string
    {
        return is_string($sectionAbbrev) ? mb_strtoupper(trim($sectionAbbrev)) : '';
    }
}
