<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageBlockRevision;
use App\Models\Site;
use App\Models\User;
use App\Support\CurrentSite;
use App\Support\RallyBoxes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RallyBoxesTest extends TestCase
{
    use RefreshDatabase;

    private const SMALL = '<section class="page" data-page="rally"><div class="sec"><div class="rgrid">'
        . '<button class="rc" data-go="rally"><b>Elul (month)</b><span>The King is in the Field</span></button>'
        . '<button class="rc sug" data-go="rally"><b>14 Kislev</b><span>The Rebbe\'s wedding</span><span class="sg">suggested</span></button>'
        . '<button class="rc" data-go="rally"><b>Chanukah</b><span>Festival of Lights</span></button>'
        . '</div></div></section>';

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
    }

    private function realHtml(): string
    {
        $file = base_path('../src/data/pages/rally.json');
        if (! is_file($file)) {
            $this->markTestSkipped('Needs the site\'s src/data/pages/rally.json next to the admin.');
        }

        return json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)['rally'];
    }

    /** @return array{0:User,1:Page,2:PageBlock} */
    private function rallyBlock(string $html, string $role = 'hq_admin'): array
    {
        $user = User::factory()->create(['email' => $role . '@example.org', 'role' => $role]);
        $site = Site::where('slug', 'resources')->firstOrFail();
        $page = Page::create(['site_id' => $site->id, 'slug' => 'rally', 'position' => 1, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        $block = PageBlock::create(['page_id' => $page->id, 'site_id' => $site->id, 'block_key' => 'rally', 'position' => 0, 'html' => $html]);

        return [$user, $page, $block];
    }

    public function test_lists_the_existing_boxes_with_date_subtitle_and_suggested(): void
    {
        $boxes = RallyBoxes::boxes($this->realHtml());
        $this->assertCount(20, $boxes);
        $this->assertSame(['Elul (month)', 'The King is in the Field', false], [$boxes[0]['date'], $boxes[0]['subtitle'], $boxes[0]['suggested']]);
        $this->assertSame(['18 Elul', 'Chai Elul — Baal Shem Tov & Alter Rebbe', false], [$boxes[1]['date'], $boxes[1]['subtitle'], $boxes[1]['suggested']]);
        $this->assertSame(['14 Kislev', "The Rebbe's wedding", true], [$boxes[4]['date'], $boxes[4]['subtitle'], $boxes[4]['suggested']]);
        $this->assertSame(['12–13 Tammuz', "Frierdiker Rebbe's liberation", true], [$boxes[19]['date'], $boxes[19]['subtitle'], $boxes[19]['suggested']]);
    }

    public function test_a_page_without_a_rally_grid_has_no_boxes(): void
    {
        $this->assertNull(RallyBoxes::boxes('<section><p>Hello</p></section>'));
    }

    public function test_adding_puts_a_box_at_the_end_like_the_existing_ones_and_changes_nothing_else(): void
    {
        $html = $this->realHtml();
        $plain = RallyBoxes::add($html, 'Rosh Chodesh', 'Fish & chips <free>', false);
        $sug = RallyBoxes::add($html, '3 Tishrei', 'Gedalia', true);

        $new = '<button class="rc" data-go="rally"><b>Rosh Chodesh</b><span>Fish &amp; chips &lt;free&gt;</span></button>';
        $this->assertSame(str_replace('</div></div></div></section>', $new . '</div></div></div></section>', $html), $plain);
        $this->assertStringContainsString('<button class="rc sug" data-go="rally"><b>3 Tishrei</b><span>Gedalia</span><span class="sg">suggested</span></button></div></div></div></section>', $sug);

        $boxes = RallyBoxes::boxes($plain);
        $this->assertCount(21, $boxes);
        $this->assertSame(['Rosh Chodesh', 'Fish & chips <free>', false], [$boxes[20]['date'], $boxes[20]['subtitle'], $boxes[20]['suggested']]);
        $this->assertTrue(RallyBoxes::boxes($sug)[20]['suggested']);
    }

    public function test_adding_needs_a_date_and_a_subtitle(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RallyBoxes::add(self::SMALL, ' ', 'x', false);
    }

    public function test_deleting_removes_only_that_box(): void
    {
        $html = $this->realHtml();
        $boxes = RallyBoxes::boxes($html);
        foreach ([0, 4, 19] as $n) {
            $out = RallyBoxes::delete($html, $n);
            $this->assertSame(substr($html, 0, $boxes[$n]['start']) . substr($html, $boxes[$n]['end']), $out);
            $after = RallyBoxes::boxes($out);
            $this->assertCount(19, $after);
            $this->assertNotSame($boxes[$n]['date'], $after[min($n, 18)]['date']);
        }
        $this->assertSame(self::SMALL, RallyBoxes::add(RallyBoxes::delete(self::SMALL, 2), 'Chanukah', 'Festival of Lights', false));
    }

    public function test_deleting_every_box_leaves_the_grid_and_a_box_can_be_added_again(): void
    {
        $html = self::SMALL;
        for ($i = 0; $i < 3; $i++) {
            $html = RallyBoxes::delete($html, 0);
        }
        $this->assertSame('<section class="page" data-page="rally"><div class="sec"><div class="rgrid"></div></div></section>', $html);
        $this->assertSame([], RallyBoxes::boxes($html));
        $this->assertCount(1, RallyBoxes::boxes(RallyBoxes::add($html, 'A', 'B', false)));
    }

    public function test_an_unknown_box_number_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RallyBoxes::delete(self::SMALL, 3);
    }

    public function test_the_editor_shows_add_and_delete_for_the_rally_part_only(): void
    {
        [$user, $page, $block] = $this->rallyBlock(self::SMALL);
        $html = $this->actingAs($user)->get(route('admin.pages.block', [$page, $block]))->assertOk()->getContent();
        $this->assertStringContainsString('TH Rally boxes (3)', $html);
        $this->assertStringContainsString(route('admin.pages.block.rally.add', [$page, $block]), $html);
        $this->assertStringContainsString(route('admin.pages.block.rally.delete', [$page, $block, 1]), $html);
        $this->assertStringContainsString('confirm(', $html);

        $other = PageBlock::create(['page_id' => $page->id, 'site_id' => $block->site_id, 'block_key' => 'other', 'position' => 1, 'html' => '<p>Hi</p>']);
        $html = $this->actingAs($user)->get(route('admin.pages.block', [$page, $other]))->assertOk()->getContent();
        $this->assertStringNotContainsString('TH Rally boxes', $html);
    }

    public function test_add_and_delete_save_and_can_be_undone(): void
    {
        [$user, $page, $block] = $this->rallyBlock(self::SMALL);

        $this->actingAs($user)->post(route('admin.pages.block.rally.add', [$page, $block]), [
            'base' => hash('sha256', $block->html), 'date' => '9 Adar', 'subtitle' => 'Test box', 'suggested' => '1',
        ])->assertRedirect(route('admin.pages.block', [$page, $block]))->assertSessionHas('status', 'Box added.');
        $block->refresh();
        $this->assertCount(4, RallyBoxes::boxes($block->html));
        $this->assertStringContainsString('<button class="rc sug" data-go="rally"><b>9 Adar</b><span>Test box</span><span class="sg">suggested</span></button>', $block->html);
        $this->assertSame(1, PageBlockRevision::count());

        $this->actingAs($user)->delete(route('admin.pages.block.rally.delete', [$page, $block, 1]), ['base' => hash('sha256', $block->html)])
            ->assertRedirect(route('admin.pages.block', [$page, $block]))->assertSessionHas('status', 'Box deleted.');
        $block->refresh();
        $this->assertSame(['Elul (month)', 'Chanukah', '9 Adar'], array_column(RallyBoxes::boxes($block->html), 'date'));

        $this->actingAs($user)->post(route('admin.pages.block.undo', [$page, $block]))->assertRedirect();
        $this->assertCount(4, RallyBoxes::boxes($block->fresh()->html));
        $this->actingAs($user)->post(route('admin.pages.block.undo', [$page, $block]))->assertRedirect();
        $this->assertSame(self::SMALL, $block->fresh()->html);
    }

    public function test_a_stale_page_and_bad_input_change_nothing(): void
    {
        [$user, $page, $block] = $this->rallyBlock(self::SMALL);

        $this->actingAs($user)->post(route('admin.pages.block.rally.add', [$page, $block]), ['base' => 'old', 'date' => 'A', 'subtitle' => 'B'])->assertSessionHasErrors('rally');
        $this->actingAs($user)->delete(route('admin.pages.block.rally.delete', [$page, $block, 0]), ['base' => 'old'])->assertSessionHasErrors('rally');
        $this->actingAs($user)->post(route('admin.pages.block.rally.add', [$page, $block]), ['base' => hash('sha256', $block->html), 'date' => '', 'subtitle' => 'B'])->assertSessionHasErrors('date');
        $this->actingAs($user)->delete(route('admin.pages.block.rally.delete', [$page, $block, 9]), ['base' => hash('sha256', $block->html)])->assertSessionHasErrors('rally');
        $this->assertSame(self::SMALL, $block->fresh()->html);
        $this->assertSame(0, PageBlockRevision::count());
    }

    public function test_a_part_with_no_rally_grid_refuses_add(): void
    {
        [$user, $page, $block] = $this->rallyBlock('<p>Hi</p>');
        $this->actingAs($user)->post(route('admin.pages.block.rally.add', [$page, $block]), ['base' => hash('sha256', $block->html), 'date' => 'A', 'subtitle' => 'B'])->assertSessionHasErrors('rally');
        $this->assertSame('<p>Hi</p>', $block->fresh()->html);
    }

    public function test_staff_may_and_teachers_may_not(): void
    {
        [$staff, $page, $block] = $this->rallyBlock(self::SMALL, 'hq_staff');
        $teacher = User::factory()->create(['email' => 'teacher@example.org', 'role' => 'teacher']);

        $this->actingAs($teacher)->delete(route('admin.pages.block.rally.delete', [$page, $block, 0]), ['base' => hash('sha256', $block->html)])->assertRedirect(route('login'));
        $this->actingAs($teacher)->post(route('admin.pages.block.rally.add', [$page, $block]), ['base' => hash('sha256', $block->html), 'date' => 'A', 'subtitle' => 'B'])->assertRedirect(route('login'));
        $this->assertSame(self::SMALL, $block->fresh()->html);

        $this->actingAs($staff)->delete(route('admin.pages.block.rally.delete', [$page, $block, 0]), ['base' => hash('sha256', $block->html)])->assertRedirect();
        $this->assertCount(2, RallyBoxes::boxes($block->fresh()->html));
    }

    public function test_the_public_site_gets_the_changed_boxes_from_the_admin(): void
    {
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        [$user, $page, $block] = $this->rallyBlock(self::SMALL);
        $this->actingAs($user)->post(route('admin.pages.block.rally.add', [$page, $block]), ['base' => hash('sha256', $block->html), 'date' => '9 Adar', 'subtitle' => 'Test box'])->assertRedirect();
        $this->actingAs($user)->delete(route('admin.pages.block.rally.delete', [$page, $block, 0]), ['base' => hash('sha256', $block->fresh()->html)])->assertRedirect();

        $served = $this->withToken('site-token')->withHeaders(['X-Resources-Email' => 'ada@example.org', 'X-Resources-Role' => 'Teacher'])->getJson('/api/content/pages/rally')->assertOk()->json('html');
        $this->assertStringContainsString('<b>9 Adar</b><span>Test box</span>', $served);
        $this->assertStringNotContainsString('Elul (month)', $served);
        $this->assertStringContainsString('<b>14 Kislev</b>', $served);
    }
}
