<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\Boxes;
use App\Support\CurrentSite;
use App\Support\HtmlText;
use App\Support\UploadFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Custom boxes on the card grid: create, edit, nest, delete, attach files, and serve them. */
class BoxesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        Storage::fake('public');
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
    }

    public function test_the_editor_offers_add_box_in_place_of_the_sections_bar(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        [$page, $home] = $this->home();
        $screen = $this->actingAs($admin)->get(route('admin.pages.block', [$page, $home]))->assertOk();
        $screen->assertSee('Add box')->assertSee('data-add-box', false);
        $screen->assertDontSee('>Add section<', false);
        $screen->assertDontSee('name="kind"', false);
        $screen->assertSee('Daily Chitas');
        $screen->assertSee('Browse by when');
    }

    public function test_staff_add_edit_recolor_reorder_and_delete_a_box_without_touching_builtin_cards(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        [$page, $home] = $this->home();
        $original = $home->html;

        $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $home]), [
            'base' => hash('sha256', $home->html),
        ])->assertRedirect()->assertSessionHas('status', 'Box added.');

        $home->refresh();
        $kept = substr($original, 0, strrpos($original, '</button>') + strlen('</button>'));
        $this->assertSame($kept, substr($home->html, 0, strlen($kept)));
        $this->assertStringContainsString('<h3>New box</h3>', $home->html);
        $this->assertStringContainsString('<div class="sub">Box</div>', $home->html);
        $this->assertStringContainsString('<p>Add a line</p>', $home->html);
        $box = PageBlock::query()->where('block_key', 'like', 'box_%')->firstOrFail();
        $this->assertStringContainsString('<h2>New box</h2><p>Add a line</p>', $box->html);
        $this->assertStringContainsString('<div class="tiles" data-boxes></div>', $box->html);

        $servedHome = $this->person()->getJson('/api/content/pages/home')->assertOk()->json('html');
        $this->assertStringContainsString('<h3>New box</h3>', $servedHome);
        $this->assertStringContainsString('<h3>Daily Chitas</h3>', $servedHome);
        $this->assertStringContainsString('<h3>Date</h3>', $servedHome);
        $servedBox = $this->person()->getJson('/api/content/pages/'.$box->block_key)->assertOk()->json('html');
        $this->assertStringContainsString('<h2>New box</h2>', $servedBox);
        $this->assertStringContainsString('data-back="home"', $servedBox);

        $changes = [];
        foreach (HtmlText::segments($home->html) as $i => $seg) {
            $changes[(string) $i] = match ($seg['text']) {
                'Box' => 'Gatherings',
                'New box' => 'Shabbatons',
                'Add a line' => 'For the week',
                default => null,
            };
            if ($changes[(string) $i] === null) {
                unset($changes[(string) $i]);
            }
        }
        $this->assertCount(3, $changes);
        $this->actingAs($admin)->put(route('admin.pages.block.text', [$page, $home]), [
            'base' => hash('sha256', $home->html),
            'changes' => json_encode($changes),
        ])->assertRedirect()->assertSessionHas('status', 'Saved.');
        $home->refresh();
        $box->refresh();
        $this->assertStringContainsString('<div class="sub">Gatherings</div><h3>Shabbatons</h3><p>For the week</p>', $home->html);
        $this->assertStringContainsString('<div class="eyebrow">Gatherings</div><h2>Shabbatons</h2><p>For the week</p>', $box->html);
        $this->assertStringContainsString('<h3>Date</h3>', $this->person()->getJson('/api/content/pages/home')->json('html'));
        $this->assertStringContainsString('<h2>Shabbatons</h2>', $this->person()->getJson('/api/content/pages/'.$box->block_key)->json('html'));

        $this->actingAs($admin)->post(route('admin.pages.block.boxes.update', [$page, $home, $box->block_key]), [
            'base' => hash('sha256', $home->html), 'color' => 'gold',
        ])->assertSessionHas('status', 'Box updated.');
        $home->refresh();
        $this->assertStringContainsString('data-box="'.$box->block_key.'" style="--c:var(--gold)"', $home->html);
        $this->assertStringContainsString('data-go="date" style="--c:var(--navy)"', $home->html);

        $this->actingAs($admin)->post(route('admin.pages.block.boxes.update', [$page, $home, $box->block_key]), [
            'base' => hash('sha256', $home->html), 'move' => 'earlier',
        ])->assertSessionHas('status', 'Box updated.');
        $home->refresh();
        $this->assertLessThan(strpos($home->html, '<h3>Daily Chitas</h3>'), strpos($home->html, '<h3>Shabbatons</h3>'));

        $editor = $this->actingAs($admin)->get(route('admin.pages.block', [$page, $home]))->assertOk();
        $editorHtml = $editor->getContent();
        $this->assertTrue(
            str_contains($editorHtml, '/admin/pages/'.$page->slug.'/blocks/'.$box->id)
            || str_contains($editorHtml, '\/admin\/pages\/'.$page->slug.'\/blocks\/'.$box->id),
            'The editor did not link this box to its own page.'
        );
        $inside = $this->actingAs($admin)->get(route('admin.pages.block', [$page, $box]))->assertOk();
        $inside->assertSee('Inside this box')->assertSee('Home')->assertSee('Add box');

        $beforeDelete = $home->html;
        $this->actingAs($admin)->delete(route('admin.pages.block.boxes.delete', [$page, $home, $box->block_key]), [
            'base' => hash('sha256', $home->html),
        ])->assertSessionHas('status', 'Box removed.');
        $home->refresh();
        $this->assertStringNotContainsString('Shabbatons', $home->html);
        $this->assertStringContainsString('<h3>Date</h3>', $home->html);
        $this->assertStringContainsString('<h3>Daily Chitas</h3>', $home->html);
        $this->person()->getJson('/api/content/pages/'.$box->block_key)->assertNotFound();
        $this->assertNotNull($box->fresh());

        $this->actingAs($admin)->post(route('admin.pages.block.undo', [$page, $home]))->assertRedirect();
        $this->assertSame($beforeDelete, $home->fresh()->html);
        $this->person()->getJson('/api/content/pages/'.$box->block_key)->assertOk();

        $this->actingAs($admin)->delete(route('admin.pages.block.boxes.delete', [$page, $home, 'box_missing1']), [
            'base' => hash('sha256', $home->fresh()->html),
        ])->assertSessionHasErrors('boxes');
        $this->assertStringContainsString('<h3>Date</h3>', $home->fresh()->html);
    }

    public function test_boxes_nest_with_breadcrumbs_notes_and_files_that_carry_custom_text(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        [$page, $home] = $this->home();
        $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $home]), [
            'base' => hash('sha256', $home->html),
        ])->assertSessionHas('status', 'Box added.');
        $parent = PageBlock::query()->where('block_key', 'like', 'box_%')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $parent]), [
            'base' => hash('sha256', $parent->html),
        ])->assertSessionHas('status', 'Box added.');
        $parent->refresh();
        $child = PageBlock::query()->where('block_key', 'like', 'box_%')->where('id', '!=', $parent->id)->firstOrFail();
        $this->assertStringContainsString('data-box="'.$child->block_key.'"', $parent->html);
        $childHtml = $this->person()->getJson('/api/content/pages/'.$child->block_key)->assertOk()->json('html');
        $this->assertStringContainsString('data-back="'.$parent->block_key.'"', $childHtml);
        $this->assertStringContainsString('>New box</button>', $childHtml);

        $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $child]), [
            'base' => hash('sha256', $child->html),
        ])->assertSessionHas('status', 'Box added.');
        $grand = PageBlock::query()->where('block_key', 'like', 'box_%')->whereNotIn('id', [$parent->id, $child->id])->firstOrFail();
        $grandHtml = $this->person()->getJson('/api/content/pages/'.$grand->block_key)->assertOk()->json('html');
        $this->assertStringContainsString('data-go="'.$child->block_key.'"', $grandHtml);

        $screen = $this->actingAs($admin)->get(route('admin.pages.block', [$page, $grand]))->assertOk();
        $screen->assertSee('Home')->assertSee('New box');

        $this->actingAs($admin)->post(route('admin.pages.block.boxes.notes', [$page, $parent]), [
            'base' => hash('sha256', $parent->fresh()->html), 'notes' => 'Bring a story',
        ])->assertSessionHas('status', 'Notes saved.');
        $this->assertStringContainsString('<p class="boxnote">Bring a story</p>', $this->person()->getJson('/api/content/pages/'.$parent->block_key)->json('html'));

        $this->actingAs($admin)->post(route('admin.pages.block.boxes.files.add', [$page, $parent]), [
            'base' => hash('sha256', $parent->fresh()->html),
            'title' => 'Handout',
            'description' => 'For the table',
            'file' => UploadedFile::fake()->create('shabbos-menu.pdf', 8, 'application/pdf'),
            'file_type' => 'feature',
            'perm' => ['teacher' => ['on' => '1']],
        ])->assertSessionHas('status', 'File added.');
        $upload = Upload::query()->where('page_block_id', $parent->id)->firstOrFail();
        $withFile = $this->person()->getJson('/api/content/pages/'.$parent->block_key)->assertOk()->json('html');
        $this->assertStringContainsString('<b>Handout</b><span>For the table</span>', $withFile);
        $this->assertStringContainsString('/resources/siteApi.php?file='.$upload->id, $withFile);
        $this->assertStringContainsString('Bring a story', $withFile);

        $other = Upload::create([
            'site_id' => $parent->site_id,
            'original_name' => 'already.pdf',
            'stored_path' => 'uploads/already.pdf',
            'size' => 10,
            'mime_type' => 'application/pdf',
            'page_key' => 'home',
            'approval_status' => Upload::APPROVAL_APPROVED,
            'uploaded_by' => $admin->id,
        ]);
        $other->permissions()->createMany(UploadFiles::everyone());
        $this->actingAs($admin)->post(route('admin.pages.block.boxes.files.add', [$page, $parent]), [
            'base' => hash('sha256', $parent->fresh()->html),
            'title' => 'Older sheet',
            'description' => 'From last year',
            'upload' => $other->id,
        ])->assertSessionHas('status', 'File added.');
        $both = $this->person()->getJson('/api/content/pages/'.$parent->fresh()->block_key)->json('html');
        $this->assertStringContainsString('<b>Older sheet</b><span>From last year</span>', $both);
        $this->assertStringContainsString('?file='.$other->id, $both);
        $this->assertStringContainsString('?file='.$upload->id, $both);

        $changes = [];
        foreach (HtmlText::segments($parent->fresh()->html) as $i => $seg) {
            if ($seg['text'] === 'Handout') {
                $changes[(string) $i] = 'Menu';
            }
            if ($seg['text'] === 'For the table') {
                $changes[(string) $i] = 'Print it';
            }
        }
        $this->assertCount(2, $changes);
        $this->actingAs($admin)->put(route('admin.pages.block.text', [$page, $parent]), [
            'base' => hash('sha256', $parent->fresh()->html),
            'changes' => json_encode($changes),
        ])->assertSessionHas('status', 'Saved.');
        $edited = $this->person()->getJson('/api/content/pages/'.$parent->fresh()->block_key)->json('html');
        $this->assertStringContainsString('<b>Menu</b><span>Print it</span>', $edited);

        $hidden = Upload::create([
            'site_id' => $parent->site_id,
            'original_name' => 'secret.pdf',
            'stored_path' => 'uploads/secret.pdf',
            'size' => 10,
            'mime_type' => 'application/pdf',
            'page_key' => $parent->block_key,
            'page_block_id' => $parent->id,
            'approval_status' => Upload::APPROVAL_APPROVED,
            'uploaded_by' => $admin->id,
        ]);
        $hidden->permissions()->create(['role' => 'hq_admin', 'mode' => 'always']);
        $parent->refresh();
        $parent->update(['html' => Boxes::addFile($parent->html, $hidden->id, 'Secret', 'Not for soldiers', '/resources/siteApi.php?file='.$hidden->id)]);
        $public = $this->person()->getJson('/api/content/pages/'.$parent->block_key)->json('html');
        $this->assertStringNotContainsString('Secret', $public);
        $this->assertStringNotContainsString('file='.$hidden->id, $public);
        $this->assertStringContainsString('<b>Menu</b>', $public);

        $this->actingAs($admin)->delete(route('admin.pages.block.boxes.files.remove', [$page, $parent, $upload->id]), [
            'base' => hash('sha256', $parent->fresh()->html),
        ])->assertSessionHas('status', 'File removed.');
        $gone = $this->person()->getJson('/api/content/pages/'.$parent->fresh()->block_key)->json('html');
        $this->assertStringNotContainsString('file='.$upload->id, $gone);
        $this->assertStringContainsString('Older sheet', $gone);

        $this->actingAs($admin)->delete(route('admin.pages.block.boxes.delete', [$page, $home, $parent->block_key]), [
            'base' => hash('sha256', $home->fresh()->html),
        ])->assertSessionHas('status', 'Box removed.');
        $this->person()->getJson('/api/content/pages/'.$parent->block_key)->assertNotFound();
        $this->person()->getJson('/api/content/pages/'.$child->block_key)->assertNotFound();
        $this->person()->getJson('/api/content/pages/'.$grand->block_key)->assertNotFound();
        $this->assertStringContainsString('<h3>Daily Chitas</h3>', $this->person()->getJson('/api/content/pages/home')->json('html'));
    }

    public function test_an_existing_section_stays_editable_and_a_teacher_cannot_add_a_box(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        [$page, $home] = $this->home();
        $this->actingAs($admin)->post(route('admin.pages.block.sections.add', [$page, $home]), [
            'base' => hash('sha256', $home->html), 'kind' => 'text', 'title' => 'This week', 'body' => 'Bring a story',
        ])->assertSessionHas('status', 'Section added.');
        $home->refresh();
        $editor = $this->actingAs($admin)->get(route('admin.pages.block', [$page, $home]))->assertOk();
        $editor->assertSee('This week')->assertSee('Sections already on this page')->assertSee('Add box');
        $editor->assertDontSee('>Add section<', false);
        $this->assertStringContainsString('<h2>This week</h2><p>Bring a story</p>', $this->person()->getJson('/api/content/pages/home')->json('html'));

        $teacher = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($teacher)->post(route('admin.pages.block.boxes.add', [$page, $home]), [
            'base' => hash('sha256', $home->html),
        ])->assertRedirect(route('login'));
        $this->assertSame(0, PageBlock::query()->where('block_key', 'like', 'box_%')->count());
    }

    public function test_date_and_a_subsection_offer_add_box_and_keep_their_cards(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        $site = Site::where('slug', 'resources')->firstOrFail();
        $bundle = json_decode(file_get_contents(base_path('../src/data/pages/date.json')), true, 512, JSON_THROW_ON_ERROR);
        $page = Page::create([
            'site_id' => $site->id, 'slug' => 'date', 'position' => 1,
            'source_json' => '{}', 'source_sha256' => hash('sha256', '{}'),
        ]);
        $date = PageBlock::create([
            'site_id' => $site->id, 'page_id' => $page->id, 'block_key' => 'date',
            'position' => 0, 'html' => $bundle['date'],
        ]);
        $parsha = PageBlock::create([
            'site_id' => $site->id, 'page_id' => $page->id, 'block_key' => 'dParsha',
            'position' => 1, 'html' => $bundle['dParsha'],
        ]);

        $dateScreen = $this->actingAs($admin)->get(route('admin.pages.block', [$page, $date]))->assertOk();
        $dateScreen->assertSee('Add box')->assertSee('data-add-box', false)->assertSee('Full Year')->assertSee('Parsha');
        $parshaScreen = $this->actingAs($admin)->get(route('admin.pages.block', [$page, $parsha]))->assertOk();
        $parshaScreen->assertSee('Add box')->assertSee('data-add-box', false);

        $originalDate = $date->html;
        $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $date]), [
            'base' => hash('sha256', $date->html),
        ])->assertRedirect()->assertSessionHas('status', 'Box added.');
        $date->refresh();
        $this->assertStringContainsString('<b>Full Year</b>', $date->html);
        $this->assertStringContainsString('<b>Parsha</b>', $date->html);
        $box = PageBlock::query()->where('block_key', 'like', 'box_%')->firstOrFail();
        $this->assertStringContainsString('<button class="sc" data-go="'.$box->block_key.'" data-box="'.$box->block_key.'"><b>New box</b><span>Add a line</span></button>', $date->html);
        $this->assertStringNotContainsString('<div class="tiles"', $date->html);
        $served = $this->person()->getJson('/api/content/pages/date')->assertOk()->json('html');
        $this->assertStringContainsString('<b>New box</b><span>Add a line</span>', $served);
        $this->assertStringContainsString('<b>Yom Tov</b>', $served);
        $this->assertStringNotContainsString('<h3>New box</h3>', $served);
        $this->person()->getJson('/api/content/pages/'.$box->block_key)->assertOk();

        $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $parsha]), [
            'base' => hash('sha256', $parsha->html),
        ])->assertSessionHas('status', 'Box added.');
        $parsha->refresh();
        $this->assertStringContainsString('data-go="dpBereishis"', $parsha->html);
        $this->assertStringContainsString('<div class="subgrid rtl" data-boxes>', $parsha->html);
        $this->assertStringContainsString('<button class="sc rtl" data-go="', $parsha->html);
        $this->assertStringContainsString('<b>New box</b><span>Add a line</span>', $parsha->html);
        $this->assertStringNotContainsString('<h3>New box</h3>', $parsha->html);
        $this->assertStringContainsString('<b>New box</b>', $this->person()->getJson('/api/content/pages/dParsha')->json('html'));

        $this->actingAs($admin)->delete(route('admin.pages.block.boxes.delete', [$page, $date, $box->block_key]), [
            'base' => hash('sha256', $date->html),
        ])->assertSessionHas('status', 'Box removed.');
        $this->assertSame($originalDate, $date->fresh()->html);
        $this->assertStringNotContainsString('data-boxes', $date->fresh()->html);
    }

    public function test_nesting_stops_at_the_depth_limit(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        [$page, $home] = $this->home();
        $current = $home;
        for ($i = 0; $i < Boxes::MAX_DEPTH; $i++) {
            $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $current]), [
                'base' => hash('sha256', $current->html),
            ])->assertSessionHas('status', 'Box added.');
            $current = PageBlock::query()->where('block_key', 'like', 'box_%')->orderByDesc('id')->firstOrFail();
        }
        $this->assertSame(Boxes::MAX_DEPTH, Boxes::depth($current));
        $this->actingAs($admin)->post(route('admin.pages.block.boxes.add', [$page, $current]), [
            'base' => hash('sha256', $current->html),
        ])->assertSessionHasErrors('boxes');
        $this->assertSame(Boxes::MAX_DEPTH, PageBlock::query()->where('block_key', 'like', 'box_%')->count());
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

    private function person()
    {
        return $this->withToken('site-token')->withHeaders([
            'X-Resources-Email' => 'ada@example.org',
            'X-Resources-Role' => 'Teacher',
        ]);
    }
}
