<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\Categories;
use App\Support\CurrentSite;
use App\Support\LibraryTopics;
use App\Support\PageSections;
use App\Support\Sichos;
use App\Support\SitePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Categories, Sichos entries, and new pages with sections. Existing pages stay as they were. */
class SiteStructureGrowthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        Storage::fake('public');
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
    }

    public function test_adding_and_removing_a_category_or_sicha_leaves_the_real_page_unchanged(): void
    {
        $date = $this->jsonPage('date')['date'];
        $added = Categories::add($date, 'Shabbos & meals', 'A line', 'cat_abc12345');
        $at = strpos($added, '<div class="catgrid">');
        $this->assertNotFalse($at);
        $this->assertSame(substr($date, 0, $at), substr($added, 0, $at));
        $this->assertSame('<b>Parsha</b>', $this->between($added, '<b>Parsha</b>', '<b>Parsha</b>'));
        $this->assertStringContainsString('<b>Shabbos &amp; meals</b><span>A line</span>', $added);
        $this->assertSame($date, Categories::remove($added, count(Categories::items($added)) - 1));

        $nested = Categories::childPage('cat_abc12345', 'Shabbos & meals', 'A line', 'date', 'Date', $date);
        $this->assertStringContainsString('data-back="date"', $nested);
        $this->assertStringContainsString('<h2>Shabbos &amp; meals</h2><p>A line</p>', $nested);
        $deeper = $nested;
        $parentKey = 'cat_abc12345';
        $parentName = 'Shabbos & meals';
        for ($i = 2; $i <= 4; $i++) {
            $key = 'cat_level'.$i.'xx';
            $deeper = Categories::add($deeper, 'Level '.$i, '', $key);
            $child = Categories::childPage($key, 'Level '.$i, '', $parentKey, $parentName, $deeper);
            $this->assertStringContainsString('data-go="'.$parentKey.'">', $child);
            $deeper = $child;
            $parentKey = $key;
            $parentName = 'Level '.$i;
        }
        $this->assertSame([], Categories::items($deeper));

        $sichos = $this->jsonPage('campaign')['hkT4'];
        $with = Sichos::add($sichos, 'Sicha on Vayishlach', 'A parsha', 'sicha_abc12345');
        $spot = strpos($with, '<div class="sichgrid">');
        $this->assertNotFalse($spot);
        $this->assertSame(substr($sichos, 0, $spot), substr($with, 0, $spot));
        $this->assertStringContainsString('data-go="i660orders"', $with);
        $this->assertStringContainsString('<b>Sicha on Vayishlach</b><span>A parsha</span>', $with);
        $this->assertSame($sichos, Sichos::remove($with, 0));
        $entry = Sichos::entryPage('sicha_abc12345', 'Sicha on Vayishlach', 'A parsha', $sichos);
        $this->assertStringContainsString('<div class="eyebrow">Hiskashrus · Sichos</div><h2>Sicha on Vayishlach</h2><p>A parsha</p>', $entry);
        $this->assertStringContainsString('data-back="hkT4"', $entry);
    }

    public function test_staff_add_nested_categories_with_files_and_the_old_topics_stay(): void
    {
        $admin = User::factory()->create(['email' => 'hq-cat@example.org', 'role' => 'hq_admin']);
        $staff = User::factory()->create(['email' => 'staff-cat@example.org', 'role' => 'hq_staff']);
        $this->putPages([
            'home' => $this->jsonPage('home')['home'],
            'date' => $this->jsonPage('date')['date'],
            'campaign' => $this->jsonPage('campaign')['campaign'],
        ]);

        $screen = $this->actingAs($staff)->get(route('admin.library'))->assertOk();
        $screen->assertSee('Add a category');
        $screen->assertSee('Parsha');
        $screen->assertSee('Hiskashrus');

        $date = PageBlock::where('block_key', 'date')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.library.categories.add'), [
            'base' => hash('sha256', $date->html), 'parent' => 'date', 'name' => '  ', 'description' => '',
        ])->assertSessionHasErrors('name');
        $this->assertSame($this->jsonPage('date')['date'], $date->fresh()->html);

        $this->actingAs($staff)->post(route('admin.library.categories.add'), [
            'base' => str_repeat('b', 64), 'parent' => 'date', 'name' => 'Shabbos meals', 'description' => 'Friday night',
        ])->assertSessionHasErrors('library');

        $this->actingAs($staff)->post(route('admin.library.categories.add'), [
            'base' => hash('sha256', $date->html), 'parent' => 'date', 'name' => 'Shabbos meals', 'description' => 'Friday night',
        ])->assertRedirect(route('admin.library'))->assertSessionHas('status', 'Category added.');

        $date->refresh();
        $cat = PageBlock::all()->first(fn ($b) => Categories::isStaffKey($b->block_key) && str_contains($b->html, 'Shabbos meals'));
        $this->assertNotNull($cat);
        $this->assertStringContainsString('<b>Parsha</b>', $date->html);
        $this->assertStringContainsString('data-go="'.$cat->block_key.'"', $date->html);
        $served = $this->person()->getJson('/api/content/pages/date')->assertOk()->json('html');
        $this->assertStringContainsString('<b>Shabbos meals</b>', $served);
        $this->assertStringContainsString('<b>Parsha</b>', $served);
        $this->person()->getJson('/api/content/pages/'.$cat->block_key)->assertOk()->assertJsonFragment([]);
        $catHtml = $this->person()->getJson('/api/content/pages/'.$cat->block_key)->json('html');
        $this->assertStringContainsString('<h2>Shabbos meals</h2><p>Friday night</p>', $catHtml);

        $this->actingAs($admin)->post(route('admin.library.categories.add'), [
            'base' => hash('sha256', $cat->html), 'parent' => $cat->block_key, 'name' => 'Desserts', 'description' => '',
        ])->assertSessionHas('status', 'Subcategory added.');
        $cat->refresh();
        $sub = PageBlock::all()->first(fn ($b) => str_contains($b->html, '<h2>Desserts</h2>'));
        $this->assertNotNull($sub);
        $this->actingAs($admin)->post(route('admin.library.categories.add'), [
            'base' => hash('sha256', $sub->html), 'parent' => $sub->block_key, 'name' => 'Cakes', 'description' => '',
        ])->assertSessionHas('status', 'Subcategory added.');
        $this->person()->getJson('/api/content/pages/'.$sub->fresh()->block_key)->assertOk();
        $cake = PageBlock::all()->first(fn ($b) => str_contains($b->html, '<h2>Cakes</h2>'));
        $this->person()->getJson('/api/content/pages/'.$cake->block_key)->assertOk();

        $this->actingAs($admin)->post(route('admin.library.categories.add'), [
            'base' => hash('sha256', $date->fresh()->html), 'parent' => 'not-a-topic', 'name' => 'Nope', 'description' => '',
        ])->assertSessionHasErrors('parent');

        $this->actingAs($admin)->post(route('admin.pages.block.files.store', [$cat->page, $cat]), [
            'file_type' => 'feature',
            'files' => [UploadedFile::fake()->create('shabbos-menu.pdf', 8, 'application/pdf')],
        ])->assertRedirect()->assertSessionHas('status', 'Uploaded 1 file(s).');
        $upload = Upload::where('page_block_id', $cat->id)->firstOrFail();
        $withFile = $this->person()->getJson('/api/content/pages/'.$cat->block_key)->assertOk()->json('html');
        $this->assertStringContainsString('?file='.$upload->id, $withFile);
        $this->assertStringContainsString('>shabbos-menu</span>', $withFile);
        $this->assertStringContainsString('data-pdf-preview=', $withFile);

        $this->actingAs($admin)->delete(route('admin.library.categories.remove'), [
            'base' => hash('sha256', $date->fresh()->html), 'parent' => 'date', 'index' => count(Categories::items($date->fresh()->html)) - 1,
        ])->assertSessionHas('status', 'Category removed.');
        $this->assertSame($this->jsonPage('date')['date'], $date->fresh()->html);
        $this->assertNotNull($cat->fresh());
        $this->person()->getJson('/api/content/pages/'.$cat->block_key)->assertNotFound();
        $this->person()->getJson('/api/content/pages/'.$cake->block_key)->assertNotFound();
        $this->assertStringContainsString('<b>Parsha</b>', $this->person()->getJson('/api/content/pages/date')->assertOk()->json('html'));

        $datePage = Page::where('slug', 'date')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.pages.block.undo', [$datePage, $date]))->assertRedirect();
        $this->person()->getJson('/api/content/pages/'.$cat->block_key)->assertOk();
        $this->person()->getJson('/api/content/pages/'.$cake->block_key)->assertOk();
    }

    public function test_staff_add_and_remove_sichos_entries_with_their_own_files(): void
    {
        $admin = User::factory()->create(['email' => 'hq-sicha@example.org', 'role' => 'hq_admin']);
        $staff = User::factory()->create(['email' => 'staff-sicha@example.org', 'role' => 'hq_staff']);
        $original = $this->jsonPage('campaign')['hkT4'];
        $this->putPages([
            'home' => $this->jsonPage('home')['home'],
            'campaign' => $this->jsonPage('campaign')['campaign'],
            'hkT4' => $original,
        ]);

        $screen = $this->actingAs($staff)->get(route('admin.library'))->assertOk();
        $screen->assertSee('Sichos')->assertSee('Add sicha');

        $page = PageBlock::where('block_key', 'hkT4')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.library.sichos.add'), [
            'base' => hash('sha256', $page->html), 'name' => '   ', 'description' => '',
        ])->assertSessionHasErrors('name');
        $this->assertSame($original, $page->fresh()->html);

        $this->actingAs($staff)->post(route('admin.library.sichos.add'), [
            'base' => hash('sha256', $page->html), 'name' => 'Sicha on Vayishlach', 'description' => 'A parsha',
        ])->assertSessionHas('status', 'Sicha added.');
        $page->refresh();
        $this->assertStringContainsString('data-go="i660orders"', $page->html);
        $entry = PageBlock::all()->first(fn ($b) => Sichos::isStaffKey($b->block_key));
        $this->assertNotNull($entry);
        $list = $this->person()->getJson('/api/content/pages/hkT4')->assertOk()->json('html');
        $this->assertStringContainsString('<b>Sicha on Vayishlach</b>', $list);
        $this->assertStringContainsString('data-go="i660orders"', $list);
        $one = $this->person()->getJson('/api/content/pages/'.$entry->block_key)->assertOk()->json('html');
        $this->assertStringContainsString('<h2>Sicha on Vayishlach</h2><p>A parsha</p>', $one);
        $this->assertStringContainsString('Hiskashrus · Sichos', $one);

        $found = $this->person()->getJson('/api/content/search?q=Vayishlach')->assertOk()->json('results');
        $this->assertContains($entry->block_key, array_column($found, 'g'));

        $this->actingAs($admin)->post(route('admin.pages.block.files.store', [$entry->page, $entry]), [
            'file_type' => 'feature',
            'files' => [UploadedFile::fake()->create('vayishlach-sicha.pdf', 8, 'application/pdf')],
        ])->assertSessionHas('status', 'Uploaded 1 file(s).');
        $upload = Upload::where('page_block_id', $entry->id)->firstOrFail();
        $this->assertStringContainsString('?file='.$upload->id, $this->person()->getJson('/api/content/pages/'.$entry->block_key)->json('html'));

        $this->actingAs($admin)->from(route('admin.library'))->delete(route('admin.library.sichos.remove'), [
            'base' => hash('sha256', $page->fresh()->html), 'index' => 0,
        ])->assertSessionHas('status', 'Sicha removed.');
        $this->assertSame($original, $page->fresh()->html);
        $this->assertNotNull($entry->fresh());
        $this->person()->getJson('/api/content/pages/'.$entry->block_key)->assertNotFound();
        $this->assertStringContainsString('data-go="i660orders"', $this->person()->getJson('/api/content/pages/hkT4')->json('html'));
        $gone = $this->person()->getJson('/api/content/search?q=Vayishlach')->assertOk()->json('results');
        $this->assertNotContains($entry->block_key, array_column($gone, 'g'));
    }

    public function test_staff_create_a_page_add_sections_and_remove_the_page(): void
    {
        $admin = User::factory()->create(['email' => 'hq-page@example.org', 'role' => 'hq_admin']);
        $staff = User::factory()->create(['email' => 'staff-page@example.org', 'role' => 'hq_staff']);
        $homeHtml = $this->jsonPage('home')['home'];
        $this->putPages(['home' => $homeHtml, 'date' => $this->jsonPage('date')['date']]);

        $this->actingAs($staff)->get(route('admin.pages'))->assertOk()->assertSee('Add page');
        $this->actingAs($admin)->post(route('admin.pages.store'), ['name' => '  ', 'description' => ''])->assertSessionHasErrors('name');
        $this->assertSame($homeHtml, PageBlock::where('block_key', 'home')->firstOrFail()->html);

        $this->actingAs($staff)->post(route('admin.pages.store'), [
            'name' => 'Farbrengens', 'description' => 'For the week',
        ])->assertRedirect();
        $page = Page::where('slug', 'like', 'page_%')->firstOrFail();
        $block = PageBlock::where('block_key', $page->slug)->firstOrFail();
        $this->assertTrue(SitePages::is($page->slug));
        $home = PageBlock::where('block_key', 'home')->firstOrFail();
        $this->assertStringContainsString('<h3>Farbrengens</h3>', $home->html);
        $this->assertStringContainsString('<h3>Date</h3>', $home->html);
        $this->assertSame(array_column(LibraryTopics::topics($homeHtml), 'name'), array_slice(array_column(LibraryTopics::topics($home->html), 'name'), 0, 6));
        $public = $this->person()->getJson('/api/content/pages/'.$page->slug)->assertOk()->json('html');
        $this->assertStringContainsString('<h2>Farbrengens</h2><p>For the week</p>', $public);

        $editor = $this->actingAs($admin)->get(route('admin.pages.block', [$page, $block]))->assertOk();
        $editor->assertSee('Add box')->assertDontSee('name="kind"', false)->assertSee('Files');

        $this->actingAs($admin)->post(route('admin.pages.block.sections.add', [$page, $block]), [
            'base' => hash('sha256', $block->html), 'kind' => 'text', 'title' => 'This week', 'body' => 'Bring a story',
        ])->assertSessionHas('status', 'Section added.');
        $block->refresh();
        $this->actingAs($admin)->post(route('admin.pages.block.sections.add', [$page, $block]), [
            'base' => hash('sha256', $block->html), 'kind' => 'files', 'title' => 'Handouts', 'body' => '',
        ])->assertSessionHas('status', 'Section added.');
        $block->refresh();
        $this->actingAs($admin)->post(route('admin.pages.block.sections.add', [$page, $block]), [
            'base' => hash('sha256', $block->html), 'kind' => 'cards', 'title' => 'By grade', 'body' => 'Pick one',
        ])->assertSessionHas('status', 'Section added.');
        $block->refresh();
        $this->actingAs($admin)->post(route('admin.pages.block.sections.add', [$page, $block]), [
            'base' => hash('sha256', $block->html), 'kind' => 'cards', 'title' => 'Another grid', 'body' => '',
        ])->assertSessionHasErrors('sections');

        $sections = PageSections::list($block->html);
        $this->assertSame(['text', 'files', 'cards'], array_column($sections, 'kind'));
        $this->actingAs($admin)->post(route('admin.pages.block.categories.add', [$page, $block]), [
            'base' => hash('sha256', $block->html), 'name' => 'Grade 3', 'description' => 'A group',
        ])->assertSessionHas('status', 'Category added.');
        $block->refresh();
        $grade = PageBlock::all()->first(fn ($b) => str_contains($b->html, '<h2>Grade 3</h2>'));
        $this->assertNotNull($grade);

        $this->actingAs($admin)->post(route('admin.pages.block.files.store', [$page, $block]), [
            'file_type' => 'feature',
            'files' => [UploadedFile::fake()->create('farbrengen-notes.pdf', 4, 'application/pdf')],
        ])->assertSessionHas('status', 'Uploaded 1 file(s).');

        $shown = $this->person()->getJson('/api/content/pages/'.$page->slug)->assertOk()->json('html');
        $this->assertStringContainsString('<h2>This week</h2><p>Bring a story</p>', $shown);
        $this->assertStringContainsString('<h2>Handouts</h2>', $shown);
        $this->assertStringContainsString('<h2>By grade</h2>', $shown);
        $this->assertStringContainsString('<b>Grade 3</b>', $shown);
        $this->assertStringContainsString('>farbrengen-notes</span>', $shown);
        $this->assertStringContainsString('data-pdf-preview=', $shown);
        $this->assertStringContainsString('<h3>Date</h3>', $this->person()->getJson('/api/content/pages/home')->json('html'));
        $this->person()->getJson('/api/content/pages/'.$grade->block_key)->assertOk();

        $text = $sections[0];
        $beforeText = $block->html;
        $this->actingAs($admin)->delete(route('admin.pages.block.sections.remove', [$page, $block, $text['id']]), [
            'base' => hash('sha256', $block->html),
        ])->assertSessionHas('status', 'Section removed.');
        $block->refresh();
        $this->assertStringNotContainsString('Bring a story', $block->html);
        $this->assertStringContainsString('<h2>Handouts</h2>', $block->html);
        $this->assertStringContainsString('<b>Grade 3</b>', $block->html);
        $this->actingAs($admin)->post(route('admin.pages.block.undo', [$page, $block]))->assertRedirect();
        $this->assertSame($beforeText, $block->fresh()->html);

        $datePage = Page::where('slug', 'date')->firstOrFail();
        $this->actingAs($admin)->delete(route('admin.pages.destroy', $datePage))->assertSessionHasErrors('page');
        $this->assertNotNull($datePage->fresh());

        $this->actingAs($staff)->delete(route('admin.pages.destroy', $page))->assertRedirect(route('admin.pages'))->assertSessionHas('status', 'Page removed.');
        $this->assertNull(Page::where('slug', $page->slug)->first());
        $this->assertNull(PageBlock::where('block_key', $block->block_key)->first());
        $this->assertStringNotContainsString('Farbrengens', PageBlock::where('block_key', 'home')->firstOrFail()->html);
        $this->assertStringContainsString('<h3>Date</h3>', PageBlock::where('block_key', 'home')->firstOrFail()->html);
        $this->person()->getJson('/api/content/pages/'.$page->slug)->assertNotFound();
        $this->person()->getJson('/api/content/pages/'.$grade->block_key)->assertNotFound();
        $this->assertSame($this->jsonPage('date')['date'], PageBlock::where('block_key', 'date')->firstOrFail()->html);
    }

    public function test_a_teacher_cannot_change_categories_sichos_or_pages(): void
    {
        $teacher = User::factory()->create(['email' => 'teacher-structure@example.org', 'role' => 'teacher']);
        $this->actingAs($teacher)->get(route('admin.library'))->assertRedirect(route('login'));
        $this->assertGuest();
        $teacher = User::factory()->create(['email' => 'teacher-structure2@example.org', 'role' => 'teacher']);
        $this->actingAs($teacher)->post(route('admin.pages.store'), ['name' => 'Nope', 'description' => ''])->assertRedirect(route('login'));
        $this->assertNull(Page::where('slug', 'like', 'page_%')->first());
    }

    private function between(string $html, string $needle, string $same): string
    {
        $this->assertStringContainsString($needle, $html);

        return $same;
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
            $slug = match (true) {
                $key === 'home' => 'home',
                $key === 'date' => 'date',
                default => 'campaign',
            };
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
}
