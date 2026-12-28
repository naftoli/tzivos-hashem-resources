<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Site;
use App\Models\Upload;
use App\Models\User;
use App\Support\CurrentSite;
use App\Support\SharedPageFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Empty Yoma Depagra placeholders, file-card previews, and Date/Campaign shared files. */
class DateCampaignShareTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;

    private Page $datePage;

    private Page $campaignPage;

    protected function setUp(): void
    {
        parent::setUp();
        CurrentSite::forget();
        Storage::fake('public');
        config(['admin.api_token' => 'site-token', 'admin.site_api' => '/resources/siteApi.php']);
        $this->site = Site::where('slug', 'resources')->firstOrFail();
        $this->datePage = Page::create(['site_id' => $this->site->id, 'slug' => 'date', 'position' => 1, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        $this->campaignPage = Page::create(['site_id' => $this->site->id, 'slug' => 'campaign', 'position' => 2, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        User::factory()->create(['email' => 'teach@example.org', 'role' => 'teacher']);
    }

    protected function tearDown(): void
    {
        CurrentSite::forget();
        parent::tearDown();
    }

    public function test_ten_shevat_drops_empty_cards_and_shows_campaign_file_previews(): void
    {
        $this->block($this->datePage, 'dyd10Shevat', $this->emptyDateHtml());
        $this->block($this->campaignPage, 'cyd_10shvat', $this->campaignHtml('cyd_10shvat', 'ydc10shvat', 'ydt10shvat'));
        $this->block($this->campaignPage, 'cyd_10shvat-2', $this->campaignHtml('cyd_10shvat-2', 'ydc10shvat-2', 'ydt10shvat-2'));

        $html = $this->pageHtml('dyd10Shevat');

        $this->assertStringNotContainsString('empty-card', $html);
        $this->assertStringNotContainsString('Awaiting issue', $html);
        $this->assertStringContainsString('data-img="ydc10shvat"', $html);
        $this->assertStringContainsString('data-img="ydt10shvat"', $html);
        // Both years are the same magazine pages, so each file is there once
        $this->assertStringNotContainsString('data-img="ydc10shvat-2"', $html);
        $this->assertSame(2, substr_count($html, 'cardimg'));
        $this->assertStringContainsString('data-go="cyd_10shvat"', $html);
    }

    public function test_a_file_uploaded_on_the_date_page_shows_on_the_matching_campaign_page_with_a_preview(): void
    {
        $date = $this->block($this->datePage, 'dyd19Kislev', '<section class="page" data-page="dyd19Kislev"><div class="sec"><div class="wrap"><h2>19 Kislev</h2></div></div></section>');
        $this->block($this->campaignPage, 'cyd_1920kislev', $this->campaignHtml('cyd_1920kislev', 'ydc1920kislev', 'ydt1920kislev'));
        $upload = $this->upload($date, 'kislev-handout.pdf');

        $dateHtml = $this->pageHtml('dyd19Kislev');
        $campaignHtml = $this->pageHtml('cyd_1920kislev');

        foreach ([$dateHtml, $campaignHtml] as $html) {
            $this->assertStringContainsString('?file='.$upload->id, $html);
            $this->assertStringContainsString('class="card file-card"', $html);
            $this->assertStringContainsString('data-pdf-preview=', $html);
            $this->assertStringContainsString('cardimg', $html);
        }
        $this->assertSame(1, Upload::count());
    }

    public function test_a_file_uploaded_on_campaign_shows_on_the_matching_date_page(): void
    {
        $this->block($this->datePage, 'dyd11Nissan', '<section class="page" data-page="dyd11Nissan"><div class="sec"><div class="wrap"><h2>11 Nissan</h2></div></div></section>');
        $campaign = $this->block($this->campaignPage, 'cyd_11nissan', $this->campaignHtml('cyd_11nissan', '', 'ydt11nissan'));
        $upload = $this->upload($campaign, 'nissan-notes.pdf');

        $this->assertStringContainsString('?file='.$upload->id, $this->pageHtml('dyd11Nissan'));
        $this->assertStringContainsString('?file='.$upload->id, $this->pageHtml('cyd_11nissan'));
    }

    public function test_a_legacy_box_file_card_saved_without_a_preview_gets_one_when_the_page_is_read(): void
    {
        $box = $this->block($this->datePage, 'box_hachana1', $this->legacyBoxHtml(12));
        $this->block($this->datePage, 'dyd10Shevat', $this->dateWithBox('box_hachana1'));
        $upload = $this->upload($box, 'rebbe-article.pdf');
        $upload->forceFill(['id' => $upload->id])->save();
        // The stored card still points at this upload, with no preview picture.
        $box->update(['html' => $this->legacyBoxHtml($upload->id)]);

        $html = $this->pageHtml('box_hachana1');

        $this->assertStringContainsString('class="boxfile"', $html);
        $this->assertStringContainsString('cardimg', $html);
        $this->assertStringContainsString('data-pdf-preview="/resources/siteApi.php?file='.$upload->id.'"', $html);
        $this->assertStringContainsString('What is a Rebbe Article', $html);
        $this->assertStringContainsString('Open this file', $html);
    }

    public function test_a_box_on_date_10_shevat_shows_on_both_campaign_years_and_opens_the_same_files(): void
    {
        $box = $this->block($this->datePage, 'box_hachana1', $this->legacyBoxHtml(0));
        $this->block($this->datePage, 'dyd10Shevat', $this->dateWithBox('box_hachana1'));
        $this->block($this->campaignPage, 'cyd_10shvat', $this->campaignHtml('cyd_10shvat', 'ydc10shvat', 'ydt10shvat'));
        $this->block($this->campaignPage, 'cyd_10shvat-2', $this->campaignHtml('cyd_10shvat-2', 'ydc10shvat-2', 'ydt10shvat-2'));
        $upload = $this->upload($box, 'rebbe-article.pdf');
        $box->update(['html' => $this->legacyBoxHtml($upload->id)]);

        foreach (['dyd10Shevat', 'cyd_10shvat', 'cyd_10shvat-2'] as $key) {
            $html = $this->pageHtml($key);
            $this->assertStringContainsString('data-go="box_hachana1"', $html, $key);
            $this->assertStringContainsString('Hachana', $html, $key);
        }

        $boxHtml = $this->pageHtml('box_hachana1');
        $this->assertStringContainsString('?file='.$upload->id, $boxHtml);
        $this->assertStringContainsString('data-pdf-preview=', $boxHtml);
        $this->assertSame(1, Upload::count());
        $this->assertStringNotContainsString('box_hachana1', PageBlock::where('block_key', 'cyd_10shvat')->value('html'));
    }

    public function test_a_box_added_on_campaign_shows_on_the_matching_date_page(): void
    {
        $this->block($this->datePage, 'dyd19Kislev', '<section class="page" data-page="dyd19Kislev"><div class="sec"><div class="wrap"><h2>19 Kislev</h2><div class="cards"></div></div></div></section>');
        $this->block($this->campaignPage, 'cyd_1920kislev', $this->campaignHtml('cyd_1920kislev', 'ydc1920kislev', 'ydt1920kislev')
            .'<button class="sc" data-go="box_campbox1" data-box="box_campbox1"><b>Farbrengen</b><span>Campaign notes</span></button>');
        $this->block($this->campaignPage, 'box_campbox1', '<section class="page" data-page="box_campbox1"><div class="sec"><div class="wrap"><h2>Farbrengen</h2><div class="boxfiles"></div></div></div></section>');

        $this->assertStringContainsString('data-go="box_campbox1"', $this->pageHtml('dyd19Kislev'));
        $this->assertStringContainsString('Farbrengen', $this->pageHtml('dyd19Kislev'));
        $this->assertStringNotContainsString('box_campbox1', PageBlock::where('block_key', 'dyd19Kislev')->value('html'));
    }

    public function test_stored_box_file_previews_are_safe_to_patch_twice(): void
    {
        $box = $this->block($this->datePage, 'box_hachana1', $this->legacyBoxHtml(4));
        $upload = $this->upload($box, 'story.pdf');
        $box->update(['html' => $this->legacyBoxHtml($upload->id)]);

        $once = \App\Support\Boxes::patchStoredPreviews($box->html, Upload::all());
        $twice = \App\Support\Boxes::patchStoredPreviews($once, Upload::all());

        $this->assertSame($once, $twice);
        $this->assertStringContainsString('cardimg', $once);
        $this->assertSame(1, substr_count($once, 'cardimg'));
    }

    public function test_the_stored_page_migration_is_safe_to_run_twice(): void
    {
        $this->block($this->datePage, 'dyd10Shevat', $this->emptyDateHtml());
        $this->block($this->campaignPage, 'cyd_10shvat', $this->campaignHtml('cyd_10shvat', 'ydc10shvat', 'ydt10shvat'));
        $this->block($this->datePage, 'dytYomKippur', '<section><div class="cards"><div class="card empty-card"><div class="in"><h4>Minhagim</h4></div></div></div></section>');

        SharedPageFiles::patchStoredPages();
        $once = PageBlock::where('block_key', 'dyd10Shevat')->value('html');
        SharedPageFiles::patchStoredPages();
        $twice = PageBlock::where('block_key', 'dyd10Shevat')->value('html');

        $this->assertSame($once, $twice);
        $this->assertStringNotContainsString('empty-card', $once);
        $this->assertStringContainsString('data-img="ydc10shvat"', $once);
        $this->assertStringNotContainsString('empty-card', PageBlock::where('block_key', 'dytYomKippur')->value('html'));
    }

    public function test_two_years_with_their_own_files_are_all_shared_and_each_card_opens_the_page_with_the_file(): void
    {
        $this->block($this->datePage, 'dyd10Shevat', $this->emptyDateHtml());
        $this->block($this->campaignPage, 'cyd_10shvat', $this->campaignHtml('cyd_10shvat', 'ydc10shvat', 'ydt10shvat'));
        $this->block($this->campaignPage, 'cyd_10shvat-2', str_replace('alt="Comic"', 'alt="A New Rebbe"', $this->campaignHtml('cyd_10shvat-2', 'ydc10shvat-2', 'ydt10shvat-2')));

        foreach (['dyd10Shevat', 'cyd_10shvat'] as $key) {
            $html = $this->pageHtml($key);
            $this->assertMatchesRegularExpression('/data-go="cyd_10shvat-2"[^>]*>(?:(?!<\/button>).)*data-img="ydc10shvat-2"/s', $html, $key);
            $this->assertStringNotContainsString('data-img="ydt10shvat-2"', $html, $key);
        }
    }

    public function test_cards_saved_on_the_date_page_twice_are_shown_once_and_patched_once(): void
    {
        $card = fn (string $key, string $img) => \App\Support\FileCards::shared('Comic', $key.' · Comic', $img, $key, 'yomadepagra/comic/08-679-Bo.pdf');
        $this->block($this->datePage, 'dyd10Shevat', '<section class="page" data-page="dyd10Shevat"><div class="sec"><div class="wrap"><h2>10 Shevat</h2><div class="cards">'
            .$card('cyd_10shvat', 'ydc10shvat').$card('cyd_10shvat-2', 'ydc10shvat-2').'</div></div></div></section>');
        $this->block($this->campaignPage, 'cyd_10shvat', $this->campaignHtml('cyd_10shvat', 'ydc10shvat', 'ydt10shvat'));
        $this->block($this->campaignPage, 'cyd_10shvat-2', $this->campaignHtml('cyd_10shvat-2', 'ydc10shvat-2', 'ydt10shvat-2'));

        $this->assertStringNotContainsString('ydc10shvat-2', $this->pageHtml('dyd10Shevat'));
        SharedPageFiles::patchStoredPages();
        $once = PageBlock::pluck('html', 'block_key')->all();
        $this->assertStringNotContainsString('ydc10shvat-2', $once['dyd10Shevat']);
        SharedPageFiles::patchStoredPages();
        $this->assertSame($once, PageBlock::pluck('html', 'block_key')->all());
    }

    public function test_a_file_hidden_or_removed_on_its_own_page_is_not_shown_on_the_matching_page(): void
    {
        $this->block($this->datePage, 'dyd19Kislev', '<section class="page" data-page="dyd19Kislev"><div class="sec"><div class="wrap"><h2>19 Kislev</h2></div></div></section>');
        $campaign = $this->block($this->campaignPage, 'cyd_1920kislev', $this->campaignHtml('cyd_1920kislev', 'ydc1920kislev', 'ydt1920kislev'));
        SharedPageFiles::patchStoredPages();   // the card is saved on the Date page
        $this->assertStringContainsString('ydc1920kislev', $this->pageHtml('dyd19Kislev'));

        foreach (['img:ydc1920kislev', 'link:yomadepagra/comic/08-679-Bo.pdf'] as $ref) {
            \App\Models\PageFileRule::create(['page_block_id' => $campaign->id, 'ref' => $ref, 'removed' => true]);
        }
        $html = $this->pageHtml('dyd19Kislev');
        $this->assertStringNotContainsString('ydc1920kislev', $html);
        $this->assertStringNotContainsString('08-679-Bo', $html);
        $this->assertStringContainsString('ydt1920kislev', $html);
    }

    public function test_a_page_pdf_that_is_also_an_upload_is_one_card_on_the_matching_page(): void
    {
        $this->block($this->datePage, 'dyd19Kislev', '<section class="page" data-page="dyd19Kislev"><div class="sec"><div class="wrap"><h2>19 Kislev</h2></div></div></section>');
        $campaign = $this->block($this->campaignPage, 'cyd_1920kislev', $this->campaignHtml('cyd_1920kislev', 'ydc1920kislev', 'ydt1920kislev'));
        $upload = $this->upload($campaign, '08-679-Bo.pdf');

        $html = $this->pageHtml('dyd19Kislev');
        $this->assertStringNotContainsString('file-card', $html);
        $this->assertSame(1, substr_count($html, 'data-pdf="yomadepagra/comic/08-679-Bo.pdf"'));
        $this->assertStringContainsString('?file='.$upload->id, $this->pageHtml('cyd_1920kislev'));
    }

    public function test_a_pdf_with_no_picture_is_shared_with_a_preview_of_the_uploaded_copy(): void
    {
        $this->block($this->datePage, 'dyd9Adar', '<section class="page" data-page="dyd9Adar"><div class="sec"><div class="wrap"><h2>9 Adar</h2></div></div></section>');
        $campaign = $this->block($this->campaignPage, 'cyd_9adar', '<section class="page" data-page="cyd_9adar"><div class="sec"><div class="wrap"><h2>9 Adar</h2>'
            .'<a class="imgbtn" href="extra/guide.pdf">Print PDF</a><a class="mediachip" href="audio/song.mp3">Song</a></div></div></section>');
        $upload = $this->upload($campaign, 'guide.pdf');

        $html = $this->pageHtml('dyd9Adar');
        $this->assertStringContainsString('data-pdf-preview="/resources/siteApi.php?file='.$upload->id.'"', $html);
        $this->assertStringContainsString('data-pdf="audio/song.mp3"', $html);
        $this->assertStringContainsString('<span class="cardimg filetile" aria-hidden="true">MP3</span>', $html);
        $this->assertStringNotContainsString('data-pdf-preview="audio', $html);
    }

    public function test_file_one_is_not_mistaken_for_file_twelve(): void
    {
        $date = $this->block($this->datePage, 'dyd19Kislev', '<section class="page" data-page="dyd19Kislev"><div class="sec"><div class="wrap"><h2>19 Kislev</h2></div></div></section>');
        $first = $this->upload($date, 'first.pdf');
        $html = '<section class="page" data-page="dyd19Kislev"><div class="sec"><div class="wrap"><h2>19 Kislev</h2><a class="imgbtn" href="/resources/siteApi.php?file='.$first->id.'2">Other</a></div></div></section>';
        $date->update(['html' => $html]);

        $this->assertStringContainsString('data-upload="'.$first->id.'"', $this->pageHtml('dyd19Kislev'));
    }

    public function test_a_word_file_and_a_picture_get_the_right_preview_and_an_odd_title_is_kept(): void
    {
        $box = $this->block($this->datePage, 'box_hachana1', $this->legacyBoxHtml(0));
        $this->block($this->datePage, 'dyd10Shevat', $this->dateWithBox('box_hachana1'));
        $doc = $this->upload($box, 'plan.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $pic = $this->upload($box, 'Win $100 now \\1.png', 'image/png');
        $html = \App\Support\Boxes::addFile($box->html, $doc->id, 'Plan', '', '/resources/siteApi.php?file='.$doc->id, $doc);
        $html = \App\Support\Boxes::addFile($html, $pic->id, 'Prize', '', '/resources/siteApi.php?file='.$pic->id, $pic);
        // what the last migration saved for the Word file
        $html = preg_replace('/<span class="cardimg filetile".*?<\/span>/', '<img class="cardimg" data-pdf-preview="/resources/siteApi.php?file='.$doc->id.'" alt="plan" loading="lazy">', $html);
        $box->update(['html' => $html]);

        $page = $this->pageHtml('box_hachana1');
        $this->assertStringContainsString('<span class="cardimg filetile" aria-hidden="true">DOCX</span>', $page);
        $this->assertStringNotContainsString('data-pdf-preview', $page);
        $this->assertStringContainsString('class="cardimg zoom" src="/resources/siteApi.php?file='.$pic->id.'" alt="Win $100 now \\1"', $page);
        $this->assertSame(2, substr_count($page, 'cardimg'));

        $patched = \App\Support\Boxes::patchStoredPreviews($html, Upload::all());
        $this->assertStringContainsString('filetile', $patched);
        $this->assertSame($patched, \App\Support\Boxes::patchStoredPreviews($patched, Upload::all()));
    }

    public function test_drawing_a_preview_is_not_counted_as_opening_the_file(): void
    {
        $date = $this->block($this->datePage, 'dyd19Kislev', '<section class="page" data-page="dyd19Kislev"><div class="sec"><div class="wrap"><h2>19 Kislev</h2></div></div></section>');
        $upload = $this->upload($date, 'story.pdf');
        $opens = fn () => \App\Models\ContentView::where('kind', 'file')->count();

        $this->asTeacher()->get('/api/content/files/'.$upload->id.'?view=1&preview=1')->assertOk();
        $this->assertSame(0, $opens());
        $this->asTeacher()->get('/api/content/files/'.$upload->id.'?view=1')->assertOk();
        $this->assertSame(1, $opens());
        // asking for the address is always an open
        $this->asTeacher()->getJson('/api/content/files/'.$upload->id.'?preview=1')->assertOk();
        $this->assertSame(2, $opens());
    }

    public function test_awaiting_issue_goes_only_from_a_page_that_has_files(): void
    {
        $note = '<div class="note"><b>Awaiting issue</b>Nothing yet.</div>';
        $this->block($this->datePage, 'dYD1Kislev', '<section class="page" data-page="dYD1Kislev"><div class="sec"><div class="wrap"><h2>1 Kislev</h2>'.$note.'</div></div></section>');
        $this->block($this->campaignPage, 'cyd_1kislev', $this->campaignHtml('cyd_1kislev', 'ydc1kislev', 'ydt1kislev'));
        $this->block($this->datePage, 'dpMishpatim', '<section class="page" data-page="dpMishpatim"><div class="sec"><div class="wrap"><h2>Mishpatim</h2>'.$note.'</div></div></section>');

        $this->assertStringNotContainsString('Awaiting issue', $this->pageHtml('dYD1Kislev'));
        $this->assertStringContainsString('Awaiting issue', $this->pageHtml('dpMishpatim'));
    }

    private function dateWithBox(string $key): string
    {
        return '<section class="page" data-page="dyd10Shevat"><div class="sec"><div class="wrap"><h2>10 Shevat</h2><div class="cards">'
            .'<button class="card" data-go="'.$key.'" data-box="'.$key.'" style="--cc:var(--gold)">'
            .'<div class="ctop"></div><div class="in"><div class="kick">10 Shvat Hachana</div><b>Hachana</b><span>Prepare</span></div></button>'
            .'</div></div></div></section>';
    }

    private function legacyBoxHtml(int $uploadId): string
    {
        $file = $uploadId > 0
            ? '<div class="boxfiles"><a class="boxfile" data-upload="'.$uploadId.'" href="/resources/siteApi.php?file='.$uploadId.'">'
                .'<div class="top"></div><div class="in"><div class="sub">10 Shvat Hachana</div><b>What is a Rebbe Article</b><span>Open this file</span></div></a></div>'
            : '<div class="boxfiles"></div>';

        return '<section class="page" data-page="box_hachana1"><div class="sec"><div class="wrap">'
            .'<div class="sec-h"><div class="eyebrow">10 Shvat Hachana</div><h2>Hachana</h2></div>'
            .$file.'</div></div></section>';
    }

    private function emptyDateHtml(): string
    {
        return '<section class="page" data-page="dyd10Shevat"><div class="sec"><div class="wrap"><h2>10 Shevat</h2><div class="cards">'
            .'<div class="card empty-card"><div class="rw"><span class="ribbon c-gold">YD Niggunim</span></div><div class="in"><h4>YD Niggunim</h4><div class="foot"><span class="pill">Awaiting issue</span><span class="go">Empty</span></div></div></div>'
            .'<div class="card empty-card"><div class="rw"><span class="ribbon c-gold">YD Comics</span></div><div class="in"><h4>YD Comics</h4><div class="foot"><span class="pill">Awaiting issue</span><span class="go">Empty</span></div></div></div>'
            .'<div class="card empty-card"><div class="rw"><span class="ribbon c-gold">YD Stories</span></div><div class="in"><h4>YD Stories</h4><div class="foot"><span class="pill">Awaiting issue</span><span class="go">Empty</span></div></div></div>'
            .'<div class="card empty-card"><div class="rw"><span class="ribbon c-gold">YD Timelines</span></div><div class="in"><h4>YD Timelines</h4><div class="foot"><span class="pill">Awaiting issue</span><span class="go">Empty</span></div></div></div>'
            .'</div></div></div></section>';
    }

    private function campaignHtml(string $key, string $comic, string $timeline): string
    {
        $comicHtml = $comic === '' ? '' : '<div class="pagerow"><figure class="pageimg"><img class="zoom" data-img="'.$comic.'" alt="Comic" loading="lazy"></figure></div>'
            .'<div class="imgbtns"><a class="imgbtn" href="yomadepagra/comic/08-679-Bo.pdf">Print PDF</a></div>';
        $timelineHtml = '<div class="pagerow"><figure class="pageimg"><img class="zoom" data-img="'.$timeline.'" alt="Timeline" loading="lazy"></figure></div>'
            .'<div class="imgbtns"><a class="imgbtn" href="yomadepagra/timeline/08-639-Bo.pdf">Print PDF</a></div>';

        return '<section class="page" data-page="'.$key.'"><div class="sec"><div class="wrap"><h2>'.$key.'</h2>'.$comicHtml.$timelineHtml.'</div></div></section>';
    }

    private function block(Page $page, string $key, string $html): PageBlock
    {
        return PageBlock::create([
            'page_id' => $page->id,
            'site_id' => $this->site->id,
            'block_key' => $key,
            'position' => 0,
            'html' => $html,
        ]);
    }

    private function upload(PageBlock $block, string $name, string $mime = 'application/pdf'): Upload
    {
        Storage::disk('public')->put('uploads/'.$block->block_key.'/'.$name, 'pdf');
        $upload = Upload::create([
            'site_id' => $this->site->id,
            'original_name' => $name,
            'stored_path' => 'uploads/'.$block->block_key.'/'.$name,
            'size' => 3,
            'mime_type' => $mime,
            'page_key' => $block->block_key,
            'page_block_id' => $block->id,
            'uploaded_by' => User::factory()->create(['role' => 'hq_admin'])->id,
        ]);
        $upload->permissions()->create(['role' => 'teacher', 'mode' => 'always']);

        return $upload;
    }

    private function pageHtml(string $key): string
    {
        return $this->asTeacher()->getJson('/api/content/pages/'.$key)->assertOk()->json('html');
    }

    private function asTeacher(): static
    {
        return $this->withToken('site-token')->withHeaders([
            'X-Resources-Email' => 'teach@example.org',
            'X-Resources-Role' => 'Teacher',
        ]);
    }
}
