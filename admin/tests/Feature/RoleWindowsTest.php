<?php

namespace Tests\Feature;

use App\Models\FileScopeRule;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\AccessForm;
use App\Support\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Each role can have its own From / Until, on the Files page, on a single file, and on an upload. */
class RoleWindowsTest extends TestCase
{
    use RefreshDatabase;

    private Page $page;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        Storage::fake('public');
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        $site = Site::where('slug', 'resources')->firstOrFail();
        $this->page = Page::create(['site_id' => $site->id, 'slug' => 'date', 'position' => 1, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        PageBlock::create(['page_id' => $this->page->id, 'site_id' => $site->id, 'block_key' => 'dpNoach', 'position' => 0,
            'html' => '<section class="page" data-page="dpNoach"><div class="sec"><div class="wrap"><h2>Noach</h2><div class="cards"><button class="card" data-go="i666orders"><div class="in">Orders</div></button></div>'
                .'<a class="imgbtn" href="guides/story.pdf">Story</a></div></div></section>']);
        foreach (['i666orders' => 'Orders from Our General', 'i667orders' => 'Orders from Our General', 'i668orders' => 'Orders from Our General'] as $key => $ribbon) {
            PageBlock::create(['page_id' => $this->page->id, 'site_id' => $site->id, 'block_key' => $key, 'position' => 1,
                'html' => '<section class="page" data-page="'.$key.'"><div class="sec"><div class="wrap"><div class="item"><div class="rw"><span class="ribbon c-red big">'.$ribbon.'</span></div>'
                    .'<div class="imgbtns"><a class="imgbtn" href="pdfs/'.$key.'.pdf">Print PDF</a></div></div></div></div></section>']);
        }
        $this->admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);
        User::factory()->create(['email' => 'teach@example.org', 'role' => 'teacher']);
        User::factory()->create(['email' => 'staff@example.org', 'role' => 'hq_staff']);
        User::factory()->create(['email' => 'base@example.org', 'role' => 'base']);
        User::factory()->create(['email' => 'news@example.org', 'role' => 'news']);
    }

    protected function tearDown(): void
    {
        CurrentSite::forget();
        parent::tearDown();
    }

    public function test_each_role_can_see_a_feature_on_its_own_dates(): void
    {
        // Teacher: 15 Kislev 5787 9:00am (25 Nov 2026) until 1 Dec 2026 9:00am. Staff: 10 Dec until 20 Dec. Base: anytime. News: off.
        $this->saveFeature([
            'hq_admin' => ['on' => '1'],
            'hq_staff' => ['on' => '1', 'starts_kind' => 'secular', 'starts_at' => '2026-12-10T09:00', 'ends_kind' => 'secular', 'ends_at' => '2026-12-20T09:00'],
            'teacher' => [
                'on' => '1', 'starts_kind' => 'hebrew', 'starts_hd' => '15', 'starts_hm' => '3', 'starts_hy' => '5787', 'starts_time' => '09:00',
                'ends_kind' => 'secular', 'ends_at' => '2026-12-01T09:00',
            ],
            'base' => ['on' => '1'],
        ])->assertRedirect();

        $rule = FileScopeRule::where('scope', 'feature')->where('scope_key', 'orders')->firstOrFail();
        $this->assertNull($rule->starts_at, 'the shared window is cleared once each role has its own');
        $this->assertNull($rule->ends_at);
        $this->assertEqualsCanonicalizing(['hq_staff', 'teacher', 'base'], $rule->roles);
        $this->assertSame('hebrew', $rule->role_windows['teacher']['starts_entered_as']);
        $this->assertSame('secular', $rule->role_windows['teacher']['ends_entered_as']);
        $this->assertSame('2026-11-25T09:00', AccessForm::show(Carbon::parse($rule->role_windows['teacher']['starts_at'])));
        $this->assertSame('2026-12-10T09:00', AccessForm::show(Carbon::parse($rule->role_windows['hq_staff']['starts_at'])));
        $this->assertArrayNotHasKey('base', $rule->role_windows);
        $this->assertArrayNotHasKey('hq_admin', $rule->role_windows);

        $this->at('2026-11-20 12:00');
        $this->assertNotSee('teach@example.org');
        $this->assertNotSee('staff@example.org');
        $this->assertSee('base@example.org');
        $this->assertNotSee('news@example.org');
        $this->assertSee('hq@example.org');

        $this->at('2026-11-25 09:00');
        $this->assertSee('teach@example.org');
        $this->assertNotSee('staff@example.org');

        $this->at('2026-12-05 12:00');
        $this->assertNotSee('teach@example.org');
        $this->assertNotSee('staff@example.org');
        $this->assertSee('base@example.org');

        $this->at('2026-12-10 09:00');
        $this->assertSee('staff@example.org');
        $this->assertNotSee('teach@example.org');
        $this->assertSee('hq@example.org');

        $html = $this->actingAs($this->admin)->get(route('admin.files'))->assertOk()->getContent();
        $this->assertStringContainsString('Custom schedule', $html);
        $this->assertStringContainsString('>Select</span>', $html);
        $this->assertStringNotContainsString('>Tick<', $html);
        $this->assertStringContainsString('[starts_kind]" value="hebrew" checked', str_replace('/>', '>', $html));
    }

