<?php

namespace App\Http\Middleware;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\LanguageSettings;
use App\Services\ModuleAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleIsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $action = $request->route()?->getActionName();
        $module = $action
            ? app(ModuleAccessService::class)->moduleForAction($action)
            : null;

        if (
            $module !== null
            && ! app(ModuleAccessService::class)->isEnabled($module['label'])
        ) {
            if ($action === Dashboard::class && $request->isMethod('GET')) {
                return redirect(LanguageSettings::getUrl());
            }

            abort(403, __('This module is currently disabled.'));
        }

        return $next($request);
    }
}
