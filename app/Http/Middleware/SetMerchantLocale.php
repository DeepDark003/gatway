<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the merchant portal (login included) in the language set by
 * MERCHANT_LOCALE (default Simplified Chinese). Strings fall back to English
 * when a translation is missing.
 */
class SetMerchantLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = (string) config('gateway.merchant_locale', 'zh_CN');

        App::setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }
}
