<?php

namespace Tests\Feature;

use App\Models\Rally;
use App\Models\RallyCheck;
use App\Models\RallyLearner;
use App\Models\User;
use App\Support\ParshaWeeks;
use App\Support\RallyPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RallyChecklistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.api_token' => 'site-token']);
    }

    public function test_the_seed_is_127_individual_rallies_in_date_order_and_none_is_current(): void
    {
        $this->assertSame(127, Rally::query()->count());
        $this->assertSame(0, Rally::query()->where('is_current', true)->count());
        $this->assertSame(0, Rally::query()->whereNotNull('used_at')->count());
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('rally_sichos'));

        $ordered = Rally::query()->orderBy('sort_key')->orderBy('id')->get();
        $this->assertSame($ordered->pluck('id')->all(), Rally::query()->orderBy('position')->pluck('id')->all());
        $first = $ordered->first();
        $this->assertSame('ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג', $first->title);
        $this->assertSame('ד\' תשרי', $first->hebrew_date);
        $this->assertSame('תשמ"ג', $first->hebrew_year);
        $this->assertSame(9, $first->pages);
        $this->assertSame(
            'https://drive.google.com/file/d/1srVsvLcaHTi3TUbif4IMIMnCpl092vK6/view',
            $first->links[0]['href'],
        );

        $titles = Rally::query()->pluck('title');
        $this->assertSame(127, $titles->unique()->count());
        $this->assertTrue($titles->contains('כ"ו אלול, אחרי מנחה, שיחה לצבאות ה\' תשמ"ב'));
        $this->assertTrue($titles->contains('ל"ג בעומר, שיחה בעת הפאראד תשי"ג'));
    }

    public function test_a_teacher_marks_and_unmarks_only_their_own_rallies_and_reads_the_sichos_here(): void
    {
        $first = Rally::query()->where('title', 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג')->firstOrFail();
        $second = Rally::query()->where('title', 'ה\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשד"מ')->firstOrFail();

        $this->asPerson('ada@example.org', 'Teacher', 'Ada Cohen')
            ->postJson('/api/content/rallies/'.$first->id.'/learnt', ['learnt' => true])
            ->assertOk()
            ->assertJson(['learnt' => true]);
        $this->asPerson('ada@example.org', 'Teacher', 'Ada Cohen')
            ->postJson('/api/content/rallies/'.$second->id.'/learnt', ['learnt' => true])
            ->assertOk();
        $this->asPerson('boaz@example.org', 'Teacher', 'Boaz Levi')
            ->postJson('/api/content/rallies/'.$second->id.'/learnt', ['learnt' => true])
            ->assertOk();
        $this->asPerson('ada@example.org', 'Teacher', 'Ada Cohen')
            ->postJson('/api/content/rallies/'.$first->id.'/learnt', ['learnt' => false])
            ->assertOk()
            ->assertJson(['learnt' => false]);

        $ada = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/rallies')->assertOk()->json();
        $boaz = $this->asPerson('boaz@example.org', 'Teacher')->getJson('/api/content/rallies')->assertOk()->json();
        $this->assertNull($ada['current_id']);
        $this->assertFalse($this->byTitle($ada, $first->title)['learnt']);
        $this->assertTrue($this->byTitle($ada, $second->title)['learnt']);
        $this->assertFalse($this->byTitle($boaz, $first->title)['learnt']);
        $this->assertTrue($this->byTitle($boaz, $second->title)['learnt']);
        $this->assertSame('learned', $this->byTitle($ada, $second->title)['status']);
        $this->assertSame('not_scheduled', $this->byTitle($ada, $first->title)['status']);
        $this->assertSame(1, $ada['progress']['total_learned']);
        $this->assertSame(127, $ada['progress']['total']);
        $this->assertSame(0, $ada['progress']['scheduled_total']);

        $encoded = json_encode($ada);
        $this->assertStringNotContainsString('boaz@example.org', $encoded);
        $this->assertStringNotContainsString('berel.me', $encoded);
        $this->assertStringNotContainsString('drive.google.com', $encoded);
        $yiddish = $this->byTitle($ada, $first->title)['links'][0];
        $this->assertSame('אידיש', $yiddish['label']);
        $this->assertSame('1srVsvLcaHTi3TUbif4IMIMnCpl092vK6', $yiddish['file']);
        $this->assertNull($yiddish['href']);
        $english = $this->byTitle($ada, $first->title)['links'][1];
        $this->assertSame('English', $english['label']);
        $this->assertSame('sie-2518358', $english['article']);
        $this->assertNull($english['href']);
        $article = $this->asPerson('ada@example.org', 'Teacher')
            ->getJson('/api/content/rallies/articles/sie-2518358')
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('Members of Tzivos Hashem are gathered together', $article);
        $this->assertStringNotContainsString('<script', $article);
        $this->assertStringNotContainsString('href=', $article);
        $this->asPerson('boaz@example.org', 'Base Commander')->getJson('/api/content/rallies/articles/sie-2518358')->assertOk();
        $this->assertStringContainsString('ashreinu.app', $this->byTitle($ada, $first->title)['links'][3]['embed']);
        $this->assertStringContainsString('videos.jem.tv', $this->byTitle($ada, $first->title)['links'][4]['embed']);
        $this->assertStringNotContainsString('link.jem.tv', $encoded);
        $this->assertStringContainsString('clip=6448', $encoded);

        $disabledTitle = 'יום ד\' דחה"ס, ב\' דחוה"מ, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג';
        $disabled = $this->byTitle($ada, $disabledTitle)['links'][0];
        $this->assertSame('אידיש', $disabled['label']);
        $this->assertNull($disabled['file']);
        $this->assertNull($disabled['embed']);
        $this->assertNull($disabled['href']);

        $this->asPerson('ada@example.org', 'Principal')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('ada@example.org', 'Teacher')->postJson('/api/content/rallies', ['title' => 'Nope'])->assertStatus(405);
        $this->assertSame(127, Rally::query()->count());
    }

    public function test_every_signed_in_role_and_a_signed_out_visitor_can_read_the_rally_list(): void
    {
        $id = '1srVsvLcaHTi3TUbif4IMIMnCpl092vK6';

        $list = $this->asPerson('shimmy@example.org', 'Headquarters', 'Rabbi Shimmy Weinbaum')
            ->getJson('/api/content/rallies')
            ->assertOk()
            ->json();
        $this->assertNotEmpty($list['rallies']);
        $this->asPerson('shimmy@example.org', 'Headquarters')
            ->postJson('/api/content/rallies/'.$list['rallies'][0]['id'].'/learnt', ['learnt' => true])
            ->assertOk()
            ->assertJson(['learnt' => true]);
        $this->asPerson('shimmy@example.org', 'Headquarters')->get('/api/content/rallies/files/'.$id)->assertOk();
        $this->asPerson('shimmy@example.org', 'Headquarters')
            ->getJson('/api/content/rallies/articles/sie-2518358')
            ->assertOk();

        User::factory()->create(['email' => 'admin.hq@example.org', 'role' => 'hq_admin', 'mashpia_role' => 'Headquarters']);
        User::factory()->create(['email' => 'staff.hq@example.org', 'role' => 'hq_staff', 'mashpia_role' => 'Headquarters']);
        $this->asPerson('admin.hq@example.org', 'Headquarters')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('staff.hq@example.org', 'Headquarters')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('label.admin@example.org', 'HQ admin')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('label.staff@example.org', 'HQ staff')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('label.keys@example.org', 'hq_admin')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('label.keys2@example.org', 'hq_staff')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('label.hq@example.org', 'HQ')->getJson('/api/content/rallies')->assertOk();

        $this->asPerson('boaz@example.org', 'Base Commander')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('bases@example.org', 'Base commanders')->getJson('/api/content/rallies')->assertOk();
        $base = User::factory()->create([
            'email' => 'base@example.org',
            'role' => 'base',
            'mashpia_role' => 'Base Commander',
        ]);
        $this->asPerson($base->email, 'Base Commander')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('dana@example.org', 'Director')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('multi@example.org', 'Multiple Positions')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('news@example.org', 'News Site')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('news2@example.org', 'News site')->get('/api/content/rallies/files/'.$id)->assertOk();
        $this->asPerson('parent@example.org', '')->getJson('/api/content/rallies')->assertOk();

        $guest = $this->flushHeaders()->withToken('site-token')->getJson('/api/content/rallies')->assertOk()->json();
        $this->assertNotEmpty($guest['rallies']);
        $this->assertSame(0, $guest['progress']['total_learned']);
        $this->flushHeaders()->withToken('site-token')->get('/api/content/rallies/files/'.$id)->assertOk();
        $this->flushHeaders()->withToken('site-token')->getJson('/api/content/rallies/articles/sie-2518358')->assertOk();
    }

    public function test_any_signed_in_role_can_toggle_learnt_and_a_signed_out_visitor_cannot(): void
    {
        $rally = Rally::query()->where('title', 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג')->firstOrFail();

        $this->asPerson('boaz@example.org', 'Base Commander', 'Boaz Levi')
            ->postJson('/api/content/rallies/'.$rally->id.'/learnt', ['learnt' => true])
            ->assertOk()
            ->assertJson(['learnt' => true]);
        $boaz = $this->asPerson('boaz@example.org', 'Base Commander')->getJson('/api/content/rallies')->assertOk()->json();
        $this->assertTrue($this->byTitle($boaz, $rally->title)['learnt']);
        $this->assertSame(1, $boaz['progress']['total_learned']);

        $this->asPerson('parent@example.org', 'Parent', 'Parent One')
            ->postJson('/api/content/rallies/'.$rally->id.'/learnt', ['learnt' => true])
            ->assertOk();
        $parent = $this->asPerson('parent@example.org', 'Parent')->getJson('/api/content/rallies')->assertOk()->json();
        $this->assertTrue($this->byTitle($parent, $rally->title)['learnt']);

        $this->flushHeaders()->withToken('site-token')
            ->postJson('/api/content/rallies/'.$rally->id.'/learnt', ['learnt' => true])
            ->assertUnauthorized();
        $guest = $this->flushHeaders()->withToken('site-token')->getJson('/api/content/rallies')->assertOk()->json();
        $this->assertFalse($this->byTitle($guest, $rally->title)['learnt']);
    }

    public function test_a_sicha_pdf_opens_in_the_viewer_for_anyone_reading_the_site(): void
    {
        $id = '1srVsvLcaHTi3TUbif4IMIMnCpl092vK6';
        $open = $this->asPerson('ada@example.org', 'Teacher')->get('/api/content/rallies/files/'.$id);
        $open->assertOk();
        $path = $open->baseResponse->getFile()->getPathname();
        $this->assertStringEndsWith($id.'.pdf', $path);
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($path));
        $this->assertStringContainsString('inline', (string) $open->headers->get('content-disposition'));
        $this->assertStringContainsString('no-store', (string) $open->headers->get('cache-control'));

        $this->asPerson('boaz@example.org', 'Base Commander')->get('/api/content/rallies/files/'.$id)->assertOk();
        $this->asPerson('dana@example.org', 'Director')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('news@example.org', 'News Site')->get('/api/content/rallies/files/'.$id)->assertOk();
        $this->flushHeaders()->withToken('site-token')->get('/api/content/rallies/files/'.$id)->assertOk();
        $this->flushHeaders()->get('/api/content/rallies/files/'.$id)->assertUnauthorized();
        $this->asPerson('ada@example.org', 'Teacher')->get('/api/content/rallies/files/not-a-real-file')->assertNotFound();
    }

    public function test_the_last_english_articles_open_on_our_site(): void
    {
        $ada = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/rallies')->assertOk()->json();

        $sukkosTitle = 'יום ד\' דחה"ס, ב\' דחוה"מ, אחרי מנחה, שיחה לצבאות ה\' תשנ"ב';
        $week4 = $this->linkMatching($ada, $sukkosTitle, 'article', 'chabad-2466880');
        $this->assertSame('English', $week4['label']);
        $this->assertNull($week4['href']);
        $sukkos = $this->asPerson('ada@example.org', 'Teacher')
            ->getJson('/api/content/rallies/articles/chabad-2466880')
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('4th Day of Sukkos, 5752', $sukkos);
        $this->assertStringContainsString('skin of the Leviathan', $sukkos);
        $this->assertStringNotContainsString('href=', $sukkos);

        $fifthTitle = 'יום ה\' דחה"ס, ג\' דחוה"מ, אחרי מנחה, שיחה לצבאות ה\' תנש"א';
        $week6 = $this->linkMatching($ada, $fifthTitle, 'article', 'chabad-2497598');
        $this->assertSame('English', $week6['label']);
        $fifth = $this->asPerson('ada@example.org', 'Teacher')
            ->getJson('/api/content/rallies/articles/chabad-2497598')
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('5th Day of Sukkos, 5751', $fifth);
        $this->assertStringContainsString('We Want Mashiach Now', $fifth);

        $tevesTitle = 'בדר"ח טבת, אור לנר ח\' דחנוכה, אחרי מנחה שיחה לצבאות ה\' תשמ"ה';
        $week16 = $this->linkMatching($ada, $tevesTitle, 'article', 'sie-2518538');
        $this->assertSame('English', $week16['label']);
        $teves = $this->asPerson('ada@example.org', 'Teacher')
            ->getJson('/api/content/rallies/articles/sie-2518538')
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('1st Day of Rosh Chodesh Teves, 5745', $teves);

        $elulTitle = 'כ"ו אלול, אחרי מנחה, שיחה לצבאות ה\' תשמ"ב';
        $week50 = $this->linkMatching($ada, $elulTitle, 'article', 'chabad-2537575');
        $this->assertSame('English', $week50['label']);
        $elul = $this->asPerson('ada@example.org', 'Teacher')
            ->getJson('/api/content/rallies/articles/chabad-2537575')
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('26th Day of Elul, 5742', $elul);

        $pdfTitle = 'בדר"ח טבת, אור לנר ח\' דחנוכה, אחרי מנחה, שיחה לצבאות ה\' ברחבי תבל תנש"א';
        $week17 = $this->linkMatching($ada, $pdfTitle, 'file', 'ebBJ11160290');
        $this->assertSame('English', $week17['label']);
        $pdf = $this->asPerson('ada@example.org', 'Teacher')->get('/api/content/rallies/files/ebBJ11160290');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($pdf->baseResponse->getFile()->getPathname()));

        $lagTitle = 'ל"ג בעומר, שיחה בעת הפאראד תשי"ז';
        $video = $this->linkMatching($ada, $lagTitle, 'embed', 'https://hls-vod-cdn.chabad.org/vod/_definst_/smil:smil_cache1/64/6401203.smil/playlist.m3u8?v=22120841');
        $this->assertSame('Video (2:21)', $video['label']);

        $leaving = [];
        foreach ($ada['rallies'] as $rally) {
            foreach ($rally['links'] as $link) {
                if ($link['href'] !== null) {
                    $leaving[] = $rally['title'].' '.$link['label'].' '.$link['href'];
                }
            }
        }
        $this->assertSame([], $leaving);
    }

    public function test_only_an_hq_admin_picks_one_rally_of_the_week_and_used_rallies_leave_the_available_list(): void
    {
        $first = Rally::query()->where('title', 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג')->firstOrFail();
        $second = Rally::query()->where('title', 'ה\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשד"מ')->firstOrFail();
        $admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);
        $staff = User::factory()->create(['email' => 'staff@example.org', 'role' => 'hq_staff']);
        $teacher = User::factory()->create(['email' => 'teach@example.org', 'role' => 'teacher']);

        $this->actingAs($teacher)->post(route('admin.rallies.current', $first))->assertRedirect(route('login'));
        $this->assertFalse($first->fresh()->is_current);
        $this->assertGuest();

        $this->actingAs($staff)->post(route('admin.rallies.current', $first))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.rallies.progress'))->assertForbidden();

        $this->actingAs($admin)->post(route('admin.rallies.current', $second))->assertRedirect(route('admin.rallies'));
        $this->assertTrue($second->fresh()->is_current);
        $this->assertSame(ParshaWeeks::current(), $second->fresh()->week_of);
        $this->assertSame(1, Rally::query()->where('is_current', true)->count());

        $page = $this->actingAs($admin)->get(route('admin.rallies'))->assertOk();
        $page->assertSee('Rally of the Week');
        $page->assertSee('Available rallies');
        $page->assertSee('Past weeks');
        $page->assertSee('Pick as Rally of the Week');
        $page->assertSee($second->title);
        $page->assertSee('Change week');
        $page->assertSee('Remove');

        $shown = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/rallies')->assertOk()->json();
        $this->assertSame($second->id, $shown['current_id']);
        $this->assertTrue($this->byTitle($shown, $second->title)['current']);
        $this->assertSame('this_week', $this->byTitle($shown, $second->title)['status']);
        $this->assertSame(1, $shown['progress']['scheduled_total']);
        $this->assertSame(1, $shown['progress']['this_week']);
        $this->assertSame(0, $shown['progress']['missed']);

        $this->travel(1)->weeks();
        $this->actingAs($admin)->post(route('admin.rallies.current', $first))->assertRedirect(route('admin.rallies'));
        $this->assertTrue($first->fresh()->is_current);
        $this->assertFalse($second->fresh()->is_current);
        $this->assertNotNull($second->fresh()->used_at);
        $this->assertSame(2, Rally::query()->whereNotNull('used_at')->count());

        $this->actingAs($admin)->post(route('admin.rallies.current', $second))->assertRedirect(route('admin.rallies'));
        $this->assertTrue($first->fresh()->is_current);

        $this->actingAs($admin)->post(route('admin.rallies.restore', $second))->assertRedirect(route('admin.rallies'));
        $this->assertNull($second->fresh()->used_at);
        $this->assertFalse($second->fresh()->is_current);

        $this->actingAs($admin)->get(route('admin.rallies'))->assertSee('Available rallies');
    }

    public function test_teacher_progress_counts_learned_missed_and_not_scheduled_and_hq_sees_each_teacher(): void
    {
        $first = Rally::query()->where('title', 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג')->firstOrFail();
        $second = Rally::query()->where('title', 'ה\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשד"מ')->firstOrFail();
        $ahead = Rally::query()->where('title', 'כ"ו אלול, אחרי מנחה, שיחה לצבאות ה\' תשמ"ב')->firstOrFail();
        $admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);
        User::factory()->create(['email' => 'teach@example.org', 'name' => 'Teach One', 'role' => 'teacher']);

        $this->actingAs($admin)->post(route('admin.rallies.current', $first));
        $this->travel(1)->weeks();
        $this->actingAs($admin)->post(route('admin.rallies.current', $second));

        $this->asPerson('ada@example.org', 'Teacher', 'Ada Cohen')
            ->postJson('/api/content/rallies/'.$second->id.'/learnt', ['learnt' => true]);
        $this->asPerson('ada@example.org', 'Teacher', 'Ada Cohen')
            ->postJson('/api/content/rallies/'.$ahead->id.'/learnt', ['learnt' => true]);
        $this->asPerson('pnina@example.org', 'Principal', 'Pnina Rosen')
            ->postJson('/api/content/rallies/'.$first->id.'/learnt', ['learnt' => true]);

        $ada = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/rallies')->assertOk()->json();
        $this->assertSame(1, $ada['progress']['scheduled_learned']);
        $this->assertSame(2, $ada['progress']['scheduled_total']);
        $this->assertSame(2, $ada['progress']['total_learned']);
        $this->assertSame(127, $ada['progress']['total']);
        $this->assertSame(2, $ada['progress']['learned']);
        $this->assertSame(0, $ada['progress']['this_week']);
        $this->assertSame(1, $ada['progress']['missed']);
        $this->assertSame(124, $ada['progress']['not_scheduled']);
        $this->assertSame('missed', $this->byTitle($ada, $first->title)['status']);
        $this->assertSame('learned', $this->byTitle($ada, $second->title)['status']);
        $this->assertSame('learned', $this->byTitle($ada, $ahead->title)['status']);

        $pnina = $this->asPerson('pnina@example.org', 'Principal')->getJson('/api/content/rallies')->assertOk()->json();
        $this->assertSame(1, $pnina['progress']['learned']);
        $this->assertSame(1, $pnina['progress']['this_week']);
        $this->assertSame(0, $pnina['progress']['missed']);
        $this->assertSame('this_week', $this->byTitle($pnina, $second->title)['status']);

        $progress = $this->actingAs($admin)->get(route('admin.rallies.progress'))->assertOk();
        $progress->assertSeeInOrder(['This week', 'Missed', 'Not scheduled yet']);
        $progress->assertSee('ada@example.org')->assertSee('pnina@example.org')->assertSee('teach@example.org');
        $progress->assertSee('Scheduled weeks done')->assertSee('Total rallies learned');

        $learner = RallyLearner::query()->where('email', 'ada@example.org')->firstOrFail();
        $detail = $this->actingAs($admin)->get(route('admin.rallies.learner', ['learner' => $learner, 'tab' => 'all']))->assertOk();
        $detail->assertSeeInOrder(['Learned', 'Missed', 'This week', 'Not scheduled yet']);
        $detail->assertSee($second->title)->assertSee($first->title)->assertSee($ahead->title);
        $this->assertSame(2, RallyCheck::query()->where('rally_learner_id', $learner->id)->count());
    }

    public function test_an_hq_admin_can_delete_an_unused_rally_after_confirming(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        $rally = Rally::query()->where('title', 'ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג')->firstOrFail();
        $this->actingAs($admin)->delete(route('admin.rallies.destroy', $rally))->assertRedirect(route('admin.rallies'));
        $this->assertNull(Rally::query()->find($rally->id));
        $this->assertSame(126, Rally::query()->count());
    }

    public function test_campaign_and_hiskashrus_json_include_the_rallies_card(): void
    {
        $file = base_path('../src/data/pages/campaign.json');
        $this->assertFileExists($file);
        $bundle = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('data-go="rally-week"', $bundle['campaign']);
        $this->assertStringContainsString('>Rallies</span>', $bundle['campaign']);
        $this->assertStringContainsString('data-go="rally-week"', $bundle['cHiskashrus']);
        $this->assertStringContainsString('<b>Rallies</b>', $bundle['cHiskashrus']);
        $this->assertSame($bundle['campaign'], RallyPages::campaignHtml($bundle['campaign']));
        $this->assertSame($bundle['cHiskashrus'], RallyPages::hiskashrusHtml($bundle['cHiskashrus']));
    }

    /** @param  array<string, mixed>  $body */
    private function linkMatching(array $body, string $title, string $field, string $value): array
    {
        foreach ($this->byTitle($body, $title)['links'] as $link) {
            if (($link[$field] ?? null) === $value) {
                return $link;
            }
        }
        $this->fail('Missing '.$title.' '.$field.' '.$value);

        return [];
    }

    /** @param  array<string, mixed>  $body */
    private function byTitle(array $body, string $title): array
    {
        foreach ($body['rallies'] as $rally) {
            if ($rally['title'] === $title) {
                return $rally;
            }
        }
        $this->fail('Missing '.$title);

        return [];
    }

    private function asPerson(string $email, string $role, ?string $name = null)
    {
        $headers = ['X-Resources-Email' => $email, 'X-Resources-Role' => $role];
        if ($name !== null) {
            $headers['X-Resources-Name'] = $name;
        }

        return $this->withToken('site-token')->withHeaders($headers);
    }
}
