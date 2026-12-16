<?php

namespace App\Http\Middleware;

use App\Services\ModuleAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckModuleAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(ModuleAccess::allows((string) $request->route()->getName()), 403);

        return $next($request);
    }
}
