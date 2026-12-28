<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\User;
use App\Support\Campaigns;
use App\Support\CurrentSite;
use App\Support\LibraryTopics;
use App\Support\StaffPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LibraryStructureTest extends TestCase
{
    use RefreshDatabase;

    private const NAMES = ['Hiskashrus', 'Biur Tefillah', 'Yoma Depagra', 'Mivtzoim', 'Niggunim', 'VeHolachta Bidrochov', 'Cheshbon Hanefesh', 'Yom Tov', 'Rallies'];

    private const TOPICS = ['Date', 'Campaign', 'TH Rally', 'Promotions', 'Mission Marking', 'Daily Chitas'];

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
    }

    public function test_the_real_campaigns_and_topics_are_unchanged_by_adding_and_removing(): void
    {
        $campaign = $this->jsonPage('campaign')['campaign'];
        $home = $this->jsonPage('home')['home'];
        $hisk = $this->jsonPage('campaign')['cHiskashrus'];
        $biur = $this->jsonPage('campaign')['cBiurTefillah'];

        $this->assertSame(self::NAMES, array_column(Campaigns::cards($campaign), 'name'));
        $this->assertSame(self::TOPICS, array_column(LibraryTopics::topics($home), 'name'));
        $this->assertSame('The Rebbe Will Find A Way', Campaigns::subs($hisk)[0]['name']);

        $added = Campaigns::addCard($campaign, 'A & B', 'A line', 'camp_abc12345');
        $cut = strrpos($campaign, '</button>') + strlen('</button>');
        $this->assertSame(substr($campaign, 0, $cut), substr($added, 0, $cut), 'existing campaign cards stay byte for byte');
        $this->assertStringContainsString('<span class="cc-name">A &amp; B</span><span class="cc-desc">A line</span>', $added);
        $this->assertSame(self::NAMES, array_slice(array_column(Campaigns::cards($added), 'name'), 0, 9));
        $this->assertSame($campaign, Campaigns::removeCard($added, 9));

        $topic = LibraryTopics::add($home, 'Shabbatons', 'This week', 'A new card', 'topic_abc12345');
        $tcut = strrpos($home, '</button>') + strlen('</button>');
        $this->assertSame(substr($home, 0, $tcut), substr($topic, 0, $tcut), 'existing topic cards stay byte for byte');
        $this->assertStringContainsString('<div class="sub">This week</div><h3>Shabbatons</h3><p>A new card</p>', $topic);
        $this->assertSame(self::TOPICS, array_slice(array_column(LibraryTopics::topics($topic), 'name'), 0, 6));
        $this->assertSame($home, LibraryTopics::remove($topic, 6));

        $nested = Campaigns::addSub($hisk, 'Another series', '', 'camp_abc12345');
        $names = array_column(Campaigns::subs($nested), 'name');
        $at = array_search('Another series', $names, true);
        $this->assertSame($hisk, Campaigns::removeSub($nested, $at));
        unset($names[$at]);
        $this->assertSame(array_column(Campaigns::subs($hisk), 'name'), array_values($names));

        $onBiur = Campaigns::addSub($biur, 'Nested', '', 'camp_abc12345');
        $this->assertStringContainsString('<div class="subgrid"><button class="sc" data-go="camp_abc12345"><b>Nested</b></button></div>', $onBiur);
        $this->assertSame($biur, Campaigns::removeSub($onBiur, 0));
        $this->assertStringContainsString('Covers', $biur);
    }

    public function test_sub_campaigns_can_keep_nesting(): void
    {
        $html = $this->jsonPage('campaign')['campaign'];
        $page = Campaigns::childPage('camp_levelone', 'Level one', 'First', 'campaign', 'Campaign', $html);
        $this->assertStringContainsString('data-back="campaign"', $page);
        $this->assertStringContainsString('<button data-go="campaign">Campaign</button>', $page);
        $this->assertStringContainsString('<h2>Level one</h2><p>First</p>', $page);
        $this->assertSame([], Campaigns::subs($page));

        $parentKey = 'camp_levelone';
        $parentName = 'Level one';
        for ($i = 2; $i <= 5; $i++) {
            $key = 'camp_level'.$i.'xx';
            $name = 'Level '.$i;
            $page = Campaigns::addSub($page, $name, '', $key);
            $child = Campaigns::childPage($key, $name, '', $parentKey, $parentName, $page);
            $this->assertStringContainsString('<span>'.$name.'</span>', $child);
            $this->assertStringContainsString('data-go="'.$parentKey.'">'.$parentName.'</button>', $child);
            $page = $child;
            $parentKey = $key;
            $parentName = $name;
        }
        $this->assertSame([], Campaigns::subs($page));
    }

    public function test_staff_add_and_remove_topics_campaigns_and_nested_sub_campaigns(): void
    {
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        $user = User::factory()->create(['email' => 'hq-lib@example.org', 'role' => 'hq_admin']);
        $staff = User::factory()->create(['email' => 'staff-lib@example.org', 'role' => 'hq_staff']);
        $this->putPages([
            'home' => $this->jsonPage('home')['home'],
            'campaign' => $this->jsonPage('campaign')['campaign'],
            'cHiskashrus' => $this->jsonPage('campaign')['cHiskashrus'],
        ]);

        $screen = $this->actingAs($staff)->get(route('admin.library'))->assertOk();
        foreach (array_merge(self::TOPICS, self::NAMES, ['The Rebbe Will Find A Way', 'Add topic', 'Add campaign', 'Add a sub-campaign']) as $text) {
            $screen->assertSee($text);
        }
        $this->assertStringContainsString('Library', $this->actingAs($staff)->get(route('dashboard'))->assertOk()->getContent());

        $home = PageBlock::where('block_key', 'home')->firstOrFail();
        $this->actingAs($user)->post(route('admin.library.topics.add'), [
            'base' => hash('sha256', $home->html), 'name' => '  ', 'above' => '', 'under' => '',
        ])->assertSessionHasErrors('name');
        $this->assertSame($this->jsonPage('home')['home'], $home->fresh()->html);

        $this->actingAs($user)->post(route('admin.library.topics.add'), [
            'base' => hash('sha256', $home->html), 'name' => 'Shabbatons', 'above' => 'This week', 'under' => 'A new card',
        ])->assertRedirect(route('admin.library'))->assertSessionHas('status', 'Topic added.');

        $home->refresh();
        $topic = PageBlock::all()->first(fn ($b) => LibraryTopics::isStaffKey($b->block_key));
        $this->assertNotNull($topic);
        $this->assertStringContainsString('<h3>Shabbatons</h3>', $home->html);
        $this->assertStringContainsString('<h2>Shabbatons</h2>', $topic->html);
        $this->assertSame(self::TOPICS, array_slice(array_column(LibraryTopics::topics($home->html), 'name'), 0, 6));

        $served = $this->person()->getJson('/api/content/pages/home')->assertOk()->json('html');
        $this->assertStringContainsString('<h3>Shabbatons</h3>', $served);
        $this->assertStringContainsString('<h3>Date</h3>', $served);
        $topicHtml = $this->person()->getJson('/api/content/pages/'.$topic->block_key)->assertOk()->json('html');
        $this->assertStringContainsString('<h2>Shabbatons</h2>', $topicHtml);

        $campaign = PageBlock::where('block_key', 'campaign')->firstOrFail();
        $this->actingAs($user)->post(route('admin.library.campaigns.add'), [
            'base' => str_repeat('a', 64), 'parent' => 'campaign', 'name' => 'Alpha', 'description' => '',
        ])->assertSessionHasErrors('library');

        $this->actingAs($staff)->post(route('admin.library.campaigns.add'), [
            'base' => hash('sha256', $campaign->html), 'parent' => 'campaign', 'name' => 'Alpha & Beta', 'description' => 'A line',
        ])->assertRedirect()->assertSessionHas('status', 'Campaign added.');
        $campaign->refresh();
        $this->assertSame(self::NAMES, array_slice(array_column(Campaigns::cards($campaign->html), 'name'), 0, 9));
        $alpha = $this->staffBlocks()->first(fn ($b) => str_contains($b->html, '<h2>Alpha &amp; Beta</h2>'));
        $this->assertNotNull($alpha);
        $this->assertStringContainsString('data-go="'.$alpha->block_key.'"', $campaign->html);
        $this->assertStringContainsString('Alpha &amp; Beta', $this->person()->getJson('/api/content/pages/campaign')->assertOk()->json('html'));
        $this->assertStringContainsString('<h2>Alpha &amp; Beta</h2>', $this->person()->getJson('/api/content/pages/'.$alpha->block_key)->assertOk()->json('html'));

        $this->actingAs($user)->post(route('admin.library.campaigns.add'), [
            'base' => hash('sha256', $alpha->html), 'parent' => $alpha->block_key, 'name' => 'Beta', 'description' => '',
        ])->assertSessionHas('status', 'Sub-campaign added.');
        $alpha->refresh();
        $beta = $this->staffBlocks()->first(fn ($b) => str_contains($b->html, '<h2>Beta</h2>'));
        $this->actingAs($user)->post(route('admin.library.campaigns.add'), [
            'base' => hash('sha256', $beta->html), 'parent' => $beta->block_key, 'name' => 'Gamma', 'description' => '',
        ])->assertSessionHas('status', 'Sub-campaign added.');
        $beta->refresh();
        $gamma = $this->staffBlocks()->first(fn ($b) => str_contains($b->html, '<h2>Gamma</h2>'));
        $this->assertStringContainsString('data-go="'.$gamma->block_key.'"', $beta->fresh()->html);
        $this->person()->getJson('/api/content/pages/'.$gamma->block_key)->assertOk();

        $this->actingAs($user)->post(route('admin.library.campaigns.add'), [
            'base' => hash('sha256', $campaign->fresh()->html), 'parent' => 'not-a-campaign', 'name' => 'Nope', 'description' => '',
        ])->assertSessionHasErrors('parent');
        $this->assertNull($this->staffBlocks()->first(fn ($b) => str_contains($b->html, '<h2>Nope</h2>')));

        $hisk = PageBlock::where('block_key', 'cHiskashrus')->firstOrFail();
        $this->actingAs($user)->delete(route('admin.library.campaigns.remove'), [
            'base' => hash('sha256', $campaign->fresh()->html), 'parent' => 'campaign', 'index' => 0,
        ])->assertSessionHas('status', 'Removed.');
        $this->assertNotNull($hisk->fresh(), 'an existing campaign page is not deleted');
        $this->assertStringNotContainsString('data-go="cHiskashrus"', $campaign->fresh()->html);
        $this->assertStringContainsString('Biur Tefillah', $campaign->fresh()->html);
        $this->person()->getJson('/api/content/pages/cHiskashrus')->assertOk();

        $this->actingAs($user)->from(route('admin.library'))->delete(route('admin.library.campaigns.remove'), [
            'base' => hash('sha256', $campaign->fresh()->html), 'parent' => 'campaign', 'index' => 8,
        ])->assertSessionHas('status', 'Removed.');
        $this->assertNotNull($alpha->fresh());
        $this->assertNotNull($beta->fresh());
        $this->assertNotNull($gamma->fresh());
        $this->person()->getJson('/api/content/pages/'.$alpha->block_key)->assertNotFound();
        $this->person()->getJson('/api/content/pages/'.$beta->block_key)->assertNotFound();
        $this->person()->getJson('/api/content/pages/'.$gamma->block_key)->assertNotFound();
        $found = $this->person()->getJson('/api/content/search?q=Gamma')->assertOk()->json('results');
        $this->assertNotContains($gamma->block_key, array_column($found, 'g'));

        $campaignPage = Page::where('slug', 'campaign')->firstOrFail();
        $this->actingAs($user)->post(route('admin.pages.block.undo', [$campaignPage, $campaign]))->assertRedirect();
        $this->person()->getJson('/api/content/pages/'.$alpha->block_key)->assertOk();
        $this->person()->getJson('/api/content/pages/'.$gamma->block_key)->assertOk();
        $this->actingAs($user)->post(route('admin.pages.block.undo', [$campaignPage, $campaign]))->assertRedirect();
        $this->assertStringContainsString('data-go="cHiskashrus"', $campaign->fresh()->html);

        $topicIndex = count(LibraryTopics::topics($home->fresh()->html)) - 1;
        $this->actingAs($user)->delete(route('admin.library.topics.remove'), [
            'base' => hash('sha256', $home->fresh()->html), 'index' => $topicIndex,
        ])->assertSessionHas('status', 'Topic removed.');
        $this->assertNotNull($topic->fresh());
        $this->assertStringNotContainsString('Shabbatons', $home->fresh()->html);
        $this->person()->getJson('/api/content/pages/'.$topic->block_key)->assertNotFound();
        $this->assertStringContainsString('<h3>Date</h3>', $this->person()->getJson('/api/content/pages/home')->assertOk()->json('html'));
    }

    public function test_a_decoy_key_does_not_count_as_a_link_and_teachers_cannot_change_library(): void
    {
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        $site = Site::where('slug', 'resources')->firstOrFail();
        $page = Page::create(['site_id' => $site->id, 'slug' => 'campaign', 'position' => 0, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        PageBlock::create(['site_id' => $site->id, 'page_id' => $page->id, 'block_key' => 'campaign', 'position' => 0, 'html' => '<div class="campgrid"><button class="campcard" data-go="campXabcd1234"><span class="cc-name">Decoy</span></span></button></div><h2>Campaign</h2>']);
        PageBlock::create(['site_id' => $site->id, 'page_id' => $page->id, 'block_key' => 'camp_abcd1234', 'position' => 1, 'html' => '<h2>Should Stay Hidden</h2>']);
        $this->assertSame([], StaffPages::reachable($site->id));
        $this->person()->getJson('/api/content/pages/camp_abcd1234')->assertNotFound();

        $teacher = User::factory()->create(['email' => 'teacher-lib@example.org', 'role' => 'teacher']);
        $this->actingAs($teacher)->get(route('admin.library'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    /** @return array<string, string> */
    private function jsonPage(string $slug): array
    {
        $file = base_path('../src/data/pages/'.$slug.'.json');
        $this->assertFileExists($file);

        return json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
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

    private function person()
    {
        return $this->withToken('site-token')->withHeaders([
            'X-Resources-Email' => 'ada@example.org',
            'X-Resources-Role' => 'Teacher',
        ]);
    }

    private function staffBlocks()
    {
        return PageBlock::all()->filter(fn ($b) => Campaigns::isStaffKey($b->block_key) || LibraryTopics::isStaffKey($b->block_key));
    }
}
