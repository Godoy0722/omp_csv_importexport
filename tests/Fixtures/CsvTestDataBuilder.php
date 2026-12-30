<?php

/**
 * @file plugins/importexport/csv/tests/Fixtures/CsvTestDataBuilder.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class CsvTestDataBuilder
 *
 * @brief Builder class for creating test CSV data for the tests
 */

namespace APP\plugins\importexport\csv\tests\Fixtures;

class CsvTestDataBuilder
{
    /**
     * Build a submission data row with fluent interface
     */
    public static function submission(): SubmissionDataBuilder
    {
        return new SubmissionDataBuilder();
    }

    /**
     * Build a user data row with fluent interface
     */
    public static function user(): UserDataBuilder
    {
        return new UserDataBuilder();
    }
}

/**
 * Builder for submission data rows
 */
class SubmissionDataBuilder
{
    public const SUBMISSION_HEADERS = [
        'contextPath', 'locale', 'versionIdentifier', 'version',
        'prefix', 'title', 'subtitle', 'abstract',
        'authors', 'keywords', 'subjects', 'coverage', 'categories', 'doi',
        'coverImageFilename', 'coverImageAltText', 'galleyFilenames', 'galleyLabels',
        'galleyViews', 'suppFilenames', 'suppLabels', 'suppDescriptions',
        'sectionTitle', 'sectionAbbrev', 'datePublished', 'dateSubmitted',
        'copyrightYear', 'copyrightHolder', 'licenseUrl', 'references',
        'vorDoi', 'supportingAgencies', 'username', 'funders', 'views',
    ];

    private array $data;

    public function __construct()
    {
        $this->data = array_fill_keys(self::SUBMISSION_HEADERS, '');
    }

    public function withContextPath(string $contextPath): self
    {
        $this->data['contextPath'] = $contextPath;
        return $this;
    }

    public function withLocale(string $locale): self
    {
        $this->data['locale'] = $locale;
        return $this;
    }

    public function withAuthors(string $authors): self
    {
        $this->data['authors'] = $authors;
        return $this;
    }

    public function withKeywords(string $keywords): self
    {
        $this->data['keywords'] = $keywords;
        return $this;
    }

    public function withSubjects(string $subjects): self
    {
        $this->data['subjects'] = $subjects;
        return $this;
    }

    public function withCategories(string $categories): self
    {
        $this->data['categories'] = $categories;
        return $this;
    }

    public function withUsername(string $username): self
    {
        $this->data['username'] = $username;
        return $this;
    }

    /**
     * Build as object (like the command processes data)
     */
    public function buildObject(): object
    {
        return (object) $this->data;
    }

    /**
     * Get as associative array with keys
     */
    public function getData(): array
    {
        return $this->data;
    }
}

/**
 * Builder for user data rows
 */
class UserDataBuilder
{
    public const USER_HEADERS = [
        'contextPath', 'firstname', 'lastname', 'email', 'affiliation',
        'country', 'username', 'tempPassword', 'roles', 'reviewInterests', 'orcid',
    ];

    private array $data;

    public function __construct()
    {
        $this->data = array_fill_keys(self::USER_HEADERS, '');
    }

    public function withContextPath(string $contextPath): self
    {
        $this->data['contextPath'] = $contextPath;
        return $this;
    }

    public function withFirstname(string $firstname): self
    {
        $this->data['firstname'] = $firstname;
        return $this;
    }

    public function withLastname(string $lastname): self
    {
        $this->data['lastname'] = $lastname;
        return $this;
    }

    public function withEmail(string $email): self
    {
        $this->data['email'] = $email;
        return $this;
    }

    public function withAffiliation(string $affiliation): self
    {
        $this->data['affiliation'] = $affiliation;
        return $this;
    }

    public function withCountry(string $country): self
    {
        $this->data['country'] = $country;
        return $this;
    }

    public function withUsername(string $username): self
    {
        $this->data['username'] = $username;
        return $this;
    }

    public function withPassword(string $password): self
    {
        $this->data['tempPassword'] = $password;
        return $this;
    }

    public function withRoles(string $roles): self
    {
        $this->data['roles'] = $roles;
        return $this;
    }

    public function withReviewInterests(string $interests): self
    {
        $this->data['reviewInterests'] = $interests;
        return $this;
    }

    public function withOrcid(string $orcid): self
    {
        $this->data['orcid'] = $orcid;
        return $this;
    }

    /**
     * Build as object (like the command processes data)
     */
    public function buildObject(): object
    {
        return (object) $this->data;
    }

    /**
     * Get as associative array with keys
     */
    public function getData(): array
    {
        return $this->data;
    }
}
