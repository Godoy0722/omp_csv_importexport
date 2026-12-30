<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Processors/AuthorsProcessorTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class AuthorsProcessorTest
 *
 * @brief Tests for AuthorsProcessor class - testing ORCID normalization and parsing logic
 */

namespace APP\plugins\importexport\csv\tests\Unit\Processors;

use APP\author\Author;
use APP\plugins\importexport\csv\classes\handlers\OrcidHandler;
use APP\plugins\importexport\csv\classes\processors\AuthorsProcessor;
use APP\plugins\importexport\csv\tests\BaseTestCase;
use APP\plugins\importexport\csv\tests\Fixtures\CsvTestDataBuilder;
use APP\plugins\importexport\csv\tests\Fixtures\MockFactory;
use APP\publication\Publication;
use ReflectionClass;

/**
 * @covers \APP\plugins\importexport\csv\classes\processors\AuthorsProcessor
 */
class AuthorsProcessorTest extends BaseTestCase
{
    /**
     * @dataProvider validOrcidProvider
     */
    public function testNormalizeOrcidWithValidFormats(string $input, string $expected): void
    {
        $result = OrcidHandler::normalize($input);

        $this->assertEquals($expected, $result);
    }

    public static function validOrcidProvider(): array
    {
        return [
            'Full HTTPS URL' => [
                'https://orcid.org/0000-0002-1825-0097',
                'https://orcid.org/0000-0002-1825-0097'
            ],
            'Dashed format' => [
                '0000-0002-1825-0097',
                'https://orcid.org/0000-0002-1825-0097'
            ],
            'Numeric format (16 digits)' => [
                '0000000218250097',
                'https://orcid.org/0000-0002-1825-0097'
            ],
        ];
    }

    /**
     * @dataProvider invalidOrcidProvider
     */
    public function testNormalizeOrcidWithInvalidFormats(?string $input): void
    {
        $result = OrcidHandler::normalize($input);

        $this->assertNull($result);
    }

    public static function invalidOrcidProvider(): array
    {
        return [
            'Empty string' => [''],
            'Null' => [null],
            'Too short' => ['0000-0002-1825'],
            'Too long' => ['0000-0002-1825-00971'],
            'Invalid characters' => ['0000-0002-182A-0097'],
            'Random text' => ['invalid-orcid'],
        ];
    }

    public function testNormalizeOrcidWithWhitespace(): void
    {
        $result = OrcidHandler::normalize('  0000-0002-1825-0097  ');
        $this->assertEquals('https://orcid.org/0000-0002-1825-0097', $result);
    }

    public function testNormalizeOrcidPreservesXChecksum(): void
    {
        $result = OrcidHandler::normalize('0000-0002-1694-233X');
        $this->assertEquals('https://orcid.org/0000-0002-1694-233X', $result);
    }

    public function testAuthorStringParsingLogic(): void
    {
        $authorString = 'John,Doe,john@example.com,0000-0002-1825-0097,MIT';
        $authorParts = array_map('trim', explode(',', $authorString));

        $this->assertEquals('John', $authorParts[0]);
        $this->assertEquals('Doe', $authorParts[1]);
        $this->assertEquals('john@example.com', $authorParts[2]);
        $this->assertEquals('0000-0002-1825-0097', $authorParts[3]);
        $this->assertEquals('MIT', $authorParts[4]);
    }

    public function testMultipleAuthorStringParsing(): void
    {
        $authorsString = 'John,Doe,john@example.com,,MIT;Jane,Smith,jane@example.com,0000-0002-1825-0097,Harvard';
        $authors = array_map('trim', explode(';', $authorsString));

        $this->assertCount(2, $authors);
        $this->assertEquals('John,Doe,john@example.com,,MIT', $authors[0]);
        $this->assertEquals('Jane,Smith,jane@example.com,0000-0002-1825-0097,Harvard', $authors[1]);
    }

