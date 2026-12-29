<?php

namespace Tests\Feature;

use App\Models\Rally;
use App\Models\RallyCheck;
use App\Models\RallyLearner;
use App\Models\User;
use App\Support\ParshaWeeks;
use App\Support\RallySchedule;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Rallies given to a past week, the current week, or an upcoming week, which takes over by itself when it starts in New York. */
class RallyScheduleTest extends TestCase
{
    use RefreshDatabase;

    private const VAYIGASH = '2026-12-13';

    private const VAYECHI = '2026-12-20';

    private const SHEMOS = '2026-12-27';

    private const VAEIRA = '2027-01-03';

    private const BO = '2027-01-10';

    private const BESHALACH = '2027-01-17';

    private const YISRO = '2027-01-24';

    private const TAKEN = 'That week already has a rally. Pick another week, or change or remove that rally first.';

    /** @var list<Rally> */
    private array $rallies;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.api_token' => 'site-token']);
        // Friday of the week of Shemos
        $this->at('2027-01-01 12:00');
        $this->rallies = Rally::query()->orderBy('sort_key')->orderBy('id')->take(5)->get()->all();
    }

    /** @return array<string, array{string}> */
    public static function managers(): array
    {
        return ['HQ admin' => ['hq_admin'], 'Rally manager' => ['rally_manager']];
    }

    #[DataProvider('managers')]
    public function test_they_can_fill_past_current_and_upcoming_weeks_change_a_week_and_remove_one(string $role): void
    {
        [$past, $now, $a, $b, $free] = $this->rallies;
        $this->signIn($role);
        $this->schedule($past, self::VAYECHI)->assertSessionHas('status', 'Saved for וַיְחִי / Vayechi · 20 – 26 Dec 2026.');
        $this->schedule($now, self::SHEMOS)->assertSessionHas('status', 'Rally of the Week updated for שְׁמוֹת / Shemos · 27 Dec 2026 – 2 Jan 2027.');
        $this->schedule($b, self::BO)->assertSessionHas('status', 'Scheduled for בֹּא / Bo · 10 – 16 Jan 2027.');
        $this->schedule($a, self::VAEIRA);
        $this->assertCurrent($now);

        $page = $this->rows();
        $this->assertSame([['וָאֵרָא / Va\'eira 3 – 9 Jan 2027', $a->title], ['בֹּא / Bo 10 – 16 Jan 2027', $b->title]], $page['upcoming']);
        $this->assertSame([['וַיְחִי / Vayechi 20 – 26 Dec 2026', $past->title]], $page['past']);
        $this->assertContains($free->title, $page['available']);
        $this->assertEmpty(array_intersect([$past->title, $now->title, $a->title, $b->title], $page['available']));

        $this->schedule($a, self::YISRO);
        $this->schedule($past, self::VAYIGASH);
        $this->delete(route('admin.rallies.unschedule', $b))->assertRedirect(route('admin.rallies'))->assertSessionHas('status', 'Removed from the schedule.');
        $page = $this->rows();
        $this->assertSame([['יִתְרוֹ / Yisro 24 – 30 Jan 2027', $a->title]], $page['upcoming']);
        $this->assertSame([['וַיִּגַּשׁ / Vayigash 13 – 19 Dec 2026', $past->title]], $page['past']);
        $this->assertContains($b->title, $page['available']);
        $this->assertCurrent($now);

        $this->post(route('admin.rallies.restore', $past))->assertRedirect(route('admin.rallies'));
        $page = $this->rows();
        $this->assertSame([], $page['past']);
        $this->assertContains($past->title, $page['available']);
        $this->assertCurrent($now);
    }

    public function test_the_week_list_names_every_week_and_marks_this_week_upcoming_and_past(): void
    {
        [$past, $next] = $this->rallies;
        $this->signIn('rally_manager');
        $this->schedule($past, self::VAYECHI);
        $this->schedule($next, self::VAEIRA);

        $page = $this->page();
        $groups = [];
        foreach ($page->query('//select[@name="week"]/optgroup') as $group) {
            foreach ($page->query('option', $group) as $option) {
                $groups[$group->getAttribute('label')][$option->getAttribute('value')] = $option->textContent;
            }
        }
        $this->assertSame(['This week', 'Upcoming weeks', 'Past weeks'], array_keys($groups));
        $this->assertSame([self::SHEMOS => 'שְׁמוֹת / Shemos · 27 Dec 2026 – 2 Jan 2027'], $groups['This week']);
        $this->assertCount(52, $groups['Upcoming weeks']);
        $this->assertSame([self::VAEIRA, self::BO, self::BESHALACH], array_slice(array_keys($groups['Upcoming weeks']), 0, 3));
        $this->assertSame('וָאֵרָא / Va\'eira · 3 – 9 Jan 2027 (has a rally)', $groups['Upcoming weeks'][self::VAEIRA]);
        $this->assertSame('חֻקַּת־בָּלָק / Chukas–Balak · 11 – 17 Jul 2027', $groups['Upcoming weeks']['2027-07-11']);
        $this->assertSame('פֶּסַח / Pesach · 18 – 24 Apr 2027', $groups['Upcoming weeks']['2027-04-18']);
        $this->assertSame([self::VAYECHI, self::VAYIGASH], array_slice(array_keys($groups['Past weeks']), 0, 2));
        $this->assertSame('2026-07-26', array_key_last($groups['Past weeks']));
        $this->assertSame((string) $past->id, $page->query('//option[@value="'.self::VAYECHI.'"]/@data-taken')->item(0)->nodeValue);
        $this->assertSame(0, $page->query('//option[@value="'.self::BO.'"]/@data-taken')->length);
    }

    public function test_the_next_free_week_is_offered_so_weeks_can_be_filled_in_a_row(): void
    {
        [$a, $b, $c, $d, $free] = $this->rallies;
        $this->signIn('rally_manager');
        $this->assertOffered(self::VAEIRA, $free);
        $this->schedule($a, self::BO);
        $this->assertOffered(self::BESHALACH, $free);
        $this->assertOffered(self::VAEIRA, $free);

        // Filling earlier weeks moves on to the past week after, and past the ones that have a rally
        $this->schedule($b, '2026-10-11');
        $this->schedule($c, '2026-10-04');
        $this->assertOffered('2026-10-18', $free);
        $this->schedule($d, self::VAYECHI);
        $this->assertOffered(self::SHEMOS, $free);
    }

    public function test_a_past_week_does_not_change_the_rally_of_the_week(): void
    {
        [$past, $now, $older] = $this->rallies;
        $this->signIn('rally_manager');
        $this->schedule($past, self::VAYECHI);
        $this->assertSame([], array_filter($this->guestList(), fn (array $row) => $row['current']));
        $this->assertStringContainsString('No Rally of the Week is set.', $this->card('Rally of the Week'));

        $this->post(route('admin.rallies.current', $now));
        $this->schedule($older, self::VAYIGASH);
        $this->assertCurrent($now);
        $list = $this->guestList();
        $this->assertSame([true, 'missed'], [$list[$past->id]['used'], $list[$past->id]['status']]);
        $this->assertSame([true, 'missed'], [$list[$older->id]['used'], $list[$older->id]['status']]);
    }

    public function test_the_current_rally_can_be_moved_to_another_week_or_removed(): void
    {
        [$rally, $other] = $this->rallies;
        $this->signIn('hq_admin');
        foreach ([[self::VAYECHI, 'missed'], [self::BO, 'not_scheduled']] as [$week, $status]) {
            $this->schedule($rally, self::SHEMOS);
            $this->assertCurrent($rally);
            $this->schedule($rally, $week);
            $this->assertNoCurrent();
            $this->assertSame($status, $this->guestList()[$rally->id]['status']);
        }
        // Back from an upcoming week, and off the week altogether
        $this->schedule($rally, self::SHEMOS);
        $this->assertCurrent($rally);
        $this->post(route('admin.rallies.restore', $rally));
        $this->assertNoCurrent();
        $this->schedule($other, self::SHEMOS)->assertSessionHasNoErrors();
        $this->assertCurrent($other);
    }

    public function test_the_switch_happens_at_midnight_on_sunday_in_new_york_for_the_first_visitor(): void
    {
        [$now, $next] = $this->rallies;
        $now->assignWeek(self::SHEMOS);
        $this->signIn('hq_admin');
        $this->schedule($next, self::VAEIRA);

        // Already January 3 in UTC, still January 2 in New York
        $this->at('2027-01-02 23:59');
        $this->assertCurrent($now);
        $this->assertFalse($this->guestList()[$next->id]['used']);

        $this->at('2027-01-03 00:00');
        $response = $this->flushHeaders()->withToken('site-token')->getJson('/api/content/rallies')->assertOk();
        $this->assertSame($next->id, $response->json('current_id'));
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
        $list = array_column($response->json('rallies'), null, 'id');
        $this->assertSame('this_week', $list[$next->id]['status']);
        $this->assertSame('missed', $list[$now->id]['status']);

        $this->assertSame('2027-01-03 05:00:00', $next->fresh()->used_at->format('Y-m-d H:i:s'));
        $page = $this->rows();
        $this->assertSame([], $page['upcoming']);
        $this->assertSame([['שְׁמוֹת / Shemos 27 Dec 2026 – 2 Jan 2027', $now->title]], $page['past']);
        $this->assertStringContainsString('Week: וָאֵרָא / Va\'eira · 3 – 9 Jan 2027', $this->card('Rally of the Week'));
    }

    public function test_the_switch_also_happens_from_the_admin_screens(): void
    {
        [$first, $second] = $this->rallies;
        $this->signIn('rally_manager');
        $this->schedule($first, self::VAEIRA);
        $this->schedule($second, '2027-07-04');

        $this->at('2027-01-03 08:00');
        $this->get(route('admin.rallies'))->assertOk();
        $this->assertTrue($first->fresh()->is_current);

        // Summer time: midnight is four hours behind UTC
        $this->at('2027-07-03 23:59');
        $this->get(route('admin.rallies.progress'))->assertOk();
        $this->assertTrue($first->fresh()->is_current);
        $this->at('2027-07-04 00:00');
        $this->get(route('admin.rallies.progress'))->assertOk();
        $this->assertTrue($second->fresh()->is_current);
        $this->assertSame('2027-07-04 04:00:00', $second->fresh()->used_at->format('Y-m-d H:i:s'));
    }

    public function test_weeks_nobody_visited_in_are_caught_up_in_order(): void
    {
        [$a, $b, $c, $later] = $this->rallies;
        $this->signIn('rally_manager');
        $this->schedule($b, self::BO);
        $this->schedule($a, self::VAEIRA);
        $this->schedule($c, self::BESHALACH);
        $this->schedule($later, self::YISRO);

        $this->at('2027-01-20 09:00');
        $this->assertCurrent($c);
        $this->assertSame([true, true, true, false], array_map(fn (Rally $rally) => $rally->fresh()->scheduled(), [$a, $b, $c, $later]));
        RallySchedule::applyDue();
        $this->assertCurrent($c);
    }

    /** Nobody gave the new week a rally: the homepage keeps the last one, and Rallies says so. */
    public function test_the_last_rally_stays_up_until_another_one_takes_over(): void
    {
        [$last, $past, $next] = $this->rallies;
        $last->assignWeek(self::SHEMOS);
        $this->signIn('rally_manager');
        $this->schedule($next, self::BO);

        $this->at('2027-01-05 09:00');
        $this->assertCurrent($last);
        $this->assertStringContainsString('No rally is set for this week yet.', $this->card('Rally of the Week'));
        $this->assertSame([['שְׁמוֹת / Shemos 27 Dec 2026 – 2 Jan 2027 Rally of the Week', $last->title]], $this->rows()['past']);
        $this->schedule($past, self::VAYECHI);
        $this->assertCurrent($last);

        $this->at('2027-01-10 00:00');
        $this->assertCurrent($next);
        $this->assertStringNotContainsString('No rally is set for this week yet.', $this->card('Rally of the Week'));
        $this->assertSame('missed', $this->guestList()[$last->id]['status']);
    }

    public function test_pick_gives_this_week_to_the_rally_and_puts_the_one_that_had_it_back(): void
    {
        [$scheduled, $byHand, $next, $past] = $this->rallies;
        $this->signIn('rally_manager');
        $this->get(route('admin.rallies'))->assertDontSee('This week already has a rally. Replace it?');
        $this->schedule($past, self::SHEMOS);
        $this->schedule($scheduled, self::VAEIRA);
        $this->schedule($next, self::BO);

        // Nobody has opened anything since the week started, so the pick itself is the first visit
        $this->at('2027-01-04 10:00');
        $this->post(route('admin.rallies.current', $byHand))
            ->assertSessionHas('status', 'Rally of the Week updated for וָאֵרָא / Va\'eira · 3 – 9 Jan 2027. The rally that had this week is back under Available rallies.');
        $this->assertCurrent($byHand);
        $this->assertNull($scheduled->fresh()->week_of);
        $this->assertFalse($this->guestList()[$scheduled->id]['used']);
        $this->assertSame([self::SHEMOS, 'missed'], [$past->fresh()->week_of, $this->guestList()[$past->id]['status']]);
        $this->get(route('admin.rallies'))->assertSee('This week already has a rally. Replace it?');

        $this->at('2027-01-09 23:59');
        $this->assertCurrent($byHand);
        $this->at('2027-01-10 00:00');
        $this->assertCurrent($next);
        $this->assertSame(self::VAEIRA, $byHand->fresh()->week_of);
    }

    public function test_picking_a_scheduled_rally_early_moves_it_to_this_week(): void
    {
        [$early] = $this->rallies;
        $this->signIn('hq_admin');
        $this->schedule($early, self::BO);
        $this->post(route('admin.rallies.current', $early))->assertSessionHas('status', 'Rally of the Week updated for שְׁמוֹת / Shemos · 27 Dec 2026 – 2 Jan 2027.');
        $this->post(route('admin.rallies.current', $early));
        $this->assertCurrent($early);
        $this->assertSame(self::SHEMOS, $early->fresh()->week_of);
        $this->assertSame([], $this->rows()['upcoming']);
    }

    /** The screen was left open past midnight, so the rally went live before the button was pressed. */
    public function test_an_old_screen_cannot_remove_or_delete_a_rally_that_just_went_live(): void
    {
        [$rally] = $this->rallies;
        $this->signIn('rally_manager');
        foreach ([
            fn () => $this->delete(route('admin.rallies.unschedule', $rally)),
            fn () => $this->delete(route('admin.rallies.destroy', $rally)),
            fn () => $this->post(route('admin.rallies.current', $rally)),
        ] as $press) {
            $this->at('2027-01-01 12:00');
            $this->schedule($rally, self::VAEIRA);
            $this->at('2027-01-03 00:01');
            $press()->assertRedirect(route('admin.rallies'));
            $this->assertCurrent($rally);
            $this->assertSame(self::VAEIRA, $rally->fresh()->week_of);
        }
    }

    public function test_weeks_that_cannot_be_used_are_refused(): void
    {
        [$a, $b, $past] = $this->rallies;
        $this->signIn('rally_manager');
        $this->schedule($a, self::BO);
        $this->schedule($past, self::VAYECHI);

        foreach (['', 'soon', '2027-01-11', '2026-07-19', '2028-01-09', ['2027-01-17']] as $week) {
            $this->schedule($b, $week)->assertSessionHasErrors('week');
        }
        foreach ([self::BO, self::VAYECHI] as $week) {
            $this->schedule($b, $week)->assertSessionHasErrors(['week' => self::TAKEN]);
        }
        $this->assertNull($b->fresh()->week_of);
        $this->schedule($a, self::BO)->assertSessionHasNoErrors();

        $this->post(route('admin.rallies.current', $past))->assertSessionHasErrors(['rally' => 'That rally already has a week. Use Change week.']);
        $this->delete(route('admin.rallies.unschedule', $past))->assertSessionHasErrors('rally');
        foreach ([$a, $past] as $rally) {
            $this->delete(route('admin.rallies.destroy', $rally))->assertSessionHasErrors('rally');
            $this->assertNotNull($rally->fresh());
        }

        $this->expectException(UniqueConstraintViolationException::class);
        Rally::query()->whereKey($b->id)->update(['week_of' => self::BO]);
    }

    public function test_other_levels_cannot_touch_the_weeks(): void
    {
        [$a, $b] = $this->rallies;
        $this->put(route('admin.rallies.schedule', $a), ['week' => self::VAEIRA])->assertRedirect(route('login'));
        $this->signIn('rally_manager');
        $this->schedule($a, self::VAEIRA);

        $this->signIn('hq_staff');
        foreach ([self::VAYECHI, self::SHEMOS, self::BO] as $week) {
            $this->put(route('admin.rallies.schedule', $b), ['week' => $week])->assertForbidden();
        }
        $this->delete(route('admin.rallies.unschedule', $a))->assertForbidden();
        $this->post(route('admin.rallies.restore', $a))->assertForbidden();
        $this->signIn('teacher');
        $this->put(route('admin.rallies.schedule', $b), ['week' => self::BO])->assertRedirect(route('login'));

        $this->assertSame(self::VAEIRA, $a->fresh()->week_of);
        $this->assertNull($b->fresh()->week_of);
    }

    public function test_teacher_progress_counts_past_and_current_weeks_and_never_an_upcoming_one(): void
    {
        [$learned, $missed, $now, $next, $ahead] = $this->rallies;
        $this->signIn('hq_admin');
        $ada = RallyLearner::create(['email' => 'ada@example.org', 'name' => 'Ada Cohen', 'mashpia_role' => 'Teacher', 'role' => 'teacher']);
        // Learned before the rally was given a week: the past week counts as done
        RallyCheck::create(['rally_learner_id' => $ada->id, 'rally_id' => $learned->id]);
        $this->assertProgress($ada, scheduled: '0 / 0', thisWeek: 0, missed: []);

        $this->schedule($learned, self::VAYIGASH);
        $this->schedule($missed, self::VAYECHI);
        $this->schedule($now, self::SHEMOS);
        $this->schedule($next, self::VAEIRA);
        $this->schedule($ahead, self::BO);
        $this->assertProgress($ada, scheduled: '1 / 3', thisWeek: 1, missed: [$missed]);

        $this->at('2027-01-02 23:59');
        $this->assertProgress($ada, scheduled: '1 / 3', thisWeek: 1, missed: [$missed]);
        $this->at('2027-01-03 00:00');
        $this->assertProgress($ada, scheduled: '1 / 4', thisWeek: 1, missed: [$missed, $now]);

        $this->post(route('admin.rallies.restore', $missed));
        $this->assertProgress($ada, scheduled: '1 / 3', thisWeek: 1, missed: [$now]);
        $this->schedule($now, self::BESHALACH);
        $this->assertProgress($ada, scheduled: '1 / 2', thisWeek: 1, missed: []);
    }

    #[DataProvider('managers')]
    public function test_the_scheduled_button_shows_only_upcoming_weeks_in_week_order(string $role): void
    {
        [$past, $now, $later, $sooner, $free] = $this->rallies;
        $this->signIn($role);
        $ada = RallyLearner::create(['email' => 'ada@example.org', 'name' => 'Ada Cohen', 'mashpia_role' => 'Teacher', 'role' => 'teacher']);
        $this->assertSame([], $this->scheduledRows($ada));
        $this->get(route('admin.rallies.learner', ['learner' => $ada, 'tab' => 'scheduled']))->assertSee('None yet.');

        foreach ([[$past, self::VAYECHI], [$now, self::SHEMOS], [$later, self::YISRO], [$sooner, self::VAEIRA]] as [$rally, $week]) {
            $this->schedule($rally, $week);
        }
        $vaeira = ['וָאֵרָא / Va\'eira 3 – 9 Jan 2027', $sooner->title];
        $yisro = ['יִתְרוֹ / Yisro 24 – 30 Jan 2027', $later->title];
        $this->assertSame([$vaeira, $yisro], $this->scheduledRows($ada));
        $this->assertSame(
            ['Learned (0)', 'Missed (1)', 'This week (1)', 'Scheduled (2)', 'Not scheduled yet (123)', 'All (127)'],
            $this->filters($ada),
        );
        // Under All, the weeks show in the Scheduled part only
        $this->assertSame([$vaeira, $yisro], $this->scheduledRows($ada, 'all'));
        $this->assertSame([], $this->scheduledRows($ada, 'not_scheduled'));

        // Learned ahead of its week: under Learned, like a rally learned in its own week
        $check = RallyCheck::create(['rally_learner_id' => $ada->id, 'rally_id' => $later->id]);
        $this->assertSame([$vaeira], $this->scheduledRows($ada));
        $this->assertContains('Learned (1)', $this->filters($ada));
        $check->delete();

        // Its week starts, and it is no longer upcoming
        $this->at('2027-01-03 00:00');
        $this->assertSame([$yisro], $this->scheduledRows($ada));
        $this->assertSame(['Learned (0)', 'Missed (2)', 'This week (1)', 'Scheduled (1)'], array_slice($this->filters($ada), 0, 4));
    }

    public function test_teacher_progress_and_the_teachers_page_count_not_scheduled_yet_the_same(): void
    {
        $this->signIn('hq_admin');
        $ada = RallyLearner::create(['email' => 'ada@example.org', 'name' => 'Ada Cohen', 'mashpia_role' => 'Teacher', 'role' => 'teacher']);
        $this->schedule($this->rallies[0], self::BO);
        $count = $this->page(route('admin.rallies.progress'))->query('//td[@data-label="Not scheduled yet"]')->item(0)->textContent;
        $this->assertSame('126', $count);
        $this->assertContains('Not scheduled yet (126)', $this->filters($ada));
    }

    public function test_a_signed_in_person_gets_the_week_of_each_rally(): void
    {
        [$past, $now, $next, $learnedAhead, $free] = $this->rallies;
        $this->signIn('hq_admin');
        foreach ([[$past, self::VAYECHI], [$now, self::SHEMOS], [$next, self::VAEIRA], [$learnedAhead, self::BO]] as [$rally, $week]) {
            $this->schedule($rally, $week);
        }
        $this->personList();
        RallyCheck::create(['rally_learner_id' => RallyLearner::query()->where('email', 'ada@example.org')->value('id'), 'rally_id' => $learnedAhead->id]);

        ['rallies' => $list, 'progress' => $progress] = $this->personList();
        $this->assertSame(['start' => self::VAYECHI, 'name' => 'וַיְחִי / Vayechi', 'dates' => '20 – 26 Dec 2026'], $list[$past->id]['scheduled_week']);
        $this->assertSame(['start' => self::SHEMOS, 'name' => 'שְׁמוֹת / Shemos', 'dates' => '27 Dec 2026 – 2 Jan 2027'], $list[$now->id]['scheduled_week']);
        $this->assertSame(['start' => self::VAEIRA, 'name' => 'וָאֵרָא / Va\'eira', 'dates' => '3 – 9 Jan 2027'], $list[$next->id]['scheduled_week']);
        $this->assertSame(self::BO, $list[$learnedAhead->id]['scheduled_week']['start']);
        $this->assertNull($list[$free->id]['scheduled_week']);
        $this->assertSame(
            ['missed', 'this_week', 'upcoming', 'learned', 'not_scheduled'],
            array_map(fn (Rally $rally) => $list[$rally->id]['status'], $this->rallies),
        );
        $this->assertSame([true, true, false, false, false], array_map(fn (Rally $rally) => $list[$rally->id]['used'], $this->rallies));
        $this->assertSame([
            'scheduled_learned' => 0, 'scheduled_total' => 2, 'total_learned' => 1, 'total' => 127,
            'learned' => 1, 'this_week' => 1, 'missed' => 1, 'upcoming' => 1, 'not_scheduled' => 123,
        ], $progress);

        // Its week starts: now it counts
        $this->at('2027-01-03 00:00');
        ['rallies' => $list, 'progress' => $progress] = $this->personList();
        $this->assertSame(['missed', 'this_week'], [$list[$now->id]['status'], $list[$next->id]['status']]);
        $this->assertSame([3, 2, 0, 123], [$progress['scheduled_total'], $progress['missed'], $progress['upcoming'], $progress['not_scheduled']]);
    }

    public function test_a_signed_out_visitor_is_not_told_the_weeks(): void
    {
        $this->signIn('hq_admin');
        $this->schedule($this->rallies[0], self::VAYECHI);
        $before = $this->guestList();
        $this->schedule($this->rallies[1], self::BO);
        $this->schedule($this->rallies[2], self::VAEIRA);
        $this->assertSame($before, $this->guestList());
        $this->assertSame([null], array_values(array_unique(array_column($before, 'scheduled_week'), SORT_REGULAR)));
        $this->assertSame(self::BO, $this->rallies[1]->fresh()->week_of);
    }

    /** Rallies used or scheduled for a date before this update get their week, whether the migration or a visit comes first. */
    #[DataProvider('upgrades')]
    public function test_rallies_from_before_get_their_week(bool $visitFirst): void
    {
        [$lastWeek, $replaced, $now, $sunday, $wednesday] = $this->rallies;
        $sameWeek = Rally::query()->orderByDesc('id')->firstOrFail();
        $migration = require database_path('migrations/2026_12_27_000038_schedule_rallies_by_week.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('rallies', 'week_of'));
        // Used on a Shabbos night in New York, already Sunday in UTC; then two rallies picked in the week of Shemos
        foreach ([[$lastWeek, '2026-12-27 04:30:00'], [$replaced, '2026-12-28 15:00:00'], [$now, '2026-12-28 16:00:00']] as $i => [$rally, $usedAt]) {
            DB::table('rallies')->where('id', $rally->id)->update(['used_at' => $usedAt, 'used_week' => $i + 1, 'is_current' => $rally === $now]);
        }
        foreach ([[$sunday, self::BO], [$sameWeek, '2027-01-14'], [$wednesday, '2027-01-20']] as [$rally, $date]) {
            DB::table('rallies')->where('id', $rally->id)->update(['goes_live_on' => $date]);
        }

        if ($visitFirst) {
            $this->assertCount(127, $this->guestList());
        }
        $migration->up();
        $migration->up();

        $this->assertFalse(Schema::hasColumn('rallies', 'goes_live_on'));
        $this->assertSame(
            [self::VAYECHI, null, self::SHEMOS, self::BO, self::BESHALACH, null],
            array_map(fn (Rally $rally) => $rally->fresh()->week_of, [$lastWeek, $replaced, $now, $sunday, $wednesday, $sameWeek]),
        );
        $this->assertCurrent($now);
        $this->assertSame('missed', $this->guestList()[$replaced->id]['status']);

        $this->signIn('rally_manager');
        $page = $this->rows();
        $this->assertSame([['וַיְחִי / Vayechi 20 – 26 Dec 2026', $lastWeek->title], ['No week set', $replaced->title]], $page['past']);
        $this->assertContains($sameWeek->title, $page['available']);
        $this->schedule($replaced, self::VAYIGASH)->assertSessionHasNoErrors();
        $this->assertSame('Vayigash', ParshaWeeks::names($replaced->fresh()->week_of)['english']);
    }

    /** @return array<string, array{bool}> */
    public static function upgrades(): array
    {
        return ['migration first' => [false], 'visit first' => [true]];
    }

    private function at(string $newYork): void
    {
        $this->travelTo(Carbon::parse($newYork, 'America/New_York'));
    }

    private function signIn(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
    }

    private function schedule(Rally $rally, string|array $week)
    {
        return $this->from(route('admin.rallies'))
            ->put(route('admin.rallies.schedule', $rally), ['rally' => $rally->id, 'week' => $week])
            ->assertRedirect(route('admin.rallies'));
    }

    /** The public site and the admin's own record agree on one current rally. */
    private function assertCurrent(Rally $rally): void
    {
        $current = array_filter($this->guestList(), fn (array $row) => $row['current']);
        $this->assertSame([$rally->id], array_keys($current));
        $this->assertSame([$rally->id], Rally::query()->where('is_current', true)->pluck('id')->all());
    }

    private function assertNoCurrent(): void
    {
        $this->assertSame([], array_filter($this->guestList(), fn (array $row) => $row['current']));
        $this->assertSame(0, Rally::query()->where('is_current', true)->count());
    }

    /** The week already filled in when "Schedule Rally of the Week" opens for an available rally. */
    private function assertOffered(string $week, Rally $rally): void
    {
        $this->assertSame($week, $this->page()->query('//button[@data-plan="'.$rally->id.'"]/@data-week')->item(0)->nodeValue);
    }

    /** @param list<Rally> $missed */
    private function assertProgress(RallyLearner $learner, string $scheduled, int $thisWeek, array $missed): void
    {
        $page = $this->page(route('admin.rallies.progress'));
        $cell = fn (string $label) => trim($page->query('//tbody[@data-email="'.$learner->email.'"]//td[@data-label="'.$label.'"]')->item(0)->textContent);
        $this->assertSame([$scheduled, (string) $thisWeek, (string) count($missed)], [$cell('Scheduled weeks done'), $cell('This week'), $cell('Missed')]);

        $titles = array_map(fn (Rally $rally) => $rally->title, $missed);
        $rows = fn (DOMXPath $page, string $within) => array_map(fn ($td) => $td->textContent, iterator_to_array($page->query($within.'//td[@class="primary"]'), false));
        $this->assertSame($titles, $rows($page, '//*[@id="rallies-'.$learner->id.'-missed"]'));
        $this->assertSame($titles, $rows($this->page(route('admin.rallies.learner', ['learner' => $learner, 'tab' => 'missed'])), '//main'));
    }

    /** @return list<array{string, string}> the week and title of each rally shown with a week, on the teacher's page */
    private function scheduledRows(RallyLearner $learner, string $tab = 'scheduled'): array
    {
        $page = $this->page(route('admin.rallies.learner', ['learner' => $learner, 'tab' => $tab]));

        return array_map(
            fn (DOMElement $week) => [$this->text($week), $this->text($page->query('../td[@class="primary"]', $week)->item(0))],
            iterator_to_array($page->query('//main//td[@class="week"]'), false),
        );
    }

    /** @return list<string> */
    private function filters(RallyLearner $learner): array
    {
        $links = $this->page(route('admin.rallies.learner', $learner))->query('//nav[@aria-label="Rallies to show"]/a');

        return array_map($this->text(...), iterator_to_array($links, false));
    }

    /** @return array<int, array<string, mixed>> what a signed-out visitor gets, by rally id */
    private function guestList(): array
    {
        // The site's server asks with its token and is not signed in to the admin
        $user = auth()->user();
        auth()->logout();
        $list = $this->withToken('site-token')->getJson('/api/content/rallies')->assertOk()->json();
        $this->flushHeaders();
        if ($user) {
            $this->actingAs($user);
        }

        return array_column($list['rallies'], null, 'id');
    }

    /** @return array{rallies: array<int, array<string, mixed>>, progress: array<string, int>} what a signed-in teacher gets on the Resources site */
    private function personList(): array
    {
        $list = $this->withToken('site-token')
            ->withHeaders(['X-Resources-Email' => 'ada@example.org', 'X-Resources-Role' => 'Teacher', 'X-Resources-Name' => 'Ada Cohen'])
            ->getJson('/api/content/rallies')->assertOk()->json();
        $this->flushHeaders();

        return ['rallies' => array_column($list['rallies'], null, 'id'), 'progress' => $list['progress']];
    }

    private function page(?string $url = null): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$this->get($url ?? route('admin.rallies'))->assertOk()->getContent());

        return new DOMXPath($dom);
    }

    private function card(string $heading): string
    {
        return $this->text($this->page()->query('//div[contains(@class, "card")][div[@class="card-head"]/h2="'.$heading.'"]')->item(0));
    }

    private function text(DOMElement $element): string
    {
        return trim(preg_replace('/\s+/u', ' ', $element->textContent));
    }

    /** @return array{upcoming: list<array{string, string}>, available: list<string>, past: list<array{string, string}>} */
    private function rows(): array
    {
        $page = $this->page();
        $cells = fn (string $heading, string $class) => array_map(
            $this->text(...),
            iterator_to_array($page->query('//div[@class="card"][.//h2="'.$heading.'"]//td[contains(concat(" ", @class, " "), " '.$class.' ")]'), false),
        );

        return [
            'upcoming' => array_map(null, $cells('Upcoming weeks', 'week'), $cells('Upcoming weeks', 'primary')),
            'available' => $cells('Available rallies', 'primary'),
            'past' => array_map(null, $cells('Past weeks', 'week'), $cells('Past weeks', 'primary')),
        ];
    }
}
