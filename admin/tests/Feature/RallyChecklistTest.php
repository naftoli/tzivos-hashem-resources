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
