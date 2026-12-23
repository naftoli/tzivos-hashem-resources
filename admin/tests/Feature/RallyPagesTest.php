<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Support\RallyPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RallyPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_campaign_and_hiskashrus_blocks_gain_a_rallies_card_once(): void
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
        PageBlock::query()->create([
            'page_id' => $page->id,
            'site_id' => $site->id,
            'block_key' => 'cHiskashrus',
            'position' => 1,
            'html' => '<section class="page" data-page="cHiskashrus"><div class="sec"><div class="wrap"><div class="subgrid"><button class="sc" data-go="hkT0"><b>The Rebbe Will Find A Way</b><span>Stories</span></button></div></div></div></section>',
        ]);

        RallyPages::patchStoredPages();
        RallyPages::patchStoredPages();

        $campaign = PageBlock::query()->where('block_key', 'campaign')->value('html');
        $hiskashrus = PageBlock::query()->where('block_key', 'cHiskashrus')->value('html');
        $this->assertSame(1, substr_count((string) $campaign, 'data-go="rally-week"'));
        $this->assertSame(1, substr_count((string) $hiskashrus, 'data-go="rally-week"'));
        $this->assertStringContainsString('Hiskashrus', (string) $campaign);
        $this->assertStringContainsString('The Rebbe Will Find A Way', (string) $hiskashrus);
    }

    public function test_patching_stored_pages_never_throws_on_unexpected_html(): void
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
            'html' => '',
        ]);
        PageBlock::query()->create([
            'page_id' => $page->id,
            'site_id' => $site->id,
            'block_key' => 'cHiskashrus',
            'position' => 1,
            'html' => 'not the usual markup',
        ]);

        RallyPages::patchStoredPages();
        RallyPages::patchStoredPages();

        $this->assertSame('', PageBlock::query()->where('block_key', 'campaign')->value('html'));
        $this->assertSame('not the usual markup', PageBlock::query()->where('block_key', 'cHiskashrus')->value('html'));
    }
}
