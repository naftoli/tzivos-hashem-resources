<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Site pages › a part › Files: add new files onto that part, including a part that has none. */
class PagePartFileUploadTest extends TestCase
{
    use RefreshDatabase;

    private Page $page;

    private PageBlock $block;

    private PageBlock $empty;

    private User $admin;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        Storage::fake('public');
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        $this->site = Site::where('slug', 'resources')->firstOrFail();
        $this->page = Page::create(['site_id' => $this->site->id, 'slug' => 'date', 'position' => 1, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        $this->block = PageBlock::create(['page_id' => $this->page->id, 'site_id' => $this->site->id, 'block_key' => 'i666orders', 'position' => 0,
            'html' => '<section class="page" data-page="i666orders"><div class="sec"><div class="wrap"><h2>Orders</h2>'
                .'<div class="pagerow"><figure class="pageimg"><img class="zoom" data-img="i666orders" alt="page 1" loading="lazy"></figure></div>'
                .'<div class="imgbtns"><button class="imgbtn" data-full="i666orders">Full Screen</button><a class="imgbtn" href="pdfs/i666orders.pdf" target="_blank" rel="noopener">Print PDF</a></div>'
                .'</div></div></section>']);
        $this->empty = PageBlock::create(['page_id' => $this->page->id, 'site_id' => $this->site->id, 'block_key' => 'biur', 'position' => 1,
            'html' => '<section class="page" data-page="biur"><div class="sec"><div class="wrap"><h2>Biur Tefillah</h2><p>Words</p></div></div></section>']);
        $this->admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);
        User::factory()->create(['email' => 'teach@example.org', 'role' => 'teacher']);
        User::factory()->create(['email' => 'staff@example.org', 'role' => 'hq_staff']);
    }

    protected function tearDown(): void
    {
        CurrentSite::forget();
        parent::tearDown();
    }

    private function asPerson(string $email)
    {
        return $this->withToken('site-token')->withHeaders(['X-Resources-Email' => $email, 'X-Resources-Role' => 'Teacher']);
    }

    private function add(PageBlock $block, array $data)
    {
        return $this->actingAs($this->admin)->from(route('admin.pages.block.files', [$this->page, $block]))
            ->post(route('admin.pages.block.files.store', [$this->page, $block]), $data);
    }

    public function test_the_files_tab_offers_an_upload_even_when_the_part_has_no_files(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.pages.block.files', [$this->page, $this->empty]))->assertOk()->getContent();

        $this->assertStringContainsString('This part has no files.', $html);
        $this->assertStringContainsString('id="addFiles"', $html);
        $this->assertStringContainsString('name="files[]" multiple', $html);
        $this->assertStringContainsString('name="file_type"', $html);
        $this->assertStringContainsString('window.chunkedSend(form', $html);
        $this->assertDoesNotMatchRegularExpression('/id="addFilesInput"[^>]*accept=/', $html);
        foreach (Upload::TYPES as $label) {
            $this->assertStringContainsString('>'.$label.'</option>', $html);
        }
    }

    public function test_a_part_that_already_has_files_can_take_more_and_keeps_the_old_ones(): void
    {
        $with = $this->actingAs($this->admin)->get(route('admin.pages.block.files', [$this->page, $this->block]))->assertOk()->getContent();
        $this->assertStringContainsString('id="addFiles"', $with);
        $this->assertStringContainsString('>Remove</button>', $with);

        $this->add($this->block, [
            'file_type' => 'feature',
            'files' => [
                UploadedFile::fake()->image('sheet.png'),
                UploadedFile::fake()->create('extra.pdf', 8, 'application/pdf'),
                UploadedFile::fake()->create('notes.txt', 1, 'text/plain'),
            ],
        ])->assertRedirect()->assertSessionHas('status', 'Uploaded 3 file(s).');

        $this->assertSame(3, Upload::where('page_block_id', $this->block->id)->count());
        $saved = Upload::orderBy('id')->get();
        $this->assertSame(['sheet.png', 'extra.pdf', 'notes.txt'], $saved->pluck('original_name')->all());
        foreach ($saved as $u) {
            $this->assertSame('feature', $u->file_type);
            $this->assertSame('approved', $u->approval_status);
            $this->assertSame($this->admin->id, $u->uploaded_by);
            $this->assertSame('i666orders', $u->page_key);
            $this->assertTrue(Storage::disk('public')->exists($u->stored_path));
            $this->assertEqualsCanonicalizing(['hq_admin', 'hq_staff', 'teacher', 'base', 'news'], $u->permissions()->pluck('role')->all());
        }

        $html = $this->asPerson('teach@example.org')->getJson('/api/content/pages/i666orders')->assertOk()->json('html');
        $this->assertStringContainsString('data-img="i666orders"', $html);
        $this->assertStringContainsString('pdfs/i666orders.pdf', $html);
        $this->assertStringContainsString('?file='.$saved[0]->id, $html);
        $this->assertStringContainsString('class="card file-card"', $html);
        $this->assertStringContainsString('data-pdf-preview="/resources/siteApi.php?file='.$saved[1]->id.'"', $html);
        $this->assertStringContainsString('>extra</span>', $html);
        $this->assertStringContainsString('>notes</span>', $html);

        $tab = $this->actingAs($this->admin)->get(route('admin.pages.block.files', [$this->page, $this->block]))->assertOk()->getContent();
        $this->assertStringContainsString('Uploaded files for this part', $tab);
        $this->assertStringContainsString('sheet.png', $tab);
        $this->assertStringContainsString('extra.pdf', $tab);
        $this->assertStringContainsString('Upload new PDF', $tab);
        $this->assertStringContainsString('Upload new picture', $tab);

        $this->actingAs($this->admin)->post(route('admin.pages.block.files.remove', [$this->page, $this->block]), ['ref' => 'link:pdfs/i666orders.pdf'])->assertRedirect();
        $this->assertStringNotContainsString('pdfs/i666orders.pdf', $this->asPerson('teach@example.org')->getJson('/api/content/pages/i666orders')->json('html'));
        $this->assertStringContainsString('>extra</span>', $this->asPerson('hq@example.org')->getJson('/api/content/pages/i666orders')->json('html'));
    }

