<?php

namespace Tests\Unit;

use App\Support\Boxes;
use PHPUnit\Framework\TestCase;

/** A custom box is a library card, and the page it opens can hold nested boxes and files. */
class BoxesTest extends TestCase
{
    public function test_a_box_is_added_at_the_end_of_the_grid_and_opens_its_own_page(): void
    {
        $html = $this->grid();
        $added = Boxes::add($html, 'box_abc12345', 'Gatherings', 'Shabbatons', 'For the week');
        $this->assertSame(substr($html, 0, strrpos($html, '</button>') + strlen('</button>')), substr($added, 0, strrpos($html, '</button>') + strlen('</button>')));
        $this->assertStringContainsString('<h3>Date</h3>', $added);
        $this->assertStringContainsString(
            '<button class="tile" data-go="box_abc12345" data-box="box_abc12345" style="--c:var(--blue)">'
            .'<div class="top"></div><div class="in"><div class="sub">Gatherings</div><h3>Shabbatons</h3><p>For the week</p></div></button>',
            $added
        );

        $page = Boxes::pageHtml('box_abc12345', 'Gatherings', 'Shabbatons', 'For the week', 'home', 'Resources', $html);
        $this->assertStringContainsString('data-page="box_abc12345"', $page);
        $this->assertStringContainsString('data-back="home"', $page);
        $this->assertStringContainsString('<div class="eyebrow">Gatherings</div><h2>Shabbatons</h2><p>For the week</p>', $page);
        $this->assertStringContainsString('<div class="tiles" data-boxes></div><div class="boxfiles"></div>', $page);
        $this->assertSame(['above' => 'Gatherings', 'name' => 'Shabbatons', 'under' => 'For the week'], Boxes::heading($page));

        $nested = Boxes::add($page, 'box_level2xx', 'Inside', 'Stories', 'A story');
        $child = Boxes::pageHtml('box_level2xx', 'Inside', 'Stories', 'A story', 'box_abc12345', 'Shabbatons', $page);
        $this->assertStringContainsString('data-back="box_abc12345"', $child);
        $this->assertStringContainsString('data-go="box_abc12345">Shabbatons</button>', $child);
        $this->assertStringContainsString('<span>Stories</span>', $child);
    }

    public function test_color_order_notes_and_files_change_only_that_box(): void
    {
        $html = Boxes::add($this->grid(), 'box_abc12345', 'Gatherings', 'Shabbatons', 'For the week');
        $gold = Boxes::recolor($html, 'box_abc12345', 'gold');
        $this->assertStringContainsString('data-box="box_abc12345" style="--c:var(--gold)"', $gold);
        $this->assertStringContainsString('style="--c:var(--navy)"', $gold);

        $earlier = Boxes::move($gold, 'box_abc12345', -1);
        $this->assertLessThan(strpos($earlier, '<h3>Date</h3>'), strpos($earlier, '<h3>Shabbatons</h3>'));
        $this->assertSame($gold, Boxes::move($earlier, 'box_abc12345', 1));

        $page = Boxes::pageHtml('box_abc12345', 'Gatherings', 'Shabbatons', 'For the week', 'home', 'Resources', $html);
        $noted = Boxes::setNotes($page, 'Bring a story');
        $this->assertSame('Bring a story', Boxes::notes($noted));
        $this->assertStringContainsString('<p class="boxnote">Bring a story</p><div class="tiles"', $noted);
        $this->assertSame('', Boxes::notes(Boxes::setNotes($noted, '  ')));

        $with = Boxes::addFile($noted, 12, 'Handout', 'For the table', '/resources/siteApi.php?file=12');
        $this->assertSame([['id' => 12, 'title' => 'Handout', 'description' => 'For the table']], Boxes::files($with));
        $this->assertStringContainsString('data-upload="12"', $with);
        $this->assertStringContainsString('<b>Handout</b><span>For the table</span>', $with);
        $this->assertSame($this->grid(), Boxes::remove($html, 'box_abc12345'));
        $this->assertStringNotContainsString('data-upload="12"', Boxes::removeFile($with, 12));
    }

    public function test_a_box_can_be_added_to_a_section_that_has_no_tile_grid(): void
    {
        $date = '<section class="page" data-page="date"><div class="sec"><div class="wrap"><div class="sec-h"><h2>Date</h2></div>'
            .'<div class="subgrid"><button class="sc" data-go="dParsha"><b>Parsha</b><span>All 54</span></button></div>'
            .'</div></div></section>';
        $added = Boxes::add($date, 'box_abc12345', 'Box', 'New box', 'Add a line');
        $this->assertStringContainsString('<b>Parsha</b>', $added);
        $this->assertStringContainsString('<button class="sc" data-go="box_abc12345" data-box="box_abc12345"><b>New box</b><span>Add a line</span></button>', $added);
        $this->assertStringNotContainsString('<div class="tiles"', $added);
        $this->assertStringNotContainsString('<h3>New box</h3>', $added);
        $this->assertSame($date, Boxes::remove($added, 'box_abc12345'));

        $legacy = $date.'<div class="tiles" data-boxes><button class="tile" data-go="box_abc12345" data-box="box_abc12345" style="--c:var(--navy)"><div class="top"></div><div class="in"><div class="sub">Box</div><h3>New box</h3><p>Add a line</p></div></button></div>';
        $aligned = Boxes::align($legacy);
        $this->assertStringContainsString('<button class="sc" data-go="box_abc12345"', $aligned);
        $this->assertStringNotContainsString('class="tile"', $aligned);
    }

    public function test_a_blank_name_or_a_missing_box_is_refused(): void
    {
        $html = $this->grid();
        try {
            Boxes::add($html, 'box_abc12345', 'Gatherings', '   ', 'Line');
            $this->fail('A blank name was accepted.');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('A box needs a name.', $e->getMessage());
        }
        $this->assertSame($html, $html);
        try {
            Boxes::remove($html, 'box_missing1');
            $this->fail('A missing box was removed.');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('That box was not found.', $e->getMessage());
        }
    }

    private function grid(): string
    {
        return '<section class="page" data-page="home"><div class="sec"><div class="wrap"><div class="tiles">'
            .'<button class="tile" data-go="date" style="--c:var(--navy)"><div class="top"></div><div class="in"><div class="sub">Browse</div><h3>Date</h3><p>When</p></div></button>'
            .'</div></div></div></section>';
    }
}
