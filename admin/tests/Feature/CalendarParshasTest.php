<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Support\CalendarParshas;
use App\Support\ParshaWeeks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Full Year and the month pages name every Parsha of 5787. */
class CalendarParshasTest extends TestCase
{
    use RefreshDatabase;

    private const CHANGED = ['dmTishrei', 'dmTeves', 'dmShevat', 'dmSivan', 'dmTammuz', 'dmAv', 'dYear'];

    public function test_the_migration_turns_the_stored_calendars_into_the_shipped_ones(): void
    {
        $shipped = $this->shipped();
        $page = $this->page();
        $blocks = [];
        foreach ($shipped as $key => $html) {
            if (! str_contains($html, 'data-hd="')) {
                continue;
            }
            $old = $this->withoutTheNames($html);
            $this->assertSame(in_array($key, self::CHANGED, true), $old !== $html, $key);
            $blocks[$key] = $this->block($page, $key, $old);
        }
        $this->assertCount(14, $blocks);

        foreach (['first', 'second'] as $run) {
            $this->runMigration();
            foreach ($blocks as $key => $block) {
                $this->assertSame($shipped[$key], $block->fresh()->html, "$key, $run run");
            }
        }
    }

    public function test_the_migration_keeps_admin_edits_and_other_pages(): void
    {
        $edited = str_replace(['<h2>Full Year</h2>', 'KHK Test 3'], ['<h2>The year</h2>', 'KHK Test 3 (moved)'], $this->shipped()['dYear'], $count);
        $this->assertGreaterThan(2, $count);
        $page = $this->page();
        $year = $this->block($page, 'dYear', $this->withoutTheNames($edited));
        $other = $this->block($page, 'dParsha', '<div class="d" data-hd="Teves-24">Mine</div>');

        $this->runMigration();

        $this->assertSame($edited, $year->fresh()->html);
        $this->assertSame('<div class="d" data-hd="Teves-24">Mine</div>', $other->fresh()->html);
    }

    public function test_the_calendar_uses_the_same_names_as_the_weeks(): void
    {
        $byShabbos = [
            'dpHaazinu' => '2026-09-19', 'dpVaeira' => '2027-01-09', 'dpBehaaloscha' => '2027-06-26',
            'dpMatosMasei' => '2027-07-31', 'dpVaeschanan' => '2027-08-14', 'dpReeh' => '2027-08-28',
        ];
        $this->assertSame(array_keys($byShabbos), array_keys(CalendarParshas::WEEKS));
        foreach ($byShabbos as $go => $shabbos) {
            $this->assertSame(ParshaWeeks::names(ParshaWeeks::containing($shabbos))['hebrew'], CalendarParshas::WEEKS[$go][0], $go);
        }
    }

    /** The calendars as they were imported: these weeks had plain days and no name on Shabbos. */
    private function withoutTheNames(string $html): string
    {
        foreach (CalendarParshas::WEEKS as $go => [$name]) {
            $html = str_replace('<div class="dpar">'.$name.'</div>', '', $html);
            if ($go !== 'dpMatosMasei') {
                $html = preg_replace('~<button class="(d(?: oom)?) db" (data-hd="[^"]+") data-go="'.$go.'" aria-label="[^"]+">(.*?)</button>~u', '<div class="$1" $2>$3</div>', $html);
            }
        }

        return $html;
    }

    /** @return array<string, string> */
    private function shipped(): array
    {
        return json_decode(file_get_contents(base_path('../src/data/pages/date.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    private function page(): Page
    {
        $site = Site::where('slug', 'resources')->firstOrFail();

        return Page::create(['site_id' => $site->id, 'slug' => 'date', 'position' => 1, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
    }

    private function block(Page $page, string $key, string $html): PageBlock
    {
        return PageBlock::create(['site_id' => $page->site_id, 'page_id' => $page->id, 'block_key' => $key, 'position' => 0, 'html' => $html]);
    }

    private function runMigration(): void
    {
        (require database_path('migrations/2026_12_27_000039_name_missing_parshas_on_calendar.php'))->up();
    }
}
