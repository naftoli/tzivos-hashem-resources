<?php

namespace Tests\Unit;

use App\Support\SichosLibrary;
use Tests\TestCase;

class SichosLibraryTest extends TestCase
{
    public function test_the_catalog_has_six_books_and_six_navigation_levels(): void
    {
        $catalog = SichosLibrary::catalog();
        $this->assertCount(6, $catalog['books']);
        $this->assertCount(614, $catalog['sichos']);

        $book = $catalog['books'][0];
        $this->assertSame('1', $book['number']);
        $this->assertSame("חיילי צבאות ה'", $book['topicYi']);
        $this->assertNotEmpty($book['sections']);

        $section = $book['sections'][0];
        $this->assertSame("ארגון צבאות ה'", $section['yi']);
        $this->assertSame('The Organization of Tzivos Hashem', $section['en']);
        $this->assertNotEmpty($section['generals']);

        $general = $section['generals'][0];
        $this->assertSame("די גרינדונג פון צבאות ה'", $general['yi']);
        $this->assertSame('The Establishment Of Tzivos Hashem', $general['en']);
        $this->assertNotEmpty($general['specifics']);

        $specific = $general['specifics'][0];
        $this->assertSame('הקהל - צו פאַראייניקן אידישע קינדער', $specific['yi']);
        $this->assertSame('“Hakhel” — Bringing Jewish Children Together', $specific['en']);
        $this->assertContains('Y001', $specific['sichos']);

        $sicha = SichosLibrary::sicha('Y001');
        $this->assertNotNull($sicha);
        $this->assertSame('E001', $sicha['eid']);
        $this->assertSame('DRRTK vol 1 - p 3-4.pdf', $sicha['yFile']);
        $this->assertSame('TRSTC vol. 1, p. 50-51.pdf', $sicha['eFile']);
        $this->assertNotSame('', $sicha['yOverview']);
        $this->assertNotSame('', $sicha['eOverview']);
        $this->assertSame('', $sicha['yText']);
        $this->assertSame('', $sicha['eText']);
        $this->assertSame('E001', SichosLibrary::englishIdFor('Y001'));
        $this->assertSame($sicha['eid'], SichosLibrary::sicha('E001')['eid']);
    }

    public function test_feature_cells_keep_y_and_e_ids_and_skip_other_sources(): void
    {
        $this->assertSame(['Y517'], SichosLibrary::yiddishIdsFromCell('Y517'));
        $this->assertSame(['Y154', 'Y155'], SichosLibrary::yiddishIdsFromCell('Y154, Y155'));
        $this->assertSame(['Y161'], SichosLibrary::yiddishIdsFromCell('Y161, Toras Menachem 5742 vol. 1, p. 14-22'));
        $this->assertSame(['Y244', 'Y245'], SichosLibrary::yiddishIdsFromCell('Y244, Y245, Likkutei Sichos vol. 6, p. 311'));
        $this->assertSame([], SichosLibrary::yiddishIdsFromCell('Likkutei Sichos vol. 1, p. 68-70'));
        $this->assertSame([], SichosLibrary::yiddishIdsFromCell('Toras Menachem 5742 vol. 2, p. 654-657'));
        $this->assertFalse(SichosLibrary::cellStartsWithId('Likkutei Sichos vol. 1, p. 68-70'));
        $this->assertTrue(SichosLibrary::cellStartsWithId('Y517'));

        $features = SichosLibrary::features();
        $this->assertNotEmpty($features['skipped']);
        foreach ($features['skipped'] as $row) {
            $this->assertSame([], SichosLibrary::yiddishIdsFromCell($row['cell']));
        }

        $orders = SichosLibrary::featureSichosFor('i662orders');
        $this->assertCount(1, $orders);
        $this->assertSame('Y524', $orders[0]['yid']);
        $this->assertSame('E524', $orders[0]['eid']);
        $this->assertSame('E524', SichosLibrary::sicha('Y524')['eid']);

        $living = SichosLibrary::featureSichosFor('yt08661roshhashanapdf');
        $this->assertSame(['Y154', 'Y155'], array_column($living, 'yid'));
        $this->assertSame(['E154', 'E155'], array_column($living, 'eid'));
    }

    public function test_hiskashrus_card_is_added_once(): void
    {
        $html = '<section class="page" data-page="cHiskashrus"><div class="sec"><div class="wrap"><div class="subgrid"><button class="sc" data-go="hkT4"><b>Orders from our General</b><span>Week by week.</span></button></div></div></div></section>';
        $once = SichosLibrary::hiskashrusHtml($html);
        $twice = SichosLibrary::hiskashrusHtml($once);
        $this->assertSame(1, substr_count($once, 'data-go="sichos"'));
        $this->assertSame($once, $twice);
        $this->assertStringContainsString('Der Rebbe Ret Tzu Kinder', $once);
        $this->assertStringContainsString('The Rebbe Speaks to Children', $once);
    }
}
