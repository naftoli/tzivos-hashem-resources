<?php

namespace Tests\Feature;

use App\Models\Rally;
use App\Models\User;
use App\Support\RallySchedule;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Rallies scheduled ahead of time take over by themselves when their date starts in New York. */
class RallyScheduleTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<Rally> */
    private array $rallies;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.api_token' => 'site-token']);
        $this->at('2027-01-01 12:00');
        $this->rallies = Rally::query()->orderBy('sort_key')->orderBy('id')->take(5)->get()->all();
    }

    /** @return array<string, array{string}> */
    public static function managers(): array
    {
        return ['HQ admin' => ['hq_admin'], 'Rally manager' => ['rally_manager']];
    }

    #[DataProvider('managers')]
    public function test_they_can_schedule_several_weeks_change_a_date_and_remove_one(string $role): void
    {
        [$now, $a, $b, $c] = $this->rallies;
        $this->signIn($role);
        $this->post(route('admin.rallies.current', $now));
        $this->schedule($a, '2027-01-03')->assertSessionHas('status', 'Scheduled for Sun, 3 Jan 2027.');
        $this->schedule($c, '2027-01-17');
        $this->schedule($b, '2027-01-10');

        $page = $this->rows();
        $this->assertSame([['Sun, 3 Jan 2027', $a->title], ['Sun, 10 Jan 2027', $b->title], ['Sun, 17 Jan 2027', $c->title]], $page['scheduled']);
        $this->assertNotContains($a->title, $page['available']);
        $this->assertContains($this->rallies[4]->title, $page['available']);
        $this->assertSame([$now->title], $page['used']);
        $this->assertCurrent($now);

        $this->schedule($a, '2027-01-24')->assertSessionHas('status', 'Scheduled for Sun, 24 Jan 2027.');
        $this->delete(route('admin.rallies.unschedule', $b))->assertRedirect(route('admin.rallies'))->assertSessionHas('status', 'Removed from the schedule.');

        $page = $this->rows();
        $this->assertSame([['Sun, 17 Jan 2027', $c->title], ['Sun, 24 Jan 2027', $a->title]], $page['scheduled']);
        $this->assertContains($b->title, $page['available']);

        $this->at('2027-01-10 12:00');
        $this->assertCurrent($now);
        $this->at('2027-01-17 12:00');
        $this->assertCurrent($c);
    }

    public function test_the_screen_offers_both_buttons_and_a_date_a_week_after_the_last_one(): void
    {
        $this->signIn('rally_manager');
        $this->get(route('admin.rallies'))->assertOk()
            ->assertSee('Pick as Rally of the Week')->assertSee('Schedule Rally of the Week')
            ->assertSee('No rallies are scheduled.')->assertSee('min="2027-01-02"', false);
        $this->schedule($this->rallies[0], '2027-01-10');
        $this->get(route('admin.rallies'))->assertSee('data-date="2027-01-10"', false)->assertSee('data-date="2027-01-17"', false);
    }

    public function test_the_switch_happens_at_midnight_in_new_york_for_the_first_visitor(): void
    {
        [$now, $next] = $this->rallies;
        $now->makeCurrent();
        $this->signIn('hq_admin');
        $this->schedule($next, '2027-01-03');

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

        $next->refresh();
        $this->assertNull($next->goes_live_on);
        $this->assertSame(2, $next->used_week);
        $this->assertSame('2027-01-03 05:00:00', $next->used_at->format('Y-m-d H:i:s'));
        $this->assertSame([], $this->rows()['scheduled']);
        $this->get(route('admin.rallies'))->assertSee('Week 2 · picked 3 Jan 2027');
    }

    public function test_the_switch_also_happens_from_the_admin_screens(): void
    {
        [$first, $second, $third] = $this->rallies;
        $this->signIn('rally_manager');
        $this->schedule($first, '2027-01-03');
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

    public function test_dates_nobody_visited_on_are_caught_up_in_order(): void
    {
        [$a, $b, $c, $later] = $this->rallies;
        $this->signIn('rally_manager');
        $this->schedule($b, '2027-01-10');
        $this->schedule($a, '2027-01-03');
        $this->schedule($c, '2027-01-17');
        $this->schedule($later, '2027-01-24');

        $this->at('2027-01-20 09:00');
        $this->assertCurrent($c);
        $this->assertSame([1, 2, 3, null], [$a->fresh()->used_week, $b->fresh()->used_week, $c->fresh()->used_week, $later->fresh()->used_week]);
        $this->assertSame('2027-01-24', $later->fresh()->goes_live_on);
        RallySchedule::applyDue();
        $this->assertSame(3, $c->fresh()->used_week);
    }

    public function test_picking_a_rally_by_hand_wins_today_and_the_next_scheduled_one_still_takes_over(): void
    {
        [$scheduled, $byHand, $next] = $this->rallies;
        $this->signIn('rally_manager');
        $this->schedule($scheduled, '2027-01-03');
        $this->schedule($next, '2027-01-10');

        // Nobody has opened anything since the date came, so the pick itself is the first visit
        $this->at('2027-01-04 10:00');
        $this->post(route('admin.rallies.current', $byHand))->assertSessionHas('status', 'Rally of the Week updated.');
        $this->assertCurrent($byHand);
        $this->assertNull($scheduled->fresh()->goes_live_on);
        $this->assertSame('2027-01-10', $next->fresh()->goes_live_on);

        $this->at('2027-01-09 23:59');
        $this->assertCurrent($byHand);
        $this->at('2027-01-10 00:00');
        $this->assertCurrent($next);
    }

    public function test_picking_a_scheduled_rally_early_takes_it_off_the_schedule(): void
    {
        [$early, $byHand] = $this->rallies;
        $this->signIn('hq_admin');
        $this->schedule($early, '2027-01-10');
        $this->post(route('admin.rallies.current', $early));
        $this->assertCurrent($early);
        $this->assertNull($early->fresh()->goes_live_on);

        $this->post(route('admin.rallies.current', $byHand));
        $this->at('2027-01-10 12:00');
        $this->assertCurrent($byHand);
    }

    public function test_pressing_pick_twice_keeps_the_rally_current(): void
    {
        $this->signIn('rally_manager');
        $this->post(route('admin.rallies.current', $this->rallies[0]));
        $this->post(route('admin.rallies.current', $this->rallies[0]));
        $this->assertCurrent($this->rallies[0]);
        $this->assertSame(1, $this->rallies[0]->fresh()->used_week);
    }

    /** The screen was left open past midnight, so the rally went live before the button was pressed. */
    public function test_an_old_screen_cannot_undo_a_rally_that_just_went_live(): void
    {
        [$rally] = $this->rallies;
        $this->signIn('rally_manager');
        foreach ([
            fn () => $this->schedule($rally, '2027-02-07'),
            fn () => $this->delete(route('admin.rallies.unschedule', $rally)),
            fn () => $this->delete(route('admin.rallies.destroy', $rally)),
            fn () => $this->post(route('admin.rallies.current', $rally)),
        ] as $press) {
            $this->at('2027-01-01 12:00');
            $rally->refresh()->restoreUnused();
            $this->schedule($rally, '2027-01-03');
            $this->at('2027-01-03 00:01');
            $press()->assertRedirect(route('admin.rallies'));
            $this->assertCurrent($rally);
            $this->assertNull($rally->fresh()->goes_live_on);
            $this->assertSame('2027-01-03 05:00:00', $rally->fresh()->used_at->format('Y-m-d H:i:s'));
        }
    }

    public function test_dates_that_cannot_be_used_are_refused(): void
    {
        [$a, $b, $used] = $this->rallies;
        $used->makeCurrent();
        $this->signIn('rally_manager');
        $this->schedule($a, '2027-01-10');

        // Already January 2 in UTC. Tomorrow in New York is still allowed.
        $this->at('2027-01-01 22:00');
        foreach (['', 'soon', '2027-02-30', '2026-12-31', '2027-01-01'] as $date) {
            $this->schedule($b, $date)->assertSessionHasErrors('date');
        }
        $this->schedule($b, '2027-01-10')->assertSessionHasErrors(['date' => 'Another rally is already scheduled for that date. Pick another date.']);
        $this->assertNull($b->fresh()->goes_live_on);
        $this->schedule($a, '2027-01-10')->assertSessionHasNoErrors();
        $this->schedule($b, '2027-01-02')->assertSessionHasNoErrors();

        $this->schedule($used, '2027-01-17')->assertSessionHasErrors(['rally' => 'That rally was already used. Restore it first.']);
        $this->delete(route('admin.rallies.unschedule', $used))->assertSessionHasErrors('rally');
        $this->delete(route('admin.rallies.destroy', $a))->assertSessionHasErrors('rally');
        $this->assertSame('2027-01-10', $a->fresh()->goes_live_on);

        $this->expectException(UniqueConstraintViolationException::class);
        Rally::query()->whereKey($b->id)->update(['goes_live_on' => '2027-01-10']);
    }

    public function test_other_levels_cannot_touch_the_schedule(): void
    {
        [$a, $b] = $this->rallies;
        $this->put(route('admin.rallies.schedule', $a), ['date' => '2027-01-03'])->assertRedirect(route('login'));
        $this->signIn('rally_manager');
        $this->schedule($a, '2027-01-03');

        $this->signIn('hq_staff');
        $this->put(route('admin.rallies.schedule', $b), ['date' => '2027-01-10'])->assertForbidden();
        $this->delete(route('admin.rallies.unschedule', $a))->assertForbidden();
        $this->signIn('teacher');
        $this->put(route('admin.rallies.schedule', $b), ['date' => '2027-01-10'])->assertRedirect(route('login'));

        $this->assertSame('2027-01-03', $a->fresh()->goes_live_on);
        $this->assertNull($b->fresh()->goes_live_on);
    }

    public function test_the_public_list_does_not_give_away_the_schedule(): void
    {
        $this->signIn('hq_admin');
        $before = $this->guestList();
        $this->schedule($this->rallies[1], '2027-01-10');
        $this->assertSame($before, $this->guestList());
    }

    public function test_the_rallies_open_before_the_migration_has_run(): void
    {
        $migration = require database_path('migrations/2026_12_27_000037_add_goes_live_on_to_rallies.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('rallies', 'goes_live_on'));

        $this->assertCount(127, $this->guestList());
        $this->assertTrue(Schema::hasColumn('rallies', 'goes_live_on'));
        $migration->up();
        $this->signIn('rally_manager');
        $this->schedule($this->rallies[0], '2027-01-03');
        $this->assertSame('2027-01-03', $this->rallies[0]->fresh()->goes_live_on);
    }

    private function at(string $newYork): void
    {
        $this->travelTo(Carbon::parse($newYork, 'America/New_York'));
    }

    private function signIn(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
    }

    private function schedule(Rally $rally, string $date)
    {
        return $this->from(route('admin.rallies'))
            ->put(route('admin.rallies.schedule', $rally), ['rally' => $rally->id, 'date' => $date])
            ->assertRedirect(route('admin.rallies'));
    }

    /** The public site and the admin's own record agree on one current rally. */
    private function assertCurrent(Rally $rally): void
    {
        $current = array_filter($this->guestList(), fn (array $row) => $row['current']);
        $this->assertSame([$rally->id], array_keys($current));
        $this->assertSame([$rally->id], Rally::query()->where('is_current', true)->pluck('id')->all());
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

    /** @return array{scheduled: list<array{string, string}>, available: list<string>, used: list<string>} */
    private function rows(): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$this->get(route('admin.rallies'))->assertOk()->getContent());
        $page = new DOMXPath($dom);
        $cells = fn (string $heading, string $class) => array_map(
            fn ($td) => trim($td->textContent),
            iterator_to_array($page->query('//div[@class="card"][.//h2="'.$heading.'"]//td[contains(concat(" ", @class, " "), " '.$class.' ")]'), false),
        );

        return [
            'scheduled' => array_map(null, $cells('Scheduled rallies', 'live'), $cells('Scheduled rallies', 'primary')),
            'available' => $cells('Available rallies', 'primary'),
            'used' => $cells('Already used', 'primary'),
        ];
    }
}
