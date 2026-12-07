<?php

namespace App\Http\Middleware;

use App\Filament\Pages\LanguageSettings;
use App\Services\ModuleAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireSuperadmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->hasRole('system-admin')) {
            return redirect('/panel');
        }

        if (! app(ModuleAccessService::class)->isNavigationGroupEnabled(null)) {
            if ($request->routeIs('dashboard')) {
                return redirect(LanguageSettings::getUrl());
            }

            abort(403, __('This module is currently disabled.'));
        }

        return $next($request);
    }
}
