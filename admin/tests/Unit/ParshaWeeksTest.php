<?php

namespace Tests\Unit;

use App\Support\ParshaWeeks;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The admin's weeks and Parsha names are the ones the Resources site shows. */
class ParshaWeeksTest extends TestCase
{
    public function test_every_shabbos_has_the_same_name_as_on_the_site(): void
    {
        $days = $this->site('DATETBL');
        $yomTov = $this->site('DATEYT');
        $checked = 0;
        foreach ($days as $date => $day) {
            if (! Carbon::parse($date)->isSaturday()) {
                continue;
            }
            $names = ParshaWeeks::names(ParshaWeeks::containing($date));
            $this->assertSame($day['pe'] ?: $yomTov[$date]['nm'], $names['english'], $date);
            $this->assertNotSame('', $names['hebrew'], $date);
            if ($day['pe'] !== '') {
                $this->assertSame($day['ph'], $names['hebrew'], $date);
            }
            $checked++;
        }
        $this->assertCount($checked, json_decode(file_get_contents(database_path('data/parshaWeeks.json')), true));
    }

    public function test_no_two_names_share_a_hebrew_name(): void
    {
        $english = [];
        foreach (json_decode(file_get_contents(database_path('data/parshaWeeks.json')), true) as $week => [$name, $hebrew]) {
            $this->assertSame($name, $english[$hebrew] ??= $name, $week);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function weeks(): array
    {
        return [
            'one Parsha, over New Year' => ['2026-12-27', 'שְׁמוֹת / Shemos · 27 Dec 2026 – 2 Jan 2027'],
            'Va\'eira' => ['2027-01-03', 'וָאֵרָא / Va\'eira · 3 – 9 Jan 2027'],
            'Beha\'aloscha' => ['2027-06-20', 'בְּהַעֲלֹתְךָ / Beha\'aloscha · 20 – 26 Jun 2027'],
            'Mattos–Masei' => ['2027-07-25', 'מַטּוֹת־מַסְעֵי / Mattos–Masei · 25 – 31 Jul 2027'],
            'Va\'eschanan' => ['2027-08-08', 'וָאֶתְחַנַּן / Va\'eschanan · 8 – 14 Aug 2027'],
            'Re\'eh' => ['2027-08-22', 'רְאֵה / Re\'eh · 22 – 28 Aug 2027'],
            'Haazinu' => ['2027-10-03', 'הַאֲזִינוּ / Haazinu · 3 – 9 Oct 2027'],
            'over two months' => ['2027-01-31', 'מִשְׁפָּטִים / Mishpatim · 31 Jan – 6 Feb 2027'],
            'separate in a leap year' => ['2027-02-28', 'וַיַּקְהֵל / Vayakhel · 28 Feb – 6 Mar 2027'],
            'double Parsha' => ['2028-03-19', 'וַיַּקְהֵל־פְקוּדֵי / Vayakhel–Pekudei · 19 – 25 Mar 2028'],
            'Shabbos Yom Tov' => ['2027-04-18', 'פֶּסַח / Pesach · 18 – 24 Apr 2027'],
            'after the site\'s calendar ends' => ['2028-10-08', '8 – 14 Oct 2028'],
        ];
    }

    #[DataProvider('weeks')]
    public function test_a_week_is_named_with_its_parsha_and_dates(string $week, string $label): void
    {
        $this->assertSame($label, ParshaWeeks::label($week));
    }

    public function test_weeks_run_from_sunday_to_shabbos_in_new_york(): void
    {
        $this->assertSame('2026-12-27', ParshaWeeks::containing('2026-12-27'));
        $this->assertSame('2026-12-27', ParshaWeeks::containing('2027-01-02'));

        // Already Sunday in UTC, still Shabbos in New York
        $this->travelTo(Carbon::parse('2027-01-02 23:59', 'America/New_York'));
        $this->assertSame('2026-12-27', ParshaWeeks::current());
        $this->travelTo(Carbon::parse('2027-01-03 00:00', 'America/New_York'));
        $this->assertSame('2027-01-03', ParshaWeeks::current());
        // Summer time starts on Sunday 14 March 2027
        $this->assertSame('2027-03-14 05:00:00', ParshaWeeks::startsAt('2027-03-14')->format('Y-m-d H:i:s'));
        $this->assertSame('2027-03-21 04:00:00', ParshaWeeks::startsAt('2027-03-21')->format('Y-m-d H:i:s'));
    }

    private function site(string $table): array
    {
        return json_decode(file_get_contents(base_path('../src/data/static/'.$table.'.json')), true, 512, JSON_THROW_ON_ERROR);
    }
}
