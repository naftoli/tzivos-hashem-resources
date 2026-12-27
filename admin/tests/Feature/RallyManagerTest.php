<?php

namespace Tests\Feature;

use App\Http\Middleware\LimitRallyManager;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\Rally;
use App\Models\RallyCheck;
use App\Models\RallyLearner;
use App\Models\Upload;
use App\Models\User;
use App\Services\FileGrant;
use App\Services\MashpiaRoleMapper;
use App\Support\AccessForm;
use App\Support\CurrentSite;
use App\Support\ParshaWeeks;
use App\Support\SiteViewer;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Rally manager: Rallies, Teacher progress, and Sign out. Nothing else in the admin. */
class RallyManagerTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = [
        'first_name' => 'Rivka', 'last_name' => 'Levi', 'organization' => 'TH HQ', 'organization_role' => 'Rallies',
        'email' => 'rivka@example.org', 'password' => 'secret-pass', 'password_confirmation' => 'secret-pass',
    ];

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['email' => 'rallies@example.org', 'role' => 'rally_manager', 'role_locked' => true, 'password' => 'secret-pass']);
    }

    // --- signing in ---

    public function test_signing_in_lands_on_rallies(): void
    {
        $this->post('/login', ['email' => 'rallies@example.org', 'password' => 'secret-pass'])->assertRedirect(route('admin.rallies'));
        $this->assertAuthenticatedAs($this->manager);
        $this->get(route('admin.rallies'))->assertOk()->assertSee('Rally of the Week');
        $this->assertDatabaseHas('login_logs', ['email' => 'rallies@example.org', 'status' => 'allowed', 'site_role' => 'rally_manager']);
    }

    public function test_signing_in_lands_on_rallies_even_after_asking_for_a_screen_they_cannot_open(): void
    {
        $this->get(route('admin.library'))->assertRedirect(route('login'));
        $this->post('/login', ['email' => 'rallies@example.org', 'password' => 'secret-pass'])->assertRedirect(route('admin.rallies'));
        $this->assertFalse(session()->has('url.intended'));
    }

    public function test_the_home_addresses_send_them_to_rallies(): void
    {
        $this->actingAs($this->manager);
        foreach (['/', route('dashboard'), route('login'), route('password.request'), route('access.denied')] as $url) {
            $this->get($url)->assertRedirect(route('admin.rallies'));
        }
        $this->post('/login', ['email' => 'rallies@example.org', 'password' => 'secret-pass'])->assertRedirect(route('admin.rallies'));
    }

    public function test_they_can_sign_out(): void
    {
        $this->actingAs($this->manager)->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_mashpia_sign_in_keeps_the_level(): void
    {
        app(MashpiaRoleMapper::class)->applyOnLogin($this->manager, 'Teacher');
        $this->assertSame('rally_manager', $this->manager->fresh()->role);
        $this->assertSame('Teacher', $this->manager->fresh()->mashpia_role);
    }

    // --- what they can do ---

    public function test_they_can_pick_restore_and_delete_rallies(): void
    {
        [$first, $second, $third] = Rally::query()->orderBy('sort_key')->orderBy('id')->take(3)->get()->all();
        $this->actingAs($this->manager);

        $this->get(route('admin.rallies'))->assertOk()
            ->assertSee('Available rallies')->assertSee('Past weeks')->assertSee('Pick as Rally of the Week')->assertSee($first->title);

        $this->post(route('admin.rallies.current', $first))->assertRedirect(route('admin.rallies'));
        $this->assertTrue($first->fresh()->is_current);
        $this->post(route('admin.rallies.current', $second))->assertRedirect(route('admin.rallies'));
        $this->assertTrue($second->fresh()->is_current);
        $this->assertFalse($first->fresh()->is_current);

        $this->post(route('admin.rallies.restore', $second))->assertRedirect(route('admin.rallies'));
        $this->assertNull($second->fresh()->used_at);

        $this->delete(route('admin.rallies.destroy', $third))->assertRedirect(route('admin.rallies'));
        $this->assertNull(Rally::query()->find($third->id));
    }

    public function test_they_can_open_teacher_progress_and_each_teachers_rallies(): void
    {
        [$learned, $missed, $current] = Rally::query()->orderBy('sort_key')->orderBy('id')->take(3)->get()->all();
        foreach ([-2 => $learned, -1 => $missed, 0 => $current] as $weeks => $rally) {
            $rally->assignWeek(ParshaWeeks::add(ParshaWeeks::current(), $weeks));
        }
        $ada = RallyLearner::create(['email' => 'ada@example.org', 'name' => 'Ada Cohen', 'mashpia_role' => 'Teacher', 'role' => 'teacher']);
        RallyCheck::create(['rally_learner_id' => $ada->id, 'rally_id' => $learned->id]);
        $this->actingAs($this->manager);

        $this->get(route('admin.rallies.progress'))->assertOk()
            ->assertSee('Ada Cohen')->assertSee(route('admin.rallies.learner', $ada));
        $this->get(route('admin.rallies.learner', $ada))->assertOk()
            ->assertSee('Ada Cohen')->assertSee($learned->title)->assertDontSee($missed->title);
        $this->get(route('admin.rallies.learner', ['learner' => $ada, 'tab' => 'missed']))->assertOk()
            ->assertSee($missed->title)->assertDontSee($learned->title);
    }

    // --- what is hidden and blocked ---

    public function test_the_menu_has_only_rallies_teacher_progress_and_sign_out(): void
    {
        $ada = RallyLearner::create(['email' => 'ada@example.org', 'name' => 'Ada Cohen', 'mashpia_role' => 'Teacher', 'role' => 'teacher']);
        foreach ([
            [route('admin.rallies'), 'Rallies'],
            [route('admin.rallies.progress'), 'Teacher progress'],
            [route('admin.rallies.learner', $ada), 'Teacher progress'],
        ] as [$url, $open]) {
            $page = $this->xpath($this->actingAs($this->manager)->get($url)->assertOk()->getContent());

            $this->assertSame([
                'Rallies' => route('admin.rallies'),
                'Teacher progress' => route('admin.rallies.progress'),
            ], $this->menu($page));
            $this->assertSame($open, $page->query('//aside//a[contains(@class, " on ")]')->item(0)->textContent);
            $this->assertSame(1, $page->query('//aside//form[@action="'.route('logout').'"]//button')->length);

            // the top bar: no site switcher, no search, no account links
            $this->assertSame(0, $page->query('//header//a')->length);
            $this->assertSame([route('logout')], array_map(fn ($f) => $f->getAttribute('action'), iterator_to_array($page->query('//header//form'))));
        }
    }

    public function test_every_other_admin_address_is_blocked(): void
    {
        $open = ['admin.rallies', 'admin.rallies.progress', 'admin.rallies.learner', 'admin.rallies.destroy', 'admin.rallies.current', 'admin.rallies.restore', 'admin.rallies.schedule', 'admin.rallies.unschedule', 'logout'];
        $toRallies = ['dashboard', 'access.denied', 'login', 'login.mashpia', 'login.mashpia.return', 'password.request'];
        $filesTestedBelow = ['files.show', 'site.picture'];
        $before = User::query()->count();
        $checked = [];
        $this->actingAs($this->manager);

        foreach (app('router')->getRoutes() as $route) {
            /** @var Route $route */
            $name = $route->getName();
            if (in_array($name, [...$open, ...$toRallies, ...$filesTestedBelow], true) || $route->isFallback || in_array($route->uri(), ['/', 'up', 'login'], true)) {
                continue;
            }
            $uri = '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri());
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                // The addresses only take certain letters or numbers in some places. Ask the way the address wants it.
                $uri = strtr($uri, ['/boxes/1' => '/boxes/box_1', '/sections/1' => '/sections/sec_1', '/articles/1' => '/articles/sie-1']);
                $this->assertSame(403, $this->call($method, $uri)->getStatusCode(), "$method $uri ($name)");
                $checked[] = $name;
            }
        }

        foreach ([
            'account', 'account.password', 'account.password.update', 'account.request-admin',
            'admin.library', 'admin.library.topics.add', 'admin.pages', 'admin.pages.show', 'admin.pages.block', 'admin.pages.block.update', 'admin.pages.block.boxes.files.add', 'admin.pages.block.boxes.files.update', 'admin.pages.search',
            'admin.languages', 'admin.uploads', 'admin.uploads.store', 'admin.uploads.destroy', 'admin.files', 'admin.files.update', 'admin.hachayols', 'admin.niggunim',
            'admin.roles', 'admin.roles.store', 'admin.roles.update', 'admin.roles.destroy', 'admin.login-logs', 'admin.mashpia-roles', 'admin.admin-requests',
            'admin.sites', 'admin.sites.search', 'admin.sites.switch', 'admin.login-settings', 'admin.stats', 'admin.stats.csv', 'api.content.page',
        ] as $name) {
            $this->assertContains($name, $checked);
        }
        $this->assertSame($before, User::query()->count());
        $this->assertSame('rally_manager', $this->manager->fresh()->role);
        $this->assertAuthenticatedAs($this->manager);
    }

    public function test_the_blocked_screen_says_why_and_leads_back_to_rallies(): void
    {
        $html = $this->actingAs($this->manager)->get(route('admin.library'))->assertForbidden()->assertSee(LimitRallyManager::MESSAGE)->getContent();
        $page = $this->xpath($html);
        $this->assertSame('Back to Rallies', $page->query('//main//a[@href="'.route('admin.rallies').'"]')->item(0)->textContent);
        $this->assertCount(2, $this->menu($page));

        $this->getJson(route('admin.sites.search'))->assertForbidden()->assertExactJson(['message' => LimitRallyManager::MESSAGE]);
    }

    public function test_uploaded_files_do_not_open_from_the_admin_but_a_signed_resources_site_address_still_does(): void
    {
        $upload = $this->upload();
        $this->actingAs($this->manager);
        $this->get('/files/'.$upload->id.'/visible.txt')->assertForbidden();
        $this->get('/resources/guides/visible.txt')->assertForbidden();
        $upload->update(['uploaded_by' => $this->manager->id, 'approval_status' => Upload::APPROVAL_PENDING]);
        $this->get('/files/'.$upload->id.'/visible.txt')->assertForbidden();

        $upload->update(['approval_status' => Upload::APPROVAL_APPROVED]);
        $this->get(app(FileGrant::class)->url($upload, new SiteViewer(email: 'rallies@example.org', role: 'teacher')))->assertOk();
    }

    // --- giving someone the level ---

    /** @return array<string, array{bool}> */
    public static function admins(): array
    {
        return ['HQ admin' => [false], 'Owner' => [true]];
    }

    #[DataProvider('admins')]
    public function test_an_admin_can_create_a_rally_manager_who_can_then_sign_in(bool $owner): void
    {
        $this->actingAs($this->admin($owner))->post(route('admin.roles.store'), self::FORM + ['role' => 'rally_manager'])
            ->assertRedirect(route('admin.roles'))
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'Created rivka@example.org as Rally manager'));
        $user = User::where('email', 'rivka@example.org')->firstOrFail();
        $this->assertSame('rally_manager', $user->role);
        $this->assertTrue($user->role_locked);

        $this->post(route('logout'));
        $this->post('/login', ['email' => 'rivka@example.org', 'password' => 'secret-pass'])->assertRedirect(route('admin.rallies'));
        $this->get(route('admin.roles'))->assertForbidden();
    }

    #[DataProvider('admins')]
    public function test_an_admin_can_give_and_take_away_the_level(bool $owner): void
    {
        $user = User::factory()->create(['email' => 'person@example.org', 'role' => 'hq_staff']);
        $this->actingAs($this->admin($owner));

        $this->put(route('admin.roles.update', $user), ['role' => 'rally_manager'])->assertRedirect(route('admin.roles'))->assertSessionHasNoErrors();
        $this->assertSame('rally_manager', $user->fresh()->role);
        $this->put(route('admin.roles.update', $user), ['role' => 'hq_staff'])->assertRedirect(route('admin.roles'));
        $this->assertSame('hq_staff', $user->fresh()->role);

        $edit = ['email' => 'person@example.org', 'role' => 'rally_manager', 'password' => '', 'password_confirmation' => ''] + self::FORM;
        $this->put(route('admin.roles.details', $user), $edit)->assertRedirect(route('admin.roles'))->assertSessionHasNoErrors();
        $this->assertSame('rally_manager', $user->fresh()->role);
    }

    public function test_a_resources_site_person_can_be_made_a_rally_manager(): void
    {
        $user = User::factory()->create(['email' => 'visitor@example.org', 'role' => 'teacher']);
        $this->actingAs($this->admin());
        $this->get(route('admin.login-logs'))->assertOk()->assertSee('<option value="rally_manager"', false);
        $this->put(route('admin.roles.update', $user), ['role' => 'rally_manager', 'back' => 'logins'])
            ->assertRedirect(route('admin.login-logs'))
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'listed under User roles'));
        $this->get(route('admin.roles'))->assertSee('visitor@example.org');
    }

    public function test_user_roles_lists_and_explains_the_level(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.roles'))->assertOk()
            ->assertSee('only has access to Rallies (including picking the Rally of the Week) and Teacher progress')
            ->assertSee('rallies@example.org')->getContent();
        $page = $this->xpath($html);
        foreach (['store' => route('admin.roles.store'), 'update' => route('admin.roles.update', $this->manager), 'details' => route('admin.roles.details', $this->manager)] as $form => $action) {
            $option = $page->query('//form[@action="'.$action.'"]//select[@name="role"]/option[@value="rally_manager"]');
            $this->assertSame(1, $option->length, $form);
            $this->assertSame('Rally manager', $option->item(0)->textContent);
        }
    }

    public function test_hq_staff_cannot_give_the_level_and_still_cannot_open_rallies(): void
    {
        $staff = User::factory()->create(['email' => 'staff@example.org', 'role' => 'hq_staff']);
        $this->actingAs($staff)->put(route('admin.roles.update', $this->manager), ['role' => 'hq_staff'])->assertForbidden();
        $this->actingAs($staff)->post(route('admin.roles.store'), self::FORM + ['role' => 'rally_manager'])->assertForbidden();
        $this->actingAs($staff)->get(route('admin.rallies'))->assertForbidden();
        $this->assertSame('rally_manager', $this->manager->fresh()->role);
    }

    // --- the Resources site does not know this level ---

    public function test_it_is_not_a_level_for_files_or_for_mashpia_roles(): void
    {
        $this->assertArrayNotHasKey('rally_manager', AccessForm::levels());
        $this->assertArrayNotHasKey('rally_manager', MashpiaRoleMapper::assignableLevels());
        $this->actingAs($this->admin())->post(route('admin.mashpia-roles.store'), ['mashpia_role' => 'Rally person', 'admin_role' => 'rally_manager'])
            ->assertSessionHasErrors('admin_role');
    }

    public function test_on_the_resources_site_they_keep_the_level_of_their_mashpia_role(): void
    {
        config(['admin.api_token' => 'site-token']);
        $rally = Rally::query()->firstOrFail();
        foreach ([['Teacher', 'teacher'], ['', 'news']] as [$mashpiaRole, $level]) {
            $this->withToken('site-token')
                ->withHeaders(['X-Resources-Email' => 'rallies@example.org', 'X-Resources-Role' => $mashpiaRole])
                ->postJson('/api/content/rallies/'.$rally->id.'/learnt', ['learnt' => true])->assertOk();
            $this->assertSame($level, RallyLearner::where('email', 'rallies@example.org')->value('role'));
        }
        $this->assertSame('rally_manager', $this->manager->fresh()->role);
    }

    private function admin(bool $owner = false): User
    {
        return User::factory()->create(['email' => 'hq@example.org', 'role' => 'hq_admin', 'is_owner' => $owner]);
    }

    private function upload(): Upload
    {
        Storage::fake('public');
        $site = CurrentSite::get();
        $page = Page::query()->firstOrCreate(['site_id' => $site->id, 'slug' => 'campaign'], ['position' => 1, 'source_json' => '{}', 'source_sha256' => hash('sha256', '{}')]);
        $block = PageBlock::query()->firstOrCreate(['page_id' => $page->id, 'block_key' => 'hkT0'], ['site_id' => $site->id, 'position' => 0, 'html' => '<h1>Campaign</h1>']);
        Storage::disk('public')->put('uploads/visible.txt', 'hello');
        $upload = Upload::create([
            'site_id' => $site->id, 'original_name' => 'visible.txt', 'stored_path' => 'uploads/visible.txt', 'destination' => '/resources/guides/', 'size' => 5, 'mime_type' => 'text/plain',
            'page_url' => 'https://tzivoshashem.com/resources/site/#/campaign', 'page_key' => 'campaign', 'page_block_id' => $block->id,
            'uploaded_by' => $this->admin()->id, 'file_type' => 'feature',
        ]);
        foreach (array_keys(User::ROLES) as $role) {
            $upload->permissions()->create(['role' => $role, 'mode' => 'always']);
        }

        return $upload;
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML($html);

        return new DOMXPath($dom);
    }

    /** @return array<string, string> */
    private function menu(DOMXPath $page): array
    {
        $links = [];
        foreach ($page->query('//aside//a') as $a) {
            $links[$a->textContent] = $a->getAttribute('href');
        }

        return $links;
    }
}
