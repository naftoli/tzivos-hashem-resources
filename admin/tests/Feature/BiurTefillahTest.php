<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\BiurTefillah;
use App\Support\ChunkedUploads;
use App\Support\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Biur Tefillah lists each grade and replaces that grade's PDF. */
class BiurTefillahTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $dist;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        File::deleteDirectory(ChunkedUploads::root());
        $this->dir = storage_path('framework/testing/biur-public');
        $this->dist = storage_path('framework/testing/biur-dist');
        File::deleteDirectory($this->dir);
        File::deleteDirectory($this->dist);
        File::deleteDirectory(storage_path('app/biur-tefillah'));
        config([
            'admin.biur_tefillah_dir' => $this->dir,
            'admin.biur_tefillah_dist_dir' => $this->dist,
        ]);
        $this->admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);
        User::factory()->create(['email' => 'staff@example.org', 'role' => 'hq_staff']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        File::deleteDirectory($this->dist);
        File::deleteDirectory(storage_path('app/biur-tefillah'));
        File::deleteDirectory(ChunkedUploads::root());
        CurrentSite::forget();
        parent::tearDown();
    }

    public function test_hq_sees_each_grade_with_its_label_and_an_upload(): void
    {
        File::ensureDirectoryExists($this->dir);
        file_put_contents($this->dir.'/g1.pdf', '%PDF-1.4 grade 1');

        foreach (['hq_admin', 'hq_staff'] as $role) {
            $page = $this->actingAs($this->user($role))->get(route('admin.biur-tefillah'))->assertOk();
            $page->assertSee('<title>Biur Tefillah | Resources Admin</title>', false)
                ->assertSee('Upload new PDF', false)
                ->assertSee('Upload PDF', false)
                ->assertSee('g1.pdf', false)
                ->assertSee('pirush-hamilos/g1.pdf', false)
                ->assertSee('No file yet', false)
                ->assertSee('window.chunkedSend(f', false)
                ->assertSee('id="swapReplace"', false)
                ->assertSee('The cover a school downloads is the first page of that PDF.', false)
                ->assertDontSee('Add beside', false)
                ->assertDontSee('name="cover"', false)
                ->assertDontSee('>Covers<', false);
            $html = $page->getContent();
            $this->assertSame(1, substr_count($html, 'window.chunkedUpload = async function'));
            $this->assertMatchesRegularExpression('#<a class="item\s+on\s*" href="'.preg_quote(route('admin.biur-tefillah'), '#').'" title="Biur Tefillah">#', $html);
            $pos = 0;
            foreach (BiurTefillah::GRADES as $label) {
                $at = strpos($html, '>'.$label.'<');
                $this->assertNotFalse($at, $label);
                $this->assertGreaterThan($pos, $at, $label.' stays in order');
                $pos = $at;
            }
            $this->actingAs($this->user($role))->get(route('dashboard'))->assertOk()
                ->assertSee('<a class="tile" href="'.route('admin.biur-tefillah').'">', false)
                ->assertSee('<h3>Biur Tefillah</h3>', false);
        }
    }

    public function test_teachers_bases_and_guests_cannot_open_it(): void
    {
        foreach (['teacher', 'base'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->get(route('admin.biur-tefillah'))->assertRedirect(route('login'));
            $this->actingAs($user)->post(route('admin.biur-tefillah.update', 'g1'), ['pdf' => $this->pdf()])->assertRedirect(route('login'));
        }
        $this->get(route('admin.biur-tefillah'))->assertRedirect(route('login'));
        $this->post(route('admin.biur-tefillah.update', 'g1'))->assertRedirect(route('login'));
    }

    public function test_an_upload_on_an_empty_grade_becomes_that_grades_pdf(): void
    {
        $this->actingAs($this->admin)->from(route('admin.biur-tefillah'))
            ->post(route('admin.biur-tefillah.update', 'pre1a'), ['pdf' => $this->pdf('pre1a-spring.pdf', '%PDF-1.4 new pre')])
            ->assertRedirect(route('admin.biur-tefillah'))
            ->assertSessionHas('status', 'Uploaded pre1a-spring.pdf for Pre-1A.');

        $this->assertSame('%PDF-1.4 new pre', file_get_contents($this->dir.'/pre1a.pdf'));
        $this->assertSame('%PDF-1.4 new pre', file_get_contents($this->dist.'/pre1a.pdf'));
        $this->actingAs($this->admin)->get(route('admin.biur-tefillah'))->assertSee('pre1a-spring.pdf', false);
        $this->actingAs($this->admin)->get(route('admin.biur-tefillah.file', 'pre1a'))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_new_pdf_replaces_the_one_there_and_can_be_restored(): void
    {
        File::ensureDirectoryExists($this->dir);
        file_put_contents($this->dir.'/g2.pdf', '%PDF-1.4 original');

        $this->actingAs($this->admin)->from(route('admin.biur-tefillah'))
            ->post(route('admin.biur-tefillah.update', 'g2'), ['pdf' => $this->pdf()])
            ->assertSessionHasErrors('mode');
        $this->assertSame('%PDF-1.4 original', file_get_contents($this->dir.'/g2.pdf'));

        $this->actingAs($this->admin)->from(route('admin.biur-tefillah'))
            ->post(route('admin.biur-tefillah.update', 'g2'), ['mode' => 'add', 'pdf' => $this->pdf('beside.pdf')])
            ->assertSessionHasErrors('mode');

        $this->actingAs($this->admin)->from(route('admin.biur-tefillah'))
            ->post(route('admin.biur-tefillah.update', 'g2'), ['mode' => 'replace', 'pdf' => $this->pdf('fresh.pdf', '%PDF-1.4 fresh')])
            ->assertRedirect(route('admin.biur-tefillah'))
            ->assertSessionHas('status', 'Replaced it with fresh.pdf.');

        $this->assertSame('%PDF-1.4 fresh', file_get_contents($this->dir.'/g2.pdf'));
        $this->assertSame('%PDF-1.4 fresh', file_get_contents($this->dist.'/g2.pdf'));
        $this->assertSame('%PDF-1.4 original', file_get_contents(storage_path('app/biur-tefillah/previous/g2.pdf')));
        $this->actingAs($this->admin)->get(route('admin.biur-tefillah'))->assertSee('fresh.pdf', false)->assertSee('>Restore</button>', false);

        $this->actingAs($this->admin)->post(route('admin.biur-tefillah.restore', 'g2'))
            ->assertRedirect()
            ->assertSessionHas('status', 'Restored g2.pdf for 2nd.');
        $this->assertSame('%PDF-1.4 original', file_get_contents($this->dir.'/g2.pdf'));
        $this->assertSame('%PDF-1.4 original', file_get_contents($this->dist.'/g2.pdf'));
        $this->assertSame('%PDF-1.4 fresh', file_get_contents(storage_path('app/biur-tefillah/previous/g2.pdf')));
        $this->actingAs($this->admin)->get(route('admin.biur-tefillah'))->assertSee('g2.pdf', false);
    }

    public function test_a_pdf_sent_in_pieces_replaces_the_grade_the_same_way(): void
    {
        File::ensureDirectoryExists($this->dir);
        file_put_contents($this->dir.'/g7.pdf', '%PDF-1.4 old seventh');
        $body = str_pad("%PDF-1.4\n", 2500, 'a');
        $id = $this->sendInPieces($this->admin, 'seventh.pdf', $body);

        $this->actingAs($this->admin)->from(route('admin.biur-tefillah'))
            ->post(route('admin.biur-tefillah.update', 'g7'), ['mode' => 'replace', 'chunked' => ['pdf' => [$id]]])
            ->assertRedirect()
            ->assertSessionHas('status', 'Replaced it with seventh.pdf.');

        $this->assertSame($body, file_get_contents($this->dir.'/g7.pdf'));
        $this->assertSame($body, file_get_contents($this->dist.'/g7.pdf'));
        $this->assertSame([], glob(ChunkedUploads::root().'/*/*') ?: []);
    }

    public function test_only_a_pdf_for_a_real_grade_is_saved(): void
    {
        $this->actingAs($this->admin)->from(route('admin.biur-tefillah'))
            ->post(route('admin.biur-tefillah.update', 'g3'), ['pdf' => UploadedFile::fake()->create('notes.txt', 3, 'text/plain')])
            ->assertSessionHasErrors('pdf');
        $this->assertFileDoesNotExist($this->dir.'/g3.pdf');

        $this->actingAs($this->admin)->post(route('admin.biur-tefillah.update', 'g8'), ['pdf' => $this->pdf()])->assertNotFound();
        $this->actingAs($this->admin)->post(route('admin.biur-tefillah.update', 'g3'))->assertSessionHasErrors('pdf');
        $this->actingAs($this->admin)->get(route('admin.biur-tefillah.file', 'g3'))->assertNotFound();
        $this->actingAs($this->admin)->post(route('admin.biur-tefillah.restore', 'g3'))->assertNotFound();
    }

    public function test_turning_off_the_dist_copy_leaves_only_the_source_pdf(): void
    {
        config(['admin.biur_tefillah_dist_dir' => false]);
        $this->actingAs($this->admin)->post(route('admin.biur-tefillah.update', 'g4'), ['pdf' => $this->pdf('g4.pdf', '%PDF-1.4 only source')])
            ->assertRedirect();
        $this->assertSame('%PDF-1.4 only source', file_get_contents($this->dir.'/g4.pdf'));
        $this->assertDirectoryDoesNotExist($this->dist);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['email' => $role.'-'.uniqid().'@example.org', 'role' => $role]);
    }

    private function pdf(string $name = 'new.pdf', string $contents = '%PDF-1.4 test'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $contents);
    }

    private function sendInPieces(User $who, string $name, string $content): string
    {
        $id = 'AbCdEfGh12345678';
        $parts = str_split($content, 1000);
        foreach ($parts as $i => $part) {
            $this->actingAs($who)->postJson(route('admin.uploads.chunk'), [
                'id' => $id, 'index' => $i, 'total' => count($parts), 'name' => $name, 'type' => 'application/pdf',
                'chunk' => UploadedFile::fake()->createWithContent('piece', $part),
            ])->assertOk();
        }

        return $id;
    }
}
