<?php

namespace App\Legacy\Commands;

use App\Legacy\LegacyDatabase;
use App\Legacy\MemberEmails;
use Illuminate\Console\Command;

/**
 * `legacy:audit-emails` (spec #1114, #1181): which Legacy sign-in rows (Category_Group C, A, S,
 * N) still need a unique, real email before they can sign in to v2. Records fixes them in Legacy
 * and runs it again until every list reads zero. It reads Legacy live and imports nothing.
 *
 * It fails (exit code 1) while any list has rows.
 */
class AuditEmailsCommand extends Command
{
    protected $signature = 'legacy:audit-emails';

    protected $description = 'List the Legacy sign-in rows whose email still blocks sign-in';

    private const TITLES = [
        'shared' => 'Shared by different people',
        'missing' => 'Missing',
        'malformed' => 'Malformed',
        'placeholders' => '@noemail.com placeholders',
    ];

    public function handle(LegacyDatabase $legacy): int
    {
        $rows = $legacy->rows($legacy->table('Members')
            ->select(['MemberID', 'First_Name', 'Last_Name', 'Category_Group', 'EMail'])
            ->orderBy('MemberID'));

        $lists = MemberEmails::audit($rows);

        foreach (self::TITLES as $list => $title) {
            $this->line("{$title}: ".count($lists[$list]));

            if ($lists[$list] !== []) {
                $this->table(
                    ['MemberID', 'First name', 'Last name', 'Category', 'Email'],
                    array_map(fn (object $row) => [
                        $row->MemberID, trim((string) $row->First_Name), trim((string) $row->Last_Name),
                        $row->Category_Group, trim((string) $row->EMail),
                    ], $lists[$list]),
                );
            }
        }

        return array_filter($lists) === [] ? self::SUCCESS : self::FAILURE;
    }
}
