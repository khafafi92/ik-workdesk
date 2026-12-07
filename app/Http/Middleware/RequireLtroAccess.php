<?php

namespace App\Http\Middleware;

use App\Services\ModuleAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireLtroAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app(ModuleAccessService::class)->isEnabled('LTRO Management'), 403, __('This module is currently disabled.'));
        abort_unless($request->user()?->hasPermission('ltro.view'), 403);

        return $next($request);
    }
}
