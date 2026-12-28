<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\HiskashrusCategories;
use App\Support\HiskashrusParshafier;
use App\Support\HtmlGrid;
use App\Support\SichosLibrary;
use App\Support\SiteSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HiskashrusParshafierTest extends TestCase
{
    use RefreshDatabase;

    private const PARSHA = ['The Parshafier 1', 'The Parshafier 2', 'The Parsha Podcast 1', 'The Parsha Podcast 2', 'Orders from our General'];

    public function test_the_pages_are_the_same_as_the_sites_own(): void
    {
        $pages = HiskashrusParshafier::pages();

        $this->assertCount(80, $pages);
        $this->assertSame(array_keys(HiskashrusParshafier::SERIES), array_slice(array_keys($pages), 0, 2));
        $this->assertSame($pages, array_filter($this->campaign(), fn (string $key) => preg_match('/^(hkT9|hkT10|hk906\d.*|hk1006\d.*)$/', $key), ARRAY_FILTER_USE_KEY));
        foreach (['hkT9' => 38, 'hkT10' => 40] as $series => $count) {
            preg_match_all('/ data-go="(hk\d+06\w+)"/', $pages[$series], $issues);
            $this->assertCount($count, array_unique($issues[1]));
            $this->assertSame([], array_diff($issues[1], array_keys($pages)));
        }
    }

    public function test_the_migration_gives_a_live_site_the_same_pages_as_a_new_one(): void
    {
        $this->store($this->before());

        $this->migrateAgain();

        $shipped = $this->shipped();
        $stored = PageBlock::query()->pluck('html', 'block_key')->all();
        $this->assertCount(count($shipped), $stored);
        foreach ($shipped as $key => $html) {
            $this->assertSame($html, $stored[$key], $key);
        }
        $this->assertSame(self::PARSHA, $this->names($this->html('cHiskashrus'))[1]);
        $this->assertSame(0, PageBlock::query()->whereNotNull('edited_at')->count());

        $rows = PageBlock::query()->orderBy('id')->get()->toArray();
        $this->migrateAgain();
        $this->assertSame($rows, PageBlock::query()->orderBy('id')->get()->toArray());
    }

    public function test_staff_changes_are_kept_and_a_card_they_removed_stays_off(): void
    {
        $pages = $this->before();
        $podcast = '<button class="sc" data-go="hkT2"><b>Our own name</b><span>Staff line</span></button>';
        $pages['cHiskashrus'] = preg_replace('/<button class="sc" data-go="hkT2">.*?<\/button>/s', $podcast.'<button class="sc" data-go="camp_abc12345"><b>Added by staff</b></button>', $pages['cHiskashrus']);
        $this->store($pages);
        PageBlock::query()->where('block_key', 'cHiskashrus')->update(['edited_at' => now()]);

        $this->migrateAgain();

        $html = $this->html('cHiskashrus');
        $this->assertStringContainsString($podcast, $html);
        $this->assertSame(['The Parshafier 1', 'The Parshafier 2', 'Our own name', 'Added by staff', 'The Parsha Podcast 2', 'Orders from our General'], $this->names($html)[1]);
        $this->assertNotNull(PageBlock::query()->where('block_key', 'cHiskashrus')->value('edited_at'));

        $changed = str_replace('<button class="sc" data-go="hkT10"><b>The Parshafier 2</b></button>', '', $html);
        $this->assertNotSame($html, $changed);
        PageBlock::query()->where('block_key', 'cHiskashrus')->update(['html' => $changed]);
        PageBlock::query()->where('block_key', 'hk906503noach')->update(['html' => 'changed by staff']);
        $this->migrateAgain();
        $this->assertSame($changed, $this->html('cHiskashrus'));
        $this->assertSame('changed by staff', $this->html('hk906503noach'));
    }

    public function test_the_cards_find_their_place_when_the_category_was_renamed_or_removed(): void
    {
        $before = $this->before()['cHiskashrus'];

        $renamed = HiskashrusParshafier::html(str_replace('>Sicha - Parsha<', '>Parsha<', $before));
        $this->assertSame(self::PARSHA, $this->names($renamed)[1]);
        $this->assertStringNotContainsString('Sicha - Parsha', $renamed);

        $removed = HiskashrusParshafier::html(preg_replace('/<div class="sh mt">Sicha - Parsha<\/div><div class="subgrid">.*?<\/div>/s', '', $before));
        $this->assertSame(['The Parshafier 1', 'The Parshafier 2'], $this->names($removed)[1]);
        $this->assertLessThan(strpos($removed, HiskashrusCategories::YOM_TOV), strpos($removed, HiskashrusCategories::PARSHA));

        $shipped = $this->shipped()['cHiskashrus'];
        $this->assertSame($shipped, HiskashrusParshafier::html($shipped));
        $this->assertSame('not the usual markup', HiskashrusParshafier::html('not the usual markup'));
    }

    public function test_a_site_without_hiskashrus_is_left_alone(): void
    {
        $this->store(['campaign' => $this->campaign()['campaign']]);

        $this->migrateAgain();

        $this->assertSame(['campaign'], PageBlock::query()->pluck('block_key')->all());
    }

    public function test_the_admin_opens_the_pages_from_library_and_in_the_editor(): void
    {
        $this->store($this->before());
        $this->migrateAgain();
        $user = User::factory()->create(['email' => 'hq-parshafier@example.org', 'role' => 'hq_admin']);

        foreach (HiskashrusParshafier::SERIES as $key => $name) {
            $block = PageBlock::query()->where('block_key', $key)->firstOrFail();
            $edit = route('admin.pages.block', [$block->page, $block]);
            $this->actingAs($user)->get(route('admin.library'))->assertOk()->assertSee('<b>'.$name.'</b>', false)->assertSee($edit, false);
            $this->actingAs($user)->get($edit)->assertOk()->assertSee($name);
        }
        $issue = PageBlock::query()->where('block_key', 'hk1006574bechukosei')->firstOrFail();
        $this->actingAs($user)->get(route('admin.pages.block', [$issue->page, $issue]))->assertOk()->assertSee('Auditory Kedusha');
        $this->actingAs($user)->get(route('admin.pages.block.files', [$issue->page, $issue]))->assertOk()->assertSee('06 574 Bechukosei.pdf');
    }

    public function test_every_issue_has_its_sicha_and_is_found_by_search(): void
    {
        $this->store($this->shipped());

        $ids = fn (string $page) => array_column(SichosLibrary::featureSichosFor($page), 'yid');
        foreach (array_keys(HiskashrusParshafier::pages()) as $key) {
            $this->assertCount(isset(HiskashrusParshafier::SERIES[$key]) ? 0 : 1, $ids($key), $key);
        }
        $this->assertSame(['Y139'], $ids('hk906496kiseitzei'));
        $this->assertSame(['Y369'], $ids('hk906503noach'));
        $this->assertSame(['Y447'], $ids('hk1006576naso'));
        $this->assertSame(['Y440'], $ids('hk1006574bechukosei'));
        $this->assertSame(['Y439'], $ids('hk1006573behar'));

        $site = Site::query()->where('slug', 'resources')->firstOrFail();
        $found = fn (string $q) => array_column(SiteSearch::results($site, $q, 'hq_admin', Upload::query()->get()), 'g');
        $this->assertSame(['hkT9'], array_values(array_intersect($found('The Parshafier 1'), ['hkT9'])));
        $this->assertSame('hk1006574bechukosei', $found('Auditory Kedusha')[0]);
    }

    private function migrateAgain(): void
    {
        (require database_path('migrations/2026_12_25_000036_add_parshafier_to_hiskashrus.php'))->up();
    }

    private function html(string $key): string
    {
        return PageBlock::query()->where('block_key', $key)->firstOrFail()->html;
    }

    /** @return array<string, string> */
    private function campaign(): array
    {
        static $pages = null;

        return $pages ??= json_decode(file_get_contents(dirname(base_path()).'/src/data/pages/campaign.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, string> Hiskashrus, its other Parsha series, and the Parshafier pages */
    private function shipped(): array
    {
        return array_intersect_key($this->campaign(), array_flip(['campaign', 'cHiskashrus', 'hkT2', 'hkT3', 'hkT4']) + HiskashrusParshafier::pages());
    }

    /** @return array<string, string> The pages as a live site has them before the migration */
    private function before(): array
    {
        $pages = array_diff_key($this->shipped(), HiskashrusParshafier::pages());
        $pages['cHiskashrus'] = preg_replace('/<button class="sc" data-go="hkT(9|10)">.*?<\/button>/s', '', $pages['cHiskashrus'], -1, $count);
        $this->assertSame(2, $count);

        return $pages;
    }

    /** @param  array<string, string>  $pages */
    private function store(array $pages): void
    {
        $site = Site::query()->where('slug', 'resources')->first()
            ?? Site::query()->create(['name' => 'Resources', 'slug' => 'resources', 'addresses' => 'example.test']);
        $page = Page::query()->create([
            'site_id' => $site->id,
            'slug' => 'campaign',
            'position' => 1,
            'source_json' => '{}',
            'source_sha256' => hash('sha256', '{}'),
        ]);
        $position = 0;
        foreach ($pages as $key => $html) {
            PageBlock::query()->create(['site_id' => $site->id, 'page_id' => $page->id, 'block_key' => $key, 'position' => $position++, 'html' => $html]);
        }
    }

    /** @return list<list<string>> */
    private function names(string $html): array
    {
        return array_map(
            fn (array $grid) => array_map(fn (array $at) => HtmlGrid::namedItem(substr($html, $at[0], $at[1] - $at[0]))['name'], $grid['items']),
            HtmlGrid::grids($html, 'subgrid', 'sc')
        );
    }
}
