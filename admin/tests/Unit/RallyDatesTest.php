<?php

namespace Tests\Unit;

use App\Support\RallyDates;
use Tests\TestCase;

class RallyDatesTest extends TestCase
{
    public function test_every_seed_sicha_gets_a_hebrew_date_and_year(): void
    {
        $rows = json_decode((string) file_get_contents(database_path('data/rallies.json')), true);
        $count = 0;
        foreach ($rows as $week) {
            foreach ($week['sichos'] as $sicha) {
                $parsed = RallyDates::fromTitle($sicha['title']);
                $this->assertSame($sicha['title'], $parsed['title']);
                $this->assertNotSame('', $parsed['hebrew_date'], $sicha['title']);
                $this->assertNotSame('', $parsed['hebrew_year'], $sicha['title']);
                $this->assertGreaterThan(5700, $parsed['hebrew_year_num'], $sicha['title']);
                $this->assertLessThan(99, $parsed['hebrew_month'], $sicha['title']);
                $count++;
            }
        }
        $this->assertSame(127, $count);
    }

    public function test_known_titles_parse_to_month_day_and_year(): void
    {
        $tishrei = RallyDates::fromTitle('ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג');
        $this->assertSame('ד\' תשרי', $tishrei['hebrew_date']);
        $this->assertSame('תשמ"ג', $tishrei['hebrew_year']);
        $this->assertSame(5743, $tishrei['hebrew_year_num']);

        $sukkos = RallyDates::fromTitle('יום ד\' דחה"ס, ב\' דחוה"מ, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג');
        $this->assertSame('ח"י תשרי', $sukkos['hebrew_date']);

        $lag = RallyDates::fromTitle('ל"ג בעומר, שיחה בעת הפאראד תשי"ג');
        $this->assertSame('ח"י אייר', $lag['hebrew_date']);
        $this->assertSame(5713, $lag['hebrew_year_num']);

        $later = RallyDates::fromTitle('כ"ו אלול, אחרי מנחה, שיחה לצבאות ה\' תשמ"ב');
        $this->assertGreaterThan($tishrei['sort_key'], $later['sort_key']);
    }
}
