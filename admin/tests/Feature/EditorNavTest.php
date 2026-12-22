<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\User;
use App\Support\CurrentSite;
use App\Support\HtmlText;
use App\Support\PageCrumb;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The visual editor's Back button and breadcrumb links open those pages. */
class EditorNavTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
    }

    public function test_back_and_breadcrumb_links_in_the_editor_point_at_those_pages(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        [$page, $home] = $this->home();
        $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $home]), [
            'base' => hash('sha256', $home->html),
        ])->assertSessionHas('status', 'Box added.');
        $parent = PageBlock::query()->where('block_key', 'like', 'box_%')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.pages.block.text', [$page, $parent]), [
            'base' => hash('sha256', $parent->html),
            'changes' => json_encode($this->renamePieces($parent->html, 'New box', '1')),
        ])->assertSessionHas('status', 'Saved.');
        $parent->refresh();

        $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $parent]), [
            'base' => hash('sha256', $parent->html),
        ])->assertSessionHas('status', 'Box added.');
        $child = PageBlock::query()->where('block_key', 'like', 'box_%')->where('id', '!=', $parent->id)->firstOrFail();
        $this->actingAs($admin)->put(route('admin.pages.block.text', [$page, $child]), [
            'base' => hash('sha256', $child->html),
            'changes' => json_encode($this->renamePieces($child->html, 'New box', '2')),
        ])->assertSessionHas('status', 'Saved.');
        $child->refresh();

        $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $child]), [
            'base' => hash('sha256', $child->html),
        ])->assertSessionHas('status', 'Box added.');
        $grand = PageBlock::query()->where('block_key', 'like', 'box_%')->whereNotIn('id', [$parent->id, $child->id])->firstOrFail();

        $homeUrl = route('admin.pages.block', [$page, $home]);
        $parentUrl = route('admin.pages.block', [$page, $parent]);
        $childUrl = route('admin.pages.block', [$page, $child]);
        $screen = $this->actingAs($admin)->get(route('admin.pages.block', [$page, $grand]))->assertOk();
        $html = $screen->getContent();

        $this->assertNavLink($html, 'home', $homeUrl);
        $this->assertNavLink($html, $parent->block_key, $parentUrl);
        $this->assertNavLink($html, $child->block_key, $childUrl);
        $this->assertStringContainsString('function crumbNav', $html);
        $this->assertStringContainsString('NAV_LINKS[key]', $html);
        $this->assertStringContainsString("t.closest('.crumb button[data-back], .crumb button[data-go]')", $html);
        $this->assertStringContainsString('Leave this page anyway?', $html);
        $this->assertStringContainsString('The <b>Back</b> button and the names in the trail go to those pages.', $html);
        $this->assertStringContainsString('Click a card or button (not its words), or press <b>Open</b>, to open that page.', $html);
        $this->assertStringContainsString('function pageNav', $html);
        $this->assertStringContainsString('data-back=\u0022'.$child->block_key.'\u0022', $html);
        $this->assertStringContainsString('data-go=\u0022home\u0022', $html);
        $this->assertStringContainsString('data-go=\u0022'.$parent->block_key.'\u0022', $html);
        $this->assertStringContainsString('data-go=\u0022'.$child->block_key.'\u0022', $html);

        $locked = PageCrumb::navSegmentIndexes($grand->html);
        $this->assertNotEmpty($locked);
        $this->assertStringContainsString('const LOCKED = new Set('.json_encode(array_values(array_unique(array_merge(
            \App\Support\AutoWeekFields::segmentIndexes($grand->html),
            $locked
        )))).');', $html);

        $backPiece = null;
        foreach (HtmlText::segments($grand->html) as $i => $seg) {
            if ($seg['text'] === ' to 2') {
                $backPiece = (string) $i;
            }
        }
        $this->assertNotNull($backPiece);
        $before = $grand->html;
        $this->actingAs($admin)->put(route('admin.pages.block.text', [$page, $grand]), [
            'base' => hash('sha256', $grand->html),
            'changes' => json_encode([$backPiece => ' to Somewhere else']),
        ])->assertRedirect();
        $this->assertSame($before, $grand->fresh()->html);

        $heading = $this->renamePieces($grand->fresh()->html, 'New box', 'NEW BOX');
        $this->assertNotEmpty($heading);
        $this->actingAs($admin)->put(route('admin.pages.block.text', [$page, $grand]), [
            'base' => hash('sha256', $grand->fresh()->html),
            'changes' => json_encode($heading),
        ])->assertSessionHas('status', 'Saved.');
        $this->assertStringContainsString('<h2>NEW BOX</h2>', $grand->fresh()->html);
        $this->assertStringContainsString('data-back="'.$child->block_key.'"', $grand->fresh()->html);
    }

    public function test_a_built_in_page_back_button_opens_resources_in_the_editor(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        [$homePage, $home] = $this->home();
        $site = Site::where('slug', 'resources')->firstOrFail();
        $dateHtml = json_decode(file_get_contents(base_path('../src/data/pages/date.json')), true, 512, JSON_THROW_ON_ERROR)['date'];
        $datePage = Page::create([
            'site_id' => $site->id, 'slug' => 'date', 'position' => 1,
            'source_json' => '{}', 'source_sha256' => hash('sha256', '{}'),
        ]);
        $date = PageBlock::create([
            'site_id' => $site->id, 'page_id' => $datePage->id, 'block_key' => 'date',
            'position' => 0, 'html' => $dateHtml,
        ]);

        $html = $this->actingAs($admin)->get(route('admin.pages.block', [$datePage, $date]))->assertOk()->getContent();
        $this->assertNavLink($html, 'home', route('admin.pages.block', [$homePage, $home]));
        $this->assertStringContainsString('function crumbNav', $html);
        $this->assertStringContainsString('data-back=\u0022home\u0022', $html);
    }

    public function test_home_has_no_back_button_and_keeps_add_box(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        [$page, $home] = $this->home();
        $screen = $this->actingAs($admin)->get(route('admin.pages.block', [$page, $home]))->assertOk();
        $screen->assertSee('Add box')->assertSee('data-add-box', false);
        $this->assertStringContainsString('const NAV_LINKS = [];', $screen->getContent());
        $this->assertStringNotContainsString('data-back=', $home->html);
    }

    public function test_home_and_date_cards_open_those_pages_in_the_editor(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        [$homePage, $home] = $this->home();
        $site = Site::where('slug', 'resources')->firstOrFail();
        $dateBundle = json_decode(file_get_contents(base_path('../src/data/pages/date.json')), true, 512, JSON_THROW_ON_ERROR);
        $datePage = Page::create([
            'site_id' => $site->id, 'slug' => 'date', 'position' => 1,
            'source_json' => '{}', 'source_sha256' => hash('sha256', '{}'),
        ]);
        $date = PageBlock::create([
            'site_id' => $site->id, 'page_id' => $datePage->id, 'block_key' => 'date',
            'position' => 0, 'html' => $dateBundle['date'],
        ]);
        $parsha = PageBlock::create([
            'site_id' => $site->id, 'page_id' => $datePage->id, 'block_key' => 'dParsha',
            'position' => 1, 'html' => $dateBundle['dParsha'],
        ]);
        $calendarPage = Page::create([
            'site_id' => $site->id, 'slug' => 'calendar', 'position' => 2,
            'source_json' => '{}', 'source_sha256' => hash('sha256', '{}'),
        ]);
        $calendarHtml = json_decode(file_get_contents(base_path('../src/data/pages/calendar.json')), true, 512, JSON_THROW_ON_ERROR)['calendar'];
        $calendar = PageBlock::create([
            'site_id' => $site->id, 'page_id' => $calendarPage->id, 'block_key' => 'calendar',
            'position' => 0, 'html' => $calendarHtml,
        ]);

        $homeHtml = $this->actingAs($admin)->get(route('admin.pages.block', [$homePage, $home]))->assertOk()->getContent();
        $this->assertNavLink($homeHtml, 'date', route('admin.pages.block', [$datePage, $date]));
        $this->assertNavLink($homeHtml, 'dParsha', route('admin.pages.block', [$datePage, $parsha]));
        $this->assertNavLink($homeHtml, 'calendar', route('admin.pages.block', [$calendarPage, $calendar]));
        $this->assertStringContainsString('function pageNav', $homeHtml);
        $this->assertStringContainsString('function mountPageLinks', $homeHtml);
        $this->assertStringContainsString('function isLargeCard', $homeHtml);
        $this->assertStringContainsString(".tile, .sc, .campcard, .card, .rc, .cat, .sicha", $homeHtml);
        $this->assertStringContainsString('position:absolute;top:10px;right:10px', $homeHtml);
        $this->assertStringContainsString('Leave this page anyway?', $homeHtml);

        $dateHtml = $this->actingAs($admin)->get(route('admin.pages.block', [$datePage, $date]))->assertOk()->getContent();
        $this->assertNavLink($dateHtml, 'dParsha', route('admin.pages.block', [$datePage, $parsha]));
        $this->assertNavLink($dateHtml, 'calendar', route('admin.pages.block', [$calendarPage, $calendar]));
        $this->assertNavLink($dateHtml, 'home', route('admin.pages.block', [$homePage, $home]));
        $this->assertStringContainsString('data-go=\u0022calendar?view=year\u0022', $dateHtml);
    }

    /** @return array<string, string> */
    private function renamePieces(string $html, string $from, string $to): array
    {
        $changes = [];
        foreach (HtmlText::segments($html) as $i => $seg) {
            if ($seg['text'] === $from) {
                $changes[(string) $i] = $to;
            }
        }

        return $changes;
    }

    private function assertNavLink(string $html, string $key, string $url): void
    {
        $plain = '"'.$key.'":"'.$url.'"';
        $escaped = '"'.$key.'":"'.str_replace('/', '\/', $url).'"';
        $this->assertTrue(
            str_contains($html, $plain) || str_contains($html, $escaped),
            'The editor did not link '.$key.' to '.$url
        );
    }

    /** @return array{0: Page, 1: PageBlock} */
    private function home(): array
    {
        $site = Site::where('slug', 'resources')->firstOrFail();
        $file = base_path('../src/data/pages/home.json');
        $html = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['home'];
        $page = Page::create([
            'site_id' => $site->id, 'slug' => 'home', 'position' => 0,
            'source_json' => '{}', 'source_sha256' => hash('sha256', '{}'),
        ]);
        $block = PageBlock::create([
            'site_id' => $site->id, 'page_id' => $page->id, 'block_key' => 'home',
            'position' => 0, 'html' => $html,
        ]);

        return [$page, $block];
    }
}
