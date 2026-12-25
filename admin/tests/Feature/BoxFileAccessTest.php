<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\ApprovedUploads;
use App\Support\Boxes;
use App\Support\CurrentSite;
use App\Support\UploadFiles;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The file type and "Who can see it" of a file in a page's box: set when it is added, and changed later on the same screen. */
class BoxFileAccessTest extends TestCase
{
    use RefreshDatabase;

    private const BOX = 'box_hachana1';

    private Site $site;

    private Page $page;

    private PageBlock $box;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        Storage::fake('public');
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        $this->site = Site::where('slug', 'resources')->firstOrFail();
        $this->page = $this->page('date', 1);
        $this->box = $this->block($this->page, self::BOX, '<section class="page" data-page="'.self::BOX.'"><div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">10 Shevat</div><h2>Hachana</h2></div><div class="boxfiles"></div></div></div></section>');
        // A box is on the site while a page there links to it
        $this->block($this->page, 'dyd10Shevat', '<section class="page" data-page="dyd10Shevat"><div class="sec"><div class="wrap"><h2>10 Shevat</h2><div class="cards">'
            .'<button class="card" data-go="'.self::BOX.'" data-box="'.self::BOX.'"><div class="ctop"></div><div class="in"><div class="kick">10 Shevat</div><b>Hachana</b><span>Prepare</span></div></button></div></div></div></section>');
        $this->admin = User::factory()->create(['role' => 'hq_admin']);
        $this->at('2026-11-20 12:00');
    }

    protected function tearDown(): void
    {
        CurrentSite::forget();
        parent::tearDown();
    }

    public function test_the_box_screen_offers_the_same_file_type_and_who_can_see_it_as_upload_files(): void
    {
        $uploads = $this->actingAs($this->admin)->get(route('admin.uploads'))->assertOk()->getContent();
        $box = $this->boxScreen()->assertOk()->getContent();

        foreach ([$uploads, $box] as $html) {
            $this->assertStringContainsString('Choose a type…', $html);
            foreach (Upload::TYPES as $key => $label) {
                $this->assertStringContainsString('<option value="'.$key.'" >'.$label.'</option>', $html);
            }
            foreach (array_keys(User::ROLES) as $role) {
                $this->assertStringContainsString('name="perm['.$role.'][on]"', $html);
                $this->assertStringContainsString('name="perm['.$role.'][start][date]"', $html);
                $this->assertStringContainsString('name="perm['.$role.'][end][hd]"', $html);
            }
            // Only HQ admin is checked until staff pick someone
            $this->assertMatchesRegularExpression('/name="perm\[hq_admin\]\[on\]" value="1" checked/', $html);
            $this->assertDoesNotMatchRegularExpression('/name="perm\[teacher\]\[on\]" value="1" checked/', $html);
        }
    }

    public function test_a_new_box_file_gets_the_chosen_type_roles_and_dates(): void
    {
        $this->add([
            'file_type' => 'artwork',
            'perm' => [
                'hq_admin' => ['on' => '1'],
                'hq_staff' => ['on' => '1'],
                'teacher' => [
                    'on' => '1',
                    'start' => ['kind' => 'hebrew', 'hd' => '15', 'hm' => '3', 'hy' => '5787', 'time' => '09:00'],
                    'end' => ['kind' => 'secular', 'date' => '2026-12-01', 'time' => '09:00'],
                ],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('status', 'File added.');

        $upload = Upload::query()->sole();
        $this->assertSame('artwork', $upload->file_type);
        $this->assertSame($this->box->id, $upload->page_block_id);
        $this->assertSame(self::BOX, $upload->page_key);
        $this->assertSame(['hq_admin' => 'always', 'hq_staff' => 'always', 'teacher' => 'limited'], $this->modes($upload));
        $this->assertSame('hebrew', $upload->permissions->firstWhere('role', 'teacher')->start_entered_as);

        $this->assertHidden($upload, 'Teacher');
        $this->at('2026-11-25 09:00');
        $this->assertShown($upload, 'Teacher');
        $this->assertHidden($upload, 'Base');
        $this->at('2026-12-01 09:00');
        $this->assertHidden($upload, 'Teacher');
    }

    public function test_a_new_box_file_with_no_roles_checked_is_only_for_hq_admin_like_upload_files(): void
    {
        $this->add(['file_type' => 'series'])->assertSessionHas('status', 'File added.');

        $upload = Upload::query()->sole();
        $this->assertSame(['hq_admin' => 'always'], $this->modes($upload));
        $this->assertHidden($upload, 'Teacher');
    }

    public function test_a_new_box_file_needs_a_real_type_and_dates_in_order(): void
    {
        $before = $this->box->html;
        $this->add([])->assertSessionHasErrors('file_type');
        $this->add(['file_type' => 'nonsense'])->assertSessionHasErrors('file_type');
        $this->add(['file_type' => 'feature', 'perm' => ['teacher' => [
            'on' => '1',
            'start' => ['kind' => 'secular', 'date' => '2026-12-02', 'time' => '09:00'],
            'end' => ['kind' => 'secular', 'date' => '2026-12-01', 'time' => '09:00'],
        ]]])->assertSessionHasErrors(['perm' => 'Teachers: Until must be after From.']);

        $this->assertSame(0, Upload::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame($before, $this->box->fresh()->html);
    }

    public function test_attaching_a_file_already_on_the_site_keeps_its_type_and_who_can_see_it(): void
    {
        $home = $this->block($this->page('home', 0), 'home', '<section class="page" data-page="home"></section>');
        $upload = $this->upload($home, 'spread', [['role' => 'hq_admin', 'mode' => 'always'], ['role' => 'base', 'mode' => 'always']]);

        // Even if the boxes for a new file are sent along
        $this->actingAs($this->admin)->post(route('admin.pages.block.boxes.files.add', [$this->page, $this->box]), [
            'base' => hash('sha256', $this->box->fresh()->html),
            'title' => 'Handout',
            'upload' => $upload->id,
            'file_type' => 'artwork',
            'perm' => ['teacher' => ['on' => '1']],
        ])->assertSessionHasNoErrors()->assertSessionHas('status', 'File added.');

        $upload->refresh();
        $this->assertSame('spread', $upload->file_type);
        $this->assertSame($home->id, $upload->page_block_id);
        $this->assertSame(['base' => 'always', 'hq_admin' => 'always'], $this->modes($upload));
        $this->boxScreen()->assertSee('The change counts there too.');
    }

    public function test_the_box_screen_shows_and_changes_the_type_and_who_can_see_a_file_already_there(): void
    {
        $upload = $this->boxFile();
        $html = $this->box->html;
        $this->assertShown($upload, 'Teacher');
        $this->assertShown($upload, 'Base');

        $this->boxScreen()
            ->assertSeeInOrder(['Handout', 'Feature', 'Teachers', 'always', 'Edit', 'Remove'])
            ->assertSee(route('admin.pages.block.boxes.files.update', [$this->page, $this->box, $upload->id]), false)
            ->assertDontSee('The change counts there too.');

        $this->change($upload, [
            'file_type' => 'hachayol_issue',
            'perm' => ['base' => ['on' => '1', 'end' => ['kind' => 'secular', 'date' => '2026-12-01', 'time' => '09:00']]],
        ])->assertRedirect(route('admin.pages.block', [$this->page, $this->box]))->assertSessionHas('status', 'Saved handout.pdf.');

        $upload->refresh();
        $this->assertSame('hachayol_issue', $upload->file_type);
        $this->assertSame(['base' => 'end', 'hq_admin' => 'always'], $this->modes($upload));
        $this->assertSame($html, $this->box->fresh()->html);

        $this->assertHidden($upload, 'Teacher');
        $this->assertShown($upload, 'Base');
        $this->at('2026-12-01 09:00');
        $this->assertHidden($upload, 'Base');
    }

    public function test_hq_staff_can_change_a_box_file_someone_else_uploaded(): void
    {
        $upload = $this->boxFile();
        $this->actingAs(User::factory()->create(['role' => 'hq_staff']))
            ->put(route('admin.pages.block.boxes.files.update', [$this->page, $this->box, $upload->id]), ['file_type' => 'series'])
            ->assertSessionHas('status');
        $this->assertSame('series', $upload->fresh()->file_type);

        // A teacher is sent to sign in; a rally manager is told no
        foreach (['teacher' => 302, 'rally_manager' => 403] as $role => $status) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->put(route('admin.pages.block.boxes.files.update', [$this->page, $this->box, $upload->id]), ['file_type' => 'artwork'])
                ->assertStatus($status);
        }
        $this->assertSame('series', $upload->fresh()->file_type);
    }

    public function test_an_older_file_with_no_type_may_stay_that_way_but_a_type_cannot_be_taken_off(): void
    {
        $upload = $this->boxFile(null);
        $this->boxScreen()->assertSeeInOrder(['Handout', 'Not set']);
        $this->change($upload, ['file_type' => '', 'perm' => ['teacher' => ['on' => '1']]])->assertSessionHasNoErrors();
        $this->assertNull($upload->fresh()->file_type);

        $this->change($upload, ['file_type' => 'feature'])->assertSessionHasNoErrors();
        $this->change($upload, ['file_type' => ''])->assertSessionHasErrors('file_type');
        $this->assertSame('feature', $upload->fresh()->file_type);
    }

    public function test_a_mistake_changes_nothing_and_reopens_only_that_files_form_with_what_was_typed(): void
    {
        $upload = $this->boxFile();
        $other = $this->boxFile('series', 'Second sheet');
        $this->followingRedirects()->from(route('admin.pages.block', [$this->page, $this->box]));
        $html = $this->change($upload, ['box_file' => $upload->id, 'file_type' => 'artwork', 'perm' => ['news' => [
            'on' => '1',
            'start' => ['kind' => 'secular', 'date' => '2026-12-02', 'time' => '09:00'],
            'end' => ['kind' => 'secular', 'date' => '2026-12-01', 'time' => '09:00'],
        ]]])->assertOk()->assertSee('News site: Until must be after From.')->getContent();
        $this->assertSame('feature', $upload->fresh()->file_type);
        $this->assertCount(count(User::ROLES), $upload->fresh()->permissions);

        $doc = new \DOMDocument;
        @$doc->loadHTML('<?xml encoding="utf-8">'.$html);
        $x = new \DOMXPath($doc);
        $chosen = fn (string $form) => $x->evaluate('string('.$form.'//select[@name="file_type"]/option[@selected]/@value)');
        $edited = '//form[@id="boxFile'.$upload->id.'"]';
        $untouched = '//form[@id="boxFile'.$other->id.'"]';
        $this->assertSame(0, $x->query($edited.'[@hidden]')->length);
        $this->assertSame(1, $x->query($untouched.'[@hidden]')->length);
        $this->assertSame('artwork', $chosen($edited));
        $this->assertSame('series', $chosen($untouched));
        $this->assertSame('', $chosen('//fieldset[@id="newFileOnly"]'));
        $teacher = '//input[@name="perm[teacher][on]"][@checked]';
        $this->assertSame(0, $x->query($edited.$teacher)->length);
        $this->assertSame(1, $x->query($untouched.$teacher)->length);
    }

    public function test_only_a_file_in_this_box_can_be_changed_from_it(): void
    {
        $upload = $this->boxFile();
        $elsewhere = $this->upload($this->box, 'feature', UploadFiles::everyone());   // on the page, but not a card in the box
        $this->change($elsewhere, ['file_type' => 'series'])->assertNotFound();
        $this->assertSame('feature', $elsewhere->fresh()->file_type);

        $home = $this->block($this->page('home', 0), 'home', '<section class="page" data-page="home"></section>');
        $this->actingAs($this->admin)->put(route('admin.pages.block.boxes.files.update', [$home->page, $home, $upload->id]), ['file_type' => 'series'])->assertNotFound();
        $this->actingAs($this->admin)->put(route('admin.pages.block.boxes.files.update', [$home->page, $this->box, $upload->id]), ['file_type' => 'series'])->assertNotFound();

        $upload->delete();
        $this->change($upload, ['file_type' => 'series'])->assertNotFound();
        $this->boxScreen()->assertOk()->assertSee('Deleted file')->assertDontSee('id="boxFile'.$upload->id.'"', false);
    }

    public function test_a_shared_box_follows_the_change_from_the_date_page_and_the_campaign_page(): void
    {
        $this->block($this->page('campaign', 2), 'cyd_10shvat', '<section class="page" data-page="cyd_10shvat"><div class="sec"><div class="wrap"><h2>10 Shvat</h2><div class="cards"></div></div></div></section>');
        $upload = $this->boxFile();

        foreach (['dyd10Shevat', 'cyd_10shvat'] as $key) {
            $this->assertStringContainsString('data-go="'.self::BOX.'"', $this->siteHtml($key, 'Teacher'));
        }
        $this->assertShown($upload, 'Teacher');

        $this->change($upload, ['file_type' => 'feature', 'perm' => ['base' => ['on' => '1']]])->assertSessionHasNoErrors();
        foreach (['dyd10Shevat', 'cyd_10shvat'] as $key) {
            $html = $this->siteHtml($key, 'Teacher');
            $this->assertStringContainsString('data-go="'.self::BOX.'"', $html);
            $this->assertStringNotContainsString('?file='.$upload->id, $html);
        }
        $this->assertHidden($upload, 'Teacher');
        $this->assertShown($upload, 'Base');
    }

    public function test_a_box_file_is_in_the_files_list_with_its_type_and_page(): void
    {
        $this->add(['file_type' => 'artwork', 'perm' => ['teacher' => ['on' => '1']]])->assertSessionHasNoErrors();
        $upload = Upload::query()->sole();

        $this->actingAs($this->admin)->get(route('admin.uploads'))->assertOk()
            ->assertSeeInOrder(['handout.pdf', 'Artwork', 'date › Hachana', 'Teachers', 'always'])
            ->assertSee(route('admin.uploads.edit', $upload), false);
        $this->actingAs($this->admin)->get(route('admin.uploads.edit', $upload))->assertOk()->assertSee('/#/'.self::BOX, false);
    }

    /** @param array<string, mixed> $fields */
    private function add(array $fields)
    {
        return $this->actingAs($this->admin)->post(route('admin.pages.block.boxes.files.add', [$this->page, $this->box]), $fields + [
            'base' => hash('sha256', $this->box->fresh()->html),
            'title' => 'Handout',
            'file' => UploadedFile::fake()->create('handout.pdf', 8, 'application/pdf'),
        ]);
    }

    /** @param array<string, mixed> $fields */
    private function change(Upload $upload, array $fields)
    {
        return $this->actingAs($this->admin)->put(route('admin.pages.block.boxes.files.update', [$this->page, $this->box, $upload->id]), $fields);
    }

    private function boxScreen()
    {
        return $this->actingAs($this->admin)->get(route('admin.pages.block', [$this->page, $this->box]));
    }

    /** @return array<string, string> role => mode */
    private function modes(Upload $upload): array
    {
        return $upload->permissions()->orderBy('role')->pluck('mode', 'role')->all();
    }

    private function assertShown(Upload $upload, string $role): void
    {
        $this->assertStringContainsString('?file='.$upload->id, $this->siteHtml(self::BOX, $role));
        $this->assertStringContainsString('?file='.$upload->id, $this->presented($role));
        $this->asPerson($role)->getJson('/api/content/files/'.$upload->id)->assertOk();
    }

    private function assertHidden(Upload $upload, string $role): void
    {
        $this->assertStringNotContainsString('?file='.$upload->id, $this->siteHtml(self::BOX, $role));
        $this->assertStringNotContainsString('?file='.$upload->id, $this->presented($role));
        $this->asPerson($role)->getJson('/api/content/files/'.$upload->id)->assertForbidden();
    }

    private function presented(string $role): string
    {
        return Boxes::presentFiles($this->box->fresh()->html, ApprovedUploads::forSite($this->site->id), strtolower($role));
    }

    private function siteHtml(string $key, string $role): string
    {
        return $this->asPerson($role)->getJson('/api/content/pages/'.$key)->assertOk()->json('html');
    }

    private function asPerson(string $role): static
    {
        $email = strtolower($role).'@example.org';
        User::query()->where('email', $email)->firstOr(fn () => User::factory()->create(['email' => $email, 'role' => strtolower($role)]));

        return $this->withToken('site-token')->withHeaders(['X-Resources-Email' => $email, 'X-Resources-Role' => $role]);
    }

    /** A file as boxes saved it before the file type and "Who can see it" were on this screen: everyone, any time. */
    private function boxFile(?string $type = 'feature', string $title = 'Handout'): Upload
    {
        $upload = $this->upload($this->box, $type, UploadFiles::everyone());
        $this->box->update(['html' => Boxes::addFile($this->box->html, $upload->id, $title, '', '/resources/siteApi.php?file='.$upload->id)]);

        return $upload;
    }

    /** @param list<array<string, mixed>> $permissions */
    private function upload(PageBlock $block, ?string $type, array $permissions): Upload
    {
        Storage::disk('public')->put('uploads/handout.pdf', 'pdf');
        $upload = Upload::create([
            'site_id' => $this->site->id,
            'original_name' => 'handout.pdf',
            'stored_path' => 'uploads/handout.pdf',
            'size' => 3,
            'mime_type' => 'application/pdf',
            'page_key' => $block->block_key,
            'page_block_id' => $block->id,
            'file_type' => $type,
            'approval_status' => Upload::APPROVAL_APPROVED,
            'uploaded_by' => $this->admin->id,
        ]);
        $upload->permissions()->createMany($permissions);

        return $upload;
    }

    private function page(string $slug, int $position): Page
    {
        return Page::create(['site_id' => $this->site->id, 'slug' => $slug, 'position' => $position, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
    }

    private function block(Page $page, string $key, string $html): PageBlock
    {
        return PageBlock::create(['site_id' => $this->site->id, 'page_id' => $page->id, 'block_key' => $key, 'position' => 0, 'html' => $html]);
    }

    private function at(string $newYork): void
    {
        $this->travelTo(Carbon::parse($newYork, 'America/New_York'));
    }
}