    public function testAuthorWithMissingEmailField(): void
    {
        $authorString = 'John,Doe,,,MIT';
        $authorParts = array_map('trim', explode(',', $authorString));

        $this->assertEquals('John', $authorParts[0]);
        $this->assertEquals('Doe', $authorParts[1]);
        $this->assertEquals('', $authorParts[2]); // Empty email
        $this->assertEquals('', $authorParts[3]); // Empty ORCID
        $this->assertEquals('MIT', $authorParts[4]);
    }

    public function testAuthorWithSpecialCharactersInName(): void
    {
        $authorString = 'José María,García López,jose@example.com,,Universidad';
        $authorParts = array_map('trim', explode(',', $authorString));

        $this->assertEquals('José María', $authorParts[0]);
        $this->assertEquals('García López', $authorParts[1]);
    }

    public function testAuthorWithUnicodeCharacters(): void
    {
        $authorString = '田中,太郎,tanaka@example.com,,東京大学';
        $authorParts = array_map('trim', explode(',', $authorString));

        $this->assertEquals('田中', $authorParts[0]);
        $this->assertEquals('太郎', $authorParts[1]);
        $this->assertEquals('東京大学', $authorParts[4]);
    }

    public function testEmptyAuthorsString(): void
    {
        $data = (object)['authors' => ''];
        $this->assertTrue(empty($data->authors));
    }

    public function testAuthorsStringWithOnlyWhitespace(): void
    {
        $authorsString = '   ';
        $authors = array_map('trim', explode(';', $authorsString));

        $this->assertCount(1, $authors);
        $this->assertEquals('', $authors[0]);
    }

    public function testAuthorDataFromCsvBuilder(): void
    {
        $data = CsvTestDataBuilder::submission()
            ->withAuthors('John,Doe,john@example.com,0000-0002-1825-0097,MIT')
            ->withLocale('en')
            ->buildObject();

        $this->assertEquals('John,Doe,john@example.com,0000-0002-1825-0097,MIT', $data->authors);
        $this->assertEquals('en', $data->locale);
    }

    public function testMultipleAuthorsFromCsvBuilder(): void
    {
        $data = CsvTestDataBuilder::submission()
            ->withAuthors('John,Doe,john@example.com,,MIT;Jane,Smith,jane@example.com,,Harvard')
            ->buildObject();

        $authors = explode(';', $data->authors);
        $this->assertCount(2, $authors);
    }

    public function testAffiliationParsing(): void
    {
        $authorString = 'John,Doe,john@example.com,,Massachusetts Institute of Technology';
        $authorParts = array_map('trim', explode(',', $authorString));

        $this->assertEquals('Massachusetts Institute of Technology', $authorParts[4]);
    }

    public function testEmptyAffiliation(): void
    {
        $authorString = 'John,Doe,john@example.com,,';
        $authorParts = array_map('trim', explode(',', $authorString));

        // With trailing comma, we might have 5 or 6 parts depending on parsing
        $affiliation = $authorParts[4] ?? '';
        $this->assertEquals('', $affiliation);
    }

    public function testAffiliationWithSpecialCharacters(): void
    {
        $authorString = 'John,Doe,john@example.com,,Universität München & TU Berlin';
        $authorParts = array_map('trim', explode(',', $authorString));

        $this->assertEquals('Universität München & TU Berlin', $authorParts[4]);
    }

    public function testContactEmailFallbackLogic(): void
    {
        $authorEmail = '';
        $contactEmail = 'contact@example.com';

        $emailToUse = empty($authorEmail) ? $contactEmail : $authorEmail;

        $this->assertEquals($contactEmail, $emailToUse);
    }

    public function testAuthorEmailOverridesContactEmail(): void
    {
        $authorEmail = 'author@example.com';
        $contactEmail = 'contact@example.com';

        $emailToUse = empty($authorEmail) ? $contactEmail : $authorEmail;

        $this->assertEquals($authorEmail, $emailToUse);
    }

