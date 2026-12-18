<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MashpiaRoleMapper;
use App\Support\UserProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    private const OWN_LEVEL = "Nothing was changed: you can't change your own level. Ask another HQ admin.";

    private const LAST_ADMIN = 'Nothing was changed: there must always be at least one HQ admin.';

    public function index()
    {
        return view('admin.roles', [
            'users' => User::query()->onAdminSite()->orderBy('name')->orderBy('email')->get(),
            'roles' => User::ROLES,
            'createRoles' => array_intersect_key(User::ROLES, array_flip(User::ADMIN_SITE_ROLES)),
        ]);
    }

    public function store(Request $request)
    {
        $request->mergeIfMissing(['role' => 'hq_staff']);
        $data = $request->validate(UserProfile::rules(true) + [
            'role' => ['required', Rule::in(User::ADMIN_SITE_ROLES)],
        ]);
        $person = UserProfile::attributes($data);
        if (UserProfile::emailTaken($person['email'])) {
            throw ValidationException::withMessages([
                'email' => 'An account with that email already exists.',
            ]);
        }

        $user = User::create($person + [
            'password' => $data['password'],
            'role' => $data['role'],
            'role_locked' => true,
        ]);

        return redirect()->route('admin.roles')
            ->with('status', "Created {$user->email} as ".User::roleLabel($user->role).' (set by hand, so Mashpia login will not change it). They can sign in with this email and password.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ]);
        if ($stop = $this->levelStop($request->user(), $user, $data['role'])) {
            return $stop;
        }

        $user->update(['role' => $data['role'], 'role_locked' => true]);

        $status = "{$user->email} is now ".User::roleLabel($data['role']).' (set by hand, so Mashpia login will not change it).';
        if ($request->input('back') === 'logins' && $user->canAccessAdminSite()) {
            $status .= ' They are now an admin site user, so they are listed under User roles.';
        }
        if ($request->input('back') !== 'logins' && ! $user->canAccessAdminSite()) {
            $status .= ' They are not an admin site user, so they are listed under Resources logins.';
        }

        return $this->redirectAfterRoleChange($request, $status);
    }

    /** Edit everything on someone's account. A blank password keeps the old one. */
    public function details(Request $request, User $user)
    {
        $me = $request->user();
        if ($user->isOwner() && ! $user->is($me) && ! $me->canRemoveOwner($user)) {
            return back()->withErrors(['role' => "Nothing was changed: only {$user->email} or the Owner who made them an Owner can edit this Owner account."]);
        }
        $data = $request->validate(UserProfile::rules(false) + [
            'role' => ['nullable', Rule::in(array_keys(User::ROLES))],
        ]);
        $person = UserProfile::attributes($data);
        if ($person['email'] !== strtolower($user->email)) {
            if ($stop = $this->emailStop($user, $person['email'])) {
                return $stop;
            }
        }
        $role = $data['role'] ?? $user->role;
        if ($role !== $user->role && ($stop = $this->levelStop($me, $user, $role))) {
            return $stop;
        }

        $user->fill($person);
        if ($role !== $user->role) {
            $user->role = $role;
            $user->role_locked = true;
        }
        if (($data['password'] ?? '') !== '') {
            $user->password = $data['password'];
        }
        $user->save();

        return redirect()->route('admin.roles')->with('status', "Saved {$user->email}.");
    }

    /** Delete someone's account. Not yourself, not an Owner from the server settings, not the last HQ admin. */
    public function destroy(Request $request, User $user)
    {
        $me = $request->user();
        if ($user->is($me)) {
            return back()->withErrors(['role' => "Nothing was deleted: you can't delete your own account."]);
        }
        if ($user->isOwnerByEmail()) {
            return back()->withErrors(['role' => 'Nothing was deleted: this Owner is set in the server settings.']);
        }
        if ($user->isOwner() && ! $me->canRemoveOwner($user)) {
            return back()->withErrors(['role' => "Nothing was deleted: only the Owner who made {$user->email} an Owner can remove them."]);
        }
        if ($user->isLastHqAdmin()) {
            return back()->withErrors(['role' => 'Nothing was deleted: there must always be at least one HQ admin.']);
        }

        $email = $user->email;
        if ($user->isOwner()) {
            $user->forceFill(['is_owner' => false, 'owner_by' => null])->save();
        }
        $user->delete();

        return $this->redirectAfterRoleChange($request, "Deleted {$email}.");
    }

    /** Clear the "set by hand" flag and use the Mashpia role again. */
    public function reset(Request $request, User $user, MashpiaRoleMapper $mapper)
    {
        if ($user->isOwner()) {
            return $this->refuse('Nothing was changed: '.User::ownerMessage($user->email));
        }
        if ($user->is($request->user())) {
            return $this->refuse(self::OWN_LEVEL);
        }
        if (! $user->mashpia_role) {
            return $this->refuse('Nothing was changed: this person has not signed in with a Mashpia role yet.');
        }

        $wouldBe = $mapper->resolve($user->mashpia_role)['admin_role'];
        if ($user->role === 'hq_admin' && $wouldBe !== 'hq_admin' && $user->isLastHqAdmin()) {
            return $this->refuse(self::LAST_ADMIN);
        }

        $mapper->resetToAutomatic($user);
        $user->refresh();

        return $this->redirectAfterRoleChange($request, "{$user->email} is now ".$user->roleName().', from their Mashpia role. Mashpia login will keep it up to date.');
    }

    /** Only an Owner can grant or remove the Owner flag. An Owner can't be removed by an Owner they made. */
    public function setOwner(Request $request, User $user)
    {
        if (! $request->user()->isOwner()) {
            abort(403);
        }
        if ($user->is($request->user())) {
            return $this->refuse("Nothing was changed: you can't change your own Owner flag.");
        }

        return $request->boolean('owner')
            ? $this->grantOwner($request, $user)
            : $this->revokeOwner($request, $user);
    }

    private function grantOwner(Request $request, User $user): RedirectResponse
    {
        if ($user->isOwner()) {
            return redirect()->route('admin.roles')->with('status', "{$user->email} is already an Owner.");
        }
        $user->is_owner = true;
        $user->owner_by = $request->user()->id;   // who made them Owner: they (or a server-settings Owner) can remove them
        $user->role = 'hq_admin';
        $user->role_locked = true;
        $user->save();

        return redirect()->route('admin.roles')
            ->with('status', "{$user->email} is now an Owner. No other admin can lower or remove them.");
    }

    private function revokeOwner(Request $request, User $user): RedirectResponse
    {
        if ($user->isOwner() && $user->isLastOwner()) {
            return $this->refuse('Nothing was changed: there must always be at least one Owner.');
        }
        if ($user->isOwner() && $user->isOwnerByEmail()) {
            return $this->refuse('Nothing was changed: this Owner is set in the server settings, not from this page.');
        }
        if ($user->isOwner() && ! $request->user()->canRemoveOwner($user)) {
            return $this->refuse("Nothing was changed: only the Owner who made {$user->email} an Owner can remove them.");
        }

        $user->is_owner = false;
        $user->owner_by = null;
        $user->save();

        return redirect()->route('admin.roles')
            ->with('status', "{$user->email} is no longer an Owner.");
    }

    private function levelStop(User $actor, User $user, string $newRole): ?RedirectResponse
    {
        if ($user->isOwner() && $newRole !== 'hq_admin') {
            return $this->refuse('Nothing was changed: '.User::ownerMessage($user->email));
        }
        if ($user->is($actor)) {
            return $this->refuse(self::OWN_LEVEL);
        }
        if ($user->role === 'hq_admin' && $newRole !== 'hq_admin' && $user->isLastHqAdmin()) {
            return $this->refuse(self::LAST_ADMIN);
        }

        return null;
    }

    private function emailStop(User $user, string $email): ?RedirectResponse
    {
        if (UserProfile::emailTaken($email, $user->id)) {
            throw ValidationException::withMessages(['email' => 'An account with that email already exists.']);
        }
        if ($user->isOwnerByEmail()) {
            return back()->withErrors(['email' => 'Nothing was changed: this Owner\'s email is set in the server settings.']);
        }
        if ($user->isOwnerByEmail($email)) {
            return back()->withErrors(['email' => 'Nothing was changed: that email is an Owner in the server settings.']);
        }

        return null;
    }

    private function redirectAfterRoleChange(Request $request, string $status): RedirectResponse
    {
        $route = $request->input('back') === 'logins' ? 'admin.login-logs' : 'admin.roles';

        return redirect()->route($route)->with('status', $status);
    }

    private function refuse(string $message): RedirectResponse
    {
        return back()->withErrors(['role' => $message]);
    }
}