    public function test_a_legacy_shared_window_still_applies_until_a_role_has_its_own(): void
    {
        $site = Site::where('slug', 'resources')->firstOrFail();
        $rule = FileScopeRule::create([
            'site_id' => $site->id,
            'scope' => 'feature',
            'scope_key' => 'orders',
            'starts_at' => '2026-12-01 14:00:00',
            'ends_at' => '2026-12-20 14:00:00',
        ]);

        $this->at('2026-11-20 12:00');
        $this->assertFalse($rule->visibleToRole('teacher'));
        $this->assertFalse($rule->visibleToRole('hq_staff'));
        $this->assertTrue($rule->visibleToRole('hq_admin'), 'the old shared window does not lock HQ admin out');
        $this->assertNotSee('teach@example.org');
        $this->assertSee('hq@example.org');

        $rule->role_windows = [
            'teacher' => ['starts_at' => null, 'ends_at' => null, 'starts_entered_as' => null, 'ends_entered_as' => null],
        ];
        $rule->save();
        $fresh = $rule->fresh();
        $this->assertTrue($fresh->visibleToRole('teacher'), 'an empty per-role window means anytime');
        $this->assertFalse($fresh->visibleToRole('hq_staff'), 'a role with no window of its own still uses the shared dates');
        $this->assertTrue($fresh->visibleToRole('hq_admin'));
    }

    public function test_selected_weeks_each_keep_the_same_per_role_windows(): void
    {
        $this->actingAs($this->admin)->from(route('admin.files'))->put(route('admin.files.update'), [
            'scope' => 'part',
            'keys' => ['i666orders', 'i668orders'],
            'back' => 'weeks-feature-orders',
            'windows' => [
                'hq_admin' => ['on' => '1'],
                'hq_staff' => ['on' => '1', 'starts_kind' => 'secular', 'starts_at' => '2026-12-02T10:00', 'ends_kind' => 'secular'],
                'teacher' => ['on' => '1', 'ends_kind' => 'hebrew', 'ends_hd' => '25', 'ends_hm' => '3', 'ends_hy' => '5787', 'ends_time' => '17:30'],
                'base' => ['on' => '1'],
                'news' => ['on' => '1'],
            ],
        ])->assertRedirect(route('admin.files').'#weeks-feature-orders')
            ->assertSessionHas('status', 'Saved Orders from Our General · 2 weeks.');

        $this->assertSame(2, FileScopeRule::where('scope', 'part')->count());
        foreach (['i666orders', 'i668orders'] as $key) {
            $rule = FileScopeRule::where('scope_key', $key)->firstOrFail();
            $this->assertNull($rule->roles);
            $this->assertSame('2026-12-02T10:00', AccessForm::show(Carbon::parse($rule->role_windows['hq_staff']['starts_at'])));
            $this->assertSame('2026-12-05T17:30', AccessForm::show(Carbon::parse($rule->role_windows['teacher']['ends_at'])));
            $this->assertSame('hebrew', $rule->role_windows['teacher']['ends_entered_as']);
        }
        $this->assertNull(FileScopeRule::where('scope_key', 'i667orders')->first());

        $this->at('2026-12-06 12:00');
        $this->assertStringNotContainsString('pdfs/i666orders.pdf', $this->part('i666orders', 'teach@example.org'));
        $this->assertStringContainsString('pdfs/i667orders.pdf', $this->part('i667orders', 'teach@example.org'));
        $this->assertStringContainsString('pdfs/i666orders.pdf', $this->part('i666orders', 'staff@example.org'));
    }

    public function test_a_single_file_keeps_a_different_window_for_each_role(): void
    {
        $block = PageBlock::where('block_key', 'dpNoach')->firstOrFail();
        $this->actingAs($this->admin)->put(route('admin.pages.block.files.update', [$this->page, $block]), [
            'ref' => 'link:guides/story.pdf',
            'windows' => [
                'hq_admin' => ['on' => '1', 'starts_kind' => 'secular', 'starts_at' => '2026-12-01T09:00'],
                'teacher' => ['on' => '1', 'ends_kind' => 'secular', 'ends_at' => '2026-11-30T09:00'],
                'hq_staff' => ['on' => '1'],
                'base' => ['on' => '1'],
                'news' => ['on' => '1'],
            ],
        ])->assertRedirect();

        $rule = PageFileRule::firstOrFail();
        $this->assertSame('2026-12-01T09:00', AccessForm::show(Carbon::parse($rule->role_windows['hq_admin']['starts_at'])));
        $this->assertNull($rule->starts_at);

        $this->at('2026-11-20 12:00');
        $this->assertStringContainsString('guides/story.pdf', $this->pageAs('teach@example.org'));
        $this->assertStringNotContainsString('guides/story.pdf', $this->pageAs('hq@example.org'));
        $this->assertStringContainsString('guides/story.pdf', $this->pageAs('staff@example.org'));

        $this->at('2026-12-02 12:00');
        $this->assertStringNotContainsString('guides/story.pdf', $this->pageAs('teach@example.org'));
        $this->assertStringContainsString('guides/story.pdf', $this->pageAs('hq@example.org'));
    }

