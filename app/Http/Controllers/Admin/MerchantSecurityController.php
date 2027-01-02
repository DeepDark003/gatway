<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;

/**
 * A merchant's Google Authenticator sign-in, handled by staff only (merchants
 * never bind it themselves). Each action has its own permission.
 */
class MerchantSecurityController extends Controller
{
    /** merchants.2fa_reset: a new key / QR; the old one stops working. */
    public function reset(Merchant $merchant): RedirectResponse
    {
        $merchant->resetTwoFactor();
        $merchant->revokePortalSessions();
        $merchant->save();

        Audit::log('merchant.2fa_reset', $merchant);

        return redirect()->to(route('admin.merchants.show', $merchant).'#login-security')
            ->with('success', __('New Google Authenticator key created. The old QR stopped working and the merchant was signed out. Send the new QR to the merchant.'));
    }

    /** merchants.2fa_toggle: switch the code step on / off for this merchant. */
    public function toggle(Merchant $merchant): RedirectResponse
    {
        $merchant->forceFill(['two_factor_enabled' => ! $merchant->two_factor_enabled]);
        if ($merchant->two_factor_enabled && ! $merchant->hasTwoFactorSecret()) {
            $merchant->resetTwoFactor();
        }
        $merchant->save();

        Audit::log($merchant->two_factor_enabled ? 'merchant.2fa_on' : 'merchant.2fa_off', $merchant);

        return redirect()->to(route('admin.merchants.show', $merchant).'#login-security')
            ->with('success', $merchant->two_factor_enabled
                ? __('Google Authenticator is required again for this merchant.')
                : __('Google Authenticator switched off for this merchant: password only.'));
    }

    /** merchants.2fa_bypass: a one-time code for a merchant who lost the phone. */
    public function bypass(Merchant $merchant): RedirectResponse
    {
        $code = $merchant->issueTwoFactorBypass(30);
        $merchant->save();

        Audit::log('merchant.2fa_bypass_issued', $merchant, [], ['expires_at' => $merchant->two_factor_bypass_expires_at?->toDateTimeString()]);

        return redirect()->to(route('admin.merchants.show', $merchant).'#login-security')
            ->with('new_bypass_code', $code)
            ->with('success', __('One-time code created. It works once, within 30 minutes.'));
    }
}
