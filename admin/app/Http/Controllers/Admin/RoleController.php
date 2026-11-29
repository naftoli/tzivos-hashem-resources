<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MashpiaRoleMapper;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    public function index()
    {
        return view('admin.roles', [
            'users' => User::orderBy('name')->get(),
            'roles' => User::ROLES,
        ]);
    }

    public function store(Request $request)
    {
        $request->mergeIfMissing(['role' => 'teacher']);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'organization' => ['required', 'string', 'max:160'],
            'organization_role' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ]);
        $email = strtolower(trim($data['email']));
        if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages([
                'email' => 'An account with that email already exists.',
            ]);
        }

        $first = trim($data['first_name']);
        $last = trim($data['last_name']);
        $user = User::create([
            'first_name' => $first,
            'last_name' => $last,
            'name' => trim($first.' '.$last),
            'organization' => trim($data['organization']),
            'organization_role' => trim($data['organization_role']),
            'email' => $email,
            'phone' => ($phone = trim((string) ($data['phone'] ?? ''))) !== '' ? $phone : null,
            'password' => $data['password'],
            'role' => $data['role'],
            'role_locked' => true,
        ]);

        return redirect()->route('admin.roles')
            ->with('status', "Created {$user->email} as " . User::roleLabel($user->role) . ' (set by hand, so Mashpia login will not change it). They can sign in with this email and password.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
        ]);

        if ($user->isOwner() && $data['role'] !== 'hq_admin') {
            return back()->withErrors(['role' => 'Nothing was changed: ' . User::ownerMessage($user->email)]);
        }
        if ($user->is($request->user())) {
            return back()->withErrors(['role' => "Nothing was changed: you can't change your own level. Ask another HQ admin."]);
        }
        if ($user->role === 'hq_admin' && $data['role'] !== 'hq_admin' && $user->isLastHqAdmin()) {
            return back()->withErrors(['role' => 'Nothing was changed: there must always be at least one HQ admin.']);
        }

        $user->update(['role' => $data['role'], 'role_locked' => true]);

        return redirect()->route('admin.roles')
            ->with('status', "{$user->email} is now " . User::roleLabel($data['role']) . ' (set by hand, so Mashpia login will not change it).');
    }

    /** Edit everything on someone's account. A blank password keeps the old one. */
    public function details(Request $request, User $user)
    {
        $me = $request->user();
        if ($user->isOwner() && ! $user->is($me) && ! $me->canRemoveOwner($user)) {
            return back()->withErrors(['role' => "Nothing was changed: only {$user->email} or the Owner who made them an Owner can edit this Owner account."]);
        }
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'organization' => ['required', 'string', 'max:160'],
            'organization_role' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'role' => ['nullable', Rule::in(array_keys(User::ROLES))],
        ]);
        $email = strtolower(trim($data['email']));
        if ($email !== strtolower($user->email)) {
            if (User::whereRaw('lower(email) = ?', [$email])->where('id', '!=', $user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'An account with that email already exists.']);
            }
            if ($user->isOwnerByEmail()) {
                return back()->withErrors(['email' => 'Nothing was changed: this Owner\'s email is set in the server settings.']);
            }
            if ($user->isOwnerByEmail($email)) {
                return back()->withErrors(['email' => 'Nothing was changed: that email is an Owner in the server settings.']);
            }
        }
        $role = $data['role'] ?? $user->role;
        if ($role !== $user->role) {
            if ($user->isOwner()) {
                return back()->withErrors(['role' => 'Nothing was changed: ' . User::ownerMessage($user->email)]);
            }
            if ($user->is($me)) {
                return back()->withErrors(['role' => "Nothing was changed: you can't change your own level. Ask another HQ admin."]);
            }
            if ($user->role === 'hq_admin' && $user->isLastHqAdmin()) {
                return back()->withErrors(['role' => 'Nothing was changed: there must always be at least one HQ admin.']);
            }
        }

        $first = trim($data['first_name']);
        $last = trim($data['last_name']);
        $phone = trim((string) ($data['phone'] ?? ''));
        $user->fill([
            'first_name' => $first,
            'last_name' => $last,
            'name' => trim($first.' '.$last),
            'organization' => trim($data['organization']),
            'organization_role' => trim($data['organization_role']),
            'email' => $email,
            'phone' => $phone !== '' ? $phone : null,
        ]);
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

        return redirect()->route('admin.roles')->with('status', "Deleted {$email}.");
    }

    /** Clear the "set by hand" flag and use the Mashpia role again. */
    public function reset(Request $request, User $user, MashpiaRoleMapper $mapper)
    {
        if ($user->isOwner()) {
            return back()->withErrors(['role' => 'Nothing was changed: ' . User::ownerMessage($user->email)]);
        }
        if ($user->is($request->user())) {
            return back()->withErrors(['role' => "Nothing was changed: you can't change your own level. Ask another HQ admin."]);
        }
        if (! $user->mashpia_role) {
            return back()->withErrors(['role' => 'Nothing was changed: this person has not signed in with a Mashpia role yet.']);
        }

        $wouldBe = $mapper->resolve($user->mashpia_role)['admin_role'];
        if ($user->role === 'hq_admin' && $wouldBe !== 'hq_admin' && $user->isLastHqAdmin()) {
            return back()->withErrors(['role' => 'Nothing was changed: there must always be at least one HQ admin.']);
        }

        $mapper->resetToAutomatic($user);
        $user->refresh();

        return redirect()->route('admin.roles')
            ->with('status', "{$user->email} is now " . $user->roleName() . ', from their Mashpia role. Mashpia login will keep it up to date.');
    }

    /** Only an Owner can grant or remove the Owner flag. An Owner can't be removed by an Owner they made. */
    public function setOwner(Request $request, User $user)
    {
        if (! $request->user()->isOwner()) {
            abort(403);
        }

        $makeOwner = $request->boolean('owner');

        if ($user->is($request->user())) {
            return back()->withErrors(['role' => "Nothing was changed: you can't change your own Owner flag."]);
        }
        if ($user->isOwner() && ! $makeOwner && $user->isLastOwner()) {
            return back()->withErrors(['role' => 'Nothing was changed: there must always be at least one Owner.']);
        }
        if ($user->isOwner() && ! $makeOwner && $user->isOwnerByEmail()) {
            return back()->withErrors(['role' => 'Nothing was changed: this Owner is set in the server settings, not from this page.']);
        }

        if (! $makeOwner && $user->isOwner() && ! $request->user()->canRemoveOwner($user)) {
            return back()->withErrors(['role' => "Nothing was changed: only the Owner who made {$user->email} an Owner can remove them."]);
        }

        if ($makeOwner) {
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

        $user->is_owner = false;
        $user->owner_by = null;
        $user->save();

        return redirect()->route('admin.roles')
            ->with('status', "{$user->email} is no longer an Owner.");
    }
}