    public function test_an_upload_gives_every_role_including_hq_admin_its_own_window(): void
    {
        $block = PageBlock::create([
            'page_id' => $this->page->id, 'site_id' => $this->page->site_id, 'block_key' => 'campaign', 'position' => 2, 'html' => '<h1>Campaign</h1>',
        ]);
        $this->actingAs($this->admin)->post(route('admin.uploads.store'), [
            'page_url' => 'https://tzivoshashem.com/resources/site/#/campaign',
            'file_type' => 'feature',
            'files' => [UploadedFile::fake()->create('notes.txt', 4, 'text/plain')],
            'perm' => [
                'hq_admin' => ['on' => '1', 'start' => ['kind' => 'secular', 'date' => '2026-12-01', 'time' => '09:00']],
                'teacher' => ['on' => '1', 'start' => ['kind' => 'hebrew', 'hd' => '15', 'hm' => '3', 'hy' => '5787', 'time' => '09:00'], 'end' => ['kind' => 'secular', 'date' => '2026-12-01', 'time' => '09:00']],
                'hq_staff' => ['on' => '1'],
            ],
        ])->assertRedirect();

        $upload = Upload::where('original_name', 'notes.txt')->firstOrFail();
        $this->assertSame($block->id, $upload->page_block_id);
        $admin = $upload->permissions->firstWhere('role', 'hq_admin');
        $teacher = $upload->permissions->firstWhere('role', 'teacher');
        $staff = $upload->permissions->firstWhere('role', 'hq_staff');
        $this->assertSame('start', $admin->mode);
        $this->assertSame('limited', $teacher->mode);
        $this->assertSame('hebrew', $teacher->start_entered_as);
        $this->assertSame('always', $staff->mode);
        $this->assertNull($upload->permissions->firstWhere('role', 'news'));

        $upload->load('permissions');
        $this->at('2026-11-20 12:00');
        $this->assertFalse($upload->visibleToRole('hq_admin'));
        $this->assertFalse($upload->visibleToRole('teacher'));
        $this->assertTrue($upload->visibleToRole('hq_staff'));

        $this->at('2026-11-25 09:00');
        $this->assertTrue($upload->fresh()->visibleToRole('teacher'));
        $this->assertFalse($upload->fresh()->visibleToRole('hq_admin'));

        $this->at('2026-12-02 12:00');
        $this->assertFalse($upload->fresh()->visibleToRole('teacher'));
        $this->assertTrue($upload->fresh()->visibleToRole('hq_admin'));
        $this->asPerson('hq@example.org')->getJson('/api/content/files/'.$upload->id)->assertOk();
        $this->asPerson('teach@example.org')->getJson('/api/content/files/'.$upload->id)->assertStatus(403);
    }

    public function test_a_role_window_that_ends_before_it_starts_is_refused(): void
    {
        $this->saveFeature([
            'teacher' => ['on' => '1', 'starts_kind' => 'secular', 'starts_at' => '2026-12-02T10:00', 'ends_kind' => 'secular', 'ends_at' => '2026-12-01T10:00'],
        ])->assertSessionHasErrors('ends_at');
        $this->assertSame(0, FileScopeRule::count());
    }

    private function saveFeature(array $windows)
    {
        return $this->actingAs($this->admin)->from(route('admin.files'))->put(route('admin.files.update'), [
            'scope' => 'feature',
            'key' => 'orders',
            'windows' => $windows,
        ]);
    }

    private function at(string $newYork): void
    {
        $this->travelTo(Carbon::parse($newYork, 'America/New_York'));
    }

    private function assertSee(string $email): void
    {
        $this->assertStringContainsString('pdfs/i666orders.pdf', $this->part('i666orders', $email));
    }

    private function assertNotSee(string $email): void
    {
        $this->assertStringNotContainsString('pdfs/i666orders.pdf', $this->part('i666orders', $email));
    }

    private function part(string $key, string $email): string
    {
        return $this->asPerson($email)->getJson('/api/content/pages/'.$key)->assertOk()->json('html');
    }

    private function pageAs(string $email): string
    {
        return $this->asPerson($email)->getJson('/api/content/pages/dpNoach')->assertOk()->json('html');
    }

    private function asPerson(string $email)
    {
        return $this->withToken('site-token')->withHeaders(['X-Resources-Email' => $email, 'X-Resources-Role' => 'Teacher']);
    }
}
