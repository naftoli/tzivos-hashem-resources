<?php

use App\Http\Middleware\AssembleChunkedUploads;
use App\Http\Middleware\EnsureUserCanAccessAdminSite;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsHQ;
use App\Http\Middleware\EnsureUserIsOwner;
use App\Http\Middleware\LimitRallyManager;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            EnsureUserCanAccessAdminSite::class,
            LimitRallyManager::class,
        ]);
        // Before the address is looked up, so a blocked address answers 403 whether or not the record exists
        $middleware->prependToPriorityList(SubstituteBindings::class, LimitRallyManager::class);
        $middleware->redirectUsersTo(function (Request $request) {
            return route($request->user()?->homeRoute() ?? 'dashboard');
        });
        $middleware->alias([
            'hq' => EnsureUserIsHQ::class,
            'owner' => EnsureUserIsOwner::class,
            'role' => EnsureUserHasRole::class,
            'chunked' => AssembleChunkedUploads::class,
            'admin.site' => EnsureUserCanAccessAdminSite::class,
        ]);
        // Page HTML must be saved exactly as typed
        $middleware->trimStrings(except: ['html']);
        // The public site's server saves a teacher's check. It has the API token, not a browser CSRF cookie.
        $middleware->validateCsrfTokens(except: [
            'api/content/rallies/*/learnt',
        ]);
        // Mashpia's own login cookie (only used if MASHPIA_AUTH_METHOD=session) is not ours to decrypt
        $middleware->encryptCookies(except: ['PHPSESSID']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
