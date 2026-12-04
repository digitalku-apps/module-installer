<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Http\Middleware;

use Closure;
use Digitalku\Modules\Installer\Installer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Not installed yet → every web page goes to /install. */
class RedirectToInstaller
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Installer::installed() || $request->is('install', 'install/*', '_theme/*', 'livewire*', 'up')) {
            return $next($request);
        }

        return $request->expectsJson()
            ? response()->json(['message' => 'Not installed'], 503)
            : redirect()->to(url('install'));
    }
}
