<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureUserCanAccessAdminSite;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin users stay on User roles. Resources site visits and denied admin sign-ins go to Resources logins. */
class LoginLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_roles_lists_admin_accounts_only(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin', 'email' => 'sholem@example.org', 'name' => 'Sholem']);
        $staff = User::factory()->create(['role' => 'hq_staff', 'email' => 'yankel@example.org', 'name' => 'Yankel']);
        $owner = User::factory()->create(['role' => 'hq_admin', 'email' => 'shimmy@example.org', 'name' => 'Rabbi Shimmy', 'is_owner' => true]);
        User::factory()->create(['role' => 'teacher', 'email' => 'edinerman@bcmla.org', 'name' => 'E Dinerman']);
        User::factory()->create(['role' => 'base', 'email' => 'base.cmd@example.org', 'name' => 'Base Commander']);
        User::factory()->create(['role' => 'news', 'email' => 'news.person@example.org', 'name' => 'News Person']);

        $page = $this->actingAs($admin)->get(route('admin.roles'))->assertOk();
        $page->assertSee('sholem@example.org')
            ->assertSee('yankel@example.org')
            ->assertSee('shimmy@example.org')
            ->assertDontSee('edinerman@bcmla.org')
            ->assertDontSee('base.cmd@example.org')
            ->assertDontSee('news.person@example.org')
            ->assertDontSee('E Dinerman')
            ->assertSee('Admin users');

        $logs = $this->actingAs($admin)->get(route('admin.login-logs'))->assertOk();
        $logs->assertSee('edinerman@bcmla.org')
            ->assertSee('E Dinerman')
            ->assertSee('base.cmd@example.org')
            ->assertSee('news.person@example.org')
            ->assertSee('Teachers')
            ->assertSee('Base commanders')
            ->assertDontSee('sholem@example.org');

        $this->assertNotNull($staff);
        $this->assertNotNull($owner);
    }

    public function test_denied_admin_login_does_not_create_a_user_and_is_logged(): void
    {
        config(['mashpia.mode' => 'off']);
        $admin = User::factory()->create(['role' => 'hq_admin', 'email' => 'hq@example.org', 'name' => 'HQ Admin']);

        $this->from('/login')->post('/login', [
            'email' => 'Nobody.Denied@Example.org',
            'password' => 'not-the-password',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertNull(User::where('email', 'nobody.denied@example.org')->first());
        $this->assertDatabaseHas('login_logs', [
            'email' => 'nobody.denied@example.org',
            'target' => 'admin_site',
            'status' => 'denied',
            'reason' => 'Wrong email or password',
        ]);

        $this->getHandoff('/login/mashpia/return', 'edinerman@bcmla.org', 'E Dinerman', 'Teacher')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => EnsureUserCanAccessAdminSite::MESSAGE]);
        $this->assertGuest();
        $this->assertNull(User::where('email', 'edinerman@bcmla.org')->first());
        $this->assertDatabaseHas('login_logs', [
            'email' => 'edinerman@bcmla.org',
            'name' => 'E Dinerman',
            'mashpia_role' => 'Teacher',
            'site_role' => 'teacher',
            'target' => 'admin_site',
            'status' => 'denied',
            'reason' => 'Role does not have admin access',
        ]);

        $this->actingAs($admin)->get(route('admin.roles'))
            ->assertOk()
            ->assertDontSee('nobody.denied@example.org')
            ->assertDontSee('edinerman@bcmla.org');
        $this->actingAs($admin)->get(route('admin.login-logs'))
            ->assertOk()
            ->assertSee('nobody.denied@example.org')
            ->assertSee('edinerman@bcmla.org')
            ->assertSee('Wrong email or password')
            ->assertSee('Role does not have admin access')
            ->assertSee('Denied');
    }

    public function test_allowed_admin_login_is_logged_and_listed_under_user_roles(): void
    {
        config(['mashpia.mode' => 'off']);
        $staff = User::factory()->create([
            'name' => 'Sholem Adler',
            'email' => 'sholem.adler@example.org',
            'role' => 'hq_staff',
            'password' => 'secret-pass',
        ]);
        $admin = User::factory()->create(['role' => 'hq_admin', 'email' => 'hq@example.org', 'name' => 'HQ Admin']);

        $this->post('/login', [
            'email' => 'SHOLEM.ADLER@example.org',
            'password' => 'secret-pass',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($staff);
        $this->assertDatabaseHas('login_logs', [
            'email' => 'sholem.adler@example.org',
            'name' => 'Sholem Adler',
            'site_role' => 'hq_staff',
            'target' => 'admin_site',
            'status' => 'allowed',
            'reason' => 'Signed in with password',
        ]);

        $this->post('/logout');
        $this->getHandoff('/login/mashpia/return', 'hq.person@example.org', 'HQ Person', 'Headquarters')
            ->assertRedirect(route('dashboard'));
        $created = User::where('email', 'hq.person@example.org')->first();
        $this->assertNotNull($created);
        $this->assertSame('hq_staff', $created->role);
        $this->assertDatabaseHas('login_logs', [
            'email' => 'hq.person@example.org',
            'name' => 'HQ Person',
            'site_role' => 'hq_staff',
            'target' => 'admin_site',
            'status' => 'allowed',
            'reason' => 'Signed in via Mashpia',
        ]);

        $this->actingAs($admin)->get(route('admin.roles'))
            ->assertOk()
            ->assertSee('sholem.adler@example.org')
            ->assertSee('hq.person@example.org');
    }

    public function test_an_existing_teacher_who_is_turned_away_stays_off_user_roles(): void
    {
        config(['mashpia.mode' => 'off']);
        $teacher = User::factory()->create([
            'name' => 'Chaya Teacher',
            'email' => 'chaya.teacher@example.org',
            'role' => 'teacher',
            'password' => 'secret-pass',
        ]);
        $admin = User::factory()->create(['role' => 'hq_admin', 'email' => 'hq@example.org', 'name' => 'HQ Admin']);

        $this->from('/login')->followingRedirects()->post('/login', [
            'email' => 'chaya.teacher@example.org',
            'password' => 'secret-pass',
        ])->assertOk()->assertSee(EnsureUserCanAccessAdminSite::MESSAGE);
        $this->assertGuest();
        $this->assertSame('teacher', $teacher->fresh()->role);
        $this->assertDatabaseHas('login_logs', [
            'email' => 'chaya.teacher@example.org',
            'status' => 'denied',
            'reason' => 'Role does not have admin access',
        ]);

        $this->actingAs($admin)->get(route('admin.roles'))->assertOk()->assertDontSee('chaya.teacher@example.org');
        $this->actingAs($admin)->get(route('admin.login-logs'))
            ->assertOk()
            ->assertSee('chaya.teacher@example.org')
            ->assertSee('Chaya Teacher');
    }

    public function test_a_public_site_visit_is_logged_once_and_does_not_create_a_user(): void
    {
        config(['admin.api_token' => 'site-token']);
        $admin = User::factory()->create(['role' => 'hq_admin', 'email' => 'hq@example.org', 'name' => 'HQ Admin']);
        $headers = [
            'X-Resources-Email' => 'ada.teacher@example.org',
            'X-Resources-Role' => 'Teacher',
            'X-Resources-Name' => 'Ada Teacher',
        ];

        $this->withToken('site-token')->withHeaders($headers)->getJson('/api/content/pages/campaign')->assertNotFound();
        $this->withToken('site-token')->withHeaders($headers)->getJson('/api/content/search?q=hello')->assertOk();

        $this->assertNull(User::where('email', 'ada.teacher@example.org')->first());
        $this->assertSame(1, LoginLog::where('email', 'ada.teacher@example.org')->count());
        $log = LoginLog::where('email', 'ada.teacher@example.org')->first();
        $this->assertSame('Ada Teacher', $log->name);
        $this->assertSame('Teacher', $log->mashpia_role);
        $this->assertSame('teacher', $log->site_role);
        $this->assertSame('resources_site', $log->target);
        $this->assertSame('allowed', $log->status);
        $this->assertSame('Signed in via Mashpia', $log->reason);

        $log->forceFill(['last_seen_at' => now()->subMinutes(5)])->save();
        $this->withToken('site-token')->withHeaders($headers)->getJson('/api/content/languages')->assertOk();
        $this->assertSame(1, LoginLog::where('email', 'ada.teacher@example.org')->count());
        $this->assertTrue($log->fresh()->last_seen_at->greaterThan(now()->subMinute()));

        $log->fresh()->forceFill(['last_seen_at' => now()->subMinutes(LoginLog::WINDOW_MINUTES + 1)])->save();
        $this->withToken('site-token')->withHeaders($headers)->getJson('/api/content/languages')->assertOk();
        $this->assertSame(2, LoginLog::where('email', 'ada.teacher@example.org')->count());

        $this->actingAs($admin)->get(route('admin.roles'))->assertOk()->assertDontSee('ada.teacher@example.org');
        $this->actingAs($admin)->get(route('admin.login-logs'))
            ->assertOk()
            ->assertSee('ada.teacher@example.org')
            ->assertSee('Ada Teacher')
            ->assertSee('Got in')
            ->assertSee('Signed in via Mashpia');
    }

    public function test_a_saved_site_role_still_wins_for_a_public_visit(): void
    {
        config(['admin.api_token' => 'site-token']);
        $admin = User::factory()->create(['role' => 'hq_admin', 'email' => 'hq@example.org', 'name' => 'HQ Admin']);
        $person = User::factory()->create([
            'email' => 'edinerman@bcmla.org',
            'name' => 'E Dinerman',
            'role' => 'base',
            'role_locked' => true,
            'mashpia_role' => 'Teacher',
        ]);

        $this->withToken('site-token')->withHeaders([
            'X-Resources-Email' => 'edinerman@bcmla.org',
            'X-Resources-Role' => 'Teacher',
        ])->getJson('/api/content/pages/home')->assertNotFound();

        $log = LoginLog::where('email', 'edinerman@bcmla.org')->where('target', 'resources_site')->first();
        $this->assertNotNull($log);
        $this->assertSame('base', $log->site_role, 'the role saved on the account wins over the Mashpia role name');
        $this->assertSame('Teacher', $log->mashpia_role);
        $this->assertSame('allowed', $log->status);
        $this->assertSame(1, User::where('email', 'edinerman@bcmla.org')->count());

        $this->actingAs($admin)->put(route('admin.roles.update', $person), [
            'role' => 'teacher',
            'back' => 'logins',
        ])->assertRedirect(route('admin.login-logs'));
        $this->assertSame('teacher', $person->fresh()->role);
        $this->assertTrue($person->fresh()->role_locked);

        $this->actingAs($admin)->get(route('admin.login-logs'))->assertOk()
            ->assertSee('edinerman@bcmla.org')
            ->assertSee('Teachers');
        $this->actingAs($admin)->get(route('admin.roles'))->assertOk()->assertDontSee('edinerman@bcmla.org');
    }

    public function test_got_in_denied_and_search_filters(): void
    {
        config(['mashpia.mode' => 'off']);
        $admin = User::factory()->create(['role' => 'hq_admin', 'email' => 'hq@example.org', 'name' => 'HQ Admin']);
        User::factory()->create([
            'name' => 'Sholem Adler',
            'email' => 'sholem.adler@example.org',
            'role' => 'hq_staff',
            'password' => 'secret-pass',
        ]);
        User::factory()->create([
            'name' => 'Chaya On File',
            'email' => 'chaya.onfile@example.org',
            'role' => 'teacher',
        ]);

        $this->post('/login', ['email' => 'sholem.adler@example.org', 'password' => 'secret-pass'])
            ->assertRedirect(route('dashboard'));
        $this->post('/logout');
        $this->post('/login', ['email' => 'yankel.denied@example.org', 'password' => 'wrong-pass'])
            ->assertSessionHasErrors('email');
        $this->getHandoff('/login/mashpia/return', 'denied.teacher@example.org', 'Yankel Denied', 'Teacher')
            ->assertRedirect(route('login'));

        $this->actingAs($admin);

        $this->get(route('admin.login-logs', ['status' => 'allowed']))
            ->assertOk()
            ->assertSee('sholem.adler@example.org')
            ->assertSee('Signed in with password')
            ->assertDontSee('yankel.denied@example.org')
            ->assertDontSee('denied.teacher@example.org')
            ->assertDontSee('chaya.onfile@example.org');

        $this->get(route('admin.login-logs', ['status' => 'denied']))
            ->assertOk()
            ->assertSee('yankel.denied@example.org')
            ->assertSee('denied.teacher@example.org')
            ->assertSee('Yankel Denied')
            ->assertDontSee('sholem.adler@example.org')
            ->assertDontSee('chaya.onfile@example.org');

        $this->get(route('admin.login-logs', ['q' => 'yankel.denied@example.org']))
            ->assertOk()
            ->assertSee('yankel.denied@example.org')
            ->assertDontSee('sholem.adler@example.org')
            ->assertDontSee('denied.teacher@example.org')
            ->assertDontSee('chaya.onfile@example.org');

        $this->get(route('admin.login-logs', ['q' => 'Sholem Adler']))
            ->assertOk()
            ->assertSee('sholem.adler@example.org')
            ->assertSee('Sholem Adler')
            ->assertDontSee('yankel.denied@example.org')
            ->assertDontSee('Yankel Denied');

        $this->get(route('admin.login-logs', ['q' => 'Chaya On File']))
            ->assertOk()
            ->assertSee('chaya.onfile@example.org')
            ->assertDontSee('sholem.adler@example.org')
            ->assertDontSee('yankel.denied@example.org');

        $this->get(route('admin.login-logs', ['q' => 'Teachers']))
            ->assertOk()
            ->assertSee('denied.teacher@example.org')
            ->assertSee('chaya.onfile@example.org')
            ->assertDontSee('sholem.adler@example.org');
    }

    public function test_a_rejected_mashpia_session_is_logged_as_denied(): void
    {
        config([
            'mashpia.mode' => 'real',
            'mashpia.method' => 'session',
            'mashpia.check_url' => 'https://mashpia.example/checkAuth.php',
        ]);

        $this->get('/login/mashpia')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(0, User::count());
        $this->assertDatabaseHas('login_logs', [
            'target' => 'admin_site',
            'status' => 'denied',
            'reason' => 'Mashpia session rejected',
        ]);
    }

    public function test_a_resources_account_can_be_deleted_from_resources_logins(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin', 'email' => 'hq@example.org']);
        $teacher = User::factory()->create(['role' => 'teacher', 'email' => 'gone.teacher@example.org']);

        $this->actingAs($admin)->get(route('admin.login-logs'))
            ->assertOk()
            ->assertSee("confirm('Delete gone.teacher@example.org? This cannot be undone.')", false);
        $this->actingAs($admin)->delete(route('admin.roles.destroy', $teacher), ['back' => 'logins'])
            ->assertRedirect(route('admin.login-logs'));
        $this->assertNull(User::find($teacher->id));
    }

    public function test_only_hq_admin_can_open_resources_logins(): void
    {
        $admin = User::factory()->create(['role' => 'hq_admin', 'email' => 'hq@example.org']);
        $staff = User::factory()->create(['role' => 'hq_staff', 'email' => 'staff@example.org']);
        $teacher = User::factory()->create(['role' => 'teacher', 'email' => 'teacher@example.org']);

        $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Resources logins', $html);
        $this->assertStringContainsString(route('admin.login-logs'), $html);
        $this->actingAs($admin)->get(route('admin.login-logs'))->assertOk()->assertSee('Who signed in to the Resources site');

        $staffHtml = $this->actingAs($staff)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Resources logins', $staffHtml);
        $this->actingAs($staff)->get(route('admin.login-logs'))->assertForbidden();

        $this->actingAs($teacher)->get(route('admin.login-logs'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    private function getHandoff(string $url, string $email, string $name, string $role)
    {
        $secret = str_repeat('a', 32);
        config([
            'mashpia.mode' => 'real',
            'mashpia.method' => 'handoff',
            'mashpia.shared_secret' => $secret,
            'mashpia.handoff_url' => 'https://mashpia.example/handoff',
        ]);
        $payload = json_encode([
            'email' => $email,
            'name' => $name,
            'role' => $role,
            'exp' => time() + 60,
            'nonce' => bin2hex(random_bytes(16)),
        ]);
        $p = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
        $s = hash_hmac('sha256', $p, $secret);

        return $this->get($url.'?p='.urlencode($p).'&s='.$s);
    }
}
