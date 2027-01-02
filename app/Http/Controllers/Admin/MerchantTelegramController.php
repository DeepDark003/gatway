<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Support\Audit;
use App\Support\Totp;
use App\Telegram\MerchantReport;
use App\Telegram\TelegramClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * One click: send a merchant's account details (and its Google Authenticator
 * QR) to the merchant's linked Telegram group, or its current status.
 */
class MerchantTelegramController extends Controller
{
    public function __construct(
        private readonly TelegramClient $client,
        private readonly MerchantReport $report,
    ) {}

    public function sendInfo(Request $request, Merchant $merchant): RedirectResponse
    {
        if ($error = $this->cannotSend($merchant)) {
            return back()->with('error', $error);
        }

        $user = $request->user();
        $withTwoFactor = $request->boolean('include_2fa') && $user->hasPermission('merchants.2fa_view');
        $newPassword = null;
        $newSecret = null;

        // New password / secret only for staff allowed to change the merchant.
        if ($user->hasPermission('merchants.manage')) {
            if ($request->boolean('include_password') && $merchant->username) {
                $newPassword = Str::password(14, symbols: false);
                $merchant->forceFill(['password' => $newPassword]);
                $merchant->revokePortalSessions();
            }
            if ($request->boolean('include_secret')) {
                $newSecret = $merchant->rotateSecret();
            }
            if ($newPassword || $newSecret) {
                $merchant->save();
            }
        }

        $chat = (string) $merchant->telegram_chat_id;
        $ok = $this->client->sendMessage($chat, $this->report->infoText($merchant, $newPassword, $newSecret, $withTwoFactor));

        if ($ok && $withTwoFactor && ($uri = $merchant->twoFactorUri()) && ($png = Totp::qrPng($uri))) {
            $this->client->sendPhoto($chat, $png, '📱 Google Authenticator · '.e($merchant->merchant_code));
        }

        Audit::log('merchant.telegram_info_sent', $merchant, [], [
            'delivered' => $ok,
            'with_2fa' => $withTwoFactor,
            'new_password' => (bool) $newPassword,
            'new_secret' => (bool) $newSecret,
        ]);

        if (! $ok) {
            return back()->with('error', __('Telegram did not accept the message. Check that the bot is still in the merchant\'s group.')
                .($newPassword || $newSecret ? ' '.__('The new password / secret were saved; send again or reset them.') : ''));
        }

        return back()->with('success', __('Details sent to the merchant\'s Telegram group.'));
    }

    public function sendStatus(Merchant $merchant): RedirectResponse
    {
        if ($error = $this->cannotSend($merchant)) {
            return back()->with('error', $error);
        }

        $ok = $this->client->sendMessage((string) $merchant->telegram_chat_id, $this->report->statusText($merchant));
        Audit::log('merchant.telegram_status_sent', $merchant, [], ['delivered' => $ok]);

        return $ok
            ? back()->with('success', __('Status report sent to the merchant\'s Telegram group.'))
            : back()->with('error', __('Telegram did not accept the message. Check that the bot is still in the merchant\'s group.'));
    }

    private function cannotSend(Merchant $merchant): ?string
    {
        if (! $this->client->configured()) {
            return __('The Telegram bot is not set up yet (Settings → Telegram).');
        }

        if (! $merchant->isTelegramLinked()) {
            return __('This merchant has no Telegram group linked yet. Link it on the merchant\'s edit page.');
        }

        return null;
    }
}
