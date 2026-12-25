<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\User;
use App\Support\Campaigns;
use App\Support\HiskashrusCategories;
use App\Support\HtmlGrid;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HiskashrusCategoriesTest extends TestCase
{
    use RefreshDatabase;

    /** The live order before the categories, with a card staff added in Library. */
    private const BEFORE = [
        'hkT0' => 'The Rebbe Will Find A Way',
        'hkT1' => 'Roots — Stories of our Lives',
        'hkT2' => 'The Parsha Podcast 1',
        'hkT3' => 'The Parsha Podcast 2',
        'hkT4' => 'Orders from our General',
        'rally-week' => 'Rallies',
        'sichos' => 'Der Rebbe Ret Tzu Kinder',
        'camp_abc12345' => 'Added by staff',
    ];

    private const YOM_TOV = ['Fly With Me', 'Living with the Yom Tov', "Sender's Adventures", "Esty's Entries"];

    public function test_the_migration_sorts_the_stored_page_once_and_loses_no_card(): void
    {
        $block = $this->store($this->page(self::BEFORE));
        $migration = require database_path('migrations/2026_12_24_000034_sort_hiskashrus_into_categories.php');

        $migration->up();
        $html = $block->fresh()->html;
        $this->assertSame([
            ['The Rebbe Will Find A Way', 'Roots — Stories of our Lives', 'Rallies', 'Der Rebbe Ret Tzu Kinder', 'Added by staff'],
            ['The Parsha Podcast 1', 'The Parsha Podcast 2', 'Orders from our General'],
            self::YOM_TOV,
        ], $this->names($html));
        preg_match_all('/<div class="sh mt">([^<]*)<\/div><div class="subgrid">/', $html, $m);
        $this->assertSame([HiskashrusCategories::PARSHA, HiskashrusCategories::YOM_TOV], $m[1]);
        foreach (self::BEFORE as $go => $name) {
            $this->assertStringContainsString($this->card($go, $name), $html, 'each card is moved as it was');
        }

        $migration->up();
        $this->assertSame($html, $block->fresh()->html);
    }

    public function test_the_sites_own_page_is_already_sorted(): void
    {
        $html = $this->sitePage();

        $this->assertSame($html, HiskashrusCategories::html($html));
        $this->assertSame(self::YOM_TOV, $this->names($html)[2]);
    }

    public function test_cards_staff_removed_stay_off_and_unusual_html_is_left_alone(): void
    {
        $some = self::BEFORE;
        unset($some['hkT3']);
        $this->assertSame(['The Parsha Podcast 1', 'Orders from our General'], $this->names(HiskashrusCategories::html($this->page($some)))[1]);

        unset($some['hkT2'], $some['hkT4']);
        $this->assertStringNotContainsString(HiskashrusCategories::PARSHA, HiskashrusCategories::html($this->page($some)));

        $this->assertSame('', HiskashrusCategories::html(''));
        $this->assertSame('not the usual markup', HiskashrusCategories::html('not the usual markup'));
    }

    public function test_library_removes_the_right_card_and_an_emptied_category_loses_its_heading(): void
    {
        $html = $this->sitePage();
        $names = array_column(Campaigns::subs($html), 'name');

        foreach (['Orders from our General', 'The Parshafier 1', 'The Parsha Podcast 1', 'The Parshafier 2', 'The Parsha Podcast 2'] as $name) {
            $this->assertStringContainsString(HiskashrusCategories::PARSHA, $html);
            $html = Campaigns::removeSub($html, array_search($name, array_column(Campaigns::subs($html), 'name'), true));
            $names = array_values(array_diff($names, [$name]));
            $this->assertSame($names, array_column(Campaigns::subs($html), 'name'));
        }
        $this->assertStringNotContainsString(HiskashrusCategories::PARSHA, $html);
        $this->assertStringContainsString(HiskashrusCategories::YOM_TOV, $html);
        $this->assertCount(2, $this->names($html));

        $this->expectException(\InvalidArgumentException::class);
        Campaigns::removeSub($html, count($names));
    }

    public function test_library_lists_every_card_with_its_ticks(): void
    {
        $this->store($this->sitePage());
        $user = User::factory()->create(['email' => 'hq-hisk@example.org', 'role' => 'hq_admin']);

        $shown = $this->actingAs($user)->get(route('admin.library'))->assertOk();
        foreach (array_merge(...$this->names($this->sitePage())) as $name) {
            $shown->assertSee('<b>'.e($name).'</b>', false);
        }
        $shown->assertSee('name="go" value="hkT4"', false);
        $shown->assertSee('name="go" value="hkT5"', false);
        $shown->assertDontSee('cYomTov?tab=', false);
    }

    private function store(string $html): PageBlock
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
        PageBlock::query()->create([
            'page_id' => $page->id,
            'site_id' => $site->id,
            'block_key' => 'campaign',
            'position' => 0,
            'html' => '<section class="page" data-page="campaign"><div class="sec"><div class="wrap"><div class="campgrid"><button class="campcard" data-go="cHiskashrus"><span class="cc-name">Hiskashrus</span></button></div></div></div></section>',
        ]);

        return PageBlock::query()->create([
            'page_id' => $page->id,
            'site_id' => $site->id,
            'block_key' => 'cHiskashrus',
            'position' => 1,
            'html' => $html,
        ]);
    }

    private function sitePage(): string
    {
        return json_decode(file_get_contents(dirname(base_path()).'/src/data/pages/campaign.json'), true, 512, JSON_THROW_ON_ERROR)['cHiskashrus'];
    }

    /** @param  array<string, string>  $cards */
    private function page(array $cards): string
    {
        return '<section class="page" data-page="cHiskashrus"><div class="sec"><div class="wrap"><div class="subgrid">'
            .implode('', array_map(fn ($go, $name) => $this->card($go, $name), array_keys($cards), $cards))
            .'</div></div></div></section>';
    }

    private function card(string $go, string $name): string
    {
        return '<button class="sc" data-go="'.$go.'"><b>'.$name.'</b><span>Line of '.$go.'</span></button>';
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