    public function testFirstAuthorIsPrimary(): void
    {
        $authorsString = 'John,Doe,john@example.com,,MIT;Jane,Smith,jane@example.com,,Harvard';
        $authors = array_map('trim', explode(';', $authorsString));

        $this->assertEquals(0, array_key_first($authors));
    }

    /**
     * Helper to get access to private parseAuthorString method
     */
    private function getParseAuthorStringMethod(): \ReflectionMethod
    {
        $reflection = new ReflectionClass(AuthorsProcessor::class);
        $method = $reflection->getMethod('parseAuthorString');
        $method->setAccessible(true);
        return $method;
    }

    /**
     * Helper to get access to private updateAuthorFromCsv method
     */
    private function getUpdateAuthorFromCsvMethod(): \ReflectionMethod
    {
        $reflection = new ReflectionClass(AuthorsProcessor::class);
        $method = $reflection->getMethod('updateAuthorFromCsv');
        $method->setAccessible(true);
        return $method;
    }

    public function testParseAuthorStringWithAllFields(): void
    {
        $method = $this->getParseAuthorStringMethod();
        $result = $method->invoke(null, 'John,Doe,john@example.com,0000-0002-1825-0097,MIT', 'contact@example.com');

        $this->assertEquals('John', $result[0]);
        $this->assertEquals('Doe', $result[1]);
        $this->assertEquals('john@example.com', $result[2]);
        $this->assertEquals('0000-0002-1825-0097', $result[3]);
        $this->assertEquals('MIT', $result[4]);
    }

    public function testParseAuthorStringFallsBackToContactEmail(): void
    {
        $method = $this->getParseAuthorStringMethod();
        $result = $method->invoke(null, 'John,Doe,,,MIT', 'contact@example.com');

        $this->assertEquals('contact@example.com', $result[2]);
    }

    public function testParseAuthorStringWithMinimalData(): void
    {
        $method = $this->getParseAuthorStringMethod();
        $result = $method->invoke(null, 'John,Doe', 'fallback@example.com');

        $this->assertEquals('John', $result[0]);
        $this->assertEquals('Doe', $result[1]);
        $this->assertEquals('fallback@example.com', $result[2]);
        $this->assertEquals('', $result[3]);
        $this->assertEquals('', $result[4]);
    }

    public function testParseAuthorStringKeepsCommasInsideQuotedFields(): void
    {
        $result = AuthorsProcessor::parseAuthorString(
            'Maria,Santos,maria.santos@cs.ulisboa.pt,,"Technical University of Lisbon, Department of Computer Science","Studies forecasting, including LSTM models."',
            'contact@example.com'
        );

        $this->assertSame('Maria', $result[0]);
        $this->assertSame('Santos', $result[1]);
        $this->assertSame('maria.santos@cs.ulisboa.pt', $result[2]);
        $this->assertSame('', $result[3]);
        $this->assertSame('Technical University of Lisbon, Department of Computer Science', $result[4]);
        $this->assertSame('Studies forecasting, including LSTM models.', $result[5]);
    }

    public function testParseAuthorStringDoesNotMergeUnquotedCommasIntoBiography(): void
    {
        $result = AuthorsProcessor::parseAuthorString(
            'Alex Q.,Rivera,alex.rivera@example.edu,,Northwind Herbarium, Example University branch, P.O. Box 1000, 1000 AA Sample City, Exampleland',
            'contact@example.com'
        );

        $this->assertSame('Northwind Herbarium', $result[4]);
        $this->assertSame('Example University branch', $result[5]);
    }

    public function testSplitAuthorEntriesKeepsSemicolonInsideQuotedFields(): void
    {
        $entries = AuthorsProcessor::splitAuthorEntries(
            'Maria,Santos,maria@x.pt,,,"Bio; more";Robert,Chen,rob@x.pt'
        );

        $this->assertSame([
            'Maria,Santos,maria@x.pt,,,"Bio; more"',
            'Robert,Chen,rob@x.pt',
        ], $entries);
    }

