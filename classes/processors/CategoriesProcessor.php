<?php

/**
 * @file plugins/importexport/csv/classes/processors/CategoriesProcessor.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CategoriesProcessor
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Processes the categories data into the database.
 */

namespace APP\plugins\importexport\csv\classes\processors;

use APP\facades\Repo;
use APP\plugins\importexport\csv\classes\cachedAttributes\CachedEntities;
use APP\publication\Publication;
use PKP\category\Category;

class CategoriesProcessor
{
    public static function process(string $categories, string $locale, int $contextId, int $publicationId): void
    {
        if (empty(trim($categories))) {
            return;
        }

        $categoriesArray = array_map('trim', explode(';', $categories));
        $publicationCategories = [];

        foreach ($categoriesArray as $categoryPath) {
            if (empty($categoryPath)) {
                continue;
            }

            $lowerCategoryPath = mb_strtolower($categoryPath);
            $category = CachedEntities::getCachedCategory($lowerCategoryPath, $contextId);

            if (!is_null($category)) {
                $publicationCategories[] = $category->getId();
                continue;
            }

            $publicationCategories[] = Repo::category()->add(static::createNewCategory($contextId, $categoryPath, $locale));
        }

        if (!empty($publicationCategories)) {
            static::assignCategories($publicationId, $publicationCategories);
        }
    }

    /**
     * Process categories for a versioned publication
     * Clears existing categories and adds new ones from CSV data or clones from base publication
     */
    public static function processForVersion(
        string $categories,
        string $locale,
        int $contextId,
        int $publicationId,
        ?Publication $basePublication = null
    ): void {
        Repo::category()->dao->deletePublicationAssignments($publicationId);

        if (empty(trim($categories)) && !is_null($basePublication)) {
            $categoryIds = static::getCategoryIds($basePublication->getId());
            if (!empty($categoryIds)) {
                static::assignCategories($publicationId, $categoryIds);
                return;
            }
        }

        static::process($categories, $locale, $contextId, $publicationId);
    }

    /**
     * Process categories for multi-locale import
     * This handles adding locale-specific data to existing categories
     */
    public static function processMultiLocale(string $categories, string $locale, int $contextId, int $publicationId): void
    {
        if (empty(trim($categories))) {
            return;
        }

        $categoriesArray = array_map('trim', explode(';', $categories));

        foreach ($categoriesArray as $categoryPath) {
            if (empty($categoryPath)) {
                continue;
            }

            $lowerCategoryPath = mb_strtolower($categoryPath);
            $category = CachedEntities::getCachedCategory($lowerCategoryPath, $contextId);

            if (!is_null($category)) {
                if ($category->getLocalizedData('title', $locale) !== $categoryPath) {
                    $category->setTitle($categoryPath, $locale);
                    Repo::category()->dao->update($category);
                }

                continue;
            }

            $categoryId = Repo::category()->add(static::createNewCategory($contextId, $categoryPath, $locale));
            static::assignCategories($publicationId, [...static::getCategoryIds($publicationId), $categoryId]);
        }
    }

    /** @return int[] */
    private static function getCategoryIds(int $publicationId): array
    {
        return Repo::category()->getCollector()
            ->filterByPublicationIds([$publicationId])
            ->getIds()
            ->all();
    }

    /** Replaces the categories of the publication. Reload the publication before saving it: a save writes its own list back. */
    private static function assignCategories(int $publicationId, array $categoryIds): void
    {
        Repo::category()->dao->deletePublicationAssignments($publicationId);
        foreach (array_unique($categoryIds) as $categoryId) {
            Repo::category()->dao->insertPublicationAssignment($categoryId, $publicationId);
        }
    }

    private static function createNewCategory(int $contextId, string $categoryPath, string $locale): Category
    {
        $category = Repo::category()->newDataObject();
        $category->setContextId($contextId);
        $category->setTitle($categoryPath, $locale);
        $category->setParentId(null);
        $category->setSequence(REALLY_BIG_NUMBER);
        $category->setPath(mb_strtolower($categoryPath));

        return $category;
    }
}
