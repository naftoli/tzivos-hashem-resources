<?php

namespace Tests\Feature;

use App\Models\Rally;
use App\Models\RallySicha;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RallyHebrewDateMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migration_updates_5786_dates_and_leaves_custom_dates_alone(): void
    {
        $this->assertSame(50, Rally::query()->count());
        $this->assertSame(127, RallySicha::query()->count());

        Rally::query()->where('position', 1)->update(['hebrew_date' => 'ה\' תשרי ה\'תשפ"ו']);
        Rally::query()->where('position', 15)->update(['hebrew_date' => 'י"ד טבת ה\'תשפ"ו']);
        Rally::query()->where('position', 25)->update(['hebrew_date' => 'כ"ה אדר ה\'תשפ"ו']);
        Rally::query()->where('position', 2)->update(['hebrew_date' => 'custom Haazinu date']);

        $migration = require database_path('migrations/2026_12_22_000027_update_rally_hebrew_dates_to_5787.php');
        $migration->up();

        $this->assertSame('ח\' תשרי ה\'תשפ"ז', Rally::query()->where('position', 1)->value('hebrew_date'));
        $this->assertSame('ט"ז טבת ה\'תשפ"ז', Rally::query()->where('position', 15)->value('hebrew_date'));
        $this->assertSame('כ"ז אדר א\' – ד\' אדר ב\' ה\'תשפ"ז', Rally::query()->where('position', 25)->value('hebrew_date'));
        $this->assertSame('custom Haazinu date', Rally::query()->where('position', 2)->value('hebrew_date'));
        $this->assertSame(50, Rally::query()->count());
        $this->assertSame(127, RallySicha::query()->count());

        $migration->up();

        $this->assertSame('ח\' תשרי ה\'תשפ"ז', Rally::query()->where('position', 1)->value('hebrew_date'));
        $this->assertSame('custom Haazinu date', Rally::query()->where('position', 2)->value('hebrew_date'));
        $this->assertSame(0, Rally::query()->where('hebrew_date', 'like', '%תשפ"ו%')->count());
    }
}
