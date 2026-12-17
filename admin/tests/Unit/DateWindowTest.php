<?php

namespace Tests\Unit;

use App\Support\AccessForm;
use App\Support\DateWindow;
use App\Support\HebrewDate;
use Tests\TestCase;

class DateWindowTest extends TestCase
{
    public function test_a_hebrew_date_and_a_secular_clock_are_the_same_moment(): void
    {
        $date = HebrewDate::toSecular(15, 3, 5787);

        $this->assertSame('2026-11-25', $date);
        $this->assertSame('2026-11-25T09:00', AccessForm::show(DateWindow::moment($date.'T09:00')));
        $this->assertSame('2026-11-25T09:00', AccessForm::show(DateWindow::moment($date.' 09:00')));

        $fields = DateWindow::fields(DateWindow::moment($date.'T09:00'), 'hebrew');
        $this->assertSame('hebrew', $fields['kind']);
        $this->assertSame(15, $fields['hd']);
        $this->assertSame(3, $fields['hm']);
        $this->assertSame(5787, $fields['hy']);
        $this->assertSame('09:00', $fields['time']);
        $this->assertSame('2026-11-25', $fields['date']);
        $this->assertSame('15 Kislev 5787', HebrewDate::label($fields['hd'], $fields['hm'], $fields['hy']));
    }

    public function test_an_empty_box_stays_empty_and_a_bad_clock_is_refused(): void
    {
        $blank = DateWindow::fields(null, 'secular', '00:00');

        $this->assertSame('secular', $blank['kind']);
        $this->assertSame('', $blank['date']);
        $this->assertSame('', $blank['secular']);
        $this->assertSame('00:00', $blank['time']);
        $this->assertNull($blank['hd']);
        $this->assertFalse(DateWindow::isClock(''));
        $this->assertFalse(DateWindow::isClock('24:00'));
        $this->assertFalse(DateWindow::isClock('9:00'));
        $this->assertTrue(DateWindow::isClock('09:00'));
        $this->assertTrue(DateWindow::isClock('23:59'));
        $this->assertNull(HebrewDate::toSecular(1, 6, 5786));
    }
}
