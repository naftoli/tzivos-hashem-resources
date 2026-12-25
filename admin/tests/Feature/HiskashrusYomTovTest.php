<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\DateCampaignPages;
use App\Support\HiskashrusYomTov;
use App\Support\SichosLibrary;
use App\Support\SiteSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HiskashrusYomTovTest extends TestCase
{
    use RefreshDatabase;

    /** What the stored card opens before the migration. */
    private const LINKS = [
        'hkT5' => 'cYomTov?tab=ytg3',
        'hkT6' => 'cYomTov?tab=ytg2',
        'hkT7' => 'cYomTov?tab=ytg5',
        'hkT8' => 'cYomTov?tab=ytg4',
    ];

    public function test_the_migration_gives_a_live_site_the_same_pages_as_a_new_one(): void
    {
        $this->store($this->before());
        $yomTov = $this->yomTov();

        $this->migrateAgain();

        $shipped = $this->shipped();
        $stored = PageBlock::query()->pluck('html', 'block_key')->all();
        $this->assertCount(count($shipped), $stored);
        foreach ($shipped as $key => $html) {
            $this->assertSame($html, $stored[$key], $key);
        }
        $this->assertSame($yomTov, $this->yomTov(), 'the Yom Tov page and its issues are not touched');

        $rows = PageBlock::query()->orderBy('id')->get()->toArray();
        $this->migrateAgain();
        $this->assertSame($rows, PageBlock::query()->orderBy('id')->get()->toArray());
    }

    public function test_staff_changes_are_kept_and_carried_into_the_copies(): void
    {
        $user = $this->admin();
        $pages = $this->before();
        $pages['cHiskashrus'] = str_replace(
            ['<b>Fly With Me</b>', '<button class="sc" data-go="'.self::LINKS['hkT8']."\"><b>Esty's Entries</b></button>"],
            ['<b>Fly With Me!</b><span>Staff line</span>', '<button class="sc" data-go="camp_abc12345"><b>Added by staff</b></button>'],
            $pages['cHiskashrus'],
        );
        $pages['yt08578shoftimpdf'] = str_replace('Meeting the King!', 'Meeting the King, edited', $pages['yt08578shoftimpdf']);
        $this->store($pages);
        PageBlock::query()->where('block_key', 'yt08578shoftimpdf')->firstOrFail()->update(['edited_at' => now(), 'edited_by' => $user->id]);

        $this->migrateAgain();

        $html = $this->html('cHiskashrus');
        $this->assertStringContainsString('<button class="sc" data-go="hkT5"><b>Fly With Me!</b><span>Staff line</span></button>', $html);
        $this->assertStringContainsString('data-go="camp_abc12345"', $html);
        $this->assertStringNotContainsString('hkT8', $html, 'a card staff removed stays off');
        $this->assertNull(PageBlock::query()->where('block_key', 'hkT8')->first());

        $copy = PageBlock::query()->where('block_key', 'hkyt08578shoftimpdf')->firstOrFail();
        $this->assertStringContainsString('<h1>Meeting the King, edited</h1>', $copy->html);
        $this->assertSame($user->id, $copy->edited_by);
        $this->assertNotNull($copy->edited_at);

        $copy->update(['html' => 'changed on Hiskashrus only']);
        $this->migrateAgain();
        $this->assertSame('changed on Hiskashrus only', $this->html('hkyt08578shoftimpdf'));
        $this->assertStringContainsString('Meeting the King, edited', $this->html('yt08578shoftimpdf'));
    }

    public function test_a_page_without_the_yom_tov_page_stored_still_gets_its_links(): void
    {
        $this->store(['cHiskashrus' => $this->before()['cHiskashrus']]);

        $this->migrateAgain();

        $this->assertSame($this->shipped()['cHiskashrus'], $this->html('cHiskashrus'));
        $this->assertSame(1, PageBlock::query()->count());
    }

    public function test_a_hidden_or_limited_file_is_the_same_on_the_copy(): void
    {
        $this->store($this->before());
        $issue = PageBlock::query()->where('block_key', 'yt08578shoftimpdf')->firstOrFail();
        PageFileRule::query()->create(['page_block_id' => $issue->id, 'ref' => 'link:yomtov/08%20578%20Shoftim.pdf', 'removed' => true]);
        PageFileRule::query()->create(['page_block_id' => $issue->id, 'ref' => 'img:yt08578shoftimpdf_p2', 'roles' => ['hq_admin']]);

        $this->migrateAgain();
        $this->migrateAgain();

        $copy = PageBlock::query()->where('block_key', 'hkyt08578shoftimpdf')->firstOrFail();
        $rules = $copy->fileRules()->orderBy('id')->get();
        $this->assertSame(['link:yomtov/08%20578%20Shoftim.pdf', 'img:yt08578shoftimpdf_p2'], $rules->pluck('ref')->all());
        $this->assertTrue($rules[0]->removed);
        $this->assertSame(['hq_admin'], $rules[1]->roles);
        $this->assertSame(2, $issue->fileRules()->count());
    }

    public function test_the_admin_opens_the_pages_from_library_and_edits_only_the_copy(): void
    {
        $this->store($this->shipped());
        $user = $this->admin();
        foreach (HiskashrusYomTov::SERIES as $key => $series) {
            $block = PageBlock::query()->where('block_key', $key)->firstOrFail();
            $edit = route('admin.pages.block', [$block->page, $block]);
            $this->actingAs($user)->get(route('admin.library'))->assertOk()->assertSee('<b>'.e($series['name']).'</b>', false)->assertSee($edit, false);
            $this->actingAs($user)->get($edit)->assertOk()->assertSee(e($series['name']), false);
        }
        $issue = PageBlock::query()->where('block_key', 'hkyt08578shoftimpdf')->firstOrFail();
        $this->actingAs($user)->get(route('admin.pages.block', [$issue->page, $issue]))->assertOk();
        $this->actingAs($user)->get(route('admin.pages.block.files', [$issue->page, $issue]))->assertOk()->assertSee('08 578 Shoftim.pdf');
    }

    public function test_files_sichos_and_search_treat_a_copy_as_the_page_it_came_from(): void
    {
        $this->store($this->shipped());

        $this->assertSame('yt08578shoftimpdf', HiskashrusYomTov::originalOf('hkyt08578shoftimpdf'));
        $this->assertNull(HiskashrusYomTov::originalOf('yt08578shoftimpdf'));
        $this->assertNull(HiskashrusYomTov::originalOf('hk206578shoftim'));
        $this->assertSame(['hkyt08578shoftimpdf', 'yt08578shoftimpdf'], DateCampaignPages::uploadKeys('hkyt08578shoftimpdf'));
        $this->assertSame(['yt08578shoftimpdf'], DateCampaignPages::uploadKeys('yt08578shoftimpdf'));
        $this->assertNotSame([], SichosLibrary::featureSichosFor('yt08578shoftimpdf'));
        $this->assertSame(SichosLibrary::featureSichosFor('yt08578shoftimpdf'), SichosLibrary::featureSichosFor('hkyt08578shoftimpdf'));

        $site = Site::query()->where('slug', 'resources')->firstOrFail();
        $found = fn () => array_column(SiteSearch::results($site, 'Meeting the King!', 'hq_admin', Upload::query()->get()), 'g');
        $this->assertSame(['yt08578shoftimpdf'], $found());
        PageBlock::query()->where('block_key', 'yt08578shoftimpdf')->delete();
        $this->assertSame(['hkyt08578shoftimpdf'], $found());
    }

    private function migrateAgain(): void
    {
        (require database_path('migrations/2026_12_25_000035_copy_yom_tov_series_into_hiskashrus.php'))->up();
    }

    private function admin(): User
    {
        return User::factory()->create(['email' => 'hq-yomtov@example.org', 'role' => 'hq_admin']);
    }

    private function html(string $key): string
    {
        return PageBlock::query()->where('block_key', $key)->firstOrFail()->html;
    }

    /** @return array<string, string> */
    private function yomTov(): array
    {
        return PageBlock::query()->where('block_key', 'cYomTov')->orWhere('block_key', 'like', 'yt%')->orderBy('id')->pluck('html', 'block_key')->all();
    }

    /** @return array<string, string> Hiskashrus, Yom Tov, and the pages under both */
    private function shipped(): array
    {
        $all = json_decode(file_get_contents(dirname(base_path()).'/src/data/pages/campaign.json'), true, 512, JSON_THROW_ON_ERROR);

        return array_filter($all, fn (string $key) => in_array($key, ['campaign', 'cYomTov', 'cHiskashrus'], true) || preg_match('/^(yt|hkyt|hkT[5-8]$)/', $key), ARRAY_FILTER_USE_KEY);
    }

    /** @return array<string, string> The pages as a live site has them before the migration */
    private function before(): array
    {
        $pages = array_filter($this->shipped(), fn (string $key) => ! preg_match('/^(hkyt|hkT)/', $key), ARRAY_FILTER_USE_KEY);
        foreach (self::LINKS as $key => $link) {
            $pages['cHiskashrus'] = str_replace('data-go="'.$key.'"', 'data-go="'.$link.'"', $pages['cHiskashrus'], $count);
            $this->assertSame(1, $count);
        }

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
}
