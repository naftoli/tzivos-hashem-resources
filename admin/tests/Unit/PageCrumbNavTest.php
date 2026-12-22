<?php

namespace Tests\Unit;

use App\Support\Boxes;
use App\Support\HtmlText;
use App\Support\PageCrumb;
use App\Support\PageSection;
use PHPUnit\Framework\TestCase;

/** Back and breadcrumb keys, and the text pieces that belong to those buttons. */
class PageCrumbNavTest extends TestCase
{
    public function test_nav_keys_are_the_back_target_and_the_trail_links(): void
    {
        $html = PageSection::fromResources('Date');
        $this->assertSame(['home'], PageCrumb::navKeys($html));

        $nested = Boxes::pageHtml('box_child01', 'Box', 'Stories', 'A line', 'box_parent1', 'Gatherings', PageSection::fromResources('Gatherings'));
        $this->assertSame(['box_parent1', 'home'], PageCrumb::navKeys($nested));
        $this->assertSame([], PageCrumb::navKeys('<section class="page" data-page="home"><h1>Home</h1></section>'));
    }

    public function test_back_and_trail_words_are_nav_pieces_and_the_page_name_is_not(): void
    {
        $html = Boxes::pageHtml('box_child01', 'Box', 'Stories', 'A line', 'box_parent1', 'Gatherings', PageSection::fromResources('Gatherings'));
        $segs = HtmlText::segments($html);
        $nav = PageCrumb::navSegmentIndexes($html, $segs);
        $texts = [];
        foreach ($nav as $i) {
            $texts[] = $segs[$i]['text'];
        }
        $this->assertContains('← Back', $texts);
        $this->assertContains(' to Gatherings', $texts);
        $this->assertContains('Resources', $texts);
        $this->assertContains('Gatherings', $texts);
        $this->assertNotContains('Stories', $texts);

        $changes = [];
        foreach ($segs as $i => $seg) {
            $changes[(string) $i] = 'Edited';
        }
        $kept = PageCrumb::withoutNavChanges($html, $changes);
        foreach ($nav as $i) {
            $this->assertArrayNotHasKey((string) $i, $kept);
            $this->assertArrayNotHasKey($i, $kept);
        }
        $nameIndex = null;
        foreach ($segs as $i => $seg) {
            if ($seg['text'] === 'Stories' && ! in_array($i, $nav, true)) {
                $nameIndex = $i;
            }
        }
        $this->assertNotNull($nameIndex);
        $this->assertSame('Edited', $kept[(string) $nameIndex] ?? $kept[$nameIndex] ?? null);
    }
}
