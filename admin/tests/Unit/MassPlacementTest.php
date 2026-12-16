<?php

namespace Tests\Unit;

use App\Support\Hachayol\MassPlacement;
use PHPUnit\Framework\TestCase;

/** A mixed folder is sorted into an issue and a feature before anyone publishes it. */
class MassPlacementTest extends TestCase
{
    /** @param  list<string>  $keys */
    private function pages(array $keys): array
    {
        return array_fill_keys($keys, true);
    }

    public function test_a_folder_name_gives_the_issue_and_the_feature(): void
    {
        $place = MassPlacement::place('682/Orders from Our General/page 1.jpg', null, $this->pages(['i682orders', 'i682niggun']));

        $this->assertSame(['issue' => '682', 'feature' => 'orders', 'page_key' => 'i682orders', 'sure' => true], $place);
    }

    public function test_the_file_name_gives_the_issue_and_the_feature(): void
    {
        $place = MassPlacement::place('Hachayol 681 Niggun of the Week.pdf', null, $this->pages(['i681niggun']));

        $this->assertSame('681', $place['issue']);
        $this->assertSame('niggun', $place['feature']);
        $this->assertSame('i681niggun', $place['page_key']);
        $this->assertTrue($place['sure']);
    }

    public function test_a_feature_key_in_the_file_name_is_enough(): void
    {
        $place = MassPlacement::place('scans/i683frames.png', null, $this->pages(['i683frames']));

        $this->assertSame('frames', $place['feature']);
        $this->assertSame('683', $place['issue']);
        $this->assertTrue($place['sure']);
    }

    public function test_the_number_and_the_feature_printed_on_the_page_are_used(): void
    {
        $text = "681\n\nNiggun of the Week\nShare this week's niggun\n";
        $place = MassPlacement::place('scan.pdf', $text, $this->pages(['i681niggun']));

        $this->assertSame('681', $place['issue']);
        $this->assertSame('niggun', $place['feature']);
        $this->assertTrue($place['sure']);
    }

    public function test_a_year_on_the_page_is_not_the_issue_number(): void
    {
        $text = "21 Shvat 5787\n2015\n682\nOrders from Our General\n";
        $place = MassPlacement::place('page.pdf', $text, $this->pages(['i682orders']));

        $this->assertSame('682', $place['issue']);
        $this->assertTrue($place['sure']);
    }

    public function test_hachayol_number_printed_in_a_sentence_counts(): void
    {
        $text = "This page is from Hachayol #682.\nSquad Drills\n";
        $place = MassPlacement::place('drill.pdf', $text, $this->pages(['i682squad']));

        $this->assertSame('682', $place['issue']);
        $this->assertSame('squad', $place['feature']);
        $this->assertTrue($place['sure']);
    }

    public function test_two_different_issue_numbers_are_not_sure(): void
    {
        $place = MassPlacement::place('682/681-orders.pdf', null, $this->pages(['i682orders', 'i681orders']));

        $this->assertNull($place['issue']);
        $this->assertFalse($place['sure']);
    }

    public function test_the_folder_and_the_page_disagreeing_is_not_sure(): void
    {
        $place = MassPlacement::place('682/orders.pdf', "681\n", $this->pages(['i682orders', 'i681orders']));

        $this->assertNull($place['issue']);
        $this->assertFalse($place['sure']);
    }

    public function test_a_file_that_names_every_feature_is_not_one_feature(): void
    {
        $text = "Niggun of the Week\nThe Rebbe Finds a Way\nOrders from Our General\nChassidishe Frames\nSquad Drills\nRoots\nMivtzoim Mania\n681\n";
        $place = MassPlacement::place('681.pdf', $text, $this->pages(['i681orders', 'i681niggun']));

        $this->assertSame('681', $place['issue']);
        $this->assertNull($place['feature']);
        $this->assertFalse($place['sure']);
    }

    public function test_the_file_name_and_the_text_naming_different_features_is_not_sure(): void
    {
        $place = MassPlacement::place('682/orders.pdf', "Niggun of the Week\n", $this->pages(['i682orders', 'i682niggun']));

        $this->assertNull($place['feature']);
        $this->assertFalse($place['sure']);
    }

    public function test_a_file_with_nothing_to_go_on_is_not_sure(): void
    {
        $place = MassPlacement::place('misc/photo.jpg', '', $this->pages(['i682orders']));

        $this->assertSame(['issue' => null, 'feature' => null, 'page_key' => null, 'sure' => false], $place);
    }

    public function test_a_known_issue_and_feature_with_no_page_yet_is_not_sure(): void
    {
        $place = MassPlacement::place('682/Orders/a.jpg', null, $this->pages(['i681orders']));

        $this->assertSame('682', $place['issue']);
        $this->assertSame('orders', $place['feature']);
        $this->assertNull($place['page_key']);
        $this->assertFalse($place['sure']);
    }

    public function test_a_remembered_folder_places_a_later_file_the_same_way(): void
    {
        $memory = [[
            'kind' => 'folder', 'text' => 'my scans', 'feature' => 'orders', 'page_key' => null, 'issue' => null,
        ]];
        $place = MassPlacement::place('683/My Scans/b.jpg', null, $this->pages(['i683orders']), $memory);

        $this->assertSame('683', $place['issue']);
        $this->assertSame('orders', $place['feature']);
        $this->assertSame('i683orders', $place['page_key']);
        $this->assertTrue($place['sure']);
    }

    public function test_a_remembered_issue_is_used_only_when_the_new_file_has_none(): void
    {
        $memory = [[
            'kind' => 'file', 'text' => 'bonus', 'feature' => 'niggun', 'page_key' => null, 'issue' => '681',
        ]];
        $same = MassPlacement::place('inbox/bonus.jpg', null, $this->pages(['i681niggun']), $memory);
        $this->assertSame('681', $same['issue']);
        $this->assertSame('niggun', $same['feature']);
        $this->assertTrue($same['sure']);

        $ownNumber = MassPlacement::place('683/bonus.jpg', null, $this->pages(['i683niggun', 'i681niggun']), $memory);
        $this->assertSame('683', $ownNumber['issue']);
        $this->assertSame('i683niggun', $ownNumber['page_key']);
    }

    public function test_a_clear_file_name_wins_over_a_remembered_folder(): void
    {
        $memory = [[
            'kind' => 'folder', 'text' => 'my scans', 'feature' => 'niggun', 'page_key' => null, 'issue' => null,
        ]];
        $place = MassPlacement::place('682/My Scans/roots.pdf', null, $this->pages(['i682roots', 'i682niggun']), $memory);

        $this->assertSame('roots', $place['feature']);
        $this->assertSame('i682roots', $place['page_key']);
        $this->assertTrue($place['sure']);
    }

    public function test_a_remembered_page_that_is_not_a_feature_is_used_as_it_is(): void
    {
        $memory = [[
            'kind' => 'file', 'text' => 'poster', 'feature' => null, 'page_key' => 'campaign', 'issue' => null,
        ]];
        $place = MassPlacement::place('poster.jpg', null, $this->pages(['campaign', 'i682orders']), $memory);

        $this->assertSame('campaign', $place['page_key']);
        $this->assertTrue($place['sure']);
    }

    public function test_a_similar_folder_phrase_matches_and_a_short_word_does_not_spill(): void
    {
        $this->assertTrue(MassPlacement::similar('my scans', 'my scans'));
        $this->assertTrue(MassPlacement::similar('my scans', 'my scans extra'));
        $this->assertFalse(MassPlacement::similar('photo', 'photo of the rebbe'));
    }
}
