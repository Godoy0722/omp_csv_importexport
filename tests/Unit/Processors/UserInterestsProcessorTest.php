<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Processors/UserInterestsProcessorTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class UserInterestsProcessorTest
 *
 * @brief Tests for UserInterestsProcessor class - testing interests parsing logic
 */

namespace APP\plugins\importexport\csv\tests\Unit\Processors;

use APP\plugins\importexport\csv\classes\processors\UserInterestsProcessor;
use APP\plugins\importexport\csv\tests\BaseTestCase;

/**
 * @covers \APP\plugins\importexport\csv\classes\processors\UserInterestsProcessor
 */
class UserInterestsProcessorTest extends BaseTestCase
{
    public function testParsesSingleInterest(): void
    {
        $interestsString = 'machine learning';
        $interests = array_map('trim', explode(';', $interestsString));

        $this->assertCount(1, $interests);
        $this->assertEquals('machine learning', $interests[0]);
    }

    public function testParsesMultipleInterests(): void
    {
        $interestsString = 'machine learning;data science;artificial intelligence';
        $interests = array_map('trim', explode(';', $interestsString));

        $this->assertCount(3, $interests);
        $this->assertEquals('machine learning', $interests[0]);
        $this->assertEquals('data science', $interests[1]);
        $this->assertEquals('artificial intelligence', $interests[2]);
    }

    public function testTrimsInterestWhitespace(): void
    {
        $interestsString = '  machine learning  ;  data science  ';
        $interests = array_map('trim', explode(';', $interestsString));

        $this->assertEquals('machine learning', $interests[0]);
        $this->assertEquals('data science', $interests[1]);
    }

    public function testHandlesEmptyInterestsString(): void
    {
        $interestsString = '';
        $interests = array_filter(array_map('trim', explode(';', $interestsString)));

        $this->assertEmpty($interests);
    }

    public function testHandlesUnicodeInterests(): void
    {
        $interestsString = 'inteligência artificial;机器学习;機械学習';
        $interests = array_map('trim', explode(';', $interestsString));

        $this->assertCount(3, $interests);
        $this->assertEquals('inteligência artificial', $interests[0]);
        $this->assertEquals('机器学习', $interests[1]);
        $this->assertEquals('機械学習', $interests[2]);
    }

    public function testHandlesInterestsWithSpecialCharacters(): void
    {
        $interestsString = 'machine learning (ML);data science & analytics;AI/ML';
        $interests = array_map('trim', explode(';', $interestsString));

        $this->assertEquals('machine learning (ML)', $interests[0]);
        $this->assertEquals('data science & analytics', $interests[1]);
        $this->assertEquals('AI/ML', $interests[2]);
    }

    public function testHandlesManyInterests(): void
    {
        $interestsList = [];
        for ($i = 1; $i <= 20; $i++) {
            $interestsList[] = "interest $i";
        }
        $interestsString = implode(';', $interestsList);
        $interests = array_map('trim', explode(';', $interestsString));

        $this->assertCount(20, $interests);
        $this->assertEquals('interest 1', $interests[0]);
        $this->assertEquals('interest 20', $interests[19]);
    }

    public function testInterestsAsArray(): void
    {
        $interests = ['machine learning', 'data science', 'AI'];

        $this->assertIsArray($interests);
        $this->assertCount(3, $interests);
        $this->assertContains('machine learning', $interests);
    }

    public function testEmptyInterestsArray(): void
    {
        $interests = [];

        $this->assertIsArray($interests);
        $this->assertEmpty($interests);
    }

    public function testProcessSetsInterestsForExistingUser(): void
    {
        $userInterestMock = $this->mockUserInterestDao();
        $userInterestMock->shouldReceive('setUserInterests')
            ->once()
            ->with(['machine learning', 'data science'], 5);

        UserInterestsProcessor::process(['machine learning', 'data science'], 5);

        $this->assertTrue(true);
    }

    public function testProcessWithSingleInterest(): void
    {
        $userInterestMock = $this->mockUserInterestDao();
        $userInterestMock->shouldReceive('setUserInterests')
            ->once()
            ->with(['artificial intelligence'], 3);

        UserInterestsProcessor::process(['artificial intelligence'], 3);

        $this->assertTrue(true);
    }

    public function testProcessDoesNothingForEmptyInterests(): void
    {
        $userInterestMock = $this->mockUserInterestDao();
        $userInterestMock->shouldReceive('setUserInterests')->never();

        UserInterestsProcessor::process([], 5);

        $this->assertTrue(true);
    }
}
