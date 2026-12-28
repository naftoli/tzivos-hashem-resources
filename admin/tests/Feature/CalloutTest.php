<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\User;
use App\Support\Boxes;
use App\Support\Callout;
use App\Support\Campaigns;
use App\Support\CurrentSite;
use App\Support\HtmlLayout;
use App\Support\HtmlText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The yellow highlight box under the title of a Campaign page. */
class CalloutTest extends TestCase
{
    use RefreshDatabase;

    private const NOTE = '<div class="note" data-callout><b>Heads up</b>Line one<br>Line &lt;two&gt; &amp; more</div>';

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        Storage::fake('public');
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
    }

    public function test_every_campaign_page_can_have_the_box_and_removing_it_leaves_the_page_as_it_was(): void
    {
        $pages = $this->jsonPage('campaign');
        $printed = [];
        foreach ($pages as $key => $html) {
            $this->assertTrue(Callout::canAdd($html), $key);
            if (Callout::read($html) !== null) {
                $printed[] = $key;

                continue;
            }
            $with = Callout::set($html, ' Heads  up ', "Line one\r\nLine <two> & more");
            $this->assertSame(['heading' => 'Heads up', 'body' => "Line one\nLine <two> & more"], Callout::read($with), $key);
            $this->assertMatchesRegularExpression(
                '/<h[12][^>]*>(?:(?!<h[12]|class="(?:note|pagerow|prose|cards|subgrid|mvtabs|imgbtns)").)*'.preg_quote(self::NOTE, '/').'/s',
                $with,
                $key.' has the box right under the title',
            );
            $this->assertSame(HtmlLayout::tree($html)[1], HtmlLayout::tree($with)[1], $key);
            $this->assertSame($html, Callout::remove($with), $key);
        }
        $this->assertSame(['cBiurTefillah', 'cVeholachta'], $printed);
    }

    public function test_the_box_goes_under_the_line_below_the_title(): void
    {
        $pages = $this->jsonPage('campaign');
        $this->assertStringContainsString(
            '<h2>Mivtzoim</h2><p>Going out to do the Rebbe’s mitzvah campaigns on others.</p></div>'.self::NOTE,
            Callout::set($pages['cMivtzoim'], 'Heads up', "Line one\nLine <two> & more"),
        );
        $this->assertStringContainsString(
            '<span class="chip">Yoma Depagra · Didan Notzach</span></div></div>'.self::NOTE.'<div class="prose"',
            Callout::set($pages['fYDStories'], 'Heads up', "Line one\nLine <two> & more"),
        );
        $child = Campaigns::childPage('camp_abc12345', 'New one', '', 'campaign', 'Campaign', $pages['campaign']);
        $this->assertStringContainsString(
            '<h2>New one</h2></div><div class="note" data-callout>Only words</div><div class="subgrid"></div>',
            Callout::set($child, '', 'Only words'),
        );
    }

    public function test_biur_tefillah_edits_the_box_it_already_has(): void
    {
        [$user, $page, $block] = $this->stored('cBiurTefillah');
        $before = $block->html;

        $screen = $this->actingAs($user)->get(route('admin.pages.block', [$page, $block]))->assertOk();
        $screen->assertSee('id="calloutBox"', false)
            ->assertSee('value="The tefillah curriculum"', false)
            ->assertSee('Siddur Tehillas Hashem with a youthful explanatory translation')
            ->assertSee('Save highlight box')
            ->assertDontSee('+ Add a highlight box');

        // Saving it as it is changes nothing
        $now = Callout::read($before);
        $this->save($user, $page, $block, $now['heading'], $now['body'])->assertSessionHas('status', 'No changes to save.');
        $this->assertSame($before, $block->fresh()->html);

        $this->save($user, $page, $block, $now['heading'], 'One book per grade.')->assertSessionHas('status', 'Highlight box saved.');
        $html = $block->fresh()->html;
        $this->assertStringContainsString('</p></div><div class="note" data-callout><b>The tefillah curriculum</b>One book per grade.</div><div class="btgrid">', $html);
        $this->assertSame(substr_count($before, 'class="note"'), substr_count($html, 'class="note"'));

        $this->remove($user, $page, $block)->assertSessionHas('status', 'Highlight box removed.');
        $html = $block->fresh()->html;
        $this->assertNull(Callout::read($html));
        $this->assertStringContainsString('</p></div><div class="btgrid">', $html);
        $this->assertStringContainsString('PDF links open once the files are hosted alongside the site.', $html);
        $this->remove($user, $page, $block)->assertSessionHasErrors('callout');

        $this->actingAs($user)->post(route('admin.pages.block.undo', [$page, $block]));
        $this->actingAs($user)->post(route('admin.pages.block.undo', [$page, $block]));
        $this->assertSame($before, $block->fresh()->html);
    }

    public function test_staff_add_change_and_remove_it_and_the_site_shows_it(): void
    {
        [$user, $page, $block] = $this->stored('cMivtzoim', 'hq_staff');
        $before = $block->html;
        $this->assertStringNotContainsString('class="note"', $this->served('cMivtzoim'));
        $this->actingAs($user)->get(route('admin.pages.block', [$page, $block]))->assertOk()->assertSee('+ Add a highlight box');

        $this->save($user, $page, $block, 'Heads up', "Line one\r\nLine <two> & more")->assertSessionHas('status', 'Highlight box added.');
        $this->assertStringContainsString('</p></div>'.self::NOTE, $this->served('cMivtzoim'));

        $this->save($user, $page, $block, '', 'Just words')->assertSessionHas('status', 'Highlight box saved.');
        $served = $this->served('cMivtzoim');
        $this->assertStringContainsString('<div class="note" data-callout>Just words</div>', $served);
        $this->assertSame(1, substr_count($served, 'class="note"'));

        $this->remove($user, $page, $block)->assertSessionHas('status', 'Highlight box removed.');
        $this->assertSame($before, $block->fresh()->html);
        $this->assertStringNotContainsString('class="note"', $this->served('cMivtzoim'));
    }

    public function test_empty_long_or_stale_words_are_refused(): void
    {
        [$user, $page, $block] = $this->stored('cMivtzoim');
        $before = $block->html;
        $this->save($user, $page, $block, 'Heading only', "  \r\n ")->assertSessionHasErrors('callout_body');
        $this->save($user, $page, $block, '', str_repeat('a', Callout::MAX_BODY + 1))->assertSessionHasErrors('callout_body');
        $this->save($user, $page, $block, str_repeat('a', Callout::MAX_HEADING + 1), 'Words')->assertSessionHasErrors('callout_heading');
        $this->save($user, $page, $block, '', 'Words', str_repeat('b', 64))->assertSessionHasErrors('callout');
        $this->assertSame($before, $block->fresh()->html);

        $longest = str_repeat("aaa\r\n", Callout::MAX_BODY / 4 - 1).'aaaa';
        $this->save($user, $page, $block, '', $longest)->assertSessionHas('status', 'Highlight box added.');
    }

    public function test_only_people_who_edit_pages_and_only_campaign_pages(): void
    {
        [, $page, $block] = $this->stored('cMivtzoim');
        $teacher = User::factory()->create(['email' => 'teacher-callout@example.org', 'role' => 'teacher']);
        $before = $block->html;
        $this->save($teacher, $page, $block, '', 'Words');
        $this->assertSame($before, $block->fresh()->html);

        [$user, $date, $dateBlock] = $this->stored('date', 'hq_admin', 'date');
        $this->actingAs($user)->get(route('admin.pages.block', [$date, $dateBlock]))->assertOk()->assertDontSee('id="calloutBox"', false);
        $this->save($user, $date, $dateBlock, '', 'Words')->assertNotFound();
        $this->remove($user, $date, $dateBlock)->assertNotFound();
    }

    public function test_clearing_its_words_in_the_preview_leaves_no_empty_box(): void
    {
        [$user, $page, $block] = $this->stored('cMivtzoim');
        $before = $block->html;
        $this->save($user, $page, $block, 'Heads up', 'Some words');
        $this->type($user, $page, $block, ['Heads up' => '']);
        $this->assertStringContainsString('<div class="note" data-callout>Some words</div>', $block->fresh()->html);
        $this->type($user, $page, $block, ['Some words' => ' ']);
        $this->assertSame($before, $block->fresh()->html);
    }

    public function test_a_moved_box_is_still_the_same_box(): void
    {
        $html = Callout::set($this->jsonPage('campaign')['cYomaDepagra'], '', 'Words');
        $note = '<div class="note" data-callout>Words</div>';
        $moved = str_replace('</div></div></section>', $note.'</div></div></section>', str_replace($note, '', $html));
        $this->assertSame('Words', Callout::read($moved)['body']);
        $this->assertSame(1, substr_count(Callout::set($moved, '', 'New words'), 'class="note"'));

        // Pushed a few pixels with Move freely: the place it was given stays
        $pushed = str_replace('data-callout>', 'data-callout style="translate:4px 6px">', $html);
        $this->assertStringContainsString('<div class="note" data-callout style="translate:4px 6px">New words</div>', Callout::set($pushed, '', 'New words'));
    }

    public function test_a_link_in_the_words_stays_when_only_the_heading_changes(): void
    {
        $html = str_replace('Siddur Tehillas Hashem with', '<a href="https://example.org">Siddur</a> with', $this->jsonPage('campaign')['cBiurTefillah']);
        $this->assertStringContainsString('<b>New</b><a href="https://example.org">Siddur</a> with', Callout::set($html, 'New', Callout::read($html)['body']));
    }

    public function test_a_box_page_keeps_its_name_when_it_has_a_highlight_box(): void
    {
        $page = Boxes::pageHtml('box_abc12345', 'Box', 'Inside', 'A line', 'cYomTov', 'Yom Tov', $this->jsonPage('campaign')['cYomTov']);
        $with = Callout::set($page, 'Heads up', 'Words');
        $this->assertSame(['above' => 'Box', 'name' => 'Inside', 'under' => 'A line'], Boxes::heading($with));
        $this->assertSame($page, Callout::remove($with));
    }

    /** @return array{0:User, 1:Page, 2:PageBlock} */
    private function stored(string $key, string $role = 'hq_admin', string $slug = 'campaign'): array
    {
        $site = Site::where('slug', 'resources')->firstOrFail();
        $page = Page::create([
            'site_id' => $site->id, 'slug' => $slug, 'position' => 0,
            'source_json' => '{}', 'source_sha256' => hash('sha256', '{}'),
        ]);
        $block = PageBlock::create([
            'site_id' => $site->id, 'page_id' => $page->id, 'block_key' => $key,
            'position' => 0, 'html' => $this->jsonPage($slug)[$key],
        ]);

        return [User::factory()->create(['role' => $role]), $page, $block];
    }

    private function save(User $user, Page $page, PageBlock $block, string $heading, string $body, ?string $base = null)
    {
        return $this->actingAs($user)->put(route('admin.pages.block.callout.save', [$page, $block]), [
            'base' => $base ?? hash('sha256', $block->fresh()->html), 'callout_heading' => $heading, 'callout_body' => $body,
        ]);
    }

    private function remove(User $user, Page $page, PageBlock $block)
    {
        return $this->actingAs($user)->delete(route('admin.pages.block.callout.remove', [$page, $block]), [
            'base' => hash('sha256', $block->fresh()->html),
        ]);
    }

    /** Type over words in the preview and press Save. @param array<string, string> $words */
    private function type(User $user, Page $page, PageBlock $block, array $words): void
    {
        $html = $block->fresh()->html;
        $changes = [];
        foreach (array_column(HtmlText::segments($html), 'text') as $i => $text) {
            if (isset($words[$text])) {
                $changes[$i] = $words[$text];
            }
        }
        $this->assertCount(count($words), $changes);
        $this->actingAs($user)->put(route('admin.pages.block.text', [$page, $block]), [
            'base' => hash('sha256', $html), 'changes' => json_encode($changes), 'order' => '{}', 'nudges' => '{}',
        ])->assertSessionHasNoErrors();
    }

    private function served(string $key): string
    {
        return $this->withToken('site-token')->withHeaders([
            'X-Resources-Email' => 'ada@example.org',
            'X-Resources-Role' => 'Teacher',
        ])->getJson('/api/content/pages/'.$key)->assertOk()->json('html');
    }

    /** @return array<string, string> */
    private function jsonPage(string $slug): array
    {
        return json_decode(file_get_contents(base_path('../src/data/pages/'.$slug.'.json')), true, 512, JSON_THROW_ON_ERROR);
    }
}