    public function test_a_part_with_no_files_gets_the_new_ones_and_lists_them(): void
    {
        $this->add($this->empty, [
            'file_type' => 'series',
            'files' => [UploadedFile::fake()->create('lesson.pdf', 4, 'application/pdf')],
        ])->assertSessionHas('status', 'Uploaded 1 file(s).');

        $u = Upload::where('original_name', 'lesson.pdf')->firstOrFail();
        $this->assertSame($this->empty->id, $u->page_block_id);
        $this->assertSame('biur', $u->page_key);
        $this->assertSame('series', $u->file_type);
        $this->assertSame(0, PageFileRule::count());

        $html = $this->asPerson('teach@example.org')->getJson('/api/content/pages/biur')->assertOk()->json('html');
        $this->assertStringContainsString('Biur Tefillah', $html);
        $this->assertStringContainsString('?file='.$u->id, $html);
        $this->assertStringContainsString('class="card file-card"', $html);
        $this->assertStringContainsString('data-pdf-preview=', $html);
        $this->assertStringContainsString('>lesson</span>', $html);

        $tab = $this->actingAs($this->admin)->get(route('admin.pages.block.files', [$this->page, $this->empty]))->assertOk()->getContent();
        $this->assertStringContainsString('lesson.pdf', $tab);
        $this->assertStringContainsString('Uploaded files for this part', $tab);
        $this->assertStringNotContainsString('This part has no files.', $tab);
    }

    public function test_hq_staff_can_add_files_and_a_teacher_cannot(): void
    {
        $staff = User::where('email', 'staff@example.org')->first();
        $this->actingAs($staff)->post(route('admin.pages.block.files.store', [$this->page, $this->empty]), [
            'file_type' => 'feature',
            'files' => [UploadedFile::fake()->create('from-staff.pdf', 2, 'application/pdf')],
        ])->assertRedirect()->assertSessionHas('status', 'Uploaded 1 file(s).');
        $this->assertSame('approved', Upload::where('original_name', 'from-staff.pdf')->firstOrFail()->approval_status);

        $teacher = User::where('email', 'teach@example.org')->first();
        $this->actingAs($teacher)->post(route('admin.pages.block.files.store', [$this->page, $this->empty]), [
            'file_type' => 'feature',
            'files' => [UploadedFile::fake()->create('nope.pdf', 2, 'application/pdf')],
        ])->assertRedirect(route('login'));
        $this->assertNull(Upload::where('original_name', 'nope.pdf')->first());
    }

    public function test_adding_files_needs_a_file_and_one_of_the_existing_types(): void
    {
        $this->add($this->block, ['file_type' => 'feature'])->assertSessionHasErrors('files');
        $this->add($this->block, ['files' => [UploadedFile::fake()->create('a.txt', 1, 'text/plain')]])->assertSessionHasErrors('file_type');
        $this->add($this->block, ['file_type' => 'made-up', 'files' => [UploadedFile::fake()->create('a.txt', 1, 'text/plain')]])->assertSessionHasErrors('file_type');
        $this->assertSame(0, Upload::count());

        $other = Page::create(['site_id' => $this->site->id, 'slug' => 'other', 'position' => 2, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        $this->addTo($other, $this->block, [
            'file_type' => 'feature',
            'files' => [UploadedFile::fake()->create('a.txt', 1, 'text/plain')],
        ])->assertNotFound();
        $this->assertSame(0, Upload::count());
    }

    private function addTo(Page $page, PageBlock $block, array $data)
    {
        return $this->actingAs($this->admin)->post(route('admin.pages.block.files.store', [$page, $block]), $data);
    }
}
