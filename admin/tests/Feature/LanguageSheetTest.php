<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\CurrentSite;
use App\Support\FileLanguage;
use App\Support\TranslationSheet;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LanguageSheetTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        Storage::fake('public');
        Mail::fake();
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        $this->site = Site::where('slug', 'resources')->firstOrFail();
        $this->staff = User::factory()->create(['email' => 'staff-lang@example.org', 'role' => 'hq_staff']);
        $this->block('<h1>Campaign</h1><p>Connection to the Rebbe.</p><a href="guides/notes.pdf">notes.pdf</a><a href="guides/notes.pdf">Print PDF</a>');
    }

    public function test_staff_add_a_language_and_the_sheet_lists_english_words_not_files(): void
    {
        $this->assertSame(0, Language::count());

        $this->actingAs($this->staff)->get(route('admin.languages'))
            ->assertOk()
            ->assertSee('Add a language')
            ->assertSee('No languages yet');

        $this->actingAs($this->staff)->post(route('admin.languages.store'), ['name' => 'Yiddish'])
            ->assertRedirect();

        $language = Language::firstOrFail();
        $this->assertSame('Yiddish', $language->name);
        $this->assertTrue($language->rtl);
        $this->assertSame(1, Language::count());

        $this->actingAs($this->staff)->post(route('admin.languages.store'), ['name' => 'English'])
            ->assertSessionHasErrors('name');
        $this->actingAs($this->staff)->post(route('admin.languages.store'), ['name' => 'yiddish'])
            ->assertSessionHasErrors('name');

        $hebrew = $this->add('Hebrew');
        $this->assertTrue($hebrew->rtl);
        $heimishe = $this->add('Heimishe Yiddish');
        $this->assertTrue($heimishe->rtl);
        $spanish = $this->add('Spanish');
        $this->assertFalse($spanish->rtl);

        $sheet = $this->actingAs($this->staff)->get(route('admin.languages.sheet', $language))->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $sheet->headers->get('content-type'));
        $rows = $this->rows($sheet->getContent());
        $flat = $this->flat($rows);

        foreach (TranslationSheet::INSTRUCTIONS as $line) {
            $this->assertContains($line, $flat);
        }
        $this->assertContains('Connection to the Rebbe.', $flat);
        $this->assertContains('Print PDF', $flat);
        $this->assertContains('Search the library…', $flat);
        $this->assertNotContains('notes.pdf', $flat);
        $english = $this->column($rows, 'English');
        $translation = $this->column($rows, 'Translation');
        $this->assertContains('Connection to the Rebbe.', $english);
        $this->assertSame(count($english), count($translation));
        $this->assertSame('', $translation[array_search('Connection to the Rebbe.', $english, true)]);
    }

    public function test_the_site_hides_a_language_until_it_has_a_translation(): void
    {
        $hebrew = $this->add('Hebrew');
        $yiddish = $this->add('Yiddish');

        $this->actingAs($this->staff)->get(route('admin.languages'))
            ->assertOk()
            ->assertSee('Hebrew')
            ->assertSee('Yiddish');

        $body = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/languages')->assertOk()->json();
        $this->assertSame([], $body['languages']);

        $pack = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/languages/'.$hebrew->id)->assertOk()->json();
        $this->assertSame([], $pack['strings']);

        $bytes = $this->actingAs($this->staff)->get(route('admin.languages.sheet', $yiddish))->getContent();
        $this->actingAs($this->staff)->post(route('admin.languages.upload', $yiddish), [
            'sheet' => $this->fill($bytes, ['Campaign' => '   ']),
        ])->assertRedirect();

        $body = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/languages')->assertOk()->json();
        $this->assertSame([], $body['languages']);

        $this->actingAs($this->staff)->post(route('admin.languages.upload', $yiddish), [
            'sheet' => $this->fill($bytes, ['Campaign' => 'קאמפיין']),
        ])->assertRedirect();

        $body = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/languages')->assertOk()->json();
        $this->assertSame(['Yiddish'], array_column($body['languages'], 'name'));
        $this->assertTrue($body['languages'][0]['rtl']);

        $this->actingAs($this->staff)->get(route('admin.languages'))
            ->assertOk()
            ->assertSee('Hebrew')
            ->assertSee('Yiddish');
    }

    public function test_uploading_the_sheet_and_files_shows_the_language_on_the_site(): void
    {
        $language = $this->add('Yiddish');
        $bytes = $this->actingAs($this->staff)->get(route('admin.languages.sheet', $language))->getContent();
        $sheet = $this->fill($bytes, [
            'Connection to the Rebbe.' => 'די פארבינדונג מיטן רבין.',
            'Campaign' => '',
        ]);
        $story = UploadedFile::fake()->createWithContent(
            'story.txt',
            'דער קינד איז אין שול און די מאַמע לייענט אַ בוך פֿאַר אים. דער טאָג איז שבת און די מאַמע איז דארט.'
        );
        $picture = UploadedFile::fake()->image('scan.png');

        $this->actingAs($this->staff)
            ->post(route('admin.languages.upload', $language), ['sheet' => $sheet, 'files' => [$story, $picture]])
            ->assertRedirect(route('admin.languages.show', $language));

        $page = $this->actingAs($this->staff)->get(route('admin.languages.show', $language))->assertOk();
        $page->assertSee('story.txt');
        $page->assertSee('scan.png');
        $page->assertSee('Detected');

        $storyRow = Upload::where('original_name', 'story.txt')->firstOrFail();
        $this->assertSame('Yiddish', $storyRow->language_label);
        $this->assertSame($language->id, $storyRow->language_id);
        $this->assertSame('Yiddish', $storyRow->detected_language);
        $pictureRow = Upload::where('original_name', 'scan.png')->firstOrFail();
        $this->assertNull($pictureRow->detected_language);
        $this->assertSame('Yiddish', $pictureRow->language_label);

        $body = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/languages')->assertOk()->json();
        $this->assertSame(['Yiddish'], array_column($body['languages'], 'name'));
        $this->assertTrue($body['languages'][0]['rtl']);

        $pack = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/languages/'.$language->id)->assertOk()->json();
        $this->assertSame('די פארבינדונג מיטן רבין.', $pack['strings']['Connection to the Rebbe.']);
        $this->assertArrayNotHasKey('Campaign', $pack['strings']);
        $names = array_column($pack['files'], 'name');
        $this->assertContains('story.txt', $names);
        $this->assertContains('scan.png', $names);

        $html = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/pages/campaign')->assertOk()->json('html');
        $this->assertStringContainsString('Connection to the Rebbe.', $html);
        $this->assertStringContainsString('Campaign', $html);

        Mail::assertNothingSent();
    }

    public function test_staff_can_change_a_detected_language(): void
    {
        $yiddish = $this->add('Yiddish');
        $hebrew = $this->add('Hebrew');
        $english = UploadedFile::fake()->createWithContent(
            'notes.txt',
            'The commander and the children have a mission for this week. They read the story together. The one Hebrew word is שלום.'
        );
        $this->actingAs($this->staff)->post(route('admin.languages.upload', $yiddish), ['files' => [$english]])->assertRedirect();

        $upload = Upload::where('original_name', 'notes.txt')->firstOrFail();
        $this->assertSame('English', $upload->detected_language);
        $this->assertSame('Yiddish', $upload->language_label);

        $this->actingAs($this->staff)->put(route('admin.languages.files.update', [$yiddish, $upload]), [
            'language_label' => 'Hebrew',
        ])->assertRedirect();

        $upload->refresh();
        $this->assertSame('Hebrew', $upload->language_label);
        $this->assertSame($hebrew->id, $upload->language_id);
        $this->assertSame('English', $upload->detected_language);
        $this->assertTrue($upload->language_staff_set);

        $names = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/languages/'.$yiddish->id)->json('files');
        $this->assertNotContains('notes.txt', array_column($names, 'name'));
        $hebrewFiles = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/languages/'.$hebrew->id)->json('files');
        $this->assertContains('notes.txt', array_column($hebrewFiles, 'name'));

        $this->actingAs($this->staff)->put(route('admin.languages.files.update', [$hebrew, $upload]), [
            'language_label' => '',
        ])->assertRedirect();
        $this->assertNull($upload->fresh()->language_label);
    }

    public function test_a_scanned_pdf_stays_unset_until_staff_set_it(): void
    {
        $language = $this->add('Yiddish');
        $pdf = UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.1\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $this->actingAs($this->staff)->post(route('admin.languages.upload', $language), ['files' => [$pdf]])->assertRedirect();

        $upload = Upload::where('original_name', 'scan.pdf')->firstOrFail();
        $this->assertNull($upload->detected_language);

        $this->actingAs($this->staff)->get(route('admin.uploads.edit', $upload))
            ->assertOk()
            ->assertSee('Detected from the file: Not set');
        $this->actingAs($this->staff)->put(route('admin.uploads.update', $upload), $this->editBody($upload, 'Yiddish'))
            ->assertRedirect();
        $this->assertSame('Yiddish', $upload->fresh()->language_label);
    }

    public function test_new_english_words_are_on_the_next_sheet_and_the_uploader_is_told(): void
    {
        $language = $this->add('Yiddish');
        $bytes = $this->actingAs($this->staff)->get(route('admin.languages.sheet', $language))->getContent();
        $this->actingAs($this->staff)->post(route('admin.languages.upload', $language), [
            'sheet' => $this->fill($bytes, ['Connection to the Rebbe.' => 'פארבינדונג']),
        ])->assertRedirect();

        $other = User::factory()->create(['email' => 'other-lang@example.org', 'role' => 'hq_staff']);
        $this->actingAs($this->staff)->get(route('dashboard'))->assertOk()->assertDontSee('English words on the site changed');
        $this->actingAs($other)->get(route('dashboard'))->assertOk()->assertDontSee('English words on the site changed');

        $block = PageBlock::where('block_key', 'campaign')->firstOrFail();
        $block->update(['html' => $block->html.'<p>A new sentence for the commanders.</p>']);

        $this->actingAs($other)->get(route('dashboard'))->assertOk()->assertDontSee('English words on the site changed');
        $this->actingAs($this->staff)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('English words on the site changed for Yiddish');

        $again = $this->actingAs($this->staff)->get(route('admin.languages.sheet', $language))->getContent();
        $this->assertContains('A new sentence for the commanders.', $this->flat($this->rows($again)));

        $this->actingAs($this->staff)->post(route('admin.languages.upload', $language), [
            'sheet' => $this->fill($again, []),
        ])->assertRedirect();
        $this->actingAs($this->staff)->get(route('dashboard'))->assertOk()->assertDontSee('English words on the site changed');
        Mail::assertNothingSent();
    }

    public function test_only_hq_admin_and_hq_staff_use_the_language_screen(): void
    {
        $admin = User::factory()->create(['email' => 'admin-lang@example.org', 'role' => 'hq_admin']);
        $this->actingAs($admin)->get(route('admin.languages'))->assertOk()->assertSee('Add a language');

        foreach (['teacher', 'base', 'news'] as $role) {
            $user = User::factory()->create(['email' => $role.'-lang@example.org', 'role' => $role]);
            $this->actingAs($user)->get(route('admin.languages'))->assertRedirect(route('login'));
            $this->assertGuest();
        }
    }

    public function test_choices_include_the_detectable_languages(): void
    {
        $this->assertContains('Heimishe Yiddish', FileLanguage::choices($this->site->id));
        $this->assertContains('English', FileLanguage::choices($this->site->id));
        $this->add('French');
        $this->assertContains('French', FileLanguage::choices($this->site->id));
    }

    private function add(string $name): Language
    {
        $this->actingAs($this->staff)->post(route('admin.languages.store'), ['name' => $name])->assertRedirect();

        return Language::where('site_id', $this->site->id)->where('name', $name)->firstOrFail();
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

    /** @param  array<string, string>  $translations */
    private function fill(string $bytes, array $translations): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet');
        file_put_contents($path, $bytes);
        $sheets = Xlsx::read($path);
        @unlink($path);
        foreach ($sheets as &$sheet) {
            if ($sheet['name'] !== 'Translations') {
                continue;
            }
            foreach ($sheet['rows'] as $i => $row) {
                if ($i === 0) {
                    continue;
                }
                $english = $row[1] ?? '';
                if (array_key_exists($english, $translations)) {
                    $sheet['rows'][$i][2] = $translations[$english];
                }
            }
        }
        unset($sheet);
        $built = Xlsx::build(array_map(fn (array $sheet) => [
            'name' => $sheet['name'],
            'rows' => $sheet['rows'],
            'widths' => $sheet['name'] === 'Translations' ? [18, 80, 80] : [120],
        ], $sheets));

        return UploadedFile::fake()->createWithContent('Yiddish.xlsx', $built);
    }

    /** @return list<array{name: string, rows: list<list<string>>}> */
    private function rows(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'out');
        file_put_contents($path, $bytes);
        $rows = Xlsx::read($path);
        @unlink($path);

        return $rows;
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

    /**
     * @param  list<array{name: string, rows: list<list<string>>}>  $sheets
     * @return list<string>
     */
    private function column(array $sheets, string $heading): array
    {
        $out = [];
        foreach ($sheets as $sheet) {
            $index = null;
            foreach ($sheet['rows'] as $i => $row) {
                if ($index === null) {
                    $found = array_search($heading, $row, true);
                    if ($found !== false) {
                        $index = $found;
                    }

                    continue;
                }
                $out[] = $row[$index] ?? '';
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function editBody(Upload $upload, string $language): array
    {
        $perm = [];
        foreach (array_keys(User::ROLES) as $role) {
            if ($role === 'hq_admin') {
                continue;
            }
            $perm[$role] = ['on' => '1', 'mode' => 'always'];
        }

        return [
            'page_url' => 'https://tzivoshashem.com/resources/site/#/campaign',
            'file_type' => 'feature',
            'language_label' => $language,
            'perm' => $perm,
        ];
    }

    private function asPerson(string $email, string $role)
    {
        return $this->withToken('site-token')->withHeaders([
            'X-Resources-Email' => $email,
            'X-Resources-Role' => $role,
        ]);
    }
}
