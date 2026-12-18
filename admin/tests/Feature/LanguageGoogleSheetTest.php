<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\Translation;
use App\Models\User;
use App\Support\CurrentSite;
use App\Support\GoogleSheet;
use App\Support\SiteStrings;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LanguageGoogleSheetTest extends TestCase
{
    use RefreshDatabase;

    private const SHEET_ID = 'abc123_ID-ok';

    private Site $site;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        $this->site = Site::where('slug', 'resources')->firstOrFail();
        $this->staff = User::factory()->create(['email' => 'staff-gsheet@example.org', 'role' => 'hq_staff']);
        $this->block('<h1>Campaign</h1><p>Connection to the Rebbe.</p>');
        Http::preventStrayRequests();
    }

    public function test_only_a_real_google_sheets_link_is_kept_and_nothing_else_is_fetched(): void
    {
        Http::fake(function () {
            $this->fail('A rejected link was fetched.');
        });

        $bad = [
            'http://docs.google.com/spreadsheets/d/abc123/edit',
            'https://evil.example/spreadsheets/d/abc123',
            'https://docs.google.com.evil.example/spreadsheets/d/abc123',
            'https://user:pass@docs.google.com/spreadsheets/d/abc123/edit',
            'https://docs.google.com/document/d/abc123/edit',
            'file:///etc/passwd',
            'https://docs.google.com/spreadsheets/d/abc 123/edit',
            'https://docs.google.com/spreadsheets/d/abc%2F..%2Fsecret/edit',
            'https://127.0.0.1/spreadsheets/d/abc123',
            'https://docs.google.com/spreadsheets/d/',
            'https://docs.google.com/spreadsheets/d/../secret',
            "https://docs.google.com/spreadsheets/d/abc123\n.evil",
            'not a url',
            'https://docs.google.com/spreadsheets/d/'.str_repeat('a', 129),
        ];
        foreach ($bad as $url) {
            $this->assertNull(GoogleSheet::spreadsheetId($url), $url);
            $this->actingAs($this->staff)
                ->from(route('admin.languages'))
                ->put(route('admin.languages.google'), ['google_sheet_url' => $url])
                ->assertRedirect(route('admin.languages'))
                ->assertSessionHasErrors('google_sheet_url');
        }
        Http::assertNothingSent();
        $this->assertNull($this->site->fresh()->google_sheet_url);

        $url = 'https://docs.google.com/spreadsheets/d/'.self::SHEET_ID.'/edit?usp=sharing#gid=0';
        $this->actingAs($this->staff)
            ->put(route('admin.languages.google'), ['google_sheet_url' => $url])
            ->assertRedirect(route('admin.languages'))
            ->assertSessionHas('status', 'Saved the Google Sheet link.');
        $this->assertSame($url, $this->site->fresh()->google_sheet_url);

        $this->actingAs($this->staff)->get(route('admin.languages'))
            ->assertOk()
            ->assertSee('Google Sheet')
            ->assertSee('Save link')
            ->assertSee('Open Google Sheet')
            ->assertSee('Sync all languages')
            ->assertSee('Download master sheet (all languages)')
            ->assertSee(self::SHEET_ID);

        $this->actingAs($this->staff)
            ->put(route('admin.languages.google'), ['google_sheet_url' => '   '])
            ->assertSessionHas('status', 'Removed the Google Sheet link.');
        $this->assertNull($this->site->fresh()->google_sheet_url);

        $teacher = User::factory()->create(['email' => 'teacher-gsheet@example.org', 'role' => 'teacher']);
        $this->actingAs($teacher)
            ->put(route('admin.languages.google'), ['google_sheet_url' => $url])
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_tricky_link_downloads_only_the_google_export(): void
    {
        $pasted = 'https://docs.google.com/spreadsheets/d/'.self::SHEET_ID.'/../../../etc/passwd?next=http://169.254.169.254/latest/meta-data';
        $this->assertSame(self::SHEET_ID, GoogleSheet::spreadsheetId($pasted));
        $this->site->forceFill(['google_sheet_url' => $pasted])->save();
        $this->add('Hebrew');
        $this->fakeSheet($this->workbook([
            $this->tab('Hebrew', ['Connection to the Rebbe.' => 'חיבור']),
        ]));

        $this->actingAs($this->staff)
            ->post(route('admin.languages.google.sync'))
            ->assertRedirect(route('admin.languages'))
            ->assertSessionHasNoErrors();

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && $request->url() === GoogleSheet::exportUrl(self::SHEET_ID);
        });
        $this->assertStringNotContainsString('passwd', GoogleSheet::exportUrl(self::SHEET_ID));
        $this->assertStringNotContainsString('169.254.169.254', GoogleSheet::exportUrl(self::SHEET_ID));
    }

    public function test_redirects_are_only_allowed_back_to_google(): void
    {
        $this->assertTrue(GoogleSheet::redirectHostAllowed('docs.google.com'));
        $this->assertTrue(GoogleSheet::redirectHostAllowed('doc-0g-48-docs.googleusercontent.com'));
        $this->assertTrue(GoogleSheet::redirectHostAllowed('accounts.google.com'));
        $this->assertFalse(GoogleSheet::redirectHostAllowed('evil.example'));
        $this->assertFalse(GoogleSheet::redirectHostAllowed('docs.google.com.evil.example'));
        $this->assertFalse(GoogleSheet::redirectHostAllowed('google.com.evil.com'));
        $this->assertFalse(GoogleSheet::redirectHostAllowed('169.254.169.254'));
        $this->assertFalse(GoogleSheet::redirectHostAllowed(''));
    }

    public function test_the_link_is_stored_for_the_site_being_edited(): void
    {
        $resources = 'https://docs.google.com/spreadsheets/d/'.self::SHEET_ID.'/edit';
        $this->actingAs($this->staff)
            ->put(route('admin.languages.google'), ['google_sheet_url' => $resources])
            ->assertRedirect();

        $other = Site::create([
            'name' => 'Camp',
            'slug' => 'camp',
            'addresses' => 'example.com/camp',
            'status' => 'not_imported',
        ]);
        CurrentSite::set($other);
        $camp = 'https://docs.google.com/spreadsheets/d/campSheet99/edit#gid=1';
        $this->actingAs($this->staff)
            ->put(route('admin.languages.google'), ['google_sheet_url' => $camp])
            ->assertRedirect()
            ->assertSessionHas('status', 'Saved the Google Sheet link.');

        $this->assertSame($resources, $this->site->fresh()->google_sheet_url);
        $this->assertSame($camp, $other->fresh()->google_sheet_url);
        $this->actingAs($this->staff)->get(route('admin.languages'))
            ->assertSee('campSheet99')
            ->assertDontSee(self::SHEET_ID);
    }

    public function test_master_sheet_has_one_tab_per_language_with_current_translations(): void
    {
        $this->actingAs($this->staff)->get(route('admin.languages.google.download'))
            ->assertRedirect(route('admin.languages'))
            ->assertSessionHasErrors(['google_sheet' => 'Add a language first.']);

        $hebrew = $this->add('Hebrew');
        $hebrew->forceFill(['google_sheet_tab' => 'Ivrit'])->save();
        $this->remember($hebrew, 'Connection to the Rebbe.', 'חיבור');
        $spanish = $this->add('Spanish');

        $response = $this->actingAs($this->staff)->get(route('admin.languages.google.download'))->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('languages.xlsx', (string) $response->headers->get('content-disposition'));

        $sheets = $this->read($response->getContent());
        $this->assertSame(['Ivrit', 'Spanish'], array_column($sheets, 'name'));
        $this->assertSame(['ID', 'English', 'Translation'], $sheets[0]['rows'][0]);
        $this->assertSame(['ID', 'English', 'Translation'], $sheets[1]['rows'][0]);
        $this->assertSame(SiteStrings::key('Connection to the Rebbe.'), $this->cell($sheets[0], 'Connection to the Rebbe.', 0));
        $this->assertSame('חיבור', $this->cell($sheets[0], 'Connection to the Rebbe.', 2));
        $this->assertSame('', $this->cell($sheets[1], 'Connection to the Rebbe.', 2));
        $this->assertSame('', $this->cell($sheets[0], 'Campaign', 2));
        $flat = $this->flat($sheets);
        $this->assertNotContains('Fill in the translation column next to each English word. Don\'t change the English column.', $flat);

        Http::assertNothingSent();
    }

    public function test_syncing_all_languages_uses_one_download(): void
    {
        $this->saveLink();
        $hebrew = $this->add('Hebrew');
        $spanish = $this->add('Spanish');
        $french = $this->add('French');
        $this->remember($french, 'Connection to the Rebbe.', 'Ancien');

        $this->fakeSheet($this->workbook([
            $this->tab('Notes', ['Connection to the Rebbe.' => 'WRONG']),
            $this->tab('Hebrew', [
                'Connection to the Rebbe.' => 'חיבור',
                'Campaign' => 'מבצע',
            ]),
            $this->tab('es', ['Campaign' => 'Campaña']),
        ]));

        $this->actingAs($this->staff)
            ->post(route('admin.languages.google.sync'))
            ->assertRedirect(route('admin.languages'))
            ->assertSessionHas('status', 'Synced 2 languages from the Google Sheet.')
            ->assertSessionHas('sheet_lines', [
                'French: no matching tab, so nothing was changed',
                'Hebrew: 2 translations',
                'Spanish: 1 translation',
            ]);

        Http::assertSentCount(1);
        $this->assertSame('חיבור', $this->translation($hebrew, 'Connection to the Rebbe.'));
        $this->assertSame('מבצע', $this->translation($hebrew, 'Campaign'));
        $this->assertSame('Campaña', $this->translation($spanish, 'Campaign'));
        $this->assertSame('', $this->translation($spanish, 'Connection to the Rebbe.'));
        $this->assertSame('Ancien', $this->translation($french, 'Connection to the Rebbe.'));
        $this->assertSame(1, $french->translations()->count());
        $this->assertTrue($hebrew->sheetUsers()->where('users.id', $this->staff->id)->exists());
        $this->assertFalse($french->sheetUsers()->where('users.id', $this->staff->id)->exists());

        $pack = $this->asPerson('ada@example.org', 'Teacher')
            ->getJson('/api/content/languages/'.$hebrew->id)
            ->assertOk()
            ->json();
        $this->assertSame('חיבור', $pack['strings']['Connection to the Rebbe.']);
        $this->assertSame('מבצע', $pack['strings']['Campaign']);

        $this->actingAs($this->staff)
            ->withSession([
                'status' => 'Synced 2 languages from the Google Sheet.',
                'sheet_lines' => [
                    'French: no matching tab, so nothing was changed',
                    'Hebrew: 2 translations',
                    'Spanish: 1 translation',
                ],
            ])
            ->get(route('admin.languages'))
            ->assertSee('Synced 2 languages from the Google Sheet.')
            ->assertSee('Hebrew: 2 translations')
            ->assertSee('Spanish: 1 translation')
            ->assertSee('French: no matching tab, so nothing was changed');
    }

    public function test_a_native_name_or_language_code_matches_the_tab(): void
    {
        $this->saveLink();
        $hebrew = $this->add('Hebrew');
        $spanish = $this->add('Spanish');
        $this->fakeSheet($this->workbook([
            $this->tab('עברית', ['Connection to the Rebbe.' => 'חיבור']),
            $this->tab('ES', ['Campaign' => 'Campaña']),
        ]));

        $this->actingAs($this->staff)
            ->post(route('admin.languages.google.sync'))
            ->assertRedirect()
            ->assertSessionHas('status', 'Synced 2 languages from the Google Sheet.');

        $this->assertSame('חיבור', $this->translation($hebrew, 'Connection to the Rebbe.'));
        $this->assertSame('Campaña', $this->translation($spanish, 'Campaign'));
    }

    public function test_syncing_one_language_leaves_the_others_alone(): void
    {
        $this->saveLink();
        $hebrew = $this->add('Hebrew');
        $spanish = $this->add('Spanish');
        $this->remember($hebrew, 'Connection to the Rebbe.', 'ישן');
        $this->remember($spanish, 'Campaign', 'Viejo');

        $this->fakeSheet($this->workbook([
            $this->tab('Hebrew', ['Connection to the Rebbe.' => 'חיבור']),
            $this->tab('Spanish', ['Campaign' => 'Campaña']),
        ]));

        $this->actingAs($this->staff)->get(route('admin.languages.show', $spanish))
            ->assertOk()
            ->assertSee('Sync from Google Sheet')
            ->assertSee('Open Google Sheet')
            ->assertSee('Or use an Excel file')
            ->assertSee('Download the sheet')
            ->assertSee('Leave the tab name blank to match a tab named Spanish, español, or es');

        $this->actingAs($this->staff)
            ->post(route('admin.languages.google.sync-one', $spanish), ['google_sheet_tab' => ''])
            ->assertRedirect(route('admin.languages.show', $spanish))
            ->assertSessionHas('status', 'Synced Spanish from the Google Sheet. 1 translation saved.');

        Http::assertSentCount(1);
        $this->assertSame('Campaña', $this->translation($spanish, 'Campaign'));
        $this->assertSame('ישן', $this->translation($hebrew, 'Connection to the Rebbe.'));
        $this->assertSame(1, $hebrew->translations()->count());
    }

    public function test_a_custom_tab_name_overrides_the_language_name(): void
    {
        $this->saveLink();
        $hebrew = $this->add('Hebrew');
        $this->remember($hebrew, 'Connection to the Rebbe.', 'ישן');
        $this->fakeSheet($this->workbook([
            $this->tab('Hebrew', ['Connection to the Rebbe.' => 'WRONG']),
            $this->tab('Ivrit', ['Connection to the Rebbe.' => 'חיבור']),
        ]));

        $this->actingAs($this->staff)
            ->post(route('admin.languages.google.sync-one', $hebrew), ['google_sheet_tab' => 'Ivrit'])
            ->assertRedirect(route('admin.languages.show', $hebrew))
            ->assertSessionHas('status', 'Synced Hebrew from the Google Sheet. 1 translation saved.');

        $this->assertSame('Ivrit', $hebrew->fresh()->google_sheet_tab);
        $this->assertSame('חיבור', $this->translation($hebrew, 'Connection to the Rebbe.'));

        $this->fakeSheet($this->workbook([
            $this->tab('Hebrew', ['Connection to the Rebbe.' => 'WRONG']),
            $this->tab('es', ['Campaign' => 'Campaña']),
        ]));
        $this->actingAs($this->staff)
            ->from(route('admin.languages.show', $hebrew))
            ->post(route('admin.languages.google.sync-one', $hebrew), ['google_sheet_tab' => 'Ivrit'])
            ->assertRedirect(route('admin.languages.show', $hebrew))
            ->assertSessionHasErrors(['google_sheet' => "Couldn't find a tab named Ivrit. Nothing was changed."]);

        $this->assertSame('Ivrit', $hebrew->fresh()->google_sheet_tab);
        $this->assertSame('חיבור', $this->translation($hebrew, 'Connection to the Rebbe.'));

        $this->actingAs($this->staff)
            ->from(route('admin.languages.show', $hebrew))
            ->post(route('admin.languages.google.sync-one', $hebrew), ['google_sheet_tab' => 'He:brew'])
            ->assertRedirect(route('admin.languages.show', $hebrew))
            ->assertSessionHasErrors('google_sheet_tab');
        $this->assertSame('Ivrit', $hebrew->fresh()->google_sheet_tab);
        Http::assertSentCount(1);
    }

    public function test_a_missing_or_unusable_tab_does_not_wipe_translations(): void
    {
        $this->saveLink();
        $hebrew = $this->add('Hebrew');
        $this->remember($hebrew, 'Connection to the Rebbe.', 'ישן');
        $this->fakeSheet($this->workbook([
            ['name' => 'Hebrew', 'rows' => [['Hello', 'there']]],
            $this->tab('Spanish', ['Campaign' => 'Campaña']),
        ]));

        $this->actingAs($this->staff)
            ->post(route('admin.languages.google.sync'))
            ->assertRedirect()
            ->assertSessionHas('status', 'Nothing was changed.')
            ->assertSessionHas('sheet_lines', [
                'Hebrew: The sheet needs a column named English and a column named Translation. Nothing was changed.',
            ]);
        $this->assertSame('ישן', $this->translation($hebrew, 'Connection to the Rebbe.'));

        $this->add('Spanish');
        $this->fakeSheet($this->workbook([
            ['name' => 'Hebrew', 'rows' => [['Hello']]],
        ]));
        $this->actingAs($this->staff)
            ->from(route('admin.languages.show', $hebrew))
            ->post(route('admin.languages.google.sync-one', $hebrew))
            ->assertSessionHasErrors(['google_sheet' => 'The sheet needs a column named English and a column named Translation.']);
        $this->assertSame('ישן', $this->translation($hebrew, 'Connection to the Rebbe.'));
    }

    public function test_a_private_sheet_or_sign_in_page_is_explained_and_nothing_is_wiped(): void
    {
        $this->saveLink();
        $hebrew = $this->add('Hebrew');
        $this->remember($hebrew, 'Connection to the Rebbe.', 'ישן');

        $cases = [
            Http::response('Sign in', 401, ['Content-Type' => 'text/html']),
            Http::response('Forbidden', 403),
            Http::response('<!DOCTYPE html><html><body>Sign in</body></html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            Http::response('<html><body>Sign in - Google Accounts</body></html>', 200),
        ];
        foreach ($cases as $response) {
            $this->replaceHttp();
            Http::fake([
                GoogleSheet::exportUrl(self::SHEET_ID) => $response,
            ]);
            $this->actingAs($this->staff)
                ->from(route('admin.languages'))
                ->post(route('admin.languages.google.sync'))
                ->assertRedirect(route('admin.languages'))
                ->assertSessionHasErrors(['google_sheet' => GoogleSheet::UNREADABLE]);
            $this->assertSame('ישן', $this->translation($hebrew, 'Connection to the Rebbe.'));
        }

        $this->fakeSheet('not a spreadsheet', 200, ['Content-Type' => 'text/plain']);
        $this->actingAs($this->staff)
            ->from(route('admin.languages.show', $hebrew))
            ->post(route('admin.languages.google.sync-one', $hebrew))
            ->assertSessionHasErrors(['google_sheet' => "Couldn't read that Google Sheet. Check the link and try again."]);
        $this->assertSame('ישן', $this->translation($hebrew, 'Connection to the Rebbe.'));
    }

    public function test_the_language_screen_explains_when_no_sheet_link_is_saved(): void
    {
        $hebrew = $this->add('Hebrew');
        $this->actingAs($this->staff)->get(route('admin.languages.show', $hebrew))
            ->assertOk()
            ->assertSee('Add the Google Sheet link on the')
            ->assertSee('Languages page')
            ->assertSee('Or use an Excel file')
            ->assertSee('Download the sheet')
            ->assertDontSee('Sync from Google Sheet');
    }

    public function test_sync_without_a_link_asks_for_one_and_does_not_fetch(): void
    {
        Http::fake(function () {
            $this->fail('No sheet link was saved, so nothing should be fetched.');
        });
        $this->actingAs($this->staff)
            ->from(route('admin.languages'))
            ->post(route('admin.languages.google.sync'))
            ->assertRedirect(route('admin.languages'))
            ->assertSessionHasErrors(['google_sheet' => 'Add a language first.']);

        $this->add('Hebrew');
        $this->actingAs($this->staff)
            ->from(route('admin.languages'))
            ->post(route('admin.languages.google.sync'))
            ->assertRedirect(route('admin.languages'))
            ->assertSessionHasErrors(['google_sheet' => 'Add the Google Sheet link on the Languages page first.']);
        Http::assertNothingSent();
    }

    private function saveLink(): void
    {
        $this->site->forceFill([
            'google_sheet_url' => 'https://docs.google.com/spreadsheets/d/'.self::SHEET_ID.'/edit?usp=sharing',
        ])->save();
    }

    private function replaceHttp(): void
    {
        $this->app->instance(Factory::class, new Factory);
        Http::clearResolvedInstances();
        Http::preventStrayRequests();
    }

    private function fakeSheet(string $bytes, int $status = 200, array $headers = []): void
    {
        $this->replaceHttp();
        Http::fake([
            GoogleSheet::exportUrl(self::SHEET_ID) => Http::response($bytes, $status, $headers ?: [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]),
        ]);
    }

    private function add(string $name): Language
    {
        $this->actingAs($this->staff)->post(route('admin.languages.store'), ['name' => $name])->assertRedirect();

        return Language::where('site_id', $this->site->id)->where('name', $name)->firstOrFail();
    }

    private function remember(Language $language, string $english, string $translation): void
    {
        Translation::create([
            'language_id' => $language->id,
            'source_key' => SiteStrings::key($english),
            'english' => $english,
            'translation' => $translation,
        ]);
    }

    private function translation(Language $language, string $english): ?string
    {
        return Translation::query()
            ->where('language_id', $language->id)
            ->where('source_key', SiteStrings::key($english))
            ->value('translation');
    }

    /** @param  array<string, string>  $translations */
    private function tab(string $name, array $translations): array
    {
        $rows = [['ID', 'English', 'Translation']];
        foreach (SiteStrings::forSite($this->site->id) as $english) {
            $rows[] = [SiteStrings::key($english), $english, $translations[$english] ?? ''];
        }

        return [
            'name' => $name,
            'rows' => $rows,
            'widths' => [0, 48, 48],
            'hidden' => [1],
        ];
    }

    /** @param  list<array{name: string, rows: list<list<string>>}>  $sheets */
    private function workbook(array $sheets): string
    {
        return Xlsx::build($sheets);
    }

    private function block(string $html): void
    {
        $page = Page::create([
            'site_id' => $this->site->id,
            'slug' => 'campaign',
            'position' => 1,
            'source_json' => '{}',
            'source_sha256' => hash('sha256', '{}'),
        ]);
        PageBlock::create([
            'page_id' => $page->id,
            'site_id' => $this->site->id,
            'block_key' => 'campaign',
            'position' => 0,
            'html' => $html,
        ]);
    }

    /** @return list<array{name: string, rows: list<list<string>>}> */
    private function read(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'out');
        file_put_contents($path, $bytes);
        try {
            return Xlsx::read($path);
        } finally {
            @unlink($path);
        }
    }

    /** @param  list<array{name: string, rows: list<list<string>>}>  $sheets */
    private function cell(array $sheets, string $english, int $column): string
    {
        foreach ($sheets['rows'] as $i => $row) {
            if ($i === 0) {
                continue;
            }
            if (($row[1] ?? '') === $english) {
                return (string) ($row[$column] ?? '');
            }
        }
        $this->fail('Missing row '.$english);

        return '';
    }

    /** @param  list<array{name: string, rows: list<list<string>>}>  $sheets */
    private function flat(array $sheets): array
    {
        $out = [];
        foreach ($sheets as $sheet) {
            foreach ($sheet['rows'] as $row) {
                foreach ($row as $cell) {
                    if ($cell !== '') {
                        $out[] = $cell;
                    }
                }
            }
        }

        return $out;
    }

    private function asPerson(string $email, string $role)
    {
        return $this->withToken('site-token')->withHeaders([
            'X-Resources-Email' => $email,
            'X-Resources-Role' => $role,
        ]);
    }
}
