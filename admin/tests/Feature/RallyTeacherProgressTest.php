<?php

namespace Tests\Feature;

use App\Models\Rally;
use App\Models\RallyCheck;
use App\Models\RallyLearner;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Which rallies each teacher learned and missed, on Teacher progress and on the teacher's own page. */
class RallyTeacherProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private RallyLearner $ada;

    private RallyLearner $boaz;

    private Rally $learned;

    private Rally $missed;

    private Rally $current;

    private Rally $ahead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'hq_admin']);
        [$this->learned, $this->missed, $this->current, $this->ahead] = Rally::query()->orderBy('sort_key')->orderBy('id')->take(4)->get()->all();
        foreach ([$this->learned, $this->missed, $this->current] as $rally) {
            $rally->makeCurrent();
        }

        $this->ada = RallyLearner::create(['email' => 'ada@example.org', 'name' => 'Ada Cohen', 'mashpia_role' => 'Teacher', 'role' => 'teacher']);
        $this->boaz = RallyLearner::create(['email' => 'boaz@example.org', 'name' => 'Boaz Levi', 'mashpia_role' => 'Teacher', 'role' => 'teacher']);
        RallyCheck::create(['rally_learner_id' => $this->ada->id, 'rally_id' => $this->learned->id]);
    }

    public function test_teacher_progress_lists_the_exact_learned_and_missed_rallies_of_each_teacher(): void
    {
        $page = $this->xpath(route('admin.rallies.progress'));

        $this->assertSame([$this->cells($this->learned)], $this->rallyRows($page, $this->panel($this->ada, 'learned')));
        $this->assertSame([$this->cells($this->missed)], $this->rallyRows($page, $this->panel($this->ada, 'missed')));
        $this->assertSame([], $this->rallyRows($page, $this->panel($this->boaz, 'learned')));
        $this->assertSame(
            [$this->cells($this->learned), $this->cells($this->missed)],
            $this->rallyRows($page, $this->panel($this->boaz, 'missed')),
        );
        $this->assertStringContainsString('None yet.', $page->query($this->panel($this->boaz, 'learned'))->item(0)->textContent);
    }

    public function test_each_teacher_has_closed_learned_and_missed_buttons_and_keeps_the_link_to_their_page(): void
    {
        $page = $this->xpath(route('admin.rallies.progress'));

        foreach ([[$this->ada, 1, 1], [$this->boaz, 0, 2]] as [$learner, $learned, $missed]) {
            foreach (['learned' => "Learned ($learned)", 'missed' => "Missed ($missed)"] as $key => $text) {
                $button = $page->query('//button[@aria-controls="rallies-'.$learner->id.'-'.$key.'"]');
                $this->assertSame(1, $button->length);
                $this->assertSame($text, trim($button->item(0)->textContent));
                $this->assertSame('false', $button->item(0)->getAttribute('aria-expanded'));
                $this->assertTrue($page->query($this->panel($learner, $key))->item(0)->hasAttribute('hidden'));
            }
            $this->assertSame(1, $page->query('//a[@href="'.route('admin.rallies.learner', $learner).'"]')->length);
        }
    }

    public function test_the_teacher_page_opens_on_learned_and_each_tab_shows_only_its_own_rallies(): void
    {
        $body = '//main';
        $this->assertSame([$this->cells($this->learned)], $this->rallyRows($this->tab(null), $body));
        $this->assertSame([$this->cells($this->learned)], $this->rallyRows($this->tab('learned'), $body));
        $this->assertSame([$this->cells($this->missed)], $this->rallyRows($this->tab('missed'), $body));
        $this->assertSame([$this->cells($this->current)], $this->rallyRows($this->tab('this_week'), $body));

        $notScheduled = $this->rallyRows($this->tab('not_scheduled'), $body);
        $this->assertCount(124, $notScheduled);
        $this->assertSame($this->cells($this->ahead), $notScheduled[0]);

        $this->assertCount(127, $this->rallyRows($this->tab('all'), $body));
    }

    public function test_the_open_tab_is_marked_and_an_unknown_tab_opens_learned(): void
    {
        $open = '//nav[contains(@class, "rally-tabs")]/a[@aria-current="page"]';
        $this->assertSame('Missed (1)', $this->tab('missed')->query($open)->item(0)->textContent);
        $this->assertSame('All (127)', $this->tab('all')->query($open)->item(0)->textContent);
        $this->assertSame('Learned (1)', $this->tab('nope')->query($open)->item(0)->textContent);
        $this->assertSame('Learned (1)', $this->tab(['missed'])->query($open)->item(0)->textContent);
    }

    public function test_an_empty_tab_says_none_yet(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.rallies.learner', ['learner' => $this->boaz, 'tab' => 'learned']))
            ->assertOk()
            ->assertSee('None yet.');
    }

    private function tab(string|array|null $tab): DOMXPath
    {
        return $this->xpath(route('admin.rallies.learner', array_filter(['learner' => $this->ada, 'tab' => $tab])));
    }

    private function xpath(string $url): DOMXPath
    {
        $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();
        $dom = new DOMDocument;
        @$dom->loadHTML($html);

        return new DOMXPath($dom);
    }

    private function panel(RallyLearner $learner, string $key): string
    {
        return '//*[@id="rallies-'.$learner->id.'-'.$key.'"]';
    }

    /** @return list<list<string>> */
    private function rallyRows(DOMXPath $page, string $within): array
    {
        $this->assertSame(1, $page->query($within)->length);
        $rows = [];
        foreach ($page->query($within.'//table[contains(@class, "rally-list")]/tbody/tr') as $tr) {
            $cells = [];
            foreach ($page->query('td[@dir="rtl"]', $tr) as $td) {
                $cells[] = $td->textContent;
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    /** @return list<string> */
    private function cells(Rally $rally): array
    {
        return [$rally->title, $rally->hebrew_date, $rally->hebrew_year];
    }
}