    public function testUpdateAuthorFromCsvSetsNames(): void
    {
        $method = $this->getUpdateAuthorFromCsvMethod();
        $author = new Author();

        $method->invoke(null, $author, 'John', 'Doe', '', '', '', 'en', false);

        $this->assertEquals('John', $author->getGivenName('en'));
        $this->assertEquals('Doe', $author->getFamilyName('en'));
    }

    public function testUpdateAuthorFromCsvSkipsEmptyNamesForExistingAuthor(): void
    {
        $method = $this->getUpdateAuthorFromCsvMethod();
        $author = new Author();
        $author->setGivenName('Existing', 'en');
        $author->setFamilyName('Author', 'en');

        $method->invoke(null, $author, '', '', '', '', '', 'en', true);

        $this->assertEquals('Existing', $author->getGivenName('en'));
        $this->assertEquals('Author', $author->getFamilyName('en'));
    }

    public function testUpdateAuthorFromCsvSetsOrcidWhenValid(): void
    {
        $method = $this->getUpdateAuthorFromCsvMethod();
        $author = new Author();

        $method->invoke(null, $author, 'John', 'Doe', '0000-0002-1825-0097', '', '', 'en', false);

        $this->assertEquals('https://orcid.org/0000-0002-1825-0097', $author->getOrcid());
    }

    public function testUpdateAuthorFromCsvIgnoresInvalidOrcid(): void
    {
        $method = $this->getUpdateAuthorFromCsvMethod();
        $author = new Author();

        $method->invoke(null, $author, 'John', 'Doe', 'invalid-orcid', '', '', 'en', false);

        $this->assertEmpty($author->getOrcid());
    }

    public function testUpdateAuthorFromCsvSetsAffiliationForNewAuthor(): void
    {
        $method = $this->getUpdateAuthorFromCsvMethod();
        $author = new Author();

        $method->invoke(null, $author, 'John', 'Doe', '', 'MIT', '', 'en', false);

        $this->assertSame('MIT', $author->getAffiliation('en'));
    }

    public function testProcessJoinsQuotedAffiliationsDividedByPipe(): void
    {
        $capturedAuthor = null;
        $authorRepoMock = $this->mockAuthorRepository();
        $this->mockPublicationRepository();

        $authorRepoMock->shouldReceive('add')->andReturnUsing(function ($author) use (&$capturedAuthor) {
            $capturedAuthor = $author;
            return 1;
        });

        $publication = new Publication();
        $publication->setId(1);

        $data = (object) [
            'authors' => 'E.M.,Joyce,,,"Faculty of Biology, Ludwig-Maximilians-Universität München,80638 Germany|Australian Tropical Herbarium,James Cook University,Cairns 4870,Queensland,Australia|College of Science and Engineering,James Cook University,Cairns 4870,Queensland,Australia|Centre for Tropical Environmental Sustainability Science,James Cook University,Cairns 4870,Queensland,Australia"',
            'locale' => 'en',
        ];

        AuthorsProcessor::process($data, 'contact@example.com', 1, $publication, 1);

        $this->assertSame(implode('; ', [
            'Faculty of Biology, Ludwig-Maximilians-Universität München,80638 Germany',
            'Australian Tropical Herbarium,James Cook University,Cairns 4870,Queensland,Australia',
            'College of Science and Engineering,James Cook University,Cairns 4870,Queensland,Australia',
            'Centre for Tropical Environmental Sustainability Science,James Cook University,Cairns 4870,Queensland,Australia',
        ]), $capturedAuthor->getAffiliation('en'));
    }

    public function testUpdateAuthorFromCsvSetsBiography(): void
    {
        $method = $this->getUpdateAuthorFromCsvMethod();
        $author = new Author();

        $method->invoke(null, $author, 'John', 'Doe', '', '', 'Expert in AI research', 'en', false);

        $this->assertEquals('Expert in AI research', $author->getBiography('en'));
    }

