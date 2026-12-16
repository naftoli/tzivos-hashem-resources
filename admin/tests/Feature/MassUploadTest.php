<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\ChunkedUploads;
use App\Support\CurrentSite;
use App\Support\Hachayol\HachayolParser;
use App\Support\Hachayol\PdfTools;
use App\Support\Hachayol\PlacementMemory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Mass Upload sorts a mixed folder, shows where each file will go, and remembers a choice. */
class MassUploadTest extends TestCase
{
    use RefreshDatabase;

    private const BATCH = 'AbCdEfGh12345678';

    private User $admin;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        PdfTools::forget();
        Storage::fake('public');
        File::delete(PlacementMemory::path());
        File::deleteDirectory(storage_path('app/mass-upload'));
        File::deleteDirectory(ChunkedUploads::root());
        $this->site = Site::where('slug', 'resources')->firstOrFail();
        $page = Page::create(['site_id' => $this->site->id, 'slug' => 'date', 'position' => 1, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        foreach (['i681niggun' => 'Niggun of the Week', 'i682orders' => 'Orders from Our General', 'i683orders' => 'Orders from Our General'] as $key => $ribbon) {
            PageBlock::create(['page_id' => $page->id, 'site_id' => $this->site->id, 'block_key' => $key, 'position' => 1,
                'html' => '<section class="page" data-page="'.$key.'"><h1>'.$ribbon.'</h1></section>']);
        }
        $this->admin = User::factory()->create(['email' => 'hq-mass@example.org', 'role' => 'hq_admin']);
    }

    protected function tearDown(): void
    {
        File::delete(PlacementMemory::path());
        File::deleteDirectory(storage_path('app/mass-upload'));
        File::deleteDirectory(ChunkedUploads::root());
        CurrentSite::forget();
        PdfTools::forget();
        parent::tearDown();
    }

    public function test_the_page_is_named_mass_upload_and_still_reads_whole_pdfs(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.hachayols'))->assertOk()->getContent();

        $this->assertStringContainsString('<title>Mass Upload | Resources Admin</title>', $html);
        $this->assertStringContainsString('<h1>Mass Upload</h1>', $html);
        $this->assertStringContainsString('Read and split', $html);
        $this->assertStringContainsString('data-analyze="'.route('admin.hachayols.analyze').'"', $html);
        $this->assertStringNotContainsString('Upload Full Hachayols', $html);
    }

    public function test_a_mixed_folder_is_sorted_before_anything_is_saved(): void
    {
        $res = $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.sort'), [
            'batch' => self::BATCH,
            'path' => '682/Orders from Our General/page 1.jpg',
            'file' => UploadedFile::fake()->image('page 1.jpg'),
        ])->assertOk();

