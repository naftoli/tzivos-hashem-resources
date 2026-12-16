<?php

namespace Tests\Feature;

use App\Models\CampaignDemographic;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\User;
use App\Support\Campaigns;
use App\Support\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibraryDemographicsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
    }

    public function test_staff_save_change_and_see_demographic_ticks_on_campaigns_and_sub_campaigns(): void
    {
        $admin = User::factory()->create(['email' => 'hq-demo@example.org', 'role' => 'hq_admin']);
        $staff = User::factory()->create(['email' => 'staff-demo@example.org', 'role' => 'hq_staff']);
        $this->putPages([
            'home' => $this->jsonPage('home')['home'],
            'campaign' => $this->jsonPage('campaign')['campaign'],
            'cHiskashrus' => $this->jsonPage('campaign')['cHiskashrus'],
        ]);
        $campaign = PageBlock::where('block_key', 'campaign')->firstOrFail();
        $hisk = PageBlock::where('block_key', 'cHiskashrus')->firstOrFail();
        $beforeCampaign = $campaign->html;
        $beforeHisk = $hisk->html;
        $sub = Campaigns::subs($hisk->html)[0];
        $this->assertSame('The Rebbe Will Find A Way', $sub['name']);

        $screen = $this->actingAs($staff)->get(route('admin.library'))->assertOk();
        $screen->assertSee('For which demographic');
        foreach (CampaignDemographic::CHOICES as $choice) {
            $screen->assertSee($choice);
        }
        $html = $screen->getContent();
        $topics = strstr($html, 'id="campaigns"', true);
        $this->assertStringNotContainsString('For which demographic', $topics);
        $cards = Campaigns::cards($campaign->html);
        $subs = Campaigns::subs($hisk->html);
        $this->assertSame(count($cards) + count($subs) + 2, substr_count($html, 'For which demographic'));
        $this->assertStringNotContainsString('<span class="picked">', $html);
        $this->assertDoesNotMatchRegularExpression('/type="text"[^>]*name="(?:mission|demographic)/', $html);
        preg_match_all('/<input[^>]*name="demographics\[\]"[^>]*>/', $html, $inputs);
        $this->assertNotEmpty($inputs[0]);
        foreach ($inputs[0] as $input) {
            $this->assertStringContainsString('type="checkbox"', $input);
            $this->assertMatchesRegularExpression('/value="(?:'.implode('|', array_map(fn ($c) => preg_quote($c, '/'), CampaignDemographic::CHOICES)).')"/', $input);
        }

        $this->actingAs($staff)->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'campaign',
            'go' => 'cHiskashrus',
            'demographics' => ['Chabad', 'Release Time'],
        ])->assertRedirect(route('admin.library'))->assertSessionHas('status', 'Saved.');

        $saved = CampaignDemographic::where('campaign_key', 'cHiskashrus')->firstOrFail();
        $this->assertSame(['Release Time', 'Chabad'], $saved->demographics);
        $this->assertSame($beforeCampaign, $campaign->fresh()->html);
        $this->assertSame($beforeHisk, $hisk->fresh()->html);

        $shown = $this->actingAs($admin)->get(route('admin.library'))->assertOk()->getContent();
        $this->assertStringContainsString('<b>Hiskashrus</b><span class="picked">Release Time · Chabad</span>', $shown);
        $hiskForm = $this->demoForm($shown, 'cHiskashrus');
        $this->assertMatchesRegularExpression('/value="Release Time" checked/', $hiskForm);
        $this->assertMatchesRegularExpression('/value="Chabad" checked/', $hiskForm);
        $this->assertDoesNotMatchRegularExpression('/value="Frum" checked/', $hiskForm);

        $this->actingAs($admin)->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'cHiskashrus',
            'go' => $sub['go'],
            'demographics' => ['Heimishe', 'Hebrew school'],
        ])->assertSessionHas('status', 'Saved.');

        $shown = $this->actingAs($staff)->get(route('admin.library'))->assertOk()->getContent();
        $this->assertStringContainsString('<b>The Rebbe Will Find A Way</b><span class="picked">Hebrew school · Heimishe</span>', $shown);
        $this->assertStringContainsString('<b>Hiskashrus</b><span class="picked">Release Time · Chabad</span>', $shown);
        $subForm = $this->demoForm($shown, $sub['go']);
        $this->assertMatchesRegularExpression('/value="Hebrew school" checked/', $subForm);
        $this->assertMatchesRegularExpression('/value="Heimishe" checked/', $subForm);

        $this->actingAs($admin)->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'campaign',
            'go' => 'cHiskashrus',
            'demographics' => ['Day School'],
        ])->assertSessionHas('status', 'Saved.');
        $shown = $this->actingAs($staff)->get(route('admin.library'))->assertOk()->getContent();
        $this->assertStringContainsString('<b>Hiskashrus</b><span class="picked">Day School</span>', $shown);
        $this->assertStringNotContainsString('<b>Hiskashrus</b><span class="picked">Release Time · Chabad</span>', $shown);
        $this->assertSame(['Day School'], CampaignDemographic::where('campaign_key', 'cHiskashrus')->firstOrFail()->demographics);

        $this->actingAs($staff)->post(route('admin.library.campaigns.add'), [
            'base' => hash('sha256', $campaign->fresh()->html),
            'parent' => 'campaign',
            'name' => 'Alpha',
            'description' => 'A line',
            'demographics' => ['Frum', 'Sefardi'],
        ])->assertRedirect(route('admin.library'))->assertSessionHas('status', 'Campaign added.');
        $alpha = PageBlock::all()->first(fn ($b) => str_contains($b->html, '<h2>Alpha</h2>'));
        $this->assertNotNull($alpha);
        $this->assertSame(['Frum', 'Sefardi'], CampaignDemographic::where('campaign_key', $alpha->block_key)->firstOrFail()->demographics);
        $this->assertStringNotContainsString('Frum', $alpha->html);
        $this->assertStringNotContainsString('For which demographic', $campaign->fresh()->html);
        $shown = $this->actingAs($staff)->get(route('admin.library'))->assertOk()->getContent();
        $this->assertStringContainsString('<b>Alpha</b><span class="picked">Frum · Sefardi</span>', $shown);

        $this->actingAs($admin)->post(route('admin.library.campaigns.add'), [
            'base' => hash('sha256', $alpha->html),
            'parent' => $alpha->block_key,
            'name' => 'Beta',
            'description' => '',
            'demographics' => ['Release Time'],
        ])->assertSessionHas('status', 'Sub-campaign added.');
        $beta = PageBlock::all()->first(fn ($b) => str_contains($b->html, '<h2>Beta</h2>'));
        $this->assertNotNull($beta);
        $this->assertStringNotContainsString('Release Time', $beta->html);
        $shown = $this->actingAs($staff)->get(route('admin.library'))->assertOk()->getContent();
        $this->assertStringContainsString('<b>Beta</b><span class="picked">Release Time</span>', $shown);

        $this->actingAs($staff)->put(route('admin.library.campaigns.demographics'), [
            'parent' => $alpha->block_key,
            'go' => $beta->block_key,
            'demographics' => ['Chabad'],
        ])->assertSessionHas('status', 'Saved.');
        $this->assertSame(['Chabad'], CampaignDemographic::where('campaign_key', $beta->block_key)->firstOrFail()->demographics);

        $this->actingAs($admin)->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'campaign',
            'go' => 'cHiskashrus',
        ])->assertSessionHas('status', 'Saved.');
        $this->assertNull(CampaignDemographic::where('campaign_key', 'cHiskashrus')->first());
        $cleared = $this->actingAs($staff)->get(route('admin.library'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<b>Hiskashrus</b><span class="picked">', $cleared);
        $this->assertStringContainsString('<b>The Rebbe Will Find A Way</b><span class="picked">Hebrew school · Heimishe</span>', $cleared);
    }

    public function test_ticks_stay_on_the_same_campaign_when_the_cards_change(): void
    {
        $user = User::factory()->create(['email' => 'hq-keep@example.org', 'role' => 'hq_admin']);
        $this->putPages([
            'campaign' => $this->jsonPage('campaign')['campaign'],
            'cHiskashrus' => $this->jsonPage('campaign')['cHiskashrus'],
            'cBiurTefillah' => $this->jsonPage('campaign')['cBiurTefillah'],
        ]);
        $this->actingAs($user)->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'campaign', 'go' => 'cHiskashrus', 'demographics' => ['Release Time'],
        ])->assertSessionHas('status', 'Saved.');
        $this->actingAs($user)->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'campaign', 'go' => 'cBiurTefillah', 'demographics' => ['Frum'],
        ])->assertSessionHas('status', 'Saved.');

        $campaign = PageBlock::where('block_key', 'campaign')->firstOrFail();
        $edited = str_replace('The richest branch.', 'The richest branch. ', $campaign->html);
        $this->assertNotSame($campaign->html, $edited);
        $campaign->update(['html' => $edited]);
        $shown = $this->actingAs($user)->get(route('admin.library'))->assertOk()->getContent();
        $this->assertStringContainsString('<b>Hiskashrus</b><span class="picked">Release Time</span>', $shown);
        $this->assertStringContainsString('<b>Biur Tefillah</b><span class="picked">Frum</span>', $shown);
        $this->assertStringNotContainsString('Release Time', $campaign->fresh()->html);

        $this->actingAs($user)->delete(route('admin.library.campaigns.remove'), [
            'base' => hash('sha256', $campaign->fresh()->html), 'parent' => 'campaign', 'index' => 0,
        ])->assertSessionHas('status', 'Removed.');
        $this->assertSame(['Release Time'], CampaignDemographic::where('campaign_key', 'cHiskashrus')->firstOrFail()->demographics);
        $afterCut = $this->actingAs($user)->get(route('admin.library'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<b>Hiskashrus</b>', $afterCut);
        $this->assertStringContainsString('<b>Biur Tefillah</b><span class="picked">Frum</span>', $afterCut);
        $this->assertStringNotContainsString('<span class="picked">Release Time</span>', $afterCut);

        $page = Page::where('slug', 'campaign')->firstOrFail();
        $this->actingAs($user)->post(route('admin.pages.block.undo', [$page, $campaign]))->assertRedirect();
        $restored = $this->actingAs($user)->get(route('admin.library'))->assertOk()->getContent();
        $this->assertStringContainsString('<b>Hiskashrus</b><span class="picked">Release Time</span>', $restored);
        $this->assertStringContainsString('<b>Biur Tefillah</b><span class="picked">Frum</span>', $restored);

        $other = Site::create(['name' => 'Other', 'slug' => 'other', 'addresses' => 'example.com', 'status' => 'not_imported']);
        CampaignDemographic::create([
            'site_id' => $other->id,
            'campaign_key' => 'cHiskashrus',
            'demographics' => ['Heimishe'],
        ]);
        $own = $this->actingAs($user)->get(route('admin.library'))->assertOk()->getContent();
        $this->assertStringContainsString('<b>Hiskashrus</b><span class="picked">Release Time</span>', $own);
        $this->assertStringNotContainsString('<span class="picked">Heimishe</span>', $own);
    }

    public function test_the_public_site_does_not_show_demographics(): void
    {
        $staff = User::factory()->create(['email' => 'staff-public@example.org', 'role' => 'hq_staff']);
        $this->putPages([
            'campaign' => $this->jsonPage('campaign')['campaign'],
            'cHiskashrus' => $this->jsonPage('campaign')['cHiskashrus'],
        ]);
        $campaign = PageBlock::where('block_key', 'campaign')->firstOrFail();
        $hisk = PageBlock::where('block_key', 'cHiskashrus')->firstOrFail();
        $sub = Campaigns::subs($hisk->html)[0];

        $this->actingAs($staff)->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'campaign', 'go' => 'cHiskashrus', 'demographics' => ['Release Time', 'Day School', 'Frum', 'Heimishe'],
        ])->assertSessionHas('status', 'Saved.');
        $this->actingAs($staff)->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'cHiskashrus', 'go' => $sub['go'], 'demographics' => ['Hebrew school', 'Chabad'],
        ])->assertSessionHas('status', 'Saved.');
        $this->actingAs($staff)->post(route('admin.library.campaigns.add'), [
            'base' => hash('sha256', $campaign->fresh()->html),
            'parent' => 'campaign',
            'name' => 'Alpha',
            'description' => 'A line',
            'demographics' => ['Sefardi'],
        ])->assertSessionHas('status', 'Campaign added.');

        $alpha = PageBlock::all()->first(fn ($b) => str_contains($b->html, '<h2>Alpha</h2>'));
        foreach (['campaign' => $campaign->fresh()->html, 'cHiskashrus' => $hisk->fresh()->html, $alpha->block_key => $alpha->html] as $key => $html) {
            $served = $this->person()->getJson('/api/content/pages/'.$key)->assertOk()->json('html');
            $this->assertStringNotContainsString('For which demographic', $served);
            $this->assertStringNotContainsString('class="picked"', $served);
            $this->assertStringNotContainsString('name="demographics"', $served);
            foreach (CampaignDemographic::CHOICES as $choice) {
                $this->assertStringNotContainsString($choice, $html, $key.' still holds '.$choice);
                $this->assertStringNotContainsString($choice, $served, 'public '.$key.' shows '.$choice);
            }
        }
        $this->assertStringContainsString('Alpha', $this->person()->getJson('/api/content/pages/campaign')->assertOk()->json('html'));
        $this->assertStringContainsString('Hiskashrus', $this->person()->getJson('/api/content/pages/campaign')->assertOk()->json('html'));
    }

    public function test_unknown_mission_types_are_rejected_and_other_roles_cannot_change_ticks(): void
    {
        $staff = User::factory()->create(['email' => 'staff-deny@example.org', 'role' => 'hq_staff']);
        $admin = User::factory()->create(['email' => 'hq-deny@example.org', 'role' => 'hq_admin']);
        $this->putPages([
            'campaign' => $this->jsonPage('campaign')['campaign'],
            'cHiskashrus' => $this->jsonPage('campaign')['cHiskashrus'],
        ]);
        $campaign = PageBlock::where('block_key', 'campaign')->firstOrFail();
        $this->actingAs($staff)->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'campaign', 'go' => 'cHiskashrus', 'demographics' => ['Release Time'],
        ])->assertSessionHas('status', 'Saved.');

        $this->actingAs($admin)->from(route('admin.library'))->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'campaign', 'go' => 'cHiskashrus', 'demographics' => ['Release Time', 'Sunday school'],
        ])->assertRedirect(route('admin.library'))->assertSessionHasErrors([
            'demographics.1' => 'Choose a demographic from the list.',
        ]);
        $this->assertSame(['Release Time'], CampaignDemographic::where('campaign_key', 'cHiskashrus')->firstOrFail()->demographics);

        $this->actingAs($staff)->from(route('admin.library'))->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'campaign', 'go' => 'not-a-real-card', 'demographics' => ['Chabad'],
        ])->assertSessionHasErrors('library');
        $this->assertNull(CampaignDemographic::where('campaign_key', 'not-a-real-card')->first());

        $this->actingAs($staff)->post(route('admin.library.campaigns.add'), [
            'base' => hash('sha256', $campaign->html),
            'parent' => 'campaign',
            'name' => 'Should Not Exist',
            'description' => '',
            'demographics' => ['A new mission type'],
        ])->assertSessionHasErrors([
            'demographics.0' => 'Choose a demographic from the list.',
        ]);
        $this->assertNull(PageBlock::all()->first(fn ($b) => str_contains($b->html, 'Should Not Exist')));
        $this->assertSame(1, CampaignDemographic::count());

        auth()->logout();
        $this->put(route('admin.library.campaigns.demographics'), [
            'parent' => 'campaign', 'go' => 'cHiskashrus', 'demographics' => ['Chabad'],
        ])->assertRedirect(route('login'));
        $this->assertGuest();

        foreach (['teacher', 'base', 'news'] as $role) {
            $user = User::factory()->create(['email' => $role.'-deny@example.org', 'role' => $role]);
            $this->actingAs($user)->get(route('admin.library'))->assertRedirect(route('login'));
            $this->assertGuest();
            $user = User::factory()->create(['email' => $role.'-put@example.org', 'role' => $role]);
            $this->actingAs($user)->put(route('admin.library.campaigns.demographics'), [
                'parent' => 'campaign', 'go' => 'cHiskashrus', 'demographics' => ['Chabad'],
            ])->assertRedirect(route('login'));
            $this->assertGuest();
            $user = User::factory()->create(['email' => $role.'-add@example.org', 'role' => $role]);
            $this->actingAs($user)->post(route('admin.library.campaigns.add'), [
                'base' => hash('sha256', $campaign->fresh()->html),
                'parent' => 'campaign',
                'name' => 'Nope '.$role,
                'description' => '',
                'demographics' => ['Day School'],
            ])->assertRedirect(route('login'));
            $this->assertGuest();
        }

        $this->assertSame(['Release Time'], CampaignDemographic::where('campaign_key', 'cHiskashrus')->firstOrFail()->demographics);
        $this->assertSame(1, CampaignDemographic::count());
        $this->assertNull(PageBlock::all()->first(fn ($b) => str_contains($b->html, 'Nope ')));
        $this->actingAs($admin)->get(route('admin.library'))->assertOk()->assertSee('For which demographic');
        $this->actingAs($staff)->get(route('admin.library'))->assertOk()->assertSee('<b>Hiskashrus</b><span class="picked">Release Time</span>', false);
    }

    /** @param array<string, string> $blocks */
    private function putPages(array $blocks): void
    {
        $site = Site::where('slug', 'resources')->firstOrFail();
        $bySlug = [];
        foreach ($blocks as $key => $html) {
            $slug = $key === 'home' ? 'home' : 'campaign';
            if (! isset($bySlug[$slug])) {
                $bySlug[$slug] = Page::create([
                    'site_id' => $site->id, 'slug' => $slug, 'position' => count($bySlug),
                    'source_json' => '{}', 'source_sha256' => hash('sha256', '{}'),
                ]);
            }
            PageBlock::create([
                'site_id' => $site->id, 'page_id' => $bySlug[$slug]->id, 'block_key' => $key,
                'position' => $bySlug[$slug]->blocks()->count(), 'html' => $html,
            ]);
        }
    }

    /** @return array<string, string> */
    private function jsonPage(string $slug): array
    {
        $file = base_path('../src/data/pages/'.$slug.'.json');
        $this->assertFileExists($file);

        return json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }

    private function demoForm(string $html, string $go): string
    {
        preg_match_all('/<form class="demo-form"[\s\S]*?<\/form>/', $html, $forms);
        foreach ($forms[0] as $form) {
            if (str_contains($form, 'name="go" value="'.$go.'"')) {
                return $form;
            }
        }
        $this->fail('No demographic form for '.$go);
    }

    private function person()
    {
        return $this->withToken('site-token')->withHeaders([
            'X-Resources-Email' => 'ada@example.org',
            'X-Resources-Role' => 'Teacher',
        ]);
    }
}
