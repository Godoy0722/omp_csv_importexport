<?php

/**
 * @file plugins/importexport/csv/tests/Fixtures/MockFactory.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class MockFactory
 *
 * @brief Factory class for creating mock objects used in the CSV import plugin tests
 */

namespace APP\plugins\importexport\csv\tests\Fixtures;

use APP\publication\Publication;
use PKP\context\Context;
use APP\submission\Submission;
use Illuminate\Support\Collection;
use Mockery;
use Mockery\MockInterface;
use PKP\user\User;

class MockFactory
{
    /**
     * Create a mock User with fluent interface
     */
    public static function user(): UserBuilder
    {
        return new UserBuilder();
    }

    /**
     * Create a mock Context with fluent interface
     */
    public static function context(): ContextBuilder
    {
        return new ContextBuilder();
    }

    /**
     * Create a mock Publication with fluent interface
     */
    public static function publication(): PublicationBuilder
    {
        return new PublicationBuilder();
    }
}

/**
 * Builder for User mock objects
 */
class UserBuilder
{
    private array $data = [
        'id' => 1,
        'username' => 'testuser',
        'email' => 'test@example.com',
        'givenName' => 'Test',
        'familyName' => 'User',
        'locale' => 'en',
    ];

    public function withId(int $id): self
    {
        $this->data['id'] = $id;
        return $this;
    }

    public function withUsername(string $username): self
    {
        $this->data['username'] = $username;
        return $this;
    }

    public function withEmail(string $email): self
    {
        $this->data['email'] = $email;
        return $this;
    }

    public function withGivenName(string $givenName): self
    {
        $this->data['givenName'] = $givenName;
        return $this;
    }

    public function withFamilyName(string $familyName): self
    {
        $this->data['familyName'] = $familyName;
        return $this;
    }

    public function withLocale(string $locale): self
    {
        $this->data['locale'] = $locale;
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

    public function withOrcid(string $orcid): self
    {
        $this->data['orcid'] = $orcid;
        return $this;
    }

    public function build(): User
    {
        $user = new User();
        $user->setId($this->data['id']);
        $user->setUsername($this->data['username']);
        $user->setEmail($this->data['email']);
        $user->setGivenName($this->data['givenName'], $this->data['locale']);
        $user->setFamilyName($this->data['familyName'], $this->data['locale']);

        if (isset($this->data['affiliation'])) {
            $user->setAffiliation($this->data['affiliation'], $this->data['locale']);
        }
        if (isset($this->data['country'])) {
            $user->setCountry($this->data['country']);
        }
        if (isset($this->data['orcid'])) {
            $user->setOrcid($this->data['orcid']);
        }

        return $user;
    }
}

/**
 * Builder for Context mock objects
 */
class ContextBuilder
{
    private array $data = [
        'id' => 1,
        'path' => 'testcontext',
        'name' => 'Test Context',
        'locale' => 'en',
        'supportedLocales' => ['en'],
        'primaryLocale' => 'en',
        'contactEmail' => 'contact@example.com',
        'contactName' => 'Test Admin',
    ];

    public function withId(int $id): self
    {
        $this->data['id'] = $id;
        return $this;
    }

    public function withPath(string $path): self
    {
        $this->data['path'] = $path;
        return $this;
    }

    public function withLocale(string $locale): self
    {
        $this->data['locale'] = $locale;
        return $this;
    }

    public function withContactEmail(string $email): self
    {
        $this->data['contactEmail'] = $email;
        return $this;
    }

    public function build(): MockInterface
    {
        $context = Mockery::mock(Context::class)->makePartial();

        $context->shouldReceive('getId')->andReturn($this->data['id']);
        $context->shouldReceive('getSupportedSubmissionLocales')
            ->andReturn($this->data['supportedLocales']);
        $context->shouldReceive('getPrimaryLocale')
            ->andReturn($this->data['primaryLocale']);
        $context->shouldReceive('getContactEmail')
            ->andReturn($this->data['contactEmail']);
        $context->shouldReceive('getData')
            ->with('contactEmail')
            ->andReturn($this->data['contactEmail']);
        $context->shouldReceive('getData')
            ->with('contactName')
            ->andReturn($this->data['contactName']);

        return $context;
    }
}

/**
 * Builder for Publication mock objects
 */
class PublicationBuilder
{
    private array $data = [
        'id' => 1,
        'submissionId' => 1,
        'status' => Submission::STATUS_PUBLISHED,
        'version' => 1,
        'locale' => 'en',
    ];

    public function withId(int $id): self
    {
        $this->data['id'] = $id;
        return $this;
    }

    public function withAuthors(array|Collection $authors): self
    {
        $this->data['authors'] = $authors instanceof Collection ? $authors : collect($authors);
        return $this;
    }

    public function withKeywords(array $keywords): self
    {
        $this->data['keywords'] = $keywords;
        return $this;
    }

    public function withSubjects(array $subjects): self
    {
        $this->data['subjects'] = $subjects;
        return $this;
    }

    public function withLocale(string $locale): self
    {
        $this->data['locale'] = $locale;
        return $this;
    }

    public function build(): Publication
    {
        $publication = new Publication();
        $publication->setId($this->data['id']);
        $publication->setData('submissionId', $this->data['submissionId']);
        $publication->setData('status', $this->data['status']);
        $publication->setData('version', $this->data['version']);
        $publication->setData('locale', $this->data['locale']);

        if (isset($this->data['title'])) {
            $publication->setData('title', $this->data['title'], $this->data['titleLocale'] ?? 'en');
        }
        if (isset($this->data['abstract'])) {
            $publication->setData('abstract', $this->data['abstract'], $this->data['abstractLocale'] ?? 'en');
        }
        if (isset($this->data['datePublished'])) {
            $publication->setData('datePublished', $this->data['datePublished']);
        }
        if (isset($this->data['sectionId'])) {
            $publication->setData('sectionId', $this->data['sectionId']);
        }
        if (isset($this->data['authors'])) {
            $publication->setData('authors', $this->data['authors']);
        }
        if (isset($this->data['keywords'])) {
            $publication->setData('keywords', $this->data['keywords']);
        }
        if (isset($this->data['subjects'])) {
            $publication->setData('subjects', $this->data['subjects']);
        }
        if (isset($this->data['supportingAgencies'])) {
            $publication->setData('supportingAgencies', $this->data['supportingAgencies']);
        }
        if (isset($this->data['primaryContactId'])) {
            $publication->setData('primaryContactId', $this->data['primaryContactId']);
        }
        if (isset($this->data['contextId'])) {
            $publication->setData('contextId', $this->data['contextId']);
        }

        return $publication;
    }
}
