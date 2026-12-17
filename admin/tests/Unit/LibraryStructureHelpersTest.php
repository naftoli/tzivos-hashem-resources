<?php

namespace Tests\Unit;

use App\Support\Campaigns;
use App\Support\Categories;
use App\Support\HtmlText;
use App\Support\LibraryTopics;
use App\Support\Sichos;
use App\Support\SitePages;
use App\Support\StaffPages;
use PHPUnit\Framework\TestCase;

/** The shared page shell and staff-page keys stay byte-for-byte with the pages already on the site. */
class LibraryStructureHelpersTest extends TestCase
{
    public function test_a_new_topic_page_is_the_resources_section(): void
    {
        $this->assertSame(
            '<section class="page" data-page="topic_abc"><div class="crumb"><div class="wrap"><button class="back" data-back="home">&#8592; Back<span class="bn"> to Resources</span></button><span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span><span>Shabbatons</span></div></div><div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">Browse</div><h2>Shabbatons</h2><p>A new card</p></div></div></div></section>',
            LibraryTopics::pageHtml('topic_abc', 'Shabbatons', 'A new card')
        );
        $this->assertSame(
            '<section class="page" data-page="topic_abc"><div class="crumb"><div class="wrap"><button class="back" data-back="home">&#8592; Back<span class="bn"> to Resources</span></button><span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span><span>A &amp; B</span></div></div><div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">Browse</div><h2>A &amp; B</h2></div></div></div></section>',
            LibraryTopics::pageHtml('topic_abc', 'A & B', '')
        );
    }

    public function test_a_new_campaign_page_extends_the_parent_breadcrumb(): void
    {
        $this->assertSame(
            '<section class="page" data-page="camp_levelone"><div class="crumb"><div class="wrap"><button class="back" data-back="campaign">&#8592; Back<span class="bn"> to Campaign</span></button><span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span><button data-go="campaign">Campaign</button><span class="sep">›</span><span>Level one</span></div></div><div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">Campaign</div><h2>Level one</h2><p>First</p></div><div class="subgrid"></div></div></div></section>',
            Campaigns::childPage('camp_levelone', 'Level one', 'First', 'campaign', 'Campaign', '<section></section>')
        );

        $parent = json_decode(file_get_contents(dirname(__DIR__, 3).'/src/data/pages/campaign.json'), true, 512, JSON_THROW_ON_ERROR)['cHiskashrus'];
        $this->assertSame(
            '<section class="page" data-page="camp_abc12345"><div class="crumb"><div class="wrap"><button class="back" data-back="cHiskashrus">&#8592; Back<span class="bn"> to Hiskashrus</span></button><span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span><button data-go="campaign">Campaign</button><span class="sep">›</span><button data-go="cHiskashrus">Hiskashrus</button><span class="sep">›</span><span>Nested</span></div></div><div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">Hiskashrus</div><h2>Nested</h2></div><div class="subgrid"></div></div></div></section>',
            Campaigns::childPage('camp_abc12345', 'Nested', '', 'cHiskashrus', 'Hiskashrus', $parent)
        );
    }

    public function test_a_category_a_sicha_and_a_staff_page_use_the_same_shell(): void
    {
        $parent = '<section class="page"><div class="crumb"><div class="wrap"><button class="back" data-back="home">&#8592; Back<span class="bn"> to Resources</span></button><span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span><span>Topic</span></div></div><h2>Topic</h2></section>';
        $this->assertSame(
            '<section class="page" data-page="cat_abc"><div class="crumb"><div class="wrap"><button class="back" data-back="topic_x">&#8592; Back<span class="bn"> to Topic</span></button><span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span><button data-go="topic_x">Topic</button><span class="sep">›</span><span>Nested</span></div></div><div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">Topic</div><h2>Nested</h2><p>Line</p></div></div></div></section>',
            Categories::childPage('cat_abc', 'Nested', 'Line', 'topic_x', 'Topic', $parent)
        );
        $this->assertSame(
            '<section class="page" data-page="sicha_abc"><div class="crumb"><div class="wrap"><button class="back" data-back="hkT4">&#8592; Back<span class="bn"> to Topic</span></button><span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span><button data-go="hkT4">Topic</button><span class="sep">›</span><span>A title</span></div></div><div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">Hiskashrus · Sichos</div><h2>A title</h2><p>A line</p></div></div></div></section>',
            Sichos::entryPage('sicha_abc', 'A title', 'A line', $parent)
        );
        $this->assertSame(
            '<section class="page" data-page="page_abc12345"><div class="crumb"><div class="wrap"><button class="back" data-back="home">&#8592; Back<span class="bn"> to Resources</span></button><span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span><span>My Page</span></div></div><div class="sec"><div class="wrap"><div class="sec-h"><h2>My Page</h2><p>Hello</p></div></div></div></section>',
            SitePages::shell('page_abc12345', 'My Page', 'Hello')
        );
    }

    public function test_staff_keys_are_only_the_library_prefixes(): void
    {
        $this->assertTrue(StaffPages::isKind('camp', 'camp_abc12345'));
        $this->assertTrue(Campaigns::isStaffKey('camp_abc12345'));
        $this->assertFalse(StaffPages::isKind('camp', 'campXabcd1234'));
        $this->assertFalse(Campaigns::isStaffKey('cHiskashrus'));

        $this->assertTrue(StaffPages::isKind('topic', 'topic_abc12345'));
        $this->assertTrue(LibraryTopics::isStaffKey('topic_abc12345'));
        $this->assertFalse(StaffPages::isKind('topic', 'topic_ABC'));
        $this->assertTrue(Categories::isStaffKey('cat_abc12345'));
        $this->assertTrue(Sichos::isStaffKey('sicha_abc12345'));
        $this->assertFalse(StaffPages::is('home'));
        $this->assertFalse(StaffPages::is('page_abc12345'));

        $reachable = ['camp_abc12345' => true];
        $this->assertTrue(StaffPages::visible('home', $reachable));
        $this->assertTrue(StaffPages::visible('camp_abc12345', $reachable));
        $this->assertFalse(StaffPages::visible('topic_abc12345', $reachable));
        $this->assertFalse(StaffPages::visible('cat_abc12345', $reachable));
    }

    public function test_search_words_skip_hidden_code(): void
    {
        $html = '<p>Hello &amp; there</p><script>secret</script><style>.x{}</style><template>hidden</template>';

        $this->assertSame('Hello & there', HtmlText::words($html));
    }
}