    public function testProcessCreatesAuthorWithBiographyFromCsvField(): void
    {
        $addCallCount = 0;
        $capturedAuthor = null;
        $authorRepoMock = $this->mockAuthorRepository();
        $this->mockPublicationRepository();

        $authorRepoMock->shouldReceive('add')->andReturnUsing(function ($author) use (&$addCallCount, &$capturedAuthor) {
            $addCallCount++;
            $capturedAuthor = $author;
            return $addCallCount;
        });

        $publication = new Publication();
        $publication->setId(1);

        $data = (object) [
            'authors' => 'John,Doe,john@example.com,,MIT,Expert in machine learning',
            'locale' => 'en',
        ];

        AuthorsProcessor::process($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(1, $addCallCount);
        $this->assertEquals('Expert in machine learning', $capturedAuthor->getBiography('en'));
        $this->assertTrue($capturedAuthor->getIncludeInBrowse());
        $this->assertEquals(0, $capturedAuthor->getSequence());
    }

    public function testProcessCreatesSingleAuthor(): void
    {
        $addCallCount = 0;
        $authorRepoMock = $this->mockAuthorRepository();
        $this->mockPublicationRepository();

        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return $addCallCount;
        });

        $publication = new Publication();
        $publication->setId(1);

        $data = (object) [
            'authors' => 'John,Doe,john@example.com,,MIT',
            'locale' => 'en',
        ];

        AuthorsProcessor::process($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(1, $addCallCount);
    }

