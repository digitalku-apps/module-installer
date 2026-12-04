<?php

declare(strict_types=1);

namespace Digitalku\Modules\Installer\Http\Middleware;

use Closure;
use Digitalku\Core\Localization\Locales;
use Digitalku\Modules\Installer\Installer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** /install: 404 once installed, optional DK_INSTALL_TOKEN, installer language. */
class InstallerGate
{
    public function handle(Request $request, Closure $next): Response
    {
        // The finish page is shown right after the lock is written.
        if (Installer::installed() && ! ($request->routeIs('dk.installer.step') && $request->route('step') === 'finish' && session('dk-installer.finished'))) {
            abort(404);
        }

        $locale = (string) (Installer::data('locale') ?? session('dk-installer.locale') ?? $request->getPreferredLanguage(array_keys(Locales::options())) ?? 'id');
        app()->setLocale(Locales::isKnown($locale) ? $locale : 'id');

        $token = (string) config('dk-installer.token');
        if ($token !== '' && ! hash_equals($token, (string) session('dk-installer.token')) && ! $request->routeIs('dk.installer.token*')) {
            return redirect()->route('dk.installer.token');
        }

        return $next($request);
    }
}
