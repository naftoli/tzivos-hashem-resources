<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Who signed in to the Resources site, and who tried to sign in to the admin. HQ admin only. */
class LoginLogController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        if (! in_array($status, [LoginLog::ALLOWED, LoginLog::DENIED], true)) {
            $status = null;
        }
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 120);

        $logs = LoginLog::query()->orderByDesc('id');
        if ($status) {
            $logs->where('status', $status);
        }
        if ($q !== '') {
            $this->search($logs, $q);
        }
        $rows = $logs->limit(201)->get();
        $truncated = $rows->count() > 200;

        $visitors = collect();
        if ($status === null) {
            $visitors = User::query()->siteVisitors()->orderBy('name')->orderBy('email')->get();
            if ($q !== '') {
                $needle = mb_strtolower($q);
                $visitors = $visitors->filter(function (User $user) use ($needle) {
                    $hay = mb_strtolower(implode(' ', array_filter([
                        $user->name,
                        $user->first_name,
                        $user->last_name,
                        $user->email,
                        $user->mashpia_role,
                        $user->role,
                        $user->roleName(),
                    ])));

                    return str_contains($hay, $needle);
                })->values();
            }
        }

        return view('admin.login-logs', [
            'logs' => $rows->take(200),
            'truncated' => $truncated,
            'visitors' => $visitors,
            'status' => $status,
            'q' => $q,
            'roles' => User::assignableRoles(),
        ]);
    }

    private function search(Builder $query, string $q): void
    {
        $like = '%'.$q.'%';
        $needle = mb_strtolower($q);
        $keys = [];
        foreach (User::assignableRoles() as $key => $label) {
            if (str_contains(mb_strtolower($label), $needle) || str_contains($key, $needle)) {
                $keys[] = $key;
            }
        }

        $query->where(function (Builder $w) use ($like, $keys) {
            $w->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('mashpia_role', 'like', $like)
                ->orWhere('site_role', 'like', $like)
                ->orWhere('reason', 'like', $like);
            if ($keys !== []) {
                $w->orWhereIn('site_role', $keys);
            }
        });
    }
}
