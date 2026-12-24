<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\PreventContentTypeSniffing;
use App\Http\Middleware\SetWorkdeskLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'middleware' => ['web', 'auth'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->append(PreventContentTypeSniffing::class);

        $middleware->web(append: [
            SetWorkdeskLocale::class,
            EnsureActiveUser::class,
        ]);

        $middleware->redirectUsersTo(
            fn (Request $request): string => $request->user()?->hasRole('system-admin')
                ? route('dashboard')
                : '/panel',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
