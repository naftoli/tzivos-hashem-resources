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
use App\Support\Niggunim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Niggunim in the admin, grouped by the Hebrew year of the Hachayol issue, with Delete and Replace. */
class NiggunimByYearTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    private Page $page;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        Storage::fake('public');
        File::deleteDirectory(ChunkedUploads::root());
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        $this->site = Site::where('slug', 'resources')->firstOrFail();
        $this->page = Page::create(['site_id' => $this->site->id, 'slug' => 'date', 'position' => 1, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        $this->admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);
        $this->staff = User::factory()->create(['email' => 'staff@example.org', 'role' => 'hq_staff']);
        User::factory()->create(['email' => 'teach@example.org', 'role' => 'teacher']);

        // 666: the issue date on the Hachayol bar is 5787. The story mentions another year, which is not the issue's year.
        $this->block('dpNoach', '<a class="hachayolbar" href="pdfs/666.pdf"><span class="hb-i">Hachayol #666 · Parshas Noach · 5 Cheshvan 5787</span></a>');
        $this->block('i666niggun', $this->niggun('i666niggun', 'Shivna', 'Parshas Noach · 5 Cheshvan 5786',
            '<a class="mediachip" href="audio/old.mp3" target="_blank">Play the niggun</a>'
            .'<a class="imgbtn" href="pdfs/666.pdf">Print PDF</a>',
            'First sung in 5782.'));
        $this->block('i666orders', $this->niggun('i666orders', 'Orders', 'Parshas Noach · 5 Cheshvan 5786', ''));

        // 660: no year on a bar, so the issue's Source line is the date.
        $this->block('i660niggun', $this->niggun('i660niggun', 'Avinu', 'Parshas Nitzavim · 22 Elul 5786',
            '<a class="imgbtn" href="niggunim/03-660.pdf">Print PDF</a>'));
        $this->block('i660orders', $this->niggun('i660orders', 'Orders', '', ''));

        // 662: the niggun page itself has no date; a sibling feature of the same issue does.
        $this->block('i662niggun', $this->niggun('i662niggun', 'Rachamana', '', '<a class="mediachip" href="audio/rach.mp3">Rachamana</a>'));
        $this->block('i662orders', $this->niggun('i662orders', 'Orders', 'Parshas Haazinu · 7 Tishrei 5788', ''));

        // 460: a file name like 586, and 5785 in the story, are not a year. The issue date is blank.
        $this->block('i460niggun', $this->niggun('i460niggun', 'We Want Moshiach Now', '',
            '<a class="imgbtn" href="niggunim/03-586-Noach.pdf">Print PDF</a>'
            .'<figure class="pageimg"><img data-img="i460niggun" alt="scan"></figure>',
            'The year 5785 is only in the story.'));

        // 661: two features of the issue give two different years, so it is not placed in either.
        $this->block('i661niggun', $this->niggun('i661niggun', 'Split', '1 Tishrei 5780', '<a class="mediachip" href="audio/split.mp3">Split</a>'));
        $this->block('i661orders', $this->niggun('i661orders', 'Orders', '2 Tishrei 5781', ''));

        // The public Niggunim page. This screen must not change it.
        $this->block('cNiggunim', '<section class="page" data-page="cNiggunim"><h2>Niggunim</h2><button data-go="i666niggun">Open</button></section>');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(ChunkedUploads::root());
        CurrentSite::forget();
        parent::tearDown();
    }

    public function test_years_come_from_the_hachayol_issue_and_unknown_years_stay_apart(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.niggunim'))->assertOk()->getContent();

        $this->assertStringContainsString('>5788 (1)<', $html);
        $this->assertStringContainsString('>5787 (1)<', $html);
        $this->assertStringContainsString('>5786 (1)<', $html);
        $this->assertStringContainsString('>Year unknown (2)<', $html);
        foreach (['5785', '5782', '5781', '5780', '586'] as $notAYear) {
            $this->assertStringNotContainsString('>'.$notAYear.' (', $html, $notAYear.' is not an issue year');
        }
        $this->assertStringContainsString('Pick a year to see the niggunim from that year.', $html);

        $year = $this->actingAs($this->admin)->get(route('admin.niggunim', ['year' => '5787']))->assertOk()->getContent();
        $this->assertStringContainsString('Shivna', $year);
        $this->assertStringContainsString('Hachayol #666 · Parshas Noach · 5 Cheshvan 5787', $year);
        $this->assertStringContainsString('Play the niggun', $year);
        $this->assertStringContainsString('name="ref" value="link:audio/old.mp3"', $year);
        $this->assertStringContainsString('name="ref" value="link:pdfs/666.pdf"', $year);
        $this->assertStringNotContainsString('name="ref" value="img:', $year);
        $this->assertStringNotContainsString('Avinu', $year);
        $this->assertStringNotContainsString('We Want Moshiach Now', $year);
        $this->assertStringContainsString('data-confirm="Delete Play the niggun from Shivna? It will be gone for everyone until you restore it."', $year);
        $this->assertStringContainsString('>Delete</button>', $year);
        $this->assertStringContainsString('>Replace<', $year);
        $this->assertStringContainsString('window.chunkedUpload', $year);

        $older = $this->actingAs($this->admin)->get(route('admin.niggunim', ['year' => '5786']))->assertOk()->getContent();
        $this->assertStringContainsString('Avinu', $older);
        $this->assertStringNotContainsString('Shivna', $older);

        $fromSibling = $this->actingAs($this->admin)->get(route('admin.niggunim', ['year' => '5788']))->assertOk()->getContent();
        $this->assertStringContainsString('Rachamana', $fromSibling);

        $unknown = $this->actingAs($this->admin)->get(route('admin.niggunim', ['year' => Niggunim::UNKNOWN]))->assertOk()->getContent();
        $this->assertStringContainsString('We Want Moshiach Now', $unknown);
        $this->assertStringContainsString('Split', $unknown);
        $this->assertStringContainsString('no single Hebrew year', $unknown);
        $this->assertStringContainsString('niggunim/03-586-Noach.pdf', $unknown);

        $this->actingAs($this->admin)->get(route('admin.niggunim', ['year' => '5785']))->assertOk()
            ->assertSee('There are no niggunim for 5785.');

        $public = PageBlock::where('block_key', 'cNiggunim')->firstOrFail();
        $this->assertStringContainsString('data-page="cNiggunim"', $public->html);
        $this->assertStringNotContainsString('5787', $public->html);
    }

    public function test_hq_admin_and_hq_staff_can_open_it_and_others_cannot(): void
    {
        foreach ([$this->admin, $this->staff] as $user) {
            $page = $this->actingAs($user)->get(route('admin.niggunim'))->assertOk();
            $page->assertSee('title="Niggunim"', false);
            $dash = $this->actingAs($user)->get(route('dashboard'))->assertOk();
            $dash->assertSee('<a class="tile" href="'.route('admin.niggunim').'">', false);
            $dash->assertSee('<h3>Niggunim</h3>', false);
        }

        $open = $this->actingAs($this->admin)->get(route('admin.niggunim'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<a class="item\s+on\s*" href="'.preg_quote(route('admin.niggunim'), '#').'" title="Niggunim">#', $open);

        $teacher = User::where('email', 'teach@example.org')->first();
        $this->actingAs($teacher)->get(route('admin.niggunim'))->assertRedirect(route('login'));
        $this->actingAs($teacher)->post(route('admin.niggunim.remove'), ['block' => 'i666niggun', 'ref' => 'link:audio/old.mp3'])->assertRedirect(route('login'));
        $this->get(route('admin.niggunim'))->assertRedirect(route('login'));
        $this->assertSame(0, PageFileRule::count());
    }

    public function test_delete_hides_the_file_and_restore_brings_it_back(): void
    {
        $before = PageBlock::where('block_key', 'i666niggun')->firstOrFail()->html;
        $publicBefore = PageBlock::where('block_key', 'cNiggunim')->firstOrFail()->html;

        $this->actingAs($this->staff)->post(route('admin.niggunim.remove'), [
            'year' => '5787', 'block' => 'i666niggun', 'ref' => 'link:audio/old.mp3',
        ])->assertRedirect(route('admin.niggunim', ['year' => '5787']))
            ->assertSessionHas('status', 'Deleted Play the niggun. You can restore it here.');

        $this->assertSame($before, PageBlock::where('block_key', 'i666niggun')->first()->html, 'the page text is not rewritten');
        $this->assertStringNotContainsString('audio/old.mp3', $this->publicPage('i666niggun'));
        $this->assertStringContainsString('pdfs/666.pdf', $this->publicPage('i666niggun'), 'the other file stays');
        $gone = $this->actingAs($this->staff)->get(route('admin.niggunim', ['year' => '5787']))->assertOk()->getContent();
        $this->assertStringContainsString('>Restore</button>', $gone);

        $this->actingAs($this->admin)->post(route('admin.niggunim.restore'), [
            'year' => '5787', 'block' => 'i666niggun', 'ref' => 'link:audio/old.mp3',
        ])->assertSessionHas('status', 'Restored Play the niggun.');

        $this->assertStringContainsString('audio/old.mp3', $this->publicPage('i666niggun'));
        $this->assertSame(0, PageFileRule::count());
        $this->assertSame($publicBefore, PageBlock::where('block_key', 'cNiggunim')->first()->html);
        $this->assertSame($before, PageBlock::where('block_key', 'i666niggun')->first()->html);
    }

    public function test_replace_swaps_in_the_new_file(): void
    {
        $this->actingAs($this->staff)->post(route('admin.niggunim.replace'), [
            'year' => '5787', 'block' => 'i666niggun', 'ref' => 'link:audio/old.mp3',
            'file' => UploadedFile::fake()->create('fresh.mp3', 20, 'audio/mpeg'),
        ])->assertRedirect(route('admin.niggunim', ['year' => '5787']))
            ->assertSessionHas('status', 'Replaced it with fresh.mp3.');

        $new = Upload::where('original_name', 'fresh.mp3')->firstOrFail();
        $this->assertSame('i666niggun', $new->page_key);
        $this->assertTrue(Storage::disk('public')->exists($new->stored_path));
        $this->assertTrue((bool) PageFileRule::where('ref', 'link:audio/old.mp3')->first()->removed);
        $this->assertTrue($new->permissions()->where('role', 'teacher')->exists());

        $html = $this->publicPage('i666niggun');
        $this->assertStringNotContainsString('audio/old.mp3', $html);
        $this->assertStringContainsString('?file='.$new->id, $html);
        $this->assertStringContainsString('pdfs/666.pdf', $html);

        $list = $this->actingAs($this->admin)->get(route('admin.niggunim', ['year' => '5787']))->assertOk()->getContent();
        $this->assertStringContainsString('fresh.mp3', $list);
        $this->assertStringContainsString('>Restore</button>', $list);
    }

    public function test_a_file_sent_in_pieces_replaces_the_niggun_file(): void
    {
        $body = str_pad('ID3 niggun', 2500, '.');
        $id = $this->sendInPieces($this->admin, 'chunked.mp3', $body);

        $this->actingAs($this->admin)->post(route('admin.niggunim.replace'), [
            'year' => '5787', 'block' => 'i666niggun', 'ref' => 'link:audio/old.mp3',
            'chunked' => ['file' => [$id]],
        ])->assertRedirect()->assertSessionHas('status', 'Replaced it with chunked.mp3.');

        $new = Upload::where('original_name', 'chunked.mp3')->firstOrFail();
        $this->assertSame($body, Storage::disk('public')->get($new->stored_path));
        $this->assertSame([], glob(ChunkedUploads::root().'/*/*') ?: []);
        $this->assertStringContainsString('?file='.$new->id, $this->publicPage('i666niggun'));
    }

    public function test_replace_refuses_a_file_that_is_not_audio_video_or_pdf(): void
    {
        $this->actingAs($this->admin)->from(route('admin.niggunim', ['year' => '5787']))
            ->post(route('admin.niggunim.replace'), [
                'year' => '5787', 'block' => 'i666niggun', 'ref' => 'link:audio/old.mp3',
                'file' => UploadedFile::fake()->create('notes.txt', 3, 'text/plain'),
            ])->assertSessionHasErrors('file');

        $this->assertSame(0, Upload::count());
        $this->assertSame(0, PageFileRule::count());
    }

    public function test_replace_of_an_uploaded_file_keeps_the_old_one_restorable(): void
    {
        $old = $this->upload('i660niggun', 'extra.mp3', 'audio/mpeg');

        $this->actingAs($this->admin)->post(route('admin.niggunim.replace'), [
            'year' => '5786', 'block' => 'i660niggun', 'upload' => $old->id,
            'file' => UploadedFile::fake()->create('instead.mp3', 10, 'audio/mpeg'),
        ])->assertSessionHas('status', 'Replaced it with instead.mp3.');

        $this->assertTrue($old->fresh()->trashed());
        $this->assertTrue($old->fresh()->deleted_by_admin);
        $this->assertTrue(Storage::disk('public')->exists($old->stored_path));
        $this->assertNotNull(Upload::where('original_name', 'instead.mp3')->first());

        $this->actingAs($this->admin)->post(route('admin.niggunim.restore'), [
            'year' => '5786', 'block' => 'i660niggun', 'upload' => $old->id,
        ])->assertSessionHas('status', 'Restored extra.mp3.');
        $this->assertFalse($old->fresh()->trashed());
    }

    public function test_an_upload_behind_a_link_is_not_listed_twice_and_a_picture_is_not_a_niggun_file(): void
    {
        Storage::disk('public')->put('uploads/old.mp3', 'mp3');
        Upload::create([
            'site_id' => $this->site->id, 'original_name' => 'old.mp3', 'stored_path' => 'uploads/old.mp3',
            'size' => 3, 'mime_type' => 'audio/mpeg', 'destination' => 'audio', 'page_key' => 'i666niggun',
            'page_block_id' => PageBlock::where('block_key', 'i666niggun')->first()->id, 'uploaded_by' => $this->admin->id,
        ]);
        $this->upload('i666niggun', 'page.jpg', 'image/jpeg');

        $html = $this->actingAs($this->admin)->get(route('admin.niggunim', ['year' => '5787']))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, '<div class="fpath">audio/old.mp3</div>'));
        $this->assertStringNotContainsString('name="upload"', $html);
        $this->assertStringNotContainsString('page.jpg', $html);
    }

    public function test_delete_and_replace_stay_on_this_niggun(): void
    {
        $other = $this->upload('i660niggun', 'else.mp3', 'audio/mpeg');

        $this->actingAs($this->admin)->post(route('admin.niggunim.remove'), [
            'block' => 'i666orders', 'ref' => 'link:audio/old.mp3',
        ])->assertNotFound();
        $this->actingAs($this->admin)->post(route('admin.niggunim.remove'), [
            'block' => 'i666niggun', 'ref' => 'img:i666niggun',
        ])->assertNotFound();
        $this->actingAs($this->admin)->post(route('admin.niggunim.remove'), [
            'block' => 'i666niggun', 'ref' => 'link:niggunim/03-660.pdf',
        ])->assertNotFound();
        $this->actingAs($this->admin)->post(route('admin.niggunim.replace'), [
            'block' => 'i666niggun', 'upload' => $other->id,
            'file' => UploadedFile::fake()->create('nope.mp3', 5, 'audio/mpeg'),
        ])->assertNotFound();

        $this->assertSame(0, PageFileRule::count());
        $this->assertFalse($other->fresh()->trashed());
        $this->assertSame(1, Upload::count());
    }

    public function test_hq_staff_cannot_delete_an_upload_they_do_not_own(): void
    {
        $old = $this->upload('i660niggun', 'owned.mp3', 'audio/mpeg');

        $this->actingAs($this->staff)->post(route('admin.niggunim.remove'), [
            'year' => '5786', 'block' => 'i660niggun', 'upload' => $old->id,
        ])->assertForbidden();
        $this->assertFalse($old->fresh()->trashed());

        $this->actingAs($this->admin)->post(route('admin.niggunim.remove'), [
            'year' => '5786', 'block' => 'i660niggun', 'upload' => $old->id,
        ])->assertRedirect();
        $this->assertTrue($old->fresh()->trashed());

        $this->actingAs($this->staff)->post(route('admin.niggunim.restore'), [
            'year' => '5786', 'block' => 'i660niggun', 'upload' => $old->id,
        ])->assertForbidden();
        $this->assertTrue($old->fresh()->trashed());
    }

    private function block(string $key, string $html): PageBlock
    {
        return PageBlock::create([
            'page_id' => $this->page->id,
            'site_id' => $this->site->id,
            'block_key' => $key,
            'position' => 1,
            'html' => $html,
        ]);
    }

    private function niggun(string $key, string $title, string $source, string $files, string $story = ''): string
    {
        return '<section class="page" data-page="'.$key.'"><div class="sec"><div class="wrap"><div class="item">'
            .'<h1>'.$title.'</h1>'
            .($files !== '' ? '<div class="mediachips">'.$files.'</div>' : '')
            .'<div class="prose"><p>'.$story.'</p></div>'
            .'<div class="srcline">Source: '.$source.'</div>'
            .'</div></div></div></section>';
    }

    private function upload(string $key, string $name, string $mime): Upload
    {
        Storage::disk('public')->put('uploads/'.$name, 'bytes');
        $upload = Upload::create([
            'site_id' => $this->site->id,
            'original_name' => $name,
            'stored_path' => 'uploads/'.$name,
            'size' => 5,
            'mime_type' => $mime,
            'page_key' => $key,
            'page_block_id' => PageBlock::where('block_key', $key)->firstOrFail()->id,
            'uploaded_by' => $this->admin->id,
            'approval_status' => Upload::APPROVAL_APPROVED,
        ]);
        foreach (['hq_staff', 'teacher', 'base', 'news'] as $role) {
            $upload->permissions()->create(['role' => $role, 'mode' => 'always']);
        }

        return $upload;
    }

    private function publicPage(string $key): string
    {
        return (string) $this->withToken('site-token')->withHeaders([
            'X-Resources-Email' => 'ada@example.org',
            'X-Resources-Role' => 'Teacher',
        ])->getJson('/api/content/pages/'.$key)->assertOk()->json('html');
    }

    private function sendInPieces(User $who, string $name, string $content): string
    {
        $id = bin2hex(random_bytes(12));
        $parts = str_split($content, 1000);
        foreach ($parts as $i => $part) {
            $path = tempnam(sys_get_temp_dir(), 'pc');
            file_put_contents($path, $part);
            $this->actingAs($who)->postJson(route('admin.uploads.chunk'), [
                'id' => $id, 'index' => $i, 'total' => count($parts), 'name' => $name, 'type' => 'audio/mpeg',
                'chunk' => new UploadedFile($path, 'piece', null, null, true),
            ])->assertOk();
        }

        return $id;
    }
}
