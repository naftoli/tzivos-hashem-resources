<?php

namespace Tests\Feature;

use App\Models\FileScopeRule;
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

/**
 * Features can be closed (hidden, files kept) or only their files deleted; a new PDF for an existing one is
 * either a replacement or added beside it; and Upload Full Hachayols also takes many files for one feature.
 */
class FeatureFilesAndPdfReplaceTest extends TestCase
{
    use RefreshDatabase;

    private Page $page;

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
        $this->admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);
        User::factory()->create(['email' => 'teach@example.org', 'role' => 'teacher']);
        User::factory()->create(['email' => 'staff@example.org', 'role' => 'hq_staff']);
        // the parsha page with the feature cards, and three weekly features (each with a picture and a Print PDF)
        PageBlock::create(['page_id' => $this->page->id, 'site_id' => $this->site->id, 'block_key' => 'dpNoach', 'position' => 0,
            'html' => '<section class="page" data-page="dpNoach"><div class="sec"><div class="wrap"><h2>Noach</h2><div class="cards"><button class="card" data-go="i666orders"><div class="in">Orders</div></button><button class="card" data-go="i666rebbe"><div class="in">Rebbe</div></button></div></div></div></section>']);
        foreach (['i666orders' => 'Orders from Our General', 'i666rebbe' => 'Rebbe Story', 'i667orders' => 'Orders from Our General'] as $key => $ribbon) {
            PageBlock::create(['page_id' => $this->page->id, 'site_id' => $this->site->id, 'block_key' => $key, 'position' => 1,
                'html' => '<section class="page" data-page="'.$key.'"><div class="sec"><div class="wrap"><div class="item"><div class="rw"><span class="ribbon c-red big">'.$ribbon.'</span></div><div class="titlerow"><h1>Title '.$key.'</h1></div>'
                    .'<div class="pagerow"><figure class="pageimg"><img class="zoom" data-img="'.$key.'" alt="page 1" loading="lazy"></figure></div>'
                    .'<div class="imgbtns"><button class="imgbtn" data-full="'.$key.'">Full Screen</button><a class="imgbtn" href="pdfs/'.$key.'.pdf" target="_blank" rel="noopener">Print PDF</a></div></div></div></div></section>']);
        }
    }

    protected function tearDown(): void
    {
        CurrentSite::forget();
        parent::tearDown();
    }

    private function block(string $key): PageBlock
    {
        return PageBlock::where('block_key', $key)->firstOrFail();
    }

    private function upload(string $key, string $name = 'x.pdf'): Upload
    {
        Storage::disk('public')->put('uploads/'.$name, '%PDF');
        $u = Upload::create(['site_id' => $this->site->id, 'original_name' => $name, 'stored_path' => 'uploads/'.$name, 'size' => 4, 'mime_type' => 'application/pdf',
            'page_key' => $key, 'page_block_id' => $this->block($key)->id, 'uploaded_by' => $this->admin->id]);
        foreach (['hq_staff', 'teacher', 'base', 'news'] as $role) {
            $u->permissions()->create(['role' => $role, 'mode' => 'always']);
        }

        return $u;
    }

    private function asPerson(string $email)
    {
        return $this->withToken('site-token')->withHeaders(['X-Resources-Email' => $email, 'X-Resources-Role' => 'Teacher']);
    }

    private function partAs(string $key, string $email): string
    {
        return $this->asPerson($email)->getJson('/api/content/pages/'.$key)->assertOk()->json('html');
    }

    private function postFiles(string $route, array $data)
    {
        return $this->actingAs($this->admin)->from(route('admin.files'))->post(route($route), $data);
    }

    // ---- 1. Close, or delete only the files ----

    public function test_every_feature_box_has_close_and_delete_files_but_a_whole_hachayol_keeps_remove(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.files'))->assertOk()->getContent();

        $this->assertStringContainsString('data-confirm="Close Orders from Our General (all weeks)? It is hidden on the site for everyone until you reopen it. Its files are kept."', $html);
        $this->assertStringContainsString('data-confirm="Delete only the files of Orders from Our General (all weeks)? The feature stays on the site.', $html);
        $this->assertStringContainsString('data-confirm="Close Orders from Our General · Hachayol #666', $html);
        $this->assertStringContainsString('data-confirm="Delete only the files of Orders from Our General · Hachayol #666', $html);
        $this->assertStringContainsString('action="'.route('admin.files.delete-files').'"', $html);
        $this->assertStringContainsString('>Delete files</button>', $html);
        $this->assertStringContainsString('>Close</button>', $html);
        $this->assertStringNotContainsString('data-confirm="Close Hachayol', $html, 'a whole Hachayol is still removed, not closed');
    }

    public function test_closing_a_feature_hides_it_and_keeps_its_files_and_reopen_brings_it_back(): void
    {
        $up = $this->upload('i666orders');
        $this->postFiles('admin.files.remove', ['scope' => 'feature', 'key' => 'orders'])
            ->assertRedirect(route('admin.files').'#feature-orders')
            ->assertSessionHas('status', 'Closed Orders from Our General (all weeks). Its files are kept. You can reopen it here.');

        $this->asPerson('teach@example.org')->getJson('/api/content/pages/i666orders')->assertNotFound();
        $this->assertNull($up->fresh()->deleted_at, 'its files are kept');
        $this->assertSame(0, PageFileRule::count());

        $closed = $this->actingAs($this->admin)->get(route('admin.files'))->getContent();
        $this->assertStringContainsString('>Closed</span>', $closed);
        $this->assertStringContainsString('>Reopen</button>', $closed);

        $this->postFiles('admin.files.restore', ['scope' => 'feature', 'key' => 'orders'])
            ->assertSessionHas('status', 'Reopened Orders from Our General (all weeks).');
        $this->assertStringContainsString('pdfs/i666orders.pdf', $this->partAs('i666orders', 'teach@example.org'));
    }

    public function test_delete_files_on_a_feature_deletes_only_its_files_in_every_week_and_leaves_the_feature(): void
    {
        $a = $this->upload('i666orders', 'a.pdf');
        $b = $this->upload('i667orders', 'b.pdf');
        $other = $this->upload('i666rebbe', 'r.pdf');

        $this->postFiles('admin.files.delete-files', ['scope' => 'feature', 'key' => 'orders'])
            ->assertRedirect(route('admin.files').'#feature-orders')
            ->assertSessionHas('status', 'Deleted 6 file(s) of Orders from Our General (all weeks). The feature stays.');

        // uploaded files: deleted (kept in storage, restorable), only for this feature
        $this->assertTrue($a->fresh()->trashed());
        $this->assertTrue($b->fresh()->trashed());
        $this->assertTrue($a->fresh()->deleted_by_admin);
        $this->assertSame($this->admin->id, $a->fresh()->deleted_by);
        $this->assertFalse($other->fresh()->trashed());
        $this->assertTrue(Storage::disk('public')->exists('uploads/a.pdf'));
        // the files in the feature's own page: off the site, per file
        foreach (['i666orders', 'i667orders'] as $key) {
            $html = $this->partAs($key, 'teach@example.org');
            $this->assertStringNotContainsString('pdfs/'.$key.'.pdf', $html);
            $this->assertStringNotContainsString('data-img', $html);
            $this->assertStringContainsString('Title '.$key, $html, 'the feature itself stays');
        }
        $this->assertStringContainsString('pdfs/i666rebbe.pdf', $this->partAs('i666rebbe', 'teach@example.org'));
        // the feature is not closed
        $this->assertSame(0, FileScopeRule::count());
        $this->assertStringContainsString('data-go="i666orders"', $this->asPerson('teach@example.org')->getJson('/api/content/pages/dpNoach')->json('html'));

        $a->fresh()->restore();
        $this->assertFalse($a->fresh()->trashed());
    }

    public function test_delete_files_on_a_feature_in_one_week_only_touches_that_week(): void
    {
        $a = $this->upload('i666orders', 'a.pdf');
        $b = $this->upload('i667orders', 'b.pdf');

        $this->postFiles('admin.files.delete-files', ['scope' => 'part', 'key' => 'i666orders'])
            ->assertRedirect(route('admin.files').'#part-i666orders')
            ->assertSessionHas('status', 'Deleted 3 file(s) of Orders from Our General · Hachayol #666. The feature stays.');

        $this->assertTrue($a->fresh()->trashed());
        $this->assertFalse($b->fresh()->trashed());
        $this->assertStringNotContainsString('pdfs/i666orders.pdf', $this->partAs('i666orders', 'teach@example.org'));
        $this->assertStringContainsString('pdfs/i667orders.pdf', $this->partAs('i667orders', 'teach@example.org'));
    }

    public function test_delete_files_says_so_when_there_is_nothing_to_delete(): void
    {
        $this->postFiles('admin.files.delete-files', ['scope' => 'part', 'key' => 'i666orders'])->assertSessionHas('status', 'Deleted 2 file(s) of Orders from Our General · Hachayol #666. The feature stays.');
        $this->postFiles('admin.files.delete-files', ['scope' => 'part', 'key' => 'i666orders'])
            ->assertSessionHas('status', 'Orders from Our General · Hachayol #666 has no files to delete.');
    }

    public function test_delete_files_is_for_features_only_and_for_hq_admin_only(): void
    {
        $this->postFiles('admin.files.delete-files', ['scope' => 'issue', 'key' => '666'])->assertNotFound();
        $this->postFiles('admin.files.delete-files', ['scope' => 'feature', 'key' => 'nothing'])->assertNotFound();
        $this->postFiles('admin.files.delete-files', ['scope' => 'part', 'key' => 'i666nothing'])->assertNotFound();
        $this->assertSame(0, PageFileRule::count());

        $staff = User::where('email', 'staff@example.org')->first();
        $teacher = User::where('email', 'teach@example.org')->first();
        $this->actingAs($staff)->post(route('admin.files.delete-files'), ['scope' => 'feature', 'key' => 'orders'])->assertStatus(403);
        $this->actingAs($teacher)->post(route('admin.files.delete-files'), ['scope' => 'feature', 'key' => 'orders'])->assertRedirect(route('login'));
        $this->assertSame(0, PageFileRule::count());
    }

    // ---- 2. A new PDF for an existing one: replace it, or add it beside it ----

    private function newPdf(string $name = 'new.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 20, 'application/pdf');
    }

    private function swapPdf(PageBlock $block, array $data)
    {
        return $this->actingAs($this->admin)->from(route('admin.pages.block.files', [$this->page, $block]))
            ->post(route('admin.pages.block.files.replace', [$this->page, $block]), $data);
    }

    public function test_the_files_screen_asks_replace_or_add_for_each_pdf_and_picture(): void
    {
        $this->upload('i666orders', 'old.pdf');
        $html = $this->actingAs($this->admin)->get(route('admin.pages.block.files', [$this->page, $this->block('i666orders')]))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'class="pdf-swap" data-swap>'), 'the page PDF and the uploaded PDF');
        $this->assertSame(1, substr_count($html, 'data-kind="picture"'), 'the page picture');
        $this->assertStringContainsString('Upload new PDF', $html);
        $this->assertStringContainsString('Upload new picture', $html);
        $this->assertStringContainsString('Replace the existing PDF, or add the new one beside it?', $html);
        $this->assertStringContainsString('Replace the existing picture, or add the new one beside it?', $html);
        $this->assertStringContainsString('>Replace</button>', $html);
        $this->assertStringContainsString('>Add beside it</button>', $html);
        $this->assertStringContainsString('name="ref" value="link:pdfs/i666orders.pdf"', $html);
        $this->assertStringContainsString('name="ref" value="img:i666orders"', $html);
        $this->assertStringContainsString('name="image"', $html);
    }

    public function test_replace_puts_the_new_pdf_in_the_place_of_a_pdf_on_the_page(): void
    {
        $block = $this->block('i666orders');
        $this->swapPdf($block, ['ref' => 'link:pdfs/i666orders.pdf', 'mode' => 'replace', 'pdf' => $this->newPdf('fresh.pdf')])
            ->assertRedirect()->assertSessionHas('status', 'Replaced it with fresh.pdf.');

        $new = Upload::where('original_name', 'fresh.pdf')->firstOrFail();
        $this->assertSame($block->id, $new->page_block_id);
        $this->assertSame('i666orders', $new->page_key);
        $this->assertTrue(Storage::disk('public')->exists($new->stored_path));
        $this->assertTrue((bool) PageFileRule::where('page_block_id', $block->id)->where('ref', 'link:pdfs/i666orders.pdf')->first()->removed);

        $html = $this->partAs('i666orders', 'teach@example.org');
        $this->assertStringNotContainsString('pdfs/i666orders.pdf', $html);
        $this->assertStringContainsString('?file='.$new->id, $html);
        $this->assertStringContainsString('>fresh</a>', $html);
        // the same people could see the old one, so the same people see the new one
        $this->assertTrue($new->permissions()->where('role', 'teacher')->exists());
        $this->assertTrue($new->permissions()->where('role', 'hq_admin')->exists());
    }

    public function test_add_keeps_the_old_pdf_and_puts_the_new_one_beside_it(): void
    {
        $block = $this->block('i666orders');
        $this->swapPdf($block, ['ref' => 'link:pdfs/i666orders.pdf', 'mode' => 'add', 'pdf' => $this->newPdf('extra.pdf')])
            ->assertRedirect()->assertSessionHas('status', 'Added extra.pdf beside it.');

        $new = Upload::where('original_name', 'extra.pdf')->firstOrFail();
        $this->assertSame(0, PageFileRule::count(), 'the old one is not touched');
        $html = $this->partAs('i666orders', 'teach@example.org');
        $this->assertStringContainsString('pdfs/i666orders.pdf', $html);
        $this->assertStringContainsString('?file='.$new->id, $html);
    }

    public function test_the_new_pdf_keeps_who_can_see_the_old_one(): void
    {
        $block = $this->block('i666orders');
        PageFileRule::create(['page_block_id' => $block->id, 'ref' => 'link:pdfs/i666orders.pdf', 'roles' => ['hq_staff']]);
        $this->swapPdf($block, ['ref' => 'link:pdfs/i666orders.pdf', 'mode' => 'add', 'pdf' => $this->newPdf('staff.pdf')])->assertRedirect();

        $new = Upload::where('original_name', 'staff.pdf')->firstOrFail();
        $this->assertEqualsCanonicalizing(['hq_admin', 'hq_staff'], $new->permissions()->pluck('role')->all());
    }

    public function test_replace_on_an_uploaded_pdf_deletes_the_old_upload_and_add_keeps_it(): void
    {
        $block = $this->block('i666orders');
        $old = $this->upload('i666orders', 'old.pdf');
        $old->update(['file_type' => 'feature']);

        $this->swapPdf($block, ['upload' => $old->id, 'mode' => 'add', 'pdf' => $this->newPdf('beside.pdf')])->assertRedirect();
        $this->assertFalse($old->fresh()->trashed());
        $beside = Upload::where('original_name', 'beside.pdf')->firstOrFail();
        $this->assertSame('feature', $beside->file_type);
        $this->assertEqualsCanonicalizing(['hq_admin', 'hq_staff', 'teacher', 'base', 'news'], $beside->permissions()->pluck('role')->all());

        $this->swapPdf($block, ['upload' => $old->id, 'mode' => 'replace', 'pdf' => $this->newPdf('instead.pdf')])
            ->assertSessionHas('status', 'Replaced it with instead.pdf.');
        $this->assertTrue($old->fresh()->trashed(), 'restorable from Deleted on Upload files');
        $this->assertTrue(Storage::disk('public')->exists($old->stored_path));
        $this->assertNotNull(Upload::where('original_name', 'instead.pdf')->first());
    }

    public function test_replace_needs_a_choice_a_pdf_and_a_file_of_this_part(): void
    {
        $block = $this->block('i666orders');
        $this->swapPdf($block, ['ref' => 'link:pdfs/i666orders.pdf', 'pdf' => $this->newPdf()])->assertSessionHasErrors('mode');
        $this->swapPdf($block, ['ref' => 'link:pdfs/i666orders.pdf', 'mode' => 'maybe', 'pdf' => $this->newPdf()])->assertSessionHasErrors('mode');
        $this->swapPdf($block, ['ref' => 'link:pdfs/i666orders.pdf', 'mode' => 'add'])->assertSessionHasErrors('pdf');
        $this->swapPdf($block, ['ref' => 'link:pdfs/i666orders.pdf', 'mode' => 'add', 'pdf' => UploadedFile::fake()->create('a.txt', 3, 'text/plain')])->assertSessionHasErrors('pdf');
        $this->swapPdf($block, ['ref' => 'link:pdfs/other.pdf', 'mode' => 'add', 'pdf' => $this->newPdf()])->assertNotFound();
        $elsewhere = $this->upload('i667orders', 'else.pdf');
        $this->swapPdf($block, ['upload' => $elsewhere->id, 'mode' => 'replace', 'pdf' => $this->newPdf()])->assertNotFound();
        $this->assertFalse($elsewhere->fresh()->trashed());
        $this->assertSame(1, Upload::count(), 'nothing was saved');
    }

    public function test_only_hq_can_replace_a_pdf(): void
    {
        $block = $this->block('i666orders');
        $teacher = User::where('email', 'teach@example.org')->first();
        $this->actingAs($teacher)->post(route('admin.pages.block.files.replace', [$this->page, $block]), ['ref' => 'link:pdfs/i666orders.pdf', 'mode' => 'add', 'pdf' => $this->newPdf()])->assertRedirect(route('login'));
        $this->assertSame(0, Upload::count());
    }

    public function test_replace_puts_the_new_picture_in_the_place_of_a_picture_on_the_page(): void
    {
        $block = $this->block('i666orders');
        $this->swapPdf($block, ['ref' => 'img:i666orders', 'mode' => 'replace', 'image' => UploadedFile::fake()->image('fresh.png')])
            ->assertRedirect()->assertSessionHas('status', 'Replaced it with fresh.png.');

        $new = Upload::where('original_name', 'fresh.png')->firstOrFail();
        $this->assertSame($block->id, $new->page_block_id);
        $this->assertTrue(Storage::disk('public')->exists($new->stored_path));
        $this->assertTrue((bool) PageFileRule::where('page_block_id', $block->id)->where('ref', 'img:i666orders')->first()->removed);

        $html = $this->partAs('i666orders', 'teach@example.org');
        $this->assertStringNotContainsString('data-img="i666orders"', $html);
        $this->assertStringContainsString('?file='.$new->id, $html);
        $this->assertStringContainsString('pdfs/i666orders.pdf', $html, 'the PDF on the page is not touched');
        $this->assertTrue($new->permissions()->where('role', 'teacher')->exists());
    }

    public function test_add_keeps_the_old_picture_and_puts_the_new_one_beside_it(): void
    {
        $block = $this->block('i666orders');
        $this->swapPdf($block, ['ref' => 'img:i666orders', 'mode' => 'add', 'image' => UploadedFile::fake()->image('extra.jpg')])
            ->assertRedirect()->assertSessionHas('status', 'Added extra.jpg beside it.');

        $new = Upload::where('original_name', 'extra.jpg')->firstOrFail();
        $this->assertSame(0, PageFileRule::count(), 'the old picture is not touched');
        $html = $this->partAs('i666orders', 'teach@example.org');
        $this->assertStringContainsString('data-img="i666orders"', $html);
        $this->assertStringContainsString('?file='.$new->id, $html);
    }

    public function test_replace_on_an_uploaded_picture_deletes_the_old_upload_and_add_keeps_it(): void
    {
        $block = $this->block('i666orders');
        Storage::disk('public')->put('uploads/old.png', 'png');
        $old = Upload::create(['site_id' => $this->site->id, 'original_name' => 'old.png', 'stored_path' => 'uploads/old.png', 'size' => 3, 'mime_type' => 'image/png',
            'page_key' => 'i666orders', 'page_block_id' => $block->id, 'uploaded_by' => $this->admin->id, 'file_type' => 'artwork']);
        $old->permissions()->create(['role' => 'teacher', 'mode' => 'always']);

        $this->swapPdf($block, ['upload' => $old->id, 'mode' => 'add', 'image' => UploadedFile::fake()->image('beside.png')])->assertRedirect();
        $this->assertFalse($old->fresh()->trashed());
        $beside = Upload::where('original_name', 'beside.png')->firstOrFail();
        $this->assertSame('artwork', $beside->file_type);
        $this->assertTrue($beside->permissions()->where('role', 'teacher')->exists());

        $this->swapPdf($block, ['upload' => $old->id, 'mode' => 'replace', 'image' => UploadedFile::fake()->image('instead.png')])
            ->assertSessionHas('status', 'Replaced it with instead.png.');
        $this->assertTrue($old->fresh()->trashed(), 'restorable from Deleted on Upload files');
        $this->assertTrue(Storage::disk('public')->exists($old->stored_path));
        $this->assertNotNull(Upload::where('original_name', 'instead.png')->first());
    }

    public function test_a_picture_replace_needs_a_picture(): void
    {
        $block = $this->block('i666orders');
        $this->swapPdf($block, ['ref' => 'img:i666orders', 'mode' => 'add'])->assertSessionHasErrors('image');
        $this->swapPdf($block, ['ref' => 'img:i666orders', 'mode' => 'add', 'image' => UploadedFile::fake()->create('notes.txt', 1, 'text/plain')])->assertSessionHasErrors('image');
        $this->swapPdf($block, ['ref' => 'img:i666orders', 'mode' => 'add', 'pdf' => $this->newPdf()])->assertSessionHasErrors('image');
        $this->swapPdf($block, ['ref' => 'img:other', 'mode' => 'add', 'image' => UploadedFile::fake()->image('a.png')])->assertNotFound();
        $this->assertSame(0, Upload::count());
    }

    // ---- 3. Upload Full Hachayols also takes many files for one feature ----

    public function test_upload_full_hachayols_also_offers_many_files_and_a_folder(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.hachayols'))->assertOk()->getContent();

        $this->assertStringContainsString('Choose PDFs', $html);   // whole Hachayols, as before
        $this->assertStringContainsString('Many files', $html);
        $this->assertStringContainsString('Send all of these to one page', $html);
        $this->assertStringContainsString('Not sure', $html);
        $this->assertStringContainsString(route('admin.hachayols.files.sort'), $html);
        $this->assertStringContainsString('id="bfFiles" multiple', $html);
        $this->assertStringContainsString('id="bfFolder" webkitdirectory', $html);
        $this->assertStringContainsString('action="'.route('admin.uploads.store').'"', $html);
        $this->assertStringContainsString('name="page_url"', $html);
        $this->assertStringContainsString('name="file_type"', $html);
        $this->assertStringContainsString('name="perm[teacher][on]"', $html);
    }

    public function test_many_files_of_any_kind_are_saved_for_the_chosen_feature(): void
    {
        $files = [
            UploadedFile::fake()->image('p1.jpg'), UploadedFile::fake()->image('p2.jpg'), UploadedFile::fake()->image('p3.jpg'),
            UploadedFile::fake()->create('part-a.pdf', 5, 'application/pdf'), UploadedFile::fake()->create('notes.txt', 1, 'text/plain'),
        ];
        $this->actingAs($this->admin)->postJson(route('admin.uploads.store'), [
            'page_url' => 'https://tzivoshashem.com/resources/site/#/i666orders',
            'file_type' => 'feature',
            'perm' => ['teacher' => ['on' => '1', 'mode' => 'always']],
            'files' => $files,
        ])->assertOk()->assertJson(['ok' => true, 'saved' => 5]);

        $block = $this->block('i666orders');
        $this->assertSame(5, Upload::where('page_block_id', $block->id)->count());
        $this->assertSame(['p1.jpg', 'p2.jpg', 'p3.jpg', 'part-a.pdf', 'notes.txt'], Upload::orderBy('id')->pluck('original_name')->all());
        $this->assertSame(5, Upload::where('file_type', 'feature')->where('uploaded_by', $this->admin->id)->where('approval_status', 'approved')->count());
        $this->assertTrue(Upload::first()->permissions()->where('role', 'teacher')->exists());
        // and they show on that feature
        $html = $this->partAs('i666orders', 'teach@example.org');
        $this->assertStringContainsString('class="pageimg"', $html);
        $this->assertStringContainsString('>part-a</a>', $html);
    }

    public function test_many_files_say_what_is_wrong_when_the_feature_is_not_chosen_properly(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.uploads.store'), [
            'page_url' => 'https://tzivoshashem.com/resources/site/#/nowhere',
            'file_type' => 'feature',
            'files' => [UploadedFile::fake()->image('p1.jpg')],
        ])->assertStatus(422)->assertJsonValidationErrors('page_url');
        $this->actingAs($this->admin)->postJson(route('admin.uploads.store'), [
            'page_url' => 'https://tzivoshashem.com/resources/site/#/i666orders',
            'files' => [UploadedFile::fake()->image('p1.jpg')],
        ])->assertStatus(422)->assertJsonValidationErrors('file_type');
        $this->assertSame(0, Upload::count());
    }

    public function test_upload_files_still_redirects_after_a_normal_form_post(): void
    {
        $this->actingAs($this->admin)->post(route('admin.uploads.store'), [
            'page_url' => 'https://tzivoshashem.com/resources/site/#/i666orders',
            'file_type' => 'feature',
            'files' => [UploadedFile::fake()->image('p1.jpg')],
        ])->assertRedirect(route('admin.uploads'));
        $this->assertSame(1, Upload::count());
    }
}
