<?php

/**
 * @file plugins/importexport/csv/tests/Unit/Commands/UserCommandTest.php
 *
 * Copyright (c) 2026 Simon Fraser University
 * Copyright (c) 2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class UserCommandTest
 *
 * @brief Email validation and temporary password of the user import
 */

namespace APP\plugins\importexport\csv\tests\Unit\Commands;

use APP\facades\Repo;
use APP\plugins\importexport\csv\classes\commands\UserCommand;
use APP\plugins\importexport\csv\classes\validations\RequiredUserHeaders;
use APP\plugins\importexport\csv\tests\MonographImportTestCase;
use PKP\security\Role;

/**
 * @covers \APP\plugins\importexport\csv\classes\commands\UserCommand
 */
class UserCommandTest extends MonographImportTestCase
{
    private function importUser(string $email, bool $dryMode, string $tempPassword = ''): array
    {
        $locale = $this->press->getPrimaryLocale();
        $role = Repo::userGroup()->getByRoleIds([Role::ROLE_ID_AUTHOR], $this->press->getId())->first()->getName($locale);
        $row = ['pressPath' => $this->press->getPath(), 'firstname' => 'Ana', 'lastname' => 'Silva', 'email' => $email, 'country' => 'BR', 'tempPassword' => $tempPassword, 'roles' => $role];

        $csv = fopen("{$this->sourceDir}/users.csv", 'w');
        fputcsv($csv, RequiredUserHeaders::$userHeaders, escape: '');
        fputcsv($csv, array_map(fn (string $header) => $row[$header] ?? '', RequiredUserHeaders::$userHeaders), escape: '');
        fclose($csv);

        ob_start();
        try {
            return (new UserCommand($this->sourceDir, $this->admin, false, $dryMode))->run();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * @dataProvider invalidEmails
     */
    public function testInvalidEmailRejectsTheRow(string $email): void
    {
        foreach ([false, true] as $dryMode) {
            $result = $this->importUser($email, $dryMode);

            $this->assertSame(1, $result['failedRows']);
            $this->assertStringContainsString($email, file_get_contents("{$this->sourceDir}/invalid_users.csv"));
            $this->assertStringContainsString('Invalid email', file_get_contents("{$this->sourceDir}/invalid_users.csv"));
        }
        $this->assertNull(Repo::user()->getByEmail($email, true));
    }

    public static function invalidEmails(): array
    {
        return [
            'no at sign' => ['not-an-email'],
            'space in the name' => ['homer jay@example.com'],
            'two dots in the domain' => ['homer@example..com'],
            'no domain' => ['ana@'],
        ];
    }

    public function testAnEmailTheApplicationAcceptsIsImported(): void
    {
        $this->assertSame(0, $this->importUser('homer@localhost', true)['failedRows']);
    }

    public function testEmptyEmailRejectsTheRow(): void
    {
        $this->assertSame(1, $this->importUser('', false)['failedRows']);
        $this->assertStringContainsString(
            'The following required fields are empty: email.',
            file_get_contents("{$this->sourceDir}/invalid_users.csv")
        );
    }

    public function testValidEmailIsImported(): void
    {
        $email = 'ana.' . bin2hex(random_bytes(6)) . '@example.org';

        $this->assertSame(0, $this->importUser($email, false)['failedRows']);
        $this->assertNotNull(Repo::user()->getByEmail($email));
    }

    /**
     * @dataProvider emptyTempPasswords
     */
    public function testNewUserWithoutTempPasswordGetsAGeneratedOne(string $tempPassword): void
    {
        $email = 'ana.' . bin2hex(random_bytes(6)) . '@example.org';

        $this->assertSame(0, $this->importUser($email, false, $tempPassword)['failedRows']);

        $user = Repo::user()->getByEmail($email);
        $this->assertNotEmpty($user->getPassword());
        $this->assertFalse(password_verify('', $user->getPassword()), 'The account was created with a blank password.');
        $this->assertTrue((bool) $user->getMustChangePassword());
    }

    public static function emptyTempPasswords(): array
    {
        return ['empty' => [''], 'only spaces' => ['   ']];
    }

    public function testNewUserKeepsTheTempPasswordOfTheCsv(): void
    {
        $email = 'ana.' . bin2hex(random_bytes(6)) . '@example.org';

        $this->assertSame(0, $this->importUser($email, false, 'temppassword123')['failedRows']);
        $this->assertTrue(password_verify('temppassword123', Repo::user()->getByEmail($email)->getPassword()));
    }
}
