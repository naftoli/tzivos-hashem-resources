<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserCanAccessAdminSite;
use App\Models\LoginLog;
use App\Models\User;
use App\Services\MashpiaAuthService;
use App\Services\MashpiaRoleMapper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    public function show(MashpiaAuthService $mashpia)
    {
        return view('auth.login', [
            'mashpiaButton' => $mashpia->usesMashpiaButton(),
            'mashpiaMissing' => $mashpia->usesMashpiaButton() ? $mashpia->missingSettings() : [],
        ]);
    }

    public function login(Request $request, MashpiaAuthService $mashpia)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['nullable', 'string'],
        ]);
        $email = strtolower(trim($data['email']));
        $password = (string) ($data['password'] ?? '');
        $user = User::whereRaw('lower(email) = ?', [$email])->first();

        // Email + password works in every mode (owners and accounts created by an HQ admin
        // may not have a Mashpia login). Lookup is case-insensitive.
        if ($password !== '' && $user && Hash::check($password, $user->password)) {
            return $this->completeLogin($request, $user, $request->boolean('remember'), 'Signed in with password');
        }

        if (! $mashpia->enabled()) {
            $this->logAdmin($user, LoginLog::DENIED, 'Wrong email or password', $email);

            return back()->withErrors(['email' => 'Wrong email or password.'])->onlyInput('email');
        }

        if ($mashpia->usesMashpiaButton()) {
            $this->logAdmin($user, LoginLog::DENIED, 'Wrong email or password', $email);

            return back()->withErrors(['email' => 'Wrong email or password. Or use "Sign in with Mashpia".'])->onlyInput('email');
        }

        // Mock mode (testing): approve the test emails/domains without a real password
        $result = $mashpia->check($email);
        if (! $result['ok']) {
            $this->logAdmin($user, LoginLog::DENIED, $result['message'] ?? 'Wrong email or password.', $email);

            return back()->withErrors(['email' => $result['message'] ?? 'Wrong email or password.'])->onlyInput('email');
        }

        return $this->signIn($request, $email, null, $request->boolean('remember'), null, 'Signed in via Mashpia');
    }

    /** Real mode: "Sign in with Mashpia" button. */
    public function mashpiaStart(Request $request, MashpiaAuthService $mashpia)
    {
        if (! $mashpia->usesMashpiaButton() || $mashpia->missingSettings()) {
            $this->logAdmin(null, LoginLog::DENIED, 'Sign-in with Mashpia is not set up yet.');

            return redirect()->route('login')->withErrors(['email' => 'Sign-in with Mashpia is not set up yet.']);
        }

        if ($mashpia->method() === 'handoff') {
            // Mashpia's page checks the person is signed in there, then sends them to mashpiaReturn
            return redirect()->away((string) config('mashpia.handoff_url'));
        }

        // Session method: Mashpia's cookie is shared with this subdomain; ask Mashpia who it belongs to
        $result = $mashpia->checkSession($request->cookie((string) config('mashpia.session_cookie', 'PHPSESSID')));
        if (! $result['ok']) {
            $this->logAdmin(null, LoginLog::DENIED, 'Mashpia session rejected', $result['email'] ?? null, $result['name'] ?? null, $result['role'] ?? null);

            return redirect()->route('login')->withErrors(['email' => $result['message']]);
        }

        return $this->signIn($request, $result['email'], $result['name'], false, $result['role'] ?? null, 'Signed in via Mashpia');
    }

    /** Real mode, handoff method: Mashpia sends the person back here with a signed note. */
    public function mashpiaReturn(Request $request, MashpiaAuthService $mashpia)
    {
        if (! $mashpia->usesMashpiaButton() || $mashpia->method() !== 'handoff') {
            abort(404);
        }
        $result = $mashpia->checkHandoff($request->query('p'), $request->query('s'));
        if (! $result['ok']) {
            $this->logAdmin(null, LoginLog::DENIED, $result['message'] ?? 'Mashpia session rejected');

            return redirect()->route('login')->withErrors(['email' => $result['message']]);
        }

        return $this->signIn($request, $result['email'], $result['name'], false, $result['role'] ?? null, 'Signed in via Mashpia');
    }

    /**
     * Find or create the local account and sign in.
     * When Mashpia sends a role, an existing account's level is set from the role map
     * (unless an HQ admin set their level by hand). Nobody becomes HQ admin from login alone.
     * A person who cannot use the admin is not added to the users list.
     */
    protected function signIn(Request $request, string $email, ?string $name, bool $remember, ?string $mashpiaRole, string $reason): RedirectResponse
    {
        $email = strtolower(trim($email));
        $user = User::whereRaw('lower(email) = ?', [$email])->first();
        if (! $user) {
            $resolved = app(MashpiaRoleMapper::class)->resolve($mashpiaRole);
            $role = $resolved['admin_role'] ?: MashpiaRoleMapper::UNKNOWN_LEVEL;
            if ((new User(['email' => $email]))->isOwnerByEmail()) {
                $role = 'hq_admin';
            }
            if (! User::roleHasAdminAccess($role)) {
                $this->logAdmin(null, LoginLog::DENIED, 'Role does not have admin access', $email, $name, $mashpiaRole, $role);

                return redirect()->route('login')
                    ->withErrors(['email' => EnsureUserCanAccessAdminSite::MESSAGE])
                    ->onlyInput('email');
            }
            $user = User::create([
                'email' => $email,
                'name' => $name ?: Str::before($email, '@'),
                'password' => Str::random(40),
                'role' => $role,
            ]);
        } elseif ($name && ! $user->name) {
            $user->name = $name;
        }
        app(MashpiaRoleMapper::class)->applyOnLogin($user, $mashpiaRole);

        return $this->completeLogin($request, $user, $remember, $reason);
    }

    /** Only HQ admin, HQ staff, and Rally manager (and the Owner) may sign in to the admin. The other levels are only for the public site. */
    protected function completeLogin(Request $request, User $user, bool $remember, string $reason): RedirectResponse
    {
        if (! $user->canAccessAdminSite()) {
            $this->logAdmin($user, LoginLog::DENIED, 'Role does not have admin access');
            if (Auth::check()) {
                Auth::logout();
            }

            return redirect()->route('login')
                ->withErrors(['email' => EnsureUserCanAccessAdminSite::MESSAGE])
                ->onlyInput('email');
        }

        Auth::login($user, $remember);
        $request->session()->regenerate();
        $this->logAdmin($user, LoginLog::ALLOWED, $reason);

        if ($user->isRallyManager()) {
            $request->session()->forget('url.intended');   // it may be a screen they can't open

            return redirect()->route($user->homeRoute());
        }

        return redirect()->intended(route($user->homeRoute()));
    }

    private function logAdmin(?User $user, string $status, string $reason, ?string $email = null, ?string $name = null, ?string $mashpiaRole = null, ?string $siteRole = null): void
    {
        LoginLog::record([
            'name' => $name ?? ($user?->name ?: null),
            'email' => $email ?? $user?->email,
            'mashpia_role' => $mashpiaRole ?? $user?->mashpia_role,
            'site_role' => $siteRole ?? $user?->role,
            'target' => LoginLog::TARGET_ADMIN,
            'status' => $status,
            'reason' => $reason,
        ]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
