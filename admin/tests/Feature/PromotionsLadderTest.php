<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromotionsLadderTest extends TestCase
{
    use RefreshDatabase;

    private const REMOVED_ROWS = '<div class="r top"><div class="i">—</div><b>Commander-in-Chief — the Rebbe</b><span></span></div>'
        .'<div class="r cmd"><div class="i">—</div><b>General of the Armies — the Director</b><span class="pill">conferred by</span></div>'
        .'<div class="r cmd"><div class="i">—</div><b>Marshal General</b><span class="pill">commander</span></div>'
        .'<div class="r cmd"><div class="i">—</div><b>Grand Marshal</b><span class="pill">commander</span></div>'
        .'<div class="r cmd"><div class="i">—</div><b>Field Marshal</b><span class="pill">commander</span></div>';

    private const FIVE_STAR = '<div class="r"><div class="i">14</div><b>5★ General</b><span></span></div>';

    public function test_the_migration_turns_the_stored_page_into_the_shipped_page(): void
    {
        $shipped = json_decode(file_get_contents(base_path('../src/data/pages/promotions.json')), true)['promotions'];
        $block = $this->block($this->oldLadder($shipped));

        $this->migrateLadder();
        $this->assertSame($shipped, $block->fresh()->html);

        $this->migrateLadder();
        $this->assertSame($shipped, $block->fresh()->html, 'Running it again changes nothing');
    }

    public function test_the_migration_keeps_other_admin_edits(): void
    {
        $shipped = json_decode(file_get_contents(base_path('../src/data/pages/promotions.json')), true)['promotions'];
        $edited = str_replace('<h2>Promotions</h2>', '<h2>Moving up</h2>', $shipped);
        $block = $this->block($this->oldLadder($edited));

        $this->migrateLadder();

        $this->assertSame($edited, $block->fresh()->html);
    }

    private function oldLadder(string $html): string
    {
        $old = str_replace(
            [self::FIVE_STAR, '<div class="ladder">', '14 ranks'],
            ['', '<div class="ladder">'.self::REMOVED_ROWS, '13 ranks'],
            $html,
            $count,
        );
        $this->assertSame(3, $count);

        return $old;
    }

    private function block(string $html): PageBlock
    {
        $site = Site::where('slug', 'resources')->firstOrFail();
        $page = Page::create(['site_id' => $site->id, 'slug' => 'promotions', 'position' => 1, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);

        return PageBlock::create(['site_id' => $site->id, 'page_id' => $page->id, 'block_key' => 'promotions', 'position' => 0, 'html' => $html]);
    }

    private function migrateLadder(): void
    {
        (require database_path('migrations/2026_12_24_000033_update_promotions_ladder.php'))->up();
    }
}
