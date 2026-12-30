<?php

/**
 * @file plugins/importexport/csv/classes/processors/AuthorMatcher.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class AuthorMatcher
 *
 * @ingroup plugins_importexport_csv
 *
 * @brief Finds the authors of a publication among those of another version of it
 */

namespace APP\plugins\importexport\csv\classes\processors;

use APP\author\Author;
use APP\facades\Repo;
use APP\publication\Publication;

class AuthorMatcher
{
    /**
     * Pairs the authors by email and by full name in some locale. The name counts because authors
     * without an email of their own share the press contact's.
     *
     * @return array<int,int> Author IDs of $newPublication keyed by the matching author ID of $basePublication
     */
    public static function match(Publication $basePublication, Publication $newPublication): array
    {
        $newAuthors = static::getAuthors($newPublication);

        $authorIds = [];
        foreach (static::getAuthors($basePublication) as $baseAuthor) {
            $matches = array_filter($newAuthors, fn (Author $newAuthor) => static::isSamePerson($baseAuthor, $newAuthor));
            if (!$matches) {
                continue;
            }

            $matchKey = array_key_first($matches);
            $authorIds[$baseAuthor->getId()] = $newAuthors[$matchKey]->getId();
            unset($newAuthors[$matchKey]);
        }

        return $authorIds;
    }

    /** @return Author[] */
    public static function getAuthors(Publication $publication): array
    {
        return Repo::author()->getCollector()->filterByPublicationIds([$publication->getId()])->getMany()->all();
    }

    private static function isSamePerson(Author $author, Author $otherAuthor): bool
    {
        return strcasecmp((string) $author->getEmail(), (string) $otherAuthor->getEmail()) === 0
            && array_intersect(static::fullNames($author), static::fullNames($otherAuthor)) !== [];
    }

    /** @return string[] Lower-cased full name in each locale */
    private static function fullNames(Author $author): array
    {
        $familyNames = (array) $author->getFamilyName(null);

        $names = [];
        foreach ((array) $author->getGivenName(null) as $locale => $givenName) {
            $names[] = mb_strtolower($givenName . "\n" . ($familyNames[$locale] ?? ''));
        }

        return $names;
    }
}
