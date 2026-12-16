<?php

namespace Tests\Unit;

use App\Support\Niggunim;
use PHPUnit\Framework\TestCase;

/** A niggun's year is the Hebrew year of its Hachayol issue, and only that. */
class NiggunYearsTest extends TestCase
{
    public function test_a_single_year_on_the_issue_date_is_used(): void
    {
        $this->assertSame('5787', Niggunim::yearFrom(
            ['Hachayol #666 · Parshas Noach · 5 Cheshvan 5787'],
            ['Parshas Noach · 5 Cheshvan 5786'],
        ));
    }

    public function test_the_source_line_is_used_when_the_bar_has_no_year(): void
    {
        $this->assertSame('5786', Niggunim::yearFrom(
            ['Hachayol #660 · Parshas Nitzavim'],
            ['Parshas Nitzavim · 22 Elul 5786'],
        ));
    }

    public function test_disagreeing_dates_are_not_guessed(): void
    {
        $this->assertNull(Niggunim::yearFrom(['Hachayol #670 · 1 Kislev 5784 and 5785'], []));
        $this->assertNull(Niggunim::yearFrom([], ['1 Tishrei 5780', '2 Tishrei 5781']));
        $this->assertNull(Niggunim::yearFrom([], []));
    }

    public function test_a_filename_number_is_not_a_hebrew_year(): void
    {
        $this->assertSame([], Niggunim::yearsIn('niggunim/03-586-Noach.pdf'));
        $this->assertSame(['5787'], Niggunim::yearsIn('5 Cheshvan 5787'));
    }

    public function test_the_source_line_is_only_the_source_text(): void
    {
        $this->assertNull(Niggunim::sourceLine('<p>sung in 5785</p><div class="srcline">Source: </div>'));
        $this->assertSame(
            'Parshas Bo · 7 Shvat 5787',
            Niggunim::sourceLine('<p>sung in 5785</p><div class="srcline">Source: Parshas Bo · 7 Shvat 5787</div>'),
        );
    }
}
