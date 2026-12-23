<?php

namespace Tests\Unit;

use App\Support\DateCampaignPages;
use App\Support\EmptyCards;
use App\Support\SharedPageFiles;
use PHPUnit\Framework\TestCase;

class EmptyCardsTest extends TestCase
{
    public function test_empty_placeholder_cards_are_removed_and_real_cards_stay(): void
    {
        $html = '<section><div class="cards">'
            .'<div class="card empty-card"><div class="rw"><span class="ribbon c-gold">YD Niggunim</span></div>'
            .'<div class="in"><h4>YD Niggunim</h4><div class="foot"><span class="go">Empty</span></div></div></div>'
            .'<button class="card" data-go="i674frames"><img class="cardimg" data-img="i674frames" alt=""><div class="in">Keep</div></button>'
            .'</div></section>';

        $next = EmptyCards::strip($html);

        $this->assertStringNotContainsString('empty-card', $next);
        $this->assertStringNotContainsString('YD Niggunim', $next);
        $this->assertStringContainsString('data-go="i674frames"', $next);
        $this->assertStringContainsString('Keep', $next);
        $this->assertSame($next, EmptyCards::strip($next));
    }

    public function test_date_and_campaign_yoma_depagra_share_the_same_file_cards(): void
    {
        $date = '<section class="page" data-page="dyd10Shevat"><div class="sec"><div class="wrap"><h2>10 Shevat</h2></div></div></section>';
        $campaign = '<section class="page" data-page="cyd_10shvat"><div class="sec"><div class="wrap">'
            .'<div class="pagerow"><figure class="pageimg"><img class="zoom" data-img="ydc10shvat" alt="Constantly Connected" loading="lazy"></figure></div>'
            .'<div class="imgbtns"><a class="imgbtn" href="yomadepagra/comic/08-679-Bo.pdf">Print PDF</a></div>'
            .'</div></div></section>';

        $onDate = SharedPageFiles::apply($date, 'dyd10Shevat', [
            'dyd10Shevat' => $date,
            'cyd_10shvat' => $campaign,
            'cyd_10shvat-2' => '',
        ]);
        $this->assertStringContainsString('data-img="ydc10shvat"', $onDate);
        $this->assertStringContainsString('data-go="cyd_10shvat"', $onDate);
        $this->assertStringContainsString('cardimg', $onDate);

        $onCampaign = SharedPageFiles::apply($campaign, 'cyd_10shvat', [
            'dyd10Shevat' => $onDate,
            'cyd_10shvat' => $campaign,
        ]);
        $this->assertStringContainsString('data-img="ydc10shvat"', $onCampaign);
        $this->assertSame(['cyd_10shvat', 'cyd_10shvat-2'], DateCampaignPages::counterparts('dyd10Shevat'));
        $this->assertSame(['dyd10Shevat'], DateCampaignPages::counterparts('cyd_10shvat'));
    }
}
