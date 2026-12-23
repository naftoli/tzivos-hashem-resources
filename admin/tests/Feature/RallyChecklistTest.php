<?php

namespace Tests\Feature;

use App\Models\Rally;
use App\Models\RallyCheck;
use App\Models\RallyLearner;
use App\Models\RallySicha;
use App\Models\User;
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

    public function test_the_seed_is_the_project_rallies_list_and_none_is_current(): void
    {
        $this->assertSame(50, Rally::query()->count());
        $this->assertSame(127, RallySicha::query()->count());
        $this->assertSame(0, Rally::query()->where('is_current', true)->count());

        $week = Rally::query()->where('week_label', 'Week 1')->with('sichos')->firstOrFail();
        $this->assertSame('פ\' וילך', $week->parsha);
        $this->assertSame('ח\' תשרי ה\'תשפ"ז', $week->hebrew_date);
        $this->assertSame('ט"ז טבת ה\'תשפ"ז', Rally::query()->where('week_label', 'Week 15')->value('hebrew_date'));
        $this->assertSame('כ"ז אדר א\' – ד\' אדר ב\' ה\'תשפ"ז', Rally::query()->where('week_label', 'Week 25')->value('hebrew_date'));
        $this->assertSame(0, Rally::query()->where('hebrew_date', 'like', '%תשפ"ו%')->count());
        $this->assertSame('ד\' תשרי, אחרי מנחה, שיחה לצבאות ה\' תשמ"ג', $week->sichos[0]->title);
        $this->assertSame(9, $week->sichos[0]->pages);
        $this->assertSame(
            'https://drive.google.com/file/d/1srVsvLcaHTi3TUbif4IMIMnCpl092vK6/view',
            $week->sichos[0]->links[0]['href'],
        );
    }

    public function test_a_teacher_marks_and_unmarks_only_their_own_rallies_and_reads_the_sichos_here(): void
    {
        $week1 = Rally::query()->where('week_label', 'Week 1')->firstOrFail();
        $week2 = Rally::query()->where('week_label', 'Week 2')->firstOrFail();

        $this->asPerson('ada@example.org', 'Teacher', 'Ada Cohen')
            ->postJson('/api/content/rallies/'.$week1->id.'/learnt', ['learnt' => true])
            ->assertOk()
            ->assertJson(['learnt' => true]);
        $this->asPerson('ada@example.org', 'Teacher', 'Ada Cohen')
            ->postJson('/api/content/rallies/'.$week2->id.'/learnt', ['learnt' => true])
            ->assertOk();
        $this->asPerson('boaz@example.org', 'Teacher', 'Boaz Levi')
            ->postJson('/api/content/rallies/'.$week2->id.'/learnt', ['learnt' => true])
            ->assertOk();
        $this->asPerson('ada@example.org', 'Teacher', 'Ada Cohen')
            ->postJson('/api/content/rallies/'.$week1->id.'/learnt', ['learnt' => false])
            ->assertOk()
            ->assertJson(['learnt' => false]);

        $ada = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/rallies')->assertOk()->json();
        $boaz = $this->asPerson('boaz@example.org', 'Teacher')->getJson('/api/content/rallies')->assertOk()->json();
        $this->assertNull($ada['current_id']);
        $this->assertFalse($this->byWeek($ada, 'Week 1')['learnt']);
        $this->assertTrue($this->byWeek($ada, 'Week 2')['learnt']);
        $this->assertFalse($this->byWeek($boaz, 'Week 1')['learnt']);
        $this->assertTrue($this->byWeek($boaz, 'Week 2')['learnt']);

        $encoded = json_encode($ada);
        $this->assertStringNotContainsString('boaz@example.org', $encoded);
        $this->assertStringNotContainsString('berel.me', $encoded);
        $this->assertStringNotContainsString('drive.google.com', $encoded);
        $yiddish = $this->byWeek($ada, 'Week 1')['sichos'][0]['links'][0];
        $this->assertSame('אידיש', $yiddish['label']);
        $this->assertSame('1srVsvLcaHTi3TUbif4IMIMnCpl092vK6', $yiddish['file']);
        $this->assertNull($yiddish['href']);
        $english = $this->byWeek($ada, 'Week 1')['sichos'][0]['links'][1];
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
        $this->asPerson('boaz@example.org', 'Base Commander')->getJson('/api/content/rallies/articles/sie-2518358')->assertForbidden();
        $this->assertStringContainsString('ashreinu.app', $this->byWeek($ada, 'Week 1')['sichos'][0]['links'][3]['embed']);
        $this->assertStringContainsString('videos.jem.tv', $this->byWeek($ada, 'Week 1')['sichos'][0]['links'][4]['embed']);
        $this->assertStringNotContainsString('link.jem.tv', $encoded);
        $this->assertStringContainsString('clip=6448', $encoded);

        $disabled = $this->byWeek($ada, 'Week 3')['sichos'][0]['links'][0];
        $this->assertSame('אידיש', $disabled['label']);
        $this->assertNull($disabled['file']);
        $this->assertNull($disabled['embed']);
        $this->assertNull($disabled['href']);

        $this->asPerson('ada@example.org', 'Principal')->getJson('/api/content/rallies')->assertOk();
        $this->asPerson('ada@example.org', 'Teacher')->postJson('/api/content/rallies', ['week_label' => 'Nope'])->assertStatus(405);
        $this->assertSame(50, Rally::query()->count());
    }

    public function test_headquarters_can_open_the_rally_checklist_and_other_roles_still_cannot(): void
    {
        $id = '1srVsvLcaHTi3TUbif4IMIMnCpl092vK6';

        $week = Rally::query()->where('week_label', 'Week 1')->firstOrFail();
        $list = $this->asPerson('shimmy@example.org', 'Headquarters', 'Rabbi Shimmy Weinbaum')
            ->getJson('/api/content/rallies')
            ->assertOk()
            ->json();
        $this->assertSame('Week 1', $list['rallies'][0]['week']);
        $this->asPerson('shimmy@example.org', 'Headquarters')
            ->postJson('/api/content/rallies/'.$week->id.'/learnt', ['learnt' => true])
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

        $this->asPerson('boaz@example.org', 'Base Commander')->getJson('/api/content/rallies')->assertForbidden();
        $this->asPerson('bases@example.org', 'Base commanders')->getJson('/api/content/rallies')->assertForbidden();
        $base = User::factory()->create([
            'email' => 'base@example.org',
            'role' => 'base',
            'mashpia_role' => 'Base Commander',
        ]);
        $this->asPerson($base->email, 'Base Commander')->getJson('/api/content/rallies')->assertForbidden();
        $this->asPerson('dana@example.org', 'Director')->getJson('/api/content/rallies')->assertForbidden();
        $this->asPerson('multi@example.org', 'Multiple Positions')->getJson('/api/content/rallies')->assertForbidden();
        $this->asPerson('news@example.org', 'News Site')->getJson('/api/content/rallies')->assertForbidden();
        $this->asPerson('news2@example.org', 'News site')->get('/api/content/rallies/files/'.$id)->assertForbidden();
    }

    public function test_a_sicha_pdf_opens_in_the_viewer_for_a_teacher_and_not_for_anyone_else(): void
    {
        $id = '1srVsvLcaHTi3TUbif4IMIMnCpl092vK6';
        $open = $this->asPerson('ada@example.org', 'Teacher')->get('/api/content/rallies/files/'.$id);
        $open->assertOk();
        $path = $open->baseResponse->getFile()->getPathname();
        $this->assertStringEndsWith($id.'.pdf', $path);
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($path));
        $this->assertStringContainsString('inline', (string) $open->headers->get('content-disposition'));
        $this->assertStringContainsString('no-store', (string) $open->headers->get('cache-control'));

        $this->asPerson('boaz@example.org', 'Base Commander')->get('/api/content/rallies/files/'.$id)->assertForbidden();
        $this->asPerson('dana@example.org', 'Director')->getJson('/api/content/rallies')->assertForbidden();
        $this->asPerson('news@example.org', 'News Site')->get('/api/content/rallies/files/'.$id)->assertForbidden();
        $this->flushHeaders()->get('/api/content/rallies/files/'.$id)->assertUnauthorized();
        $this->asPerson('ada@example.org', 'Teacher')->get('/api/content/rallies/files/not-a-real-file')->assertNotFound();
    }

    public function test_the_last_english_articles_open_on_our_site(): void
    {
        $ada = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/rallies')->assertOk()->json();

        $week4 = $this->linkMatching($ada, 'Week 4', 'article', 'chabad-2466880');
        $this->assertSame('English', $week4['label']);
        $this->assertNull($week4['href']);
        $sukkos = $this->asPerson('ada@example.org', 'Teacher')
            ->getJson('/api/content/rallies/articles/chabad-2466880')
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('4th Day of Sukkos, 5752', $sukkos);
        $this->assertStringContainsString('skin of the Leviathan', $sukkos);
        $this->assertStringNotContainsString('href=', $sukkos);

        $week6 = $this->linkMatching($ada, 'Week 6', 'article', 'chabad-2497598');
        $this->assertSame('English', $week6['label']);
        $this->assertNull($week6['href']);
        $fifth = $this->asPerson('ada@example.org', 'Teacher')
            ->getJson('/api/content/rallies/articles/chabad-2497598')
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('5th Day of Sukkos, 5751', $fifth);
        $this->assertStringContainsString('We Want Mashiach Now', $fifth);

        $week16 = $this->linkMatching($ada, 'Week 16', 'article', 'sie-2518538');
        $this->assertSame('English', $week16['label']);
        $this->assertNull($week16['href']);
        $teves = $this->asPerson('ada@example.org', 'Teacher')
            ->getJson('/api/content/rallies/articles/sie-2518538')
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('1st Day of Rosh Chodesh Teves, 5745', $teves);
        $this->assertStringContainsString('At every gathering of Jews', $teves);
        $this->assertStringNotContainsString('href=', $teves);

        $week50 = $this->linkMatching($ada, 'Week 50', 'article', 'chabad-2537575');
        $this->assertSame('English', $week50['label']);
        $this->assertNull($week50['href']);
        $elul = $this->asPerson('ada@example.org', 'Teacher')
            ->getJson('/api/content/rallies/articles/chabad-2537575')
            ->assertOk()
            ->json('html');
        $this->assertStringContainsString('26th Day of Elul, 5742', $elul);
        $this->assertStringContainsString('days of Selichos', $elul);
        $this->assertStringNotContainsString('Nitzavim Vayeilech', $elul);

        $week17 = $this->linkMatching($ada, 'Week 17', 'file', 'ebBJ11160290');
        $this->assertSame('English', $week17['label']);
        $this->assertSame('ebBJ11160290', $week17['file']);
        $this->assertNull($week17['article']);
        $this->assertNull($week17['href']);
        $pdf = $this->asPerson('ada@example.org', 'Teacher')->get('/api/content/rallies/files/ebBJ11160290');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', (string) file_get_contents($pdf->baseResponse->getFile()->getPathname()));

        $video = $this->linkMatching($ada, 'Week 27', 'embed', 'https://hls-vod-cdn.chabad.org/vod/_definst_/smil:smil_cache1/64/6401203.smil/playlist.m3u8?v=22120841');
        $this->assertSame('Video (2:21)', $video['label']);
        $this->assertNull($video['href']);

        $leaving = [];
        foreach ($ada['rallies'] as $rally) {
            foreach ($rally['sichos'] as $sicha) {
                foreach ($sicha['links'] as $link) {
                    if ($link['href'] !== null) {
                        $leaving[] = $rally['week'].' '.$link['label'].' '.$link['href'];
                    }
                }
            }
        }
        $this->assertSame([], $leaving);
    }

    public function test_only_an_hq_admin_sets_the_current_rally_and_the_progress_count_is_that_persons_checks(): void
    {
        $week1 = Rally::query()->where('week_label', 'Week 1')->firstOrFail();
        $week2 = Rally::query()->where('week_label', 'Week 2')->firstOrFail();
        $admin = User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin']);
        $staff = User::factory()->create(['email' => 'staff@example.org', 'role' => 'hq_staff']);
        $teacher = User::factory()->create(['email' => 'teach@example.org', 'role' => 'teacher']);

        $this->actingAs($teacher)->post(route('admin.rallies.current', $week1))->assertRedirect(route('login'));
        $this->assertFalse($week1->fresh()->is_current);
        $this->assertGuest();

        $this->actingAs($staff)->post(route('admin.rallies.current', $week1))->assertForbidden();
        $this->assertFalse($week1->fresh()->is_current);
        $this->actingAs($staff)->get(route('admin.rallies.progress'))->assertForbidden();

        $this->actingAs($admin)->post(route('admin.rallies.current', $week2))->assertRedirect(route('admin.rallies'));
        $this->assertTrue($week2->fresh()->is_current);
        $this->assertSame(1, Rally::query()->where('is_current', true)->count());
        $this->actingAs($admin)->get(route('admin.rallies'))->assertOk()->assertSee('Rally of the Week');

        $shown = $this->asPerson('ada@example.org', 'Teacher')->getJson('/api/content/rallies')->assertOk()->json();
        $this->assertSame($week2->id, $shown['current_id']);
        $this->assertTrue($this->byWeek($shown, 'Week 2')['current']);
        $this->assertFalse($this->byWeek($shown, 'Week 1')['current']);

        $this->asPerson('ada@example.org', 'Teacher', 'Ada Cohen')
            ->postJson('/api/content/rallies/'.$week1->id.'/learnt', ['learnt' => true]);
        $this->asPerson('ada@example.org', 'Teacher', 'Ada Cohen')
            ->postJson('/api/content/rallies/'.$week2->id.'/learnt', ['learnt' => true]);
        $this->asPerson('ada@example.org', 'Teacher')
            ->postJson('/api/content/rallies/'.$week1->id.'/learnt', ['learnt' => false]);
        $this->asPerson('pnina@example.org', 'Principal', 'Pnina Rosen')
            ->postJson('/api/content/rallies/'.$week1->id.'/learnt', ['learnt' => true]);

        $progress = $this->actingAs($admin)->get(route('admin.rallies.progress'))->assertOk();
        $progress->assertSee('ada@example.org')->assertSee('pnina@example.org')->assertSee('Week 2')->assertSee('Week 1');
        $learners = RallyLearner::query()->withCount('checks')->get()->keyBy('email');
        $this->assertSame(1, $learners['ada@example.org']->checks_count);
        $this->assertSame(1, $learners['pnina@example.org']->checks_count);
        $this->assertSame('Teacher', $learners['ada@example.org']->mashpia_role);
        $this->assertSame('Principal', $learners['pnina@example.org']->mashpia_role);

        $ada = RallyLearner::query()->where('email', 'ada@example.org')->firstOrFail();
        $detail = $this->actingAs($admin)->get(route('admin.rallies.learner', $ada))->assertOk();
        $detail->assertSeeInOrder(['Week 1', 'Not learnt', 'Week 2', 'Learnt']);
        $this->assertSame(1, RallyCheck::query()->where('rally_learner_id', $ada->id)->count());

        $this->actingAs($teacher)->get(route('admin.rallies.progress'))->assertRedirect(route('login'));
        $this->actingAs($teacher)->get(route('admin.rallies.learner', $ada))->assertRedirect(route('login'));
    }

    public function test_an_hq_admin_can_add_edit_and_remove_a_rally(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin']);
        $this->actingAs($admin)->post(route('admin.rallies.store'), [
            'week_label' => 'Extra week',
            'parsha' => 'פ\' נח',
            'hebrew_date' => 'ג\' חשון',
            'sichos' => [[
                'title' => 'A sicha',
                'pages' => 4,
                'links' => [
                    ['label' => 'English', 'href' => 'https://example.com/a'],
                    ['label' => 'אידיש', 'href' => ''],
                ],
            ]],
        ])->assertRedirect(route('admin.rallies'));

        $extra = Rally::query()->where('week_label', 'Extra week')->with('sichos')->firstOrFail();
        $this->assertSame('פ\' נח', $extra->parsha);
        $this->assertNull($extra->sichos[0]->links[1]['href']);
        $this->assertFalse($extra->is_current);

        $this->actingAs($admin)->put(route('admin.rallies.update', $extra), [
            'week_label' => 'Extra week',
            'parsha' => 'פ\' לך',
            'sichos' => [],
        ])->assertRedirect(route('admin.rallies'));
        $this->assertSame('פ\' לך', $extra->fresh()->parsha);
        $this->assertSame(0, $extra->fresh()->sichos()->count());

        $this->actingAs($admin)->post(route('admin.rallies.store'), [
            'week_label' => 'Bad',
            'sichos' => [[
                'title' => 'T',
                'links' => [['label' => 'English', 'href' => 'javascript:alert(1)']],
            ]],
        ])->assertSessionHasErrors();
        $this->assertNull(Rally::query()->where('week_label', 'Bad')->first());

        $this->actingAs($admin)->delete(route('admin.rallies.destroy', $extra))->assertRedirect(route('admin.rallies'));
        $this->assertNull(Rally::query()->find($extra->id));
    }

    /** @param  array<string, mixed>  $body */
    private function linkMatching(array $body, string $week, string $field, string $value): array
    {
        foreach ($this->byWeek($body, $week)['sichos'] as $sicha) {
            foreach ($sicha['links'] as $link) {
                if (($link[$field] ?? null) === $value) {
                    return $link;
                }
            }
        }
        $this->fail('Missing '.$week.' '.$field.' '.$value);

        return [];
    }

    /** @param  array<string, mixed>  $body */
    private function byWeek(array $body, string $week): array
    {
        foreach ($body['rallies'] as $rally) {
            if ($rally['week'] === $week) {
                return $rally;
            }
        }
        $this->fail('Missing '.$week);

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
