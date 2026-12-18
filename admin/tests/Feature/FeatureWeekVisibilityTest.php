<?php

namespace Tests\Feature;

use App\Models\FileScopeRule;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\User;
use App\Support\AccessForm;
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
        $this->assertStringContainsString('Apply to selected weeks', $orders);
        $this->assertStringContainsString('>Select</span>', $orders);
        $this->assertStringContainsString('name="back" value="weeks-feature-orders"', $orders);
        $this->assertStringContainsString('Inherited', $orders);

        $bulk = substr($orders, strpos($orders, 'data-bulk="orders"'));
        $bulk = substr($bulk, 0, strpos($bulk, 'wk-rows'));
        $week = substr($orders, strpos($orders, 'data-week-row="666"'));
        $week = substr($week, 0, strpos($week, 'data-week-row="667"'));
        foreach ([$bulk, $week] as $form) {
            $this->assertStringContainsString('Regular date', $form);
            $this->assertStringContainsString('Hebrew date', $form);
            $this->assertStringContainsString('[starts_kind]', $form);
            $this->assertStringContainsString('[ends_kind]', $form);
            $this->assertStringContainsString('type="datetime-local"', $form);
            $this->assertStringContainsString('aria-label="Hebrew day"', $form);
        }
    }

    public function test_a_whole_feature_and_a_whole_hachayol_offer_a_hebrew_date_too(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.files'))->assertOk()->getContent();

        $feature = substr($html, (int) strpos($html, 'class="sw-panel sw-who"'), 6000);
        $this->assertStringContainsString('Hebrew date', $feature, 'a whole feature');
        $issues = substr($html, (int) strpos($html, 'data-panel="issues"'));
        $this->assertStringContainsString('name="scope" value="issue"', $issues);
        $this->assertStringContainsString('Hebrew date', $issues, 'a whole Hachayol');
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
            $this->assertSame('2026-12-01T09:00', AccessForm::show($rule->starts_at));
            $this->assertSame('2026-12-20T09:00', AccessForm::show($rule->ends_at));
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

    public function test_a_saved_secular_date_still_shows_and_still_applies(): void
    {
        $this->save(['scope' => 'part', 'keys' => ['i667orders'], 'back' => 'weeks-feature-orders', 'roles' => ['hq_staff', 'teacher', 'base', 'news'],
            'starts_at' => '2026-12-01T09:00', 'ends_at' => '2026-12-20T09:00'])->assertRedirect();

        $rule = FileScopeRule::where('scope_key', 'i667orders')->firstOrFail();
        $this->assertSame('secular', $rule->starts_entered_as);
        $this->assertSame('secular', $rule->ends_entered_as);
        $this->assertSame('2026-12-01T09:00', AccessForm::show($rule->starts_at));

        $html = $this->actingAs($this->admin)->get(route('admin.files'))->getContent();
        $row = $this->weekRow($html, 'orders', '667');
        $this->assertMatchesRegularExpression('/\[starts_kind\]" value="secular"[^>]*checked/', $row);
        $this->assertDoesNotMatchRegularExpression('/\[starts_kind\]" value="hebrew"[^>]*checked/', $row);
        $this->assertStringContainsString('value="2026-12-01T09:00"', $row);
        $this->assertStringContainsString('value="2026-12-20T09:00"', $row);

        $this->travelTo(now()->setTimezone('America/New_York')->setDate(2026, 11, 30)->setTime(12, 0));
        $this->assertStringNotContainsString('pdfs/i667orders.pdf', $this->partAs('i667orders', 'teach@example.org'));
        $this->travelTo(now()->setTimezone('America/New_York')->setDate(2026, 12, 1)->setTime(9, 0));
        $this->assertStringContainsString('pdfs/i667orders.pdf', $this->partAs('i667orders', 'teach@example.org'));
    }

    public function test_one_week_can_be_limited_with_a_hebrew_date(): void
    {
        // 15 Kislev 5787 is 25 Nov 2026; 25 Kislev 5787 is 5 Dec 2026.
        $this->save(['scope' => 'part', 'keys' => ['i667orders'], 'back' => 'weeks-feature-orders', 'roles' => ['hq_staff', 'teacher', 'base', 'news'],
            'starts_kind' => 'hebrew', 'starts_hd' => '15', 'starts_hm' => '3', 'starts_hy' => '5787', 'starts_time' => '09:00',
            'ends_kind' => 'hebrew', 'ends_hd' => '25', 'ends_hm' => '3', 'ends_hy' => '5787', 'ends_time' => '17:30'])
            ->assertRedirect(route('admin.files').'#weeks-feature-orders');

        $rule = FileScopeRule::where('scope_key', 'i667orders')->firstOrFail();
        $this->assertSame('hebrew', $rule->starts_entered_as);
        $this->assertSame('hebrew', $rule->ends_entered_as);
        $this->assertSame('2026-11-25T09:00', AccessForm::show($rule->starts_at));
        $this->assertSame('2026-12-05T17:30', AccessForm::show($rule->ends_at));
        $this->assertNull($rule->roles, 'every level ticked is everyone, still inside these dates');

        $html = $this->actingAs($this->admin)->get(route('admin.files'))->getContent();
        $row = $this->weekRow($html, 'orders', '667');
        $this->assertMatchesRegularExpression('/\[starts_kind\]" value="hebrew"[^>]*checked/', $row);
        $this->assertMatchesRegularExpression('/\[ends_kind\]" value="hebrew"[^>]*checked/', $row);
        $this->assertStringContainsString('value="15" selected', $row);
        $this->assertStringContainsString('value="3" selected', $row);
        $this->assertStringContainsString('[starts_hy]" class="hy" value="5787"', $row);
        $this->assertStringContainsString('value="09:00"', $row);
        $this->assertStringContainsString('value="17:30"', $row);

        $this->travelTo(now()->setTimezone('America/New_York')->setDate(2026, 11, 20)->setTime(12, 0));
        $this->assertStringNotContainsString('pdfs/i667orders.pdf', $this->partAs('i667orders', 'teach@example.org'));
        $this->travelTo(now()->setTimezone('America/New_York')->setDate(2026, 11, 25)->setTime(9, 0));
        $this->assertStringContainsString('pdfs/i667orders.pdf', $this->partAs('i667orders', 'teach@example.org'));
        $this->assertStringContainsString('pdfs/i666orders.pdf', $this->partAs('i666orders', 'teach@example.org'), 'other weeks are not limited');
        $this->travelTo(now()->setTimezone('America/New_York')->setDate(2026, 12, 5)->setTime(17, 31));
        $this->assertStringNotContainsString('pdfs/i667orders.pdf', $this->partAs('i667orders', 'teach@example.org'));
    }

    public function test_ticked_weeks_can_share_a_hebrew_from_and_a_secular_until(): void
    {
        $this->save(['scope' => 'part', 'keys' => ['i666orders', 'i668orders'], 'back' => 'weeks-feature-orders', 'roles' => ['hq_staff'],
            'starts_kind' => 'hebrew', 'starts_hd' => '15', 'starts_hm' => '3', 'starts_hy' => '5787', 'starts_time' => '09:00',
            'ends_kind' => 'secular', 'ends_at' => '2026-12-20T09:00'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Saved Orders from Our General · 2 weeks.');

        foreach (['i666orders', 'i668orders'] as $key) {
            $rule = FileScopeRule::where('scope', 'part')->where('scope_key', $key)->firstOrFail();
            $this->assertSame('hebrew', $rule->starts_entered_as);
            $this->assertSame('secular', $rule->ends_entered_as);
            $this->assertSame('2026-11-25T09:00', AccessForm::show($rule->starts_at));
            $this->assertSame('2026-12-20T09:00', AccessForm::show($rule->ends_at));
        }
        $this->assertNull(FileScopeRule::where('scope_key', 'i667orders')->first());
    }

    public function test_a_hebrew_date_that_does_not_exist_is_refused(): void
    {
        // 5786 is not a leap year, so Adar I does not exist.
        $this->save(['scope' => 'part', 'keys' => ['i666orders'], 'back' => 'weeks-feature-orders', 'roles' => ['hq_staff'],
            'starts_kind' => 'hebrew', 'starts_hd' => '1', 'starts_hm' => '6', 'starts_hy' => '5786', 'starts_time' => '09:00'])
            ->assertSessionHasErrors('starts_at');
        $this->save(['scope' => 'part', 'keys' => ['i666orders'], 'back' => 'weeks-feature-orders',
            'starts_kind' => 'hebrew', 'starts_hd' => '15', 'starts_hm' => '3', 'starts_hy' => '5787', 'starts_time' => '',
            'ends_kind' => 'hebrew', 'ends_hd' => '1', 'ends_hm' => '3', 'ends_hy' => '5787', 'ends_time' => '09:00'])
            ->assertSessionHasErrors('starts_at');
        // Until is before From: 1 Kislev 5787 is 11 Nov 2026, 15 Kislev is 25 Nov 2026.
        $this->save(['scope' => 'part', 'keys' => ['i666orders'], 'back' => 'weeks-feature-orders',
            'starts_kind' => 'hebrew', 'starts_hd' => '15', 'starts_hm' => '3', 'starts_hy' => '5787', 'starts_time' => '09:00',
            'ends_kind' => 'hebrew', 'ends_hd' => '1', 'ends_hm' => '3', 'ends_hy' => '5787', 'ends_time' => '09:00'])
            ->assertSessionHasErrors('ends_at');
        $this->assertSame(0, FileScopeRule::count());
    }

    private function weekRow(string $html, string $feature, string $week): string
    {
        $orders = substr($html, (int) strpos($html, 'data-week-feature="feature-'.$feature.'"'));
        $start = strpos($orders, 'data-week-row="'.$week.'"');
        $this->assertNotFalse($start);
        $rest = substr($orders, $start + 1);
        $next = strpos($rest, 'data-week-row="');

        return $next === false ? substr($orders, $start) : substr($orders, $start, $next + 1);
    }
}