        $res->assertJson([
            'ok' => true,
            'path' => '682/Orders from Our General/page 1.jpg',
            'issue' => '682',
            'feature' => 'orders',
            'page_key' => 'i682orders',
            'sure' => true,
        ]);
        $this->assertSame(0, Upload::count(), 'sorting does not publish');
        $this->assertNotEmpty(glob(storage_path('app/mass-upload/'.$this->admin->id.'-'.self::BATCH.'/*.bin')));
    }

    public function test_a_file_with_no_clue_is_not_sure(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.sort'), [
            'batch' => self::BATCH,
            'path' => 'misc/photo.jpg',
            'file' => UploadedFile::fake()->image('photo.jpg'),
        ])->assertOk()->assertJson([
            'sure' => false, 'issue' => null, 'feature' => null, 'page_key' => null,
        ]);
    }

    public function test_text_inside_a_file_places_it(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.sort'), [
            'batch' => self::BATCH,
            'path' => 'notes.txt',
            'file' => UploadedFile::fake()->createWithContent('notes.txt', "681\nNiggun of the Week\n"),
        ])->assertOk()->assertJson([
            'issue' => '681', 'feature' => 'niggun', 'page_key' => 'i681niggun', 'sure' => true,
        ]);
    }

    public function test_the_issue_number_printed_in_a_pdf_is_read_the_same_way_as_a_magazine(): void
    {
        if (! PdfTools::hasText()) {
            $this->markTestSkipped('Needs pdftotext.');
        }
        $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.sort'), [
            'batch' => self::BATCH,
            'path' => 'scan.pdf',
            'file' => $this->pdf('681', 'Orders from Our General'),
        ])->assertOk()->assertJson([
            'issue' => '681', 'feature' => 'orders', 'sure' => false, 'page_key' => null,
        ]);
        // 681 orders is not a page on this site, so it stays Not sure even though the number was read.
        // The same line-reading the magazine uses found the number.
        $this->assertSame('681', HachayolParser::issueOnPage("cover\n681\n"));
    }

    public function test_a_pdf_whose_page_exists_is_placed(): void
    {
        if (! PdfTools::hasText()) {
            $this->markTestSkipped('Needs pdftotext.');
        }
        $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.sort'), [
            'batch' => self::BATCH,
            'path' => 'scan.pdf',
            'file' => $this->pdf('681', 'Niggun of the Week'),
        ])->assertOk()->assertJson([
            'issue' => '681', 'feature' => 'niggun', 'page_key' => 'i681niggun', 'sure' => true,
        ]);
    }

    public function test_not_sure_must_be_picked_and_then_each_file_is_saved_on_its_page(): void
    {
        $unsure = $this->sort('misc/photo.jpg', UploadedFile::fake()->image('photo.jpg'));
        $placed = $this->sort('682/Orders from Our General/a.jpg', UploadedFile::fake()->image('a.jpg'));
        $this->assertFalse($unsure['sure']);
        $this->assertTrue($placed['sure']);

        $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.publish', self::BATCH), [
            'file_type' => 'feature',
            'perm' => ['teacher' => ['on' => '1', 'mode' => 'always']],
            'rows' => [
                ['id' => $unsure['id'], 'page_key' => ''],
                ['id' => $placed['id'], 'page_key' => 'i682orders'],
            ],
        ])->assertStatus(422);
        $this->assertSame(0, Upload::count());

        $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.publish', self::BATCH), [
            'file_type' => 'feature',
            'perm' => ['teacher' => ['on' => '1', 'mode' => 'always']],
            'rows' => [
                ['id' => $unsure['id'], 'page_key' => 'i681niggun'],
                ['id' => $placed['id'], 'page_key' => 'i682orders'],
            ],
        ])->assertOk()->assertJson(['ok' => true, 'saved' => 2]);

        $this->assertSame('i681niggun', Upload::where('original_name', 'photo.jpg')->first()->page_key);
        $orders = Upload::where('original_name', 'a.jpg')->first();
        $this->assertSame('i682orders', $orders->page_key);
        $this->assertSame('feature', $orders->file_type);
        $this->assertTrue($orders->permissions()->where('role', 'teacher')->exists());
        $this->assertDirectoryDoesNotExist(storage_path('app/mass-upload/'.$this->admin->id.'-'.self::BATCH));
    }

    public function test_a_folder_the_person_placed_is_remembered_for_the_next_one(): void
    {
        $first = $this->sort('682/My Scans/a.jpg', UploadedFile::fake()->image('a.jpg'));
        $this->assertFalse($first['sure']);
        $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.publish', self::BATCH), [
            'file_type' => 'feature',
            'rows' => [['id' => $first['id'], 'page_key' => 'i682orders']],
        ])->assertOk();

        $second = $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.sort'), [
            'batch' => self::BATCH,
            'path' => '683/My Scans/b.jpg',
            'file' => UploadedFile::fake()->image('b.jpg'),
        ])->assertOk();
        $second->assertJson([
            'issue' => '683', 'feature' => 'orders', 'page_key' => 'i683orders', 'sure' => true,
        ]);
        $this->assertFileExists(PlacementMemory::path());
    }

    public function test_a_file_sent_in_pieces_is_sorted_from_the_put_together_file(): void
    {
        $id = bin2hex(random_bytes(12));
        $body = "681\nNiggun of the Week\n";
        $this->actingAs($this->admin)->postJson(route('admin.uploads.chunk'), [
            'id' => $id, 'index' => 0, 'total' => 1, 'name' => 'notes.txt', 'type' => 'text/plain',
            'chunk' => $this->piece($body),
        ])->assertOk();

        $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.sort'), [
            'batch' => self::BATCH,
            'path' => 'notes.txt',
            'chunked' => ['file' => [$id]],
        ])->assertOk()->assertJson(['issue' => '681', 'feature' => 'niggun', 'sure' => true]);
        $this->assertSame([], glob(ChunkedUploads::root().'/*/*') ?: []);
    }

    public function test_someone_elses_batch_cannot_be_saved(): void
    {
        $this->sort('682/orders/a.jpg', UploadedFile::fake()->image('a.jpg'));
        $other = User::factory()->create(['email' => 'other-mass@example.org', 'role' => 'hq_staff']);
        $this->actingAs($other)->postJson(route('admin.hachayols.files.publish', self::BATCH), [
            'file_type' => 'feature',
            'rows' => [['id' => 'aaaaaaaaaa', 'page_key' => 'i682orders']],
        ])->assertNotFound();
        $this->assertSame(0, Upload::count());
    }

    /** @return array<string, mixed> */
    private function sort(string $path, UploadedFile $file): array
    {
        return $this->actingAs($this->admin)->postJson(route('admin.hachayols.files.sort'), [
            'batch' => self::BATCH,
            'path' => $path,
            'file' => $file,
        ])->assertOk()->json();
    }

    private function piece(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pc');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'piece', null, null, true);
    }

    /** A one-page PDF whose text is two lines, so pdftotext can read the issue and the feature. */
    private function pdf(string $line1, string $line2): UploadedFile
    {
        $stream = 'BT /F1 18 Tf 72 120 Td ('.$line1.') Tj 0 -28 Td ('.$line2.') Tj ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[$i + 1] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($offsets as $at) {
            $pdf .= sprintf("%010d 00000 n \n", $at);
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, $pdf);

        return new UploadedFile($path, 'scan.pdf', 'application/pdf', null, true);
    }
}
