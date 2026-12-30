<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Processors/PublicationProcessorVersionTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class PublicationProcessorVersionTest
 *
 * @brief Tests that a version row writes only the texts it provides, and only in its own locale
 */

namespace APP\plugins\importexport\csv\tests\Unit\Processors;

use APP\plugins\importexport\csv\classes\processors\PublicationProcessor;
use APP\plugins\importexport\csv\tests\BaseTestCase;
use APP\publication\Publication;

/**
 * @covers \APP\plugins\importexport\csv\classes\processors\PublicationProcessor
 */
class PublicationProcessorVersionTest extends BaseTestCase
{
    private const PUBLICATION_ID = 900010;
    private const ENGLISH_TEXTS = ['title' => 'Title', 'subtitle' => 'Subtitle', 'abstract' => '<p>Abstract</p>', 'coverage' => 'global', 'copyrightHolder' => 'PKP'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->mockPublicationRepository();
    }

    /** Apply a version row to a new version that already holds the English texts of the version before it. */
    private function processVersionRow(array $row): Publication
    {
        $basePublication = new Publication();
        foreach (self::ENGLISH_TEXTS as $field => $text) {
            $basePublication->setData($field, $text, 'en');
        }

        $basePublication->setId(self::PUBLICATION_ID);
        $emptyRow = [
            'monographTitle' => '', 'monographSubtitle' => '', 'monographAbstract' => '', 'coverage' => '',
            'copyrightHolder' => '', 'doi' => '', 'references' => '', 'version' => '2', 'datePublished' => '2026-01-01',
        ];

        return PublicationProcessor::processVersionedPublication(
            clone $basePublication,
            (object) array_merge($emptyRow, $row),
            $basePublication,
            ''
        );
    }

    public function testEmptyFieldsOfANewLocaleAreNotFilledWithAnotherLanguage(): void
    {
        $publication = $this->processVersionRow(['locale' => 'pt_BR', 'monographTitle' => 'Título']);

        $this->assertSame(['en' => 'Title', 'pt_BR' => 'Título'], $publication->getData('title'));
        foreach (['subtitle', 'abstract', 'coverage', 'copyrightHolder'] as $field) {
            $this->assertSame(['en' => self::ENGLISH_TEXTS[$field]], $publication->getData($field), $field);
        }
    }

    public function testEmptyFieldsOfAnExistingLocaleKeepTheirTexts(): void
    {
        $publication = $this->processVersionRow(['locale' => 'en', 'monographTitle' => 'New title']);

        $this->assertSame(['en' => 'New title'], $publication->getData('title'));
        foreach (['subtitle', 'abstract', 'coverage', 'copyrightHolder'] as $field) {
            $this->assertSame(['en' => self::ENGLISH_TEXTS[$field]], $publication->getData($field), $field);
        }
    }
}
