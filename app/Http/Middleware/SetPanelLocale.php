<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows a panel (merchant portal or admin console, login pages included) in
 * the language set by MERCHANT_LOCALE (default Simplified Chinese) or
 * ADMIN_LOCALE (default English). Strings fall back to English when a
 * translation is missing.
 *
 * Usage: ->middleware('panel.locale:admin') or 'panel.locale:merchant'.
 */
class SetPanelLocale
{
    public function handle(Request $request, Closure $next, string $panel = 'merchant'): Response
    {
        $locale = (string) config("gateway.{$panel}_locale", $panel === 'admin' ? 'en' : 'zh_CN');

        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