    public function testProcessCreatesMultipleAuthors(): void
    {
        $addCallCount = 0;
        $authorRepoMock = $this->mockAuthorRepository();
        $this->mockPublicationRepository();

        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return $addCallCount;
        });

        $publication = new Publication();
        $publication->setId(1);

        $data = (object) [
            'authors' => 'John,Doe,john@example.com,,MIT;Jane,Smith,jane@example.com,,Harvard',
            'locale' => 'en',
        ];

        AuthorsProcessor::process($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(2, $addCallCount);
    }

    public function testProcessSetsFirstAuthorAsPrimaryContact(): void
    {
        $authorRepoMock = $this->mockAuthorRepository();
        $this->mockPublicationRepository();

        $addCallCount = 0;
        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return $addCallCount;
        });

        $publication = new Publication();
        $publication->setId(1);

        $data = (object) [
            'authors' => 'John,Doe,john@example.com,,MIT;Jane,Smith,jane@example.com,,Harvard',
            'locale' => 'en',
        ];

        AuthorsProcessor::process($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(1, $publication->getData('primaryContactId'));
    }

    public function testProcessMultiLocaleUpdatesExistingAuthorByEmail(): void
    {
        $addCallCount = 0;
        $authorRepoMock = $this->mockAuthorRepository();

        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return $addCallCount;
        });

        $existingAuthor = new Author();
        $existingAuthor->setId(1);
        $existingAuthor->setGivenName('John', 'en');
        $existingAuthor->setFamilyName('Doe', 'en');
        $existingAuthor->setEmail('john@example.com');

        $publication = MockFactory::publication()
            ->withAuthors([$existingAuthor])
            ->build();

        $data = (object) [
            'authors' => 'João,Silva,john@example.com,,MIT',
            'locale' => 'pt_BR',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(0, $addCallCount);
        $this->assertEquals('João', $existingAuthor->getGivenName('pt_BR'));
        $this->assertEquals('Silva', $existingAuthor->getFamilyName('pt_BR'));
    }

    public function testProcessMultiLocaleCreatesNewAuthorWhenNoEmailMatch(): void
    {
        $addCallCount = 0;
        $authorRepoMock = $this->mockAuthorRepository();

        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return $addCallCount;
        });

        $existingAuthor = new Author();
        $existingAuthor->setId(1);
        $existingAuthor->setEmail('john@example.com');

        $publication = MockFactory::publication()
            ->withAuthors([$existingAuthor])
            ->build();

        $data = (object) [
            'authors' => 'Maria,Santos,maria@example.com,,USP',
            'locale' => 'pt_BR',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(1, $addCallCount);
    }

    public function testProcessMultiLocaleKeepsAuthorsWithoutEmailApart(): void
    {
        $addCallCount = 0;
        $authorRepoMock = $this->mockAuthorRepository();
        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            return ++$addCallCount;
        });

        $first = $this->makeAuthor(1, 'Antonio', 'Turra', 'contact@example.com', 'it');
        $second = $this->makeAuthor(2, 'Maria Vittoria', "D'Errico", 'contact@example.com', 'it');
        $publication = MockFactory::publication()->withAuthors([$first, $second])->build();

        $data = (object) [
            'authors' => "Antonio,Turra;Maria Vittoria,D'Errico",
            'locale' => 'en',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(0, $addCallCount);
        $this->assertEquals('Antonio', $first->getGivenName('en'));
        $this->assertEquals('Turra', $first->getFamilyName('en'));
        $this->assertEquals('Maria Vittoria', $second->getGivenName('en'));
        $this->assertEquals("D'Errico", $second->getFamilyName('en'));
    }

    public function testProcessMultiLocaleKeepsAuthorsSharingAnEmailApart(): void
    {
        $this->mockAuthorRepository();

        $authors = [
            $this->makeAuthor(1, 'Leon', 'Grinberg', 'shared@example.com', 'it'),
            $this->makeAuthor(2, 'Maria C.', 'Gear', 'shared@example.com', 'it'),
            $this->makeAuthor(3, 'Ernesto C.', 'Liendo', 'shared@example.com', 'it'),
        ];
        $publication = MockFactory::publication()->withAuthors($authors)->build();

        $data = (object) [
            'authors' => 'Leon,Grinberg,shared@example.com;Maria C.,Gear,shared@example.com;Ernesto C.,Liendo,shared@example.com',
            'locale' => 'en',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(
            ['Grinberg', 'Gear', 'Liendo'],
            array_map(fn (Author $author) => $author->getFamilyName('en'), $authors)
        );
    }

    public function testProcessMultiLocaleMatchesAuthorsByEmailWhenOrderDiffers(): void
    {
        $this->mockAuthorRepository();

        $first = $this->makeAuthor(1, 'John', 'Doe', 'john@example.com', 'en');
        $second = $this->makeAuthor(2, 'Jane', 'Roe', 'jane@example.com', 'en');
        $publication = MockFactory::publication()->withAuthors([$first, $second])->build();

        $data = (object) [
            'authors' => 'Joana,Roe,jane@example.com;João,Doe,john@example.com',
            'locale' => 'pt_BR',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals('João', $first->getGivenName('pt_BR'));
        $this->assertEquals('Joana', $second->getGivenName('pt_BR'));
    }

    public function testProcessMultiLocaleMatchesAuthorsWithoutEmailByNameWhenOrderDiffers(): void
    {
        $this->mockAuthorRepository();

        $first = $this->makeAuthor(1, 'Antonello', 'Correale', 'contact@example.com', 'it');
        $second = $this->makeAuthor(2, 'Marina', 'Parisi', 'contact@example.com', 'it');
        $publication = MockFactory::publication()->withAuthors([$first, $second])->build();

        $data = (object) [
            'authors' => 'marina,PARISI,,,Rome University;Antonello,Correale,,,Milan University',
            'locale' => 'en',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals('Correale', $first->getFamilyName('en'));
        $this->assertEquals('Milan University', $first->getAffiliation('en'));
        $this->assertEquals('PARISI', $second->getFamilyName('en'));
        $this->assertEquals('Rome University', $second->getAffiliation('en'));
    }

    public function testProcessMultiLocaleMatchesOmittedAuthorsByName(): void
    {
        $addCallCount = 0;
        $authorRepoMock = $this->mockAuthorRepository();
        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            return ++$addCallCount;
        });

        $first = $this->makeAuthor(1, 'Antonello', 'Correale', 'contact@example.com', 'it');
        $second = $this->makeAuthor(2, 'Marina', 'Parisi', 'contact@example.com', 'it');
        $publication = MockFactory::publication()->withAuthors([$first, $second])->build();

        $data = (object) [
            'authors' => 'Marina,Parisi',
            'locale' => 'en',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(0, $addCallCount);
        $this->assertNull($first->getFamilyName('en'));
        $this->assertEquals('Parisi', $second->getFamilyName('en'));
    }

    public function testProcessMultiLocaleLeavesNameMatchesToTheirAuthorBeforePairingTranslatedNames(): void
    {
        $this->mockAuthorRepository();

        $first = $this->makeAuthor(1, 'Sergio', 'Rossi', 'contact@example.com', 'it');
        $second = $this->makeAuthor(2, 'Giovanni', 'Bianchi', 'contact@example.com', 'it');
        $publication = MockFactory::publication()->withAuthors([$first, $second])->build();

        $data = (object) [
            'authors' => 'John,Bianchi;Sergio,Rossi',
            'locale' => 'en',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals('Sergio', $first->getGivenName('en'));
        $this->assertEquals('John', $second->getGivenName('en'));
    }

    public function testProcessMultiLocaleAddsExtraAuthorSharingAnAlreadyMatchedEmail(): void
    {
        $addedAuthors = [];
        $authorRepoMock = $this->mockAuthorRepository();
        $authorRepoMock->shouldReceive('add')->andReturnUsing(function (Author $author) use (&$addedAuthors) {
            $addedAuthors[] = $author;
            return 10 + count($addedAuthors);
        });

        $existing = $this->makeAuthor(1, 'Antonio', 'Turra', 'contact@example.com', 'it');
        $publication = MockFactory::publication()->withAuthors([$existing])->build();

        $data = (object) [
            'authors' => 'Antonio,Turra;Marina,Parisi',
            'locale' => 'en',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals('Turra', $existing->getFamilyName('en'));
        $this->assertCount(1, $addedAuthors);
        $this->assertEquals('Parisi', $addedAuthors[0]->getFamilyName('en'));
    }

    private function makeAuthor(int $id, string $givenName, string $familyName, string $email, string $locale): Author
    {
        $author = new Author();
        $author->setId($id);
        $author->setGivenName($givenName, $locale);
        $author->setFamilyName($familyName, $locale);
        $author->setEmail($email);
        return $author;
    }

    public function testProcessMultiLocaleReturnsEarlyWithEmptyAuthors(): void
    {
        $addCallCount = 0;
        $authorRepoMock = $this->mockAuthorRepository();

        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return $addCallCount;
        });

        $publication = new Publication();
        $publication->setId(1);

        $data = (object) [
            'authors' => '',
            'locale' => 'pt_BR',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(0, $addCallCount);
    }

    public function testProcessMultiLocaleReturnsEarlyWithNoExistingAuthors(): void
    {
        $addCallCount = 0;
        $authorRepoMock = $this->mockAuthorRepository();

        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return $addCallCount;
        });

        // Use plain Publication (getData('authors') returns null -> empty check triggers early return)
        $publication = new Publication();
        $publication->setId(1);

        $data = (object) [
            'authors' => 'John,Doe,john@example.com,,MIT',
            'locale' => 'pt_BR',
        ];

        AuthorsProcessor::processMultiLocale($data, 'contact@example.com', 1, $publication, 1);

        $this->assertEquals(0, $addCallCount);
    }

    public function testProcessClonesAuthorsFromBasePublication(): void
    {
        $authorRepoMock = $this->mockAuthorRepository();
        $this->mockPublicationRepository();

        $addedAuthorIds = [];
        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addedAuthorIds) {
            $id = count($addedAuthorIds) + 100;
            $addedAuthorIds[] = $id;
            return $id;
        });

        $author1 = new Author();
        $author1->setId(10);
        $author1->setUserGroupId(1);
        $author1->setGivenName('John', 'en');
        $author1->setFamilyName('Doe', 'en');
        $author1->setEmail('john@example.com');
        $author1->setOrcid('https://orcid.org/0000-0002-1825-0097');
        $author1->setAffiliation('MIT', 'en');

        $author2 = new Author();
        $author2->setId(20);
        $author2->setUserGroupId(1);
        $author2->setGivenName('Jane', 'en');
        $author2->setFamilyName('Smith', 'en');
        $author2->setEmail('jane@example.com');

        $basePublication = new Publication();
        $basePublication->setId(1);
        $basePublication->setData('authors', [$author1, $author2]);
        $basePublication->setData('primaryContactId', 10);

        $newPublication = new Publication();
        $newPublication->setId(2);

        $data = (object) ['authors' => '', 'locale' => 'en'];

        AuthorsProcessor::process($data, 'contact@example.com', 1, $newPublication, 1, $basePublication);

        $this->assertCount(2, $addedAuthorIds);
        $this->assertEquals(100, $newPublication->getData('primaryContactId'));
    }

    public function testProcessClonesAuthorsReturnsEarlyWithEmptyBaseAuthors(): void
    {
        $authorRepoMock = $this->mockAuthorRepository();

        $addCallCount = 0;
        $authorRepoMock->shouldReceive('add')->andReturnUsing(function () use (&$addCallCount) {
            $addCallCount++;
            return $addCallCount;
        });

        // Base publication with no authors (getData returns null -> ?: [] -> empty)
        $basePublication = new Publication();
        $basePublication->setId(1);

        $newPublication = new Publication();
        $newPublication->setId(2);

        $data = (object) ['authors' => '', 'locale' => 'en'];

        AuthorsProcessor::process($data, 'contact@example.com', 1, $newPublication, 1, $basePublication);

        $this->assertEquals(0, $addCallCount);
    }

    public function testClonedAuthorKeepsAffiliationsInEveryLanguage(): void
    {
        $clonedAuthor = null;
        $authorRepoMock = $this->mockAuthorRepository();
        $this->mockPublicationRepository();
        $authorRepoMock->shouldReceive('add')->andReturnUsing(function (Author $author) use (&$clonedAuthor) {
            $clonedAuthor = $author;
            return 100;
        });

        $author = $this->makeAuthor(10, 'Maria', 'Santos', 'maria@example.com', 'en');
        $author->setAffiliation('University of Lisbon; CNRS', 'en');
        $author->setAffiliation('Universidade de Lisboa; CNRS', 'pt_BR');
        $basePublication = new Publication();
        $basePublication->setData('authors', [$author]);
        $newPublication = new Publication();
        $newPublication->setId(2);

        AuthorsProcessor::process((object) ['authors' => '', 'locale' => 'en'], 'contact@example.com', 1, $newPublication, 1, $basePublication);

        $this->assertSame(
            ['en' => 'University of Lisbon; CNRS', 'pt_BR' => 'Universidade de Lisboa; CNRS'],
            $clonedAuthor->getAffiliation(null)
        );
    }

    public function testUpdateAuthorFromCsvAddsTheAffiliationOfAnotherLanguage(): void
    {
        $author = new Author();
        $author->setAffiliation('Old University', 'en');

        $this->getUpdateAuthorFromCsvMethod()
            ->invoke(null, $author, 'E.M.', 'Joyce', '', 'Universidade Nova| Instituto Novo |', '', 'pt_BR', true);

        $this->assertSame(
            ['en' => 'Old University', 'pt_BR' => 'Universidade Nova; Instituto Novo'],
            $author->getAffiliation(null)
        );
    }

    public function testUpdateAuthorFromCsvKeepsTheAffiliationWhenTheRowHasNone(): void
    {
        $author = new Author();
        $author->setAffiliation('Old University', 'en');

        $this->getUpdateAuthorFromCsvMethod()->invoke(null, $author, 'E.M.', 'Joyce', '', '', '', 'en', true);

        $this->assertSame('Old University', $author->getAffiliation('en'));
    }
}
