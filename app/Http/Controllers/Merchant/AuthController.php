<?php

namespace App\Http\Controllers\Merchant;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    /** Seconds the password step stays valid while the code is entered. */
    private const CODE_WINDOW = 300;

    private const MAX_CODE_TRIES = 5;

    public function showLogin(): View
    {
        return view('merchant.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
        ]);

        $guard = Auth::guard('merchant');
        $credentials = [
            'username' => Str::lower($data['username']),
            'password' => $data['password'],
            'is_active' => true,
            'portal_enabled' => true,
        ];

        if (! $guard->validate($credentials)) {
            Audit::log('merchant.portal_login_failed', null, [], ['username' => $credentials['username']], byAdmin: false);

            throw ValidationException::withMessages(['username' => __('These credentials do not match an active merchant login.')]);
        }

        /** @var Merchant $merchant */
        $merchant = $guard->getProvider()->retrieveByCredentials(['username' => $credentials['username'], 'is_active' => true, 'portal_enabled' => true]);

        if ($merchant->twoFactorRequired()) {
            if (! $merchant->hasTwoFactorSecret()) {
                throw ValidationException::withMessages(['username' => __('Google Authenticator is not set up for this account yet. Ask the gateway admin for your QR code.')]);
            }

            // Password is right; the authenticator code is step two. Nothing
            // is signed in until the code checks out.
            $request->session()->regenerate();
            $request->session()->put('merchant_2fa', ['id' => $merchant->id, 'at' => time(), 'tries' => 0]);

            return redirect()->route('merchant.login.2fa');
        }

        return $this->finish($request, $merchant, 'password');
    }

    public function showTwoFactor(Request $request): View|RedirectResponse
    {
        if (! $this->pendingMerchant($request)) {
            return redirect()->route('merchant.login');
        }

        return view('merchant.auth.two-factor');
    }

    public function verifyTwoFactor(Request $request): RedirectResponse
    {
        $merchant = $this->pendingMerchant($request);
        if (! $merchant) {
            return redirect()->route('merchant.login')->withErrors(['username' => __('Please sign in again.')]);
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        $method = $merchant->verifyTwoFactor($data['code']);
        if ($method === null) {
            $pending = $request->session()->get('merchant_2fa');
            $pending['tries'] = ($pending['tries'] ?? 0) + 1;
            Audit::log('merchant.portal_2fa_failed', $merchant, [], ['tries' => $pending['tries']], byAdmin: false);

            if ($pending['tries'] >= self::MAX_CODE_TRIES) {
                $request->session()->forget('merchant_2fa');

                return redirect()->route('merchant.login')->withErrors(['username' => __('Too many wrong codes. Sign in again.')]);
            }

            $request->session()->put('merchant_2fa', $pending);

            throw ValidationException::withMessages(['code' => __('That code is not right. Enter the 6-digit code shown in Google Authenticator now.')]);
        }

        $request->session()->forget('merchant_2fa');

        return $this->finish($request, $merchant, $method);
    }

    /** Sign the merchant in once every check passed. */
    private function finish(Request $request, Merchant $merchant, string $method): RedirectResponse
    {
        Auth::guard('merchant')->login($merchant);
        $request->session()->regenerate();

        $request->session()->put('merchant_session_version', $merchant->session_version);
        $merchant->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();

        Audit::log('merchant.portal_login', $merchant, [], ['method' => $method], byAdmin: false);

        return redirect()->route('merchant.dashboard');
    }

    /** The merchant waiting for its authenticator code (password already checked). */
    private function pendingMerchant(Request $request): ?Merchant
    {
        $pending = $request->session()->get('merchant_2fa');
        if (! is_array($pending) || empty($pending['id']) || time() - (int) ($pending['at'] ?? 0) > self::CODE_WINDOW) {
            $request->session()->forget('merchant_2fa');

            return null;
        }

        return Merchant::query()->whereKey($pending['id'])->where('is_active', true)->where('portal_enabled', true)->first();
    }

    public function logout(Request $request): RedirectResponse
    {
        Audit::log('merchant.portal_logout', $request->user('merchant'), byAdmin: false);

        // Only the merchant guard: an admin signed in on the same browser stays signed in.
        Auth::guard('merchant')->logout();
        $request->session()->forget('merchant_session_version');
        $request->session()->regenerateToken();

        return redirect()->route('merchant.login');
    }
}
