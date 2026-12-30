<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Validations/InvalidRowValidationsTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class InvalidRowValidationsTest
 *
 * @brief Tests for InvalidRowValidations, particularly validateDateFormat
 */

namespace APP\plugins\importexport\csv\tests\Unit\Validations;

use APP\plugins\importexport\csv\classes\exceptions\RowValidationException;
use APP\plugins\importexport\csv\tests\BaseTestCase;
use APP\plugins\importexport\csv\classes\validations\InvalidRowValidations;

/**
 * @covers \APP\plugins\importexport\csv\classes\validations\InvalidRowValidations
 */
class InvalidRowValidationsTest extends BaseTestCase
{
    private string $sourceDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sourceDir = sys_get_temp_dir() . '/csv_omp_validations_' . uniqid();
        mkdir($this->sourceDir);
        file_put_contents("{$this->sourceDir}/book.html", '<p>Book</p>');
        file_put_contents("{$this->sourceDir}/figure.png", 'png');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->sourceDir}/*"));
        rmdir($this->sourceDir);
        parent::tearDown();
    }

    /**
     * Valid Y-m-d dates should not throw an exception.
     */
    public function testValidateDateFormatWithValidFormat(): void
    {
        $this->assertSame('2024-01-15', InvalidRowValidations::validateDateFormat('2024-01-15', 'datePublished', true));
        $this->assertSame('2023-12-31', InvalidRowValidations::validateDateFormat('2023-12-31', 'issuePublicationDate', false));
        $this->assertSame('2020-02-29', InvalidRowValidations::validateDateFormat('2020-02-29', 'datePublished', true));
    }

    /**
     * DD/MM/YYYY is accepted and stored as YYYY-MM-DD.
     */
    public function testValidateDateFormatConvertsDayMonthYear(): void
    {
        $this->assertSame('2024-01-15', InvalidRowValidations::validateDateFormat('15/01/2024', 'datePublished', true));
    }

    /**
     * A calendar date that does not exist is rejected in either format.
     */
    public function testValidateDateFormatRejectsImpossibleDayMonthYear(): void
    {
        $this->expectException(RowValidationException::class);
        InvalidRowValidations::validateDateFormat('31/02/2024', 'datePublished', true);
    }

    /**
     * Invalid date formats should throw RowValidationException.
     */
    public function testValidateDateFormatWithInvalidFormat(): void
    {
        $this->expectException(RowValidationException::class);
        InvalidRowValidations::validateDateFormat('15-01-2024', 'datePublished', true);
    }

    /**
     * Non-date strings should throw RowValidationException.
     */
    public function testValidateDateFormatWithNonDateString(): void
    {
        $this->expectException(RowValidationException::class);
        InvalidRowValidations::validateDateFormat('not-a-date', 'datePublished', true);
    }

    /**
     * Partially valid dates (e.g., missing day) should throw.
     */
    public function testValidateDateFormatWithPartialDate(): void
    {
        $this->expectException(RowValidationException::class);
        InvalidRowValidations::validateDateFormat('2024-01', 'datePublished', true);
    }

    /**
     * Invalid month (13) should throw.
     */
    public function testValidateDateFormatWithInvalidMonth(): void
    {
        $this->expectException(RowValidationException::class);
        InvalidRowValidations::validateDateFormat('2024-13-01', 'datePublished', true);
    }

    /**
     * Invalid day (32) should throw.
     */
    public function testValidateDateFormatWithInvalidDay(): void
    {
        $this->expectException(RowValidationException::class);
        InvalidRowValidations::validateDateFormat('2024-01-32', 'datePublished', true);
    }

    /**
     * Empty optional date should not throw (field is not required).
     */
    public function testValidateDateFormatWithEmptyOptional(): void
    {
        $this->expectNotToPerformAssertions();

        InvalidRowValidations::validateDateFormat(null, 'issuePublicationDate', false);
        InvalidRowValidations::validateDateFormat('', 'issuePublicationDate', false);
    }

    /**
     * Empty required date should throw RowValidationException.
     */
    public function testValidateDateFormatWithEmptyRequired(): void
    {
        $this->expectException(RowValidationException::class);
        InvalidRowValidations::validateDateFormat('', 'datePublished', true);
    }

    /**
     * Null required date should also throw.
     */
    public function testValidateDateFormatWithNullRequired(): void
    {
        $this->expectException(RowValidationException::class);
        InvalidRowValidations::validateDateFormat(null, 'datePublished', true);
    }

    /**
     * Default $required parameter should be true.
     */
    public function testValidateDateFormatDefaultsToRequired(): void
    {
        $this->expectException(RowValidationException::class);
        InvalidRowValidations::validateDateFormat('', 'someField');
    }

    /**
     * A filled author email must be a valid address, or the row is rejected.
     */
    public function testValidateAuthorsRejectsInvalidEmail(): void
    {
        $this->expectException(RowValidationException::class);

        InvalidRowValidations::validateAuthors('Maria,Silva,not-an-email,University of Somewhere');
    }

    /**
     * An omitted author email is not validated. The press contact email is applied later.
     */
    public function testValidateAuthorsSkipsEmptyEmail(): void
    {
        $this->expectNotToPerformAssertions();

        InvalidRowValidations::validateAuthors('Maria,Silva,,University of Somewhere;John,Doe,john@example.com');
    }

    /**
     * A comma inside a quoted name must not be treated as the email field.
     */
    public function testValidateAuthorsAcceptsQuotedCommaBeforeEmail(): void
    {
        $this->expectNotToPerformAssertions();

        InvalidRowValidations::validateAuthors(
            '"Maria, Ana",Santos,maria.santos@cs.ulisboa.pt,,"Technical University of Lisbon, Department of Computer Science"'
        );
    }

    /**
     * The HTML file and its dependent files are accepted.
     */
    public function testValidateHtmlGalleyAcceptsTheHtmlFileAndItsDependentFiles(): void
    {
        InvalidRowValidations::validateHtmlGalley('book.html;figure.png', $this->sourceDir);

        $this->addToAssertionCount(1);
    }

    public function testValidateHtmlGalleyAcceptsAnEmptyCell(): void
    {
        InvalidRowValidations::validateHtmlGalley('', $this->sourceDir);

        $this->addToAssertionCount(1);
    }

    public function testValidateHtmlGalleyRejectsAFirstFileThatIsNotHtml(): void
    {
        $this->expectException(RowValidationException::class);
        $this->expectExceptionMessage('invalidHtmlGalleyFirstFile');

        InvalidRowValidations::validateHtmlGalley('figure.png;book.html', $this->sourceDir);
    }

    public function testValidateHtmlGalleyRejectsAMissingFile(): void
    {
        $this->expectException(RowValidationException::class);
        $this->expectExceptionMessage('invalidHtmlGalleyFile');

        InvalidRowValidations::validateHtmlGalley('book.html;missing.png', $this->sourceDir);
    }

    public function testUserAndAuthorEmailsFollowTheSameRule(): void
    {
        foreach (['ana@example.com', 'ana@localhost', 'josé@example.com'] as $email) {
            InvalidRowValidations::validateEmail($email);
            InvalidRowValidations::validateAuthors("Ana,Souza,{$email}");
        }

        foreach (['not-an-email', 'ana@', 'ana@example..com'] as $email) {
            foreach (['validateEmail' => $email, 'validateAuthors' => "Ana,Souza,{$email}"] as $method => $value) {
                try {
                    InvalidRowValidations::$method($value);
                    $this->fail("{$method} accepted {$email}");
                } catch (RowValidationException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
    }
}
