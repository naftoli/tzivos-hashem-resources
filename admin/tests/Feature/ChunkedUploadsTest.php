<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\ChunkedUploads;
use App\Support\CurrentSite;
use App\Support\Hachayol\PdfTools;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Big files go to the server in small pieces and are put back together, then saved by the normal upload code */
class ChunkedUploadsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private PageBlock $block;

    private Page $page;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        PdfTools::forget();
        Storage::fake('public');
        File::deleteDirectory(ChunkedUploads::root());
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        $site = Site::where('slug', 'resources')->firstOrFail();
        $this->page = Page::create(['site_id' => $site->id, 'slug' => 'date', 'position' => 1, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        $this->block = PageBlock::create(['page_id' => $this->page->id, 'site_id' => $site->id, 'block_key' => 'i666orders', 'position' => 1,
            'html' => '<section class="page" data-page="i666orders"><div class="sec"><div class="wrap"><div class="imgbtns"><a class="imgbtn" href="pdfs/i666orders.pdf">Print PDF</a></div></div></div></section>']);
        $this->admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);
        $this->staff = User::factory()->create(['email' => 'staff@example.org', 'role' => 'hq_staff']);
        User::factory()->create(['email' => 'teach@example.org', 'role' => 'teacher']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(ChunkedUploads::root());
        File::deleteDirectory(storage_path('app/hachayol-import'));
        CurrentSite::forget();
        PdfTools::forget();
        parent::tearDown();
    }

    /** A real temp file (not the fake file helper, which keeps the file open and so can't be cleaned up on Windows) */
    private function pieceFile(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pc');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'piece', null, null, true);
    }

    private function id(): string
    {
        return bin2hex(random_bytes(12));
    }

    private function piece(User $who, string $id, int $index, int $total, string $name, string $content)
    {
        return $this->actingAs($who)->postJson(route('admin.uploads.chunk'), [
            'id' => $id, 'index' => $index, 'total' => $total, 'name' => $name, 'type' => '',
            'chunk' => $this->pieceFile($content),
        ]);
    }

    /** Send $content as pieces of $size bytes; returns the id the form then carries */
    private function sendInPieces(User $who, string $name, string $content, int $size = 1000): string
    {
        $id = $this->id();
        $parts = $content === '' ? [''] : str_split($content, $size);
        foreach ($parts as $i => $part) {
            $this->piece($who, $id, $i, count($parts), $name, $part)->assertOk()->assertJson(['ok' => true, 'received' => $i + 1]);
        }

        return $id;
    }

    private function pdf(int $bytes): string
    {
        return str_pad("%PDF-1.4\n", $bytes, '0123456789abcdef');
    }

    // ---- the pieces endpoint ----

    public function test_a_piece_is_kept_in_the_persons_own_temp_folder(): void
    {
        $id = $this->id();
        $this->piece($this->admin, $id, 0, 2, 'big.pdf', 'first')->assertOk()->assertJson(['ok' => true, 'received' => 1]);
        $this->piece($this->admin, $id, 1, 2, 'big.pdf', 'second')->assertOk()->assertJson(['received' => 2]);

        $dir = storage_path('app/chunks/'.$this->admin->id.'/'.$id);
        $this->assertSame('first', file_get_contents($dir.'/0.part'));
        $this->assertSame('second', file_get_contents($dir.'/1.part'));
        $this->assertFileExists($dir.'/meta.json');
    }

    public function test_hq_admin_and_hq_staff_can_send_pieces_but_nobody_else(): void
    {
        $this->piece($this->staff, $this->id(), 0, 1, 'a.pdf', 'x')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->postJson(route('admin.uploads.chunk'), ['id' => $this->id(), 'index' => 0, 'total' => 1, 'name' => 'a', 'chunk' => $this->pieceFile('x')])->assertStatus(401);
        $this->actingAs(User::where('email', 'teach@example.org')->first())->post(route('admin.uploads.chunk'), ['id' => $this->id(), 'index' => 0, 'total' => 1, 'name' => 'a', 'chunk' => $this->pieceFile('x')])
            ->assertRedirect(route('login'));
        $this->assertSame(1, count(glob(ChunkedUploads::root().'/*/*') ?: []), 'only the staff piece was kept');
    }

    public function test_pieces_are_checked(): void
    {
        $ok = ['id' => $this->id(), 'index' => 0, 'total' => 2, 'name' => 'a.pdf'];
        $piece = fn (string $c = 'x') => $this->pieceFile($c);
        $post = fn (array $d) => $this->actingAs($this->admin)->postJson(route('admin.uploads.chunk'), $d);

        $post($ok)->assertStatus(422)->assertJsonValidationErrors('chunk');
        $post(array_merge($ok, ['id' => '../../x', 'chunk' => $piece()]))->assertStatus(422)->assertJsonValidationErrors('id');
        $post(array_merge($ok, ['index' => 2, 'chunk' => $piece()]))->assertStatus(422)->assertJsonValidationErrors('index');
        $post(array_merge($ok, ['index' => -1, 'chunk' => $piece()]))->assertStatus(422)->assertJsonValidationErrors('index');
        $post(array_merge($ok, ['total' => ChunkedUploads::MAX_PIECES + 1, 'chunk' => $piece()]))->assertStatus(422)->assertJsonValidationErrors('total');
        $post(array_merge($ok, ['name' => '', 'chunk' => $piece()]))->assertStatus(422)->assertJsonValidationErrors('name');
        $post(array_merge($ok, ['chunk' => $piece(str_repeat('a', 1600 * 1024))]))->assertStatus(422)->assertJsonValidationErrors('chunk');   // a piece is about 1 MB, never more than 1.5 MB
        $this->assertDirectoryDoesNotExist(ChunkedUploads::root());
    }

    public function test_a_file_cannot_change_how_many_pieces_it_has_midway(): void
    {
        $id = $this->id();
        $this->piece($this->admin, $id, 0, 3, 'a.pdf', 'x')->assertOk();
        $this->piece($this->admin, $id, 1, 4, 'a.pdf', 'y')->assertStatus(422)->assertJsonValidationErrors('total');
    }

    public function test_pieces_never_sent_to_the_end_are_removed_after_a_day(): void
    {
        $old = $this->id();
        $fresh = $this->id();
        $this->piece($this->admin, $old, 0, 2, 'a.pdf', 'x')->assertOk();
        $this->piece($this->admin, $fresh, 0, 2, 'b.pdf', 'y')->assertOk();
        $oldDir = ChunkedUploads::dir($this->admin->id, $old);
        touch($oldDir, time() - 2 * 86400);
        clearstatcache();

        $this->piece($this->admin, $this->id(), 0, 1, 'c.pdf', 'z')->assertOk();
        $this->assertDirectoryDoesNotExist($oldDir);
        $this->assertDirectoryExists(ChunkedUploads::dir($this->admin->id, $fresh));
    }

    // ---- Upload files ----

    private function form(array $extra = []): array
    {
        return array_merge([
            'page_url' => 'https://tzivoshashem.com/resources/site/#/i666orders',
            'file_type' => 'feature',
            'perm' => ['teacher' => ['on' => '1', 'mode' => 'always']],
        ], $extra);
    }

    public function test_files_sent_in_pieces_are_saved_like_a_normal_upload(): void
    {
        $big = $this->pdf(5500);   // six pieces
        $bigId = $this->sendInPieces($this->admin, 'Big Issue.pdf', $big);
        $picId = $this->sendInPieces($this->admin, 'p1.jpg', 'JPEGDATA', 3);

        $this->actingAs($this->admin)->post(route('admin.uploads.store'), $this->form(['chunked' => ['files' => [$bigId, $picId]]]))
            ->assertRedirect(route('admin.uploads'))->assertSessionHas('status');
        $this->assertStringStartsWith('Uploaded 2 file(s) for ', session('status'));

        $u = Upload::where('original_name', 'Big Issue.pdf')->firstOrFail();
        $this->assertSame(strlen($big), (int) $u->size);
        $this->assertSame('application/pdf', $u->mime_type);
        $this->assertSame('feature', $u->file_type);
        $this->assertSame($this->block->id, $u->page_block_id);
        $this->assertSame($this->admin->id, $u->uploaded_by);
        $this->assertSame('approved', $u->approval_status);
        $this->assertSame($big, Storage::disk('public')->get($u->stored_path));
        $this->assertStringStartsWith('uploads/i666orders/', $u->stored_path);
        $this->assertEqualsCanonicalizing(['hq_admin', 'teacher'], $u->permissions()->pluck('role')->all());
        $this->assertSame('JPEGDATA', Storage::disk('public')->get(Upload::where('original_name', 'p1.jpg')->first()->stored_path));
        // the pieces are gone
        $this->assertSame([], glob(ChunkedUploads::root().'/*/*') ?: []);
    }

    public function test_the_normal_save_checks_still_apply_to_the_put_together_file(): void
    {
        $id = $this->sendInPieces($this->admin, 'big.pdf', $this->pdf(3000));
        // same validation as a normal upload: the file type and the page address are still required
        $this->actingAs($this->admin)->postJson(route('admin.uploads.store'), ['page_url' => 'https://tzivoshashem.com/resources/site/#/i666orders', 'chunked' => ['files' => [$id]]])
            ->assertStatus(422)->assertJsonValidationErrors('file_type');
        $this->assertSame(0, Upload::count());
        $this->assertSame([], glob(ChunkedUploads::root().'/*/*') ?: [], 'the pieces are removed when the save is refused');
    }

    public function test_the_many_files_box_sends_json_and_gets_json_back(): void
    {
        $ids = [$this->sendInPieces($this->admin, 'a.jpg', 'AAAA', 2), $this->sendInPieces($this->admin, 'b.jpg', 'BBBBBB', 4)];
        $this->actingAs($this->admin)->postJson(route('admin.uploads.store'), $this->form(['chunked' => ['files' => $ids]]))
            ->assertOk()->assertJson(['ok' => true, 'saved' => 2]);
        $this->assertSame(['a.jpg', 'b.jpg'], Upload::orderBy('id')->pluck('original_name')->all());
    }

    public function test_a_missing_piece_is_refused_and_nothing_is_saved(): void
    {
        $id = $this->id();
        $this->piece($this->admin, $id, 0, 3, 'big.pdf', 'aaa')->assertOk();
        $this->piece($this->admin, $id, 2, 3, 'big.pdf', 'ccc')->assertOk();   // piece 1 never arrived

        $this->actingAs($this->admin)->postJson(route('admin.uploads.store'), $this->form(['chunked' => ['files' => [$id]]]))
            ->assertStatus(422)->assertJsonValidationErrors('files');
        $this->assertSame(0, Upload::count());
        $this->assertSame([], glob(ChunkedUploads::root().'/*/*') ?: []);
    }

    public function test_pieces_of_another_person_or_made_up_ids_are_not_used(): void
    {
        $mine = $this->sendInPieces($this->admin, 'mine.pdf', $this->pdf(2500));

        $this->actingAs($this->staff)->postJson(route('admin.uploads.store'), $this->form(['chunked' => ['files' => [$mine]]]))
            ->assertStatus(422)->assertJsonValidationErrors('files');
        $this->actingAs($this->staff)->postJson(route('admin.uploads.store'), $this->form(['chunked' => ['files' => ['../../etc/passwd']]]))
            ->assertStatus(422)->assertJsonValidationErrors('files');
        $this->assertSame(0, Upload::count());
        $this->assertDirectoryExists(ChunkedUploads::dir($this->admin->id, $mine), 'their own pieces are untouched');
    }

    public function test_a_normal_upload_without_pieces_still_works(): void
    {
        $this->actingAs($this->admin)->post(route('admin.uploads.store'), $this->form(['files' => [UploadedFile::fake()->create('small.pdf', 5, 'application/pdf')]]))
            ->assertRedirect(route('admin.uploads'));
        $this->assertSame(1, Upload::count());
    }

    // ---- Site pages › Upload new PDF ----

    private function replace(array $data)
    {
        return $this->actingAs($this->admin)->from(route('admin.pages.block.files', [$this->page, $this->block]))
            ->post(route('admin.pages.block.files.replace', [$this->page, $this->block]), $data);
    }

    public function test_a_new_pdf_sent_in_pieces_replaces_or_is_added_like_a_normal_one(): void
    {
        $pdf = $this->pdf(4200);
        $id = $this->sendInPieces($this->admin, 'fresh.pdf', $pdf);
        $this->replace(['ref' => 'link:pdfs/i666orders.pdf', 'mode' => 'replace', 'chunked' => ['pdf' => [$id]]])
            ->assertRedirect()->assertSessionHas('status', 'Replaced it with fresh.pdf.');

        $new = Upload::where('original_name', 'fresh.pdf')->firstOrFail();
        $this->assertSame($pdf, Storage::disk('public')->get($new->stored_path));
        $this->assertTrue((bool) PageFileRule::where('ref', 'link:pdfs/i666orders.pdf')->first()->removed);
        $this->assertSame([], glob(ChunkedUploads::root().'/*/*') ?: []);

        $id2 = $this->sendInPieces($this->admin, 'extra.pdf', $this->pdf(2100));
        $this->replace(['ref' => 'link:pdfs/i666orders.pdf', 'mode' => 'add', 'chunked' => ['pdf' => [$id2]]])
            ->assertSessionHas('status', 'Added extra.pdf beside it.');
    }

    public function test_the_new_pdf_is_still_checked_to_be_a_pdf(): void
    {
        $id = $this->sendInPieces($this->admin, 'notes.txt', str_repeat('hello ', 500), 700);
        $this->replace(['ref' => 'link:pdfs/i666orders.pdf', 'mode' => 'add', 'chunked' => ['pdf' => [$id]]])->assertSessionHasErrors('pdf');
        $this->assertSame(0, Upload::count());
        $this->assertSame([], glob(ChunkedUploads::root().'/*/*') ?: []);
    }

    // ---- Upload Full Hachayols (the PDF area) ----

    public function test_a_hachayol_pdf_sent_in_pieces_gets_its_name_and_the_same_checks(): void
    {
        $id = $this->sendInPieces($this->admin, 'notes.txt', 'not a magazine', 5);
        $this->actingAs($this->admin)->postJson(route('admin.hachayols.analyze'), ['batch' => 'AbCdEfGh12345678', 'chunked' => ['pdf' => [$id]]])
            ->assertStatus(422)->assertJson(['ok' => false, 'name' => 'notes.txt', 'message' => 'Not a PDF.']);
        $this->assertSame([], glob(ChunkedUploads::root().'/*/*') ?: []);
    }

    public function test_a_real_hachayol_pdf_sent_in_pieces_is_read_from_the_put_together_file(): void
    {
        $pdf = '/workspace/hachayol-pdfs/681.pdf';
        if (! is_file($pdf) || ! PdfTools::hasText() || ! PdfTools::hasPictures()) {
            $this->markTestSkipped('Needs '.$pdf.' and pdftotext + pdftoppm.');
        }
        $id = $this->sendInPieces($this->admin, '681.pdf', file_get_contents($pdf), 1024 * 1024);
        $this->actingAs($this->admin)->postJson(route('admin.hachayols.analyze'), ['batch' => 'AbCdEfGh12345678', 'chunked' => ['pdf' => [$id]]])
            ->assertOk()->assertJson(['ok' => true, 'issue' => '681']);
    }

    // ---- the pages use it ----

    public function test_every_upload_form_sends_files_in_pieces(): void
    {
        $chunk = route('admin.uploads.chunk');
        $files = $this->actingAs($this->admin)->get(route('admin.uploads'))->assertOk()->getContent();
        $this->assertStringContainsString('window.chunkedSend(form', $files);
        $this->assertStringContainsString(json_encode($chunk, JSON_UNESCAPED_SLASHES), str_replace('\\/', '/', $files));

        $hachayols = $this->actingAs($this->admin)->get(route('admin.hachayols'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($hachayols, 'window.chunkedUpload = async function'), 'one copy of the helper');
        $this->assertStringContainsString('window.chunkedUpload(q.file', $hachayols, 'the PDF area');
        $this->assertStringContainsString('window.chunkedUpload(files[i]', $hachayols, 'the Many files box');

        $pdfs = $this->actingAs($this->admin)->get(route('admin.pages.block.files', [$this->page, $this->block]))->assertOk()->getContent();
        $this->assertStringContainsString('window.chunkedSend(f', $pdfs);
        $this->assertStringContainsString('id="swapProgress"', $pdfs);
        $this->assertStringContainsString('id="addFiles"', $pdfs);
        $this->assertStringContainsString('window.chunkedSend(form', $pdfs);

        $campaign = Page::create(['site_id' => $this->page->site_id, 'slug' => 'campaign', 'position' => 2, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        $biurBlock = PageBlock::create(['page_id' => $campaign->id, 'site_id' => $this->page->site_id, 'block_key' => 'cBiurTefillah', 'position' => 0,
            'html' => '<section class="page" data-page="cBiurTefillah"><h2>Biur Tefillah</h2><button data-tefpdf="g1">Open PDF</button></section>']);
        $biur = $this->actingAs($this->admin)->get(route('admin.pages.block.files', [$campaign, $biurBlock]))->assertOk()->getContent();
        $this->assertSame(1, substr_count($biur, 'window.chunkedUpload = async function'), 'one copy of the helper');
        $this->assertStringContainsString('window.chunkedSend(f', $biur);
        $this->assertStringContainsString('id="gradeReplace"', $biur);
    }

    public function test_files_added_on_a_part_in_pieces_are_saved_on_that_part(): void
    {
        $body = str_repeat('hello ', 400);
        $id = $this->sendInPieces($this->admin, 'notes.txt', $body, 500);
        $this->actingAs($this->admin)->from(route('admin.pages.block.files', [$this->page, $this->block]))
            ->post(route('admin.pages.block.files.store', [$this->page, $this->block]), [
                'file_type' => 'feature',
                'chunked' => ['files' => [$id]],
            ])->assertRedirect()->assertSessionHas('status', 'Uploaded 1 file(s).');

        $u = Upload::where('original_name', 'notes.txt')->firstOrFail();
        $this->assertSame($this->block->id, $u->page_block_id);
        $this->assertSame('i666orders', $u->page_key);
        $this->assertSame('feature', $u->file_type);
        $this->assertSame('approved', $u->approval_status);
        $this->assertSame($body, Storage::disk('public')->get($u->stored_path));
        $this->assertSame([], glob(ChunkedUploads::root().'/*/*') ?: []);

        $html = $this->withToken('site-token')->withHeaders(['X-Resources-Email' => 'teach@example.org', 'X-Resources-Role' => 'Teacher'])
            ->getJson('/api/content/pages/i666orders')->assertOk()->json('html');
        $this->assertStringContainsString('?file='.$u->id, $html);
        $this->assertStringContainsString('pdfs/i666orders.pdf', $html);
    }
}
