<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BalanceAdjustment;
use App\Models\Merchant;
use App\Support\Audit;
use App\Telegram\TelegramNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Staff add money to / deduct money from a merchant's balance (permission
 * merchants.balance, capped per adjustment by the balance_adjust_max limit).
 * Every change is a kept record with its reason.
 */
class BalanceAdjustmentController extends Controller
{
    public function store(Request $request, Merchant $merchant): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(['add', 'deduct'])],
            'amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $amount = round((float) $data['amount'], 2);
        $max = $request->user()->limit('balance_adjust_max');
        if ($max !== null && $amount > (float) $max) {
            throw ValidationException::withMessages(['amount' => __('Your limit is PKR :max per adjustment. Ask an admin for a bigger change.', ['max' => number_format((float) $max, 2)])]);
        }

        $signed = $data['direction'] === 'deduct' ? -$amount : $amount;

        $adjustment = DB::transaction(function () use ($merchant, $signed, $amount, $data, $request) {
            // Same lock as withdrawals, so a deduction and a payout cannot
            // both spend the same balance.
            $locked = Merchant::query()->whereKey($merchant->id)->lockForUpdate()->firstOrFail();

            if ($signed < 0 && $amount > $locked->availableBalance()) {
                throw ValidationException::withMessages(['amount' => __('Cannot deduct more than the available balance (PKR :available).', ['available' => number_format($locked->availableBalance(), 2)])]);
            }

            return BalanceAdjustment::query()->create([
                'merchant_id' => $locked->id,
                'amount' => $signed,
                'reason' => trim($data['reason']),
                'created_by' => $request->user()->id,
            ]);
        });

        Audit::log('merchant.balance_adjusted', $merchant, [], ['amount' => $signed, 'reason' => $adjustment->reason]);

        try {
            app(TelegramNotifier::class)->balanceAdjusted($merchant, $adjustment);
        } catch (\Throwable) {
            // Best-effort.
        }

        return redirect()->to(route('admin.merchants.show', $merchant).'#balance')
            ->with('success', $signed > 0
                ? __('PKR :amount added to the balance.', ['amount' => number_format($amount, 2)])
                : __('PKR :amount deducted from the balance.', ['amount' => number_format($amount, 2)]));
    }
}
