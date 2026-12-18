<?php

namespace Tests\Unit;

use App\Models\PageFileRule;
use App\Models\Upload;
use App\Models\User;
use App\Support\UploadFiles;
use Tests\TestCase;

/** File names, who can see a replacement, and the "uploaded" sentence stay as they were. */
class UploadFilesTest extends TestCase
{
    public function test_a_file_name_loses_its_folder(): void
    {
        $this->assertSame('notes.pdf', UploadFiles::clientName('..\\week\\notes.pdf'));
        $this->assertSame('notes.pdf', UploadFiles::clientName('week/notes.pdf'));
        $this->assertSame('notes.pdf', UploadFiles::clientName('notes.pdf'));
    }

    public function test_a_pdf_is_not_treated_as_a_picture(): void
    {
        $this->assertFalse(UploadFiles::isPicture(new Upload([
            'original_name' => 'page.PDF',
            'mime_type' => 'image/jpeg',
        ])));
        $this->assertTrue(UploadFiles::isPicture(new Upload([
            'original_name' => 'page.jpg',
            'mime_type' => 'application/octet-stream',
        ])));
        $this->assertTrue(UploadFiles::isPicture(new Upload([
            'original_name' => 'scan.bin',
            'mime_type' => 'image/png',
        ])));
        $this->assertFalse(UploadFiles::isPicture(new Upload([
            'original_name' => 'talk.mp3',
            'mime_type' => 'audio/mpeg',
        ])));
    }

    public function test_a_replacement_with_no_old_setting_is_open_to_every_level(): void
    {
        $rows = UploadFiles::sameViewers(null, null);

        $this->assertSame(array_keys(User::ROLES), array_column($rows, 'role'));
        $this->assertSame(array_fill(0, count(User::ROLES), 'always'), array_column($rows, 'mode'));
    }

    public function test_a_replacement_keeps_the_page_file_window(): void
    {
        $startOnly = new PageFileRule([
            'roles' => ['teacher'],
            'starts_at' => '2026-03-01 05:00:00',
        ]);
        $rows = UploadFiles::sameViewers(null, $startOnly);
        $this->assertSame([
            ['role' => 'hq_admin', 'mode' => 'always'],
            ['role' => 'teacher', 'mode' => 'start'],
        ], [
            ['role' => $rows[0]['role'], 'mode' => $rows[0]['mode']],
            ['role' => $rows[1]['role'], 'mode' => $rows[1]['mode']],
        ]);
        $this->assertNotNull($rows[1]['starts_at']);
        $this->assertNull($rows[1]['ends_at']);

        $both = new PageFileRule([
            'roles' => ['hq_staff'],
            'starts_at' => '2026-03-01 05:00:00',
            'ends_at' => '2026-04-01 05:00:00',
        ]);
        $this->assertSame('limited', UploadFiles::sameViewers(null, $both)[1]['mode']);

        $endOnly = new PageFileRule([
            'roles' => ['base'],
            'ends_at' => '2026-04-01 05:00:00',
        ]);
        $this->assertSame('end', UploadFiles::sameViewers(null, $endOnly)[1]['mode']);
    }

    public function test_a_replacement_keeps_each_roles_own_window(): void
    {
        $rule = new PageFileRule([
            'roles' => ['teacher', 'hq_staff'],
            'starts_at' => '2026-01-01 05:00:00',
            'role_windows' => [
                'teacher' => ['starts_at' => '2026-03-01 05:00:00', 'ends_at' => '2026-04-01 05:00:00', 'starts_entered_as' => 'secular', 'ends_entered_as' => 'secular'],
                'hq_admin' => ['starts_at' => '2026-05-01 05:00:00', 'ends_at' => null, 'starts_entered_as' => 'secular', 'ends_entered_as' => null],
                'hq_staff' => ['starts_at' => null, 'ends_at' => null],
            ],
        ]);
        $rows = UploadFiles::sameViewers(null, $rule);
        $byRole = [];
        foreach ($rows as $row) {
            $byRole[$row['role']] = $row['mode'];
        }
        $this->assertSame('start', $byRole['hq_admin']);
        $this->assertSame('limited', $byRole['teacher']);
        $this->assertSame('always', $byRole['hq_staff']);
        $this->assertArrayNotHasKey('base', $byRole);
    }

    public function test_the_uploaded_sentence_names_the_page_and_asks_for_approval(): void
    {
        $admin = new User(['role' => 'hq_admin']);
        $teacher = new User(['role' => 'teacher']);

        $this->assertSame('Uploaded 2 file(s) for Parshas Noach.', UploadFiles::uploadedNotice($admin, 2, 'Parshas Noach'));
        $this->assertSame(
            'Uploaded 1 file(s). They will show on the site after an HQ admin approves them.',
            UploadFiles::uploadedNotice($teacher, 1)
        );
    }
}
