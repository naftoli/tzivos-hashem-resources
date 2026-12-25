<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A Rally manager may only use Rallies, Teacher progress, and Sign out.
 * This runs on every web address and lists what is allowed, so a screen added later is blocked until it is listed here.
 */
class LimitRallyManager
{
    public const MESSAGE = 'Your account can only open Rallies and Teacher progress.';

    private const ALLOWED = [
        'admin.rallies',
        'admin.rallies.*',
        'logout',
        // Files the Resources site opens with a signed address. PublicFileController refuses the rest.
        'files.show',
        'site.picture',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user?->isRallyManager() || $request->routeIs(...self::ALLOWED) || $request->route()?->isFallback) {
            return $next($request);
        }
        if ($request->is('/', 'login') || $request->routeIs('dashboard', 'access.denied', 'login.*', 'password.request')) {
            return redirect()->route($user->homeRoute());
        }
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        return response()->view('errors.access-denied', ['message' => self::MESSAGE], 403);
    }
}
