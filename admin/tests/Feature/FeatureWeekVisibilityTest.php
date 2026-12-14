<?php

namespace Tests\Feature;

use App\Models\FileScopeRule;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\User;
use App\Support\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Files › Full and features › a feature › Choose weeks: who can see and when, for one week or for several ticked weeks */
class FeatureWeekVisibilityTest extends TestCase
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
            'html' => '<section class="page" data-page="dpNoach"><div class="sec"><div class="wrap"><h2>Noach</h2><div class="cards"><button class="card" data-go="i666orders"><div class="in">Orders</div></button></div></div></div></section>']);
        foreach (['i666orders' => 'Orders from Our General', 'i666rebbe' => 'Rebbe Story', 'i667orders' => 'Orders from Our General', 'i668orders' => 'Orders from Our General'] as $key => $ribbon) {
            PageBlock::create(['page_id' => $this->page->id, 'site_id' => $site->id, 'block_key' => $key, 'position' => 1,
                'html' => '<section class="page" data-page="'.$key.'"><div class="sec"><div class="wrap"><div class="item"><div class="rw"><span class="ribbon c-red big">'.$ribbon.'</span></div><div class="titlerow"><h1>Title '.$key.'</h1></div>'
                    .'<div class="imgbtns"><a class="imgbtn" href="pdfs/'.$key.'.pdf" target="_blank" rel="noopener">Print PDF</a></div></div></div></div></section>']);
        }
        $this->admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);
        User::factory()->create(['email' => 'teach@example.org', 'role' => 'teacher']);
        User::factory()->create(['email' => 'staff@example.org', 'role' => 'hq_staff']);
    }

    protected function tearDown(): void
    {
        CurrentSite::forget();
        parent::tearDown();
    }

    private function partAs(string $key, string $email): string
    {
        return $this->withToken('site-token')->withHeaders(['X-Resources-Email' => $email, 'X-Resources-Role' => 'Teacher'])
            ->getJson('/api/content/pages/'.$key)->assertOk()->json('html');
    }

    private function save(array $data)
    {
        return $this->actingAs($this->admin)->from(route('admin.files'))->put(route('admin.files.update'), $data);
    }

    public function test_choose_weeks_of_a_feature_shows_who_can_see_and_when_for_each_week(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.files'))->assertOk()->getContent();

        $this->assertStringContainsString('data-week-feature="feature-orders"', $html);
        $this->assertStringNotContainsString('data-week-feature="full-hachayol"', $html);
        $orders = substr($html, strpos($html, 'data-week-feature="feature-orders"'));
        $orders = substr($orders, 0, strpos($orders, 'data-week-feature="feature-rebbe"'));
        foreach (['666', '667', '668'] as $week) {
            $this->assertStringContainsString('data-week-row="'.$week.'"', $orders);
        }
        $this->assertSame(3, substr_count($orders, 'name="keys[]"'), 'one form per week');
        $this->assertStringContainsString('data-bulk="orders"', $orders);
        $this->assertStringContainsString('Save for ticked weeks', $orders);
        $this->assertStringContainsString('name="back" value="weeks-feature-orders"', $orders);
        $this->assertStringContainsString('Uses the broader settings', $orders);
    }

    public function test_one_week_of_a_feature_gets_its_own_who_can_see(): void
    {
        $this->save(['scope' => 'part', 'keys' => ['i667orders'], 'back' => 'weeks-feature-orders', 'roles' => ['hq_staff']])
            ->assertRedirect(route('admin.files').'#weeks-feature-orders')
            ->assertSessionHas('status', 'Saved Orders from Our General · Hachayol #667.');

        $rule = FileScopeRule::where('scope', 'part')->where('scope_key', 'i667orders')->firstOrFail();
        $this->assertSame(['hq_staff'], $rule->roles);
        $this->assertSame(1, FileScopeRule::count());

        $this->assertStringNotContainsString('pdfs/i667orders.pdf', $this->partAs('i667orders', 'teach@example.org'));
        $this->assertStringContainsString('pdfs/i667orders.pdf', $this->partAs('i667orders', 'staff@example.org'));
        $this->assertStringContainsString('pdfs/i666orders.pdf', $this->partAs('i666orders', 'teach@example.org'), 'other weeks are not touched');
        $this->assertStringContainsString('pdfs/i668orders.pdf', $this->partAs('i668orders', 'teach@example.org'));

        $html = $this->actingAs($this->admin)->get(route('admin.files'))->getContent();
        $this->assertStringContainsString('Own setting', $html);
        $this->assertStringContainsString('Clear this setting', $html);
    }

    public function test_several_ticked_weeks_get_the_same_setting_at_once(): void
    {
        $this->save(['scope' => 'part', 'keys' => ['i666orders', 'i668orders'], 'back' => 'weeks-feature-orders', 'roles' => ['hq_staff', 'base'],
            'starts_at' => '2026-12-01T09:00', 'ends_at' => '2026-12-20T09:00'])
            ->assertRedirect(route('admin.files').'#weeks-feature-orders')
            ->assertSessionHas('status', 'Saved Orders from Our General · 2 weeks.');

        $this->assertSame(2, FileScopeRule::where('scope', 'part')->count());
        foreach (['i666orders', 'i668orders'] as $key) {
            $rule = FileScopeRule::where('scope', 'part')->where('scope_key', $key)->firstOrFail();
            $this->assertEqualsCanonicalizing(['hq_staff', 'base'], $rule->roles);
            $this->assertSame('2026-12-01T09:00', \App\Support\AccessForm::show($rule->starts_at));
            $this->assertSame('2026-12-20T09:00', \App\Support\AccessForm::show($rule->ends_at));
        }
        $this->assertNull(FileScopeRule::where('scope_key', 'i667orders')->first());
    }

    public function test_a_week_setting_wins_over_the_whole_feature_like_before(): void
    {
        $this->save(['scope' => 'feature', 'key' => 'orders', 'roles' => ['hq_staff']])->assertRedirect();
        $this->save(['scope' => 'part', 'keys' => ['i666orders'], 'back' => 'weeks-feature-orders', 'roles' => ['hq_staff', 'teacher', 'base', 'news']])->assertRedirect();

        $this->assertStringContainsString('pdfs/i666orders.pdf', $this->partAs('i666orders', 'teach@example.org'));
        $this->assertStringNotContainsString('pdfs/i667orders.pdf', $this->partAs('i667orders', 'teach@example.org'));
        $this->assertNotNull(FileScopeRule::where('scope', 'part')->first(), 'everything ticked is kept for one week, so it can open up the feature');
    }

    public function test_clearing_a_week_from_choose_weeks_goes_back_there(): void
    {
        $this->save(['scope' => 'feature', 'key' => 'orders', 'roles' => ['hq_staff']]);
        $this->save(['scope' => 'part', 'keys' => ['i666orders'], 'roles' => ['hq_staff', 'teacher', 'base', 'news']]);

        $this->actingAs($this->admin)->from(route('admin.files'))->delete(route('admin.files.clear'), ['key' => 'i666orders', 'back' => 'weeks-feature-orders'])
            ->assertRedirect(route('admin.files').'#weeks-feature-orders');
        $this->assertStringNotContainsString('pdfs/i666orders.pdf', $this->partAs('i666orders', 'teach@example.org'));

        // without back, it still goes back to the week's own box
        $this->save(['scope' => 'part', 'key' => 'i666orders', 'roles' => ['teacher']]);
        $this->actingAs($this->admin)->from(route('admin.files'))->delete(route('admin.files.clear'), ['key' => 'i666orders'])
            ->assertRedirect(route('admin.files').'#part-i666orders');
    }

    public function test_bad_weeks_and_bad_dates_are_refused_and_nothing_is_saved(): void
    {
        $this->save(['scope' => 'part', 'keys' => ['i666orders', 'i999orders'], 'back' => 'weeks-feature-orders', 'roles' => ['hq_staff']])->assertNotFound();
        $this->save(['scope' => 'part', 'keys' => [], 'back' => 'weeks-feature-orders', 'roles' => ['hq_staff']])->assertNotFound();
        $this->save(['scope' => 'part', 'keys' => ['i666orders'], 'back' => 'weeks-feature-orders', 'starts_at' => '2026-12-02T10:00', 'ends_at' => '2026-12-01T10:00'])
            ->assertSessionHasErrors('ends_at');
        $this->assertSame(0, FileScopeRule::count());

        $staff = User::where('email', 'staff@example.org')->first();
        $this->actingAs($staff)->put(route('admin.files.update'), ['scope' => 'part', 'keys' => ['i666orders'], 'roles' => []])->assertStatus(403);
    }

    public function test_the_old_one_week_form_still_saves_one_week(): void
    {
        $this->save(['scope' => 'part', 'key' => 'i666orders', 'roles' => ['hq_staff']])->assertRedirect(route('admin.files').'#part-i666orders');
        $this->assertSame(['hq_staff'], FileScopeRule::where('scope_key', 'i666orders')->first()->roles);
    }
}
