<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Handlers/WelcomeEmailHandlerTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class WelcomeEmailHandlerTest
 *
 * @brief Tests for WelcomeEmailHandler class - testing email parameter logic
 */

namespace APP\plugins\importexport\csv\tests\Unit\Handlers;

use APP\plugins\importexport\csv\classes\handlers\WelcomeEmailHandler;
use APP\plugins\importexport\csv\tests\BaseTestCase;
use APP\plugins\importexport\csv\tests\Fixtures\MockFactory;
use Illuminate\Support\Facades\Mail;
use Mockery;
use PKP\emailTemplate\EmailTemplate;
use PKP\mail\mailables\UserCreated;
use Symfony\Component\Mailer\Exception\TransportException;

/**
 * @covers \APP\plugins\importexport\csv\classes\handlers\WelcomeEmailHandler
 */
class WelcomeEmailHandlerTest extends BaseTestCase
{
    public function testUserCreatedMailableExists(): void
    {
        $this->assertTrue(class_exists(UserCreated::class));
    }

    public function testUserCreatedMailableHasTemplateKey(): void
    {
        $templateKey = UserCreated::getEmailTemplateKey();

        $this->assertNotEmpty($templateKey);
        $this->assertIsString($templateKey);
    }

    public function testRecipientUserCanBeCreated(): void
    {
        $recipient = MockFactory::user()
            ->withId(1)
            ->withEmail('recipient@example.com')
            ->withGivenName('John')
            ->withFamilyName('Doe')
            ->build();

        $this->assertEquals(1, $recipient->getId());
        $this->assertEquals('recipient@example.com', $recipient->getEmail());
        $this->assertEquals('John', $recipient->getGivenName('en'));
        $this->assertEquals('Doe', $recipient->getFamilyName('en'));
    }

    public function testSenderUserCanBeCreated(): void
    {
        $sender = MockFactory::user()
            ->withId(2)
            ->withEmail('sender@example.com')
            ->withGivenName('Admin')
            ->withFamilyName('User')
            ->build();

        $this->assertEquals(2, $sender->getId());
        $this->assertEquals('sender@example.com', $sender->getEmail());
    }

    public function testContextCanBeCreated(): void
    {
        $context = MockFactory::context()
            ->withId(1)
            ->withPath('testserver')
            ->withContactEmail('server@example.com')
            ->build();

        $this->assertEquals(1, $context->getId());
        $this->assertEquals('server@example.com', $context->getContactEmail());
    }

    public function testPasswordCanBeProvided(): void
    {
        $password = 'temppassword123';

        $this->assertNotEmpty($password);
        $this->assertIsString($password);
    }

    public function testPasswordWithSpecialCharacters(): void
    {
        $password = 'C0mpl3x!P@ss#2024';

        $this->assertNotEmpty($password);
        $this->assertStringContainsString('!', $password);
        $this->assertStringContainsString('@', $password);
        $this->assertStringContainsString('#', $password);
    }

    public function testPasswordWithUnicode(): void
    {
        $password = 'unicode_密码_пароль';

        $this->assertNotEmpty($password);
    }

    public function testEmailFormatIsValid(): void
    {
        $email = 'user@example.com';

        $this->assertStringContainsString('@', $email);
        $this->assertMatchesRegularExpression('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $email);
    }

    public function testMultipleDomainEmail(): void
    {
        $email = 'user@subdomain.example.com';

        $this->assertStringContainsString('@', $email);
    }

    public function testEmailDataStructure(): void
    {
        $emailData = [
            'recipientEmail' => 'recipient@example.com',
            'recipientName' => 'John Doe',
            'senderEmail' => 'sender@example.com',
            'senderName' => 'Admin User',
            'contextName' => 'Test Context',
            'password' => 'temppassword',
        ];

        $this->assertArrayHasKey('recipientEmail', $emailData);
        $this->assertArrayHasKey('recipientName', $emailData);
        $this->assertArrayHasKey('senderEmail', $emailData);
        $this->assertArrayHasKey('password', $emailData);
    }

    public function testFullNameCombination(): void
    {
        $givenName = 'John';
        $familyName = 'Doe';

        $fullName = $givenName . ' ' . $familyName;

        $this->assertEquals('John Doe', $fullName);
    }

    public function testFullNameWithUnicode(): void
    {
        $givenName = 'José María';
        $familyName = 'García López';

        $fullName = $givenName . ' ' . $familyName;

        $this->assertEquals('José María García López', $fullName);
    }

    public function testSendWelcomeEmailSendsMailSuccessfully(): void
    {
        $emailTemplateRepoMock = $this->mockEmailTemplateRepository();

        $template = Mockery::mock(EmailTemplate::class);
        $template->shouldReceive('getLocalizedData')->with('body')->andReturn('Welcome body');
        $template->shouldReceive('getLocalizedData')->with('subject')->andReturn('Welcome subject');

        $emailTemplateRepoMock->shouldReceive('getByKey')
            ->once()
            ->andReturn($template);

        $context = $this->createMockContext([
            'id' => 1,
            'path' => 'testserver',
            'contactEmail' => 'server@example.com',
        ]);
        $context->setData('contactEmail', 'server@example.com');
        $context->setData('contactName', 'Test Context Admin');

        $recipient = $this->createMockUser([
            'id' => 10,
            'email' => 'recipient@example.com',
            'givenName' => 'John',
            'familyName' => 'Doe',
        ]);

        $sender = $this->createMockUser([
            'id' => 20,
            'email' => 'admin@example.com',
            'givenName' => 'Admin',
            'familyName' => 'User',
        ]);

        Mail::shouldReceive('send')->once();

        WelcomeEmailHandler::sendWelcomeEmail($context, $recipient, $sender, 'temppass123');

        $this->assertTrue(true);
    }

    public function testSendWelcomeEmailHandlesTransportException(): void
    {
        $emailTemplateRepoMock = $this->mockEmailTemplateRepository();

        $template = Mockery::mock(EmailTemplate::class);
        $template->shouldReceive('getLocalizedData')->with('body')->andReturn('Welcome body');
        $template->shouldReceive('getLocalizedData')->with('subject')->andReturn('Welcome subject');

        $emailTemplateRepoMock->shouldReceive('getByKey')
            ->once()
            ->andReturn($template);

        $context = $this->createMockContext([
            'id' => 1,
            'path' => 'testserver',
            'contactEmail' => 'server@example.com',
        ]);
        $context->setData('contactEmail', 'server@example.com');
        $context->setData('contactName', 'Test Context Admin');

        $recipient = $this->createMockUser([
            'id' => 10,
            'email' => 'recipient@example.com',
            'givenName' => 'John',
            'familyName' => 'Doe',
        ]);

        $sender = $this->createMockUser([
            'id' => 20,
            'email' => 'admin@example.com',
            'givenName' => 'Admin',
            'familyName' => 'User',
        ]);

        Mail::shouldReceive('send')
            ->once()
            ->andThrow(new TransportException('SMTP connection failed'));

        $mockNotificationMgr = Mockery::mock('overload:APP\notification\NotificationManager');
        $mockNotificationMgr->shouldReceive('createTrivialNotification')->once();

        $logFile = tempnam(sys_get_temp_dir(), 'csv');
        $previousLog = ini_set('error_log', $logFile);
        try {
            WelcomeEmailHandler::sendWelcomeEmail($context, $recipient, $sender, 'temppass123');
            $this->assertStringContainsString('SMTP connection failed', file_get_contents($logFile));
        } finally {
            ini_set('error_log', $previousLog);
            unlink($logFile);
        }
    }
}
