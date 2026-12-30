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
 * @brief Email validation of the user import
 */

namespace APP\plugins\importexport\csv\tests\Unit\Commands;

use APP\facades\Repo;
use APP\plugins\importexport\csv\classes\commands\UserCommand;
use APP\plugins\importexport\csv\classes\validations\RequiredUserHeaders;
use APP\plugins\importexport\csv\tests\MonographImportTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PKP\security\Role;
use PKP\userGroup\UserGroup;

#[CoversClass(UserCommand::class)]
class UserCommandTest extends MonographImportTestCase
{
    private function importUser(string $email, bool $dryMode): array
    {
        $locale = $this->press->getPrimaryLocale();
        $role = UserGroup::withContextIds([$this->press->getId()])->withRoleIds([Role::ROLE_ID_AUTHOR])->first()->name[$locale];
        $row = ['pressPath' => $this->press->getPath(), 'firstname' => 'Ana', 'lastname' => 'Silva', 'email' => $email, 'country' => 'BR', 'roles' => $role];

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

    #[DataProvider('invalidEmails')]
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
        return ['no at sign' => ['ana.example.org'], 'space inside' => ['ana silva@example.org'], 'no domain' => ['ana@']];
    }

    public function testValidEmailIsImported(): void
    {
        $email = 'ana.' . bin2hex(random_bytes(6)) . '@example.org';

        $this->assertSame(0, $this->importUser($email, false)['failedRows']);
        $this->assertNotNull(Repo::user()->getByEmail($email));
    }
}
