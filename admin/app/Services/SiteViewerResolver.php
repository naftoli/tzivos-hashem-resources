<?php

namespace App\Services;

use App\Models\User;
use App\Support\SiteViewer;
use Illuminate\Http\Request;

/**
 * Who is asking. A browser never sends this itself.
 * The Mashpia proxy proves it with RESOURCES_API_TOKEN, then says the email and Mashpia role.
 * A person signed into the admin uses their own account.
 */
class SiteViewerResolver
{
    public function __construct(private MashpiaRoleMapper $roles) {}

    public function from(Request $request): ?SiteViewer
    {
        if ($request->attributes->get('resources_proxy')) {
            return $this->fromProxy($request);
        }

        $user = $request->user();
        if (! $user) {
            return null;
        }

        return new SiteViewer(strtolower($user->email), $user->role, $user->id, $user->mashpia_role, $user->name);
    }

    private function fromProxy(Request $request): ?SiteViewer
    {
        $email = strtolower(trim((string) $request->header('X-Resources-Email')));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $mashpiaRole = trim((string) $request->header('X-Resources-Role'));
        $name = trim((string) $request->header('X-Resources-Name'));
        $user = User::whereRaw('lower(email) = ?', [$email])->first();
        if ($user) {
            // A saved account wins, including a role an HQ admin set by hand. An admin-only role is not a level
            // on the Resources site, so that person keeps the level of their Mashpia role there.
            $role = array_key_exists($user->role, User::ADMIN_ONLY_ROLES)
                ? ($this->roles->resolve($mashpiaRole !== '' ? $mashpiaRole : $user->mashpia_role)['admin_role'] ?: MashpiaRoleMapper::UNKNOWN_LEVEL)
                : $user->role;

            return new SiteViewer(
                $email,
                $role,
                $user->id,
                $mashpiaRole !== '' ? $mashpiaRole : $user->mashpia_role,
                $name !== '' ? $name : $user->name,
            );
        }

        $mapped = $this->roles->resolve($mashpiaRole !== '' ? $mashpiaRole : null);

        return new SiteViewer(
            $email,
            $mapped['admin_role'] ?: MashpiaRoleMapper::UNKNOWN_LEVEL,
            null,
            $mashpiaRole !== '' ? $mashpiaRole : null,
            $name !== '' ? $name : null,
        );
    }
}
