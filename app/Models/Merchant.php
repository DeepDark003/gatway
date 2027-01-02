<?php

namespace App\Models;

use App\Support\Totp;
use App\Support\Settings;
use App\Enums\PaymentStatus;
use App\Models\Concerns\HasTelegram;
use App\Support\IpAllowlist;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/**
 * A website that creates payments through the API. It can also sign in to
 * the merchant portal (guard "merchant") when the admin gave it a login.
 */
class Merchant extends Authenticatable
{
    use HasTelegram;

    // Portal logins never use "remember me".
    protected $rememberTokenName = '';

    protected $fillable = [
        'name',
        'email',
        'website',
        'callback_url',
        'agent_id',
        'payin_ip_allowlist',
        'payout_ip_allowlist',
        'fee_percent',
        'fee_fixed',
        'is_active',
        'username',
        'portal_enabled',
    ];

    protected $hidden = [
        'api_secret',
        'password',
        'two_factor_secret',
        'two_factor_bypass_hash',
    ];

    protected function casts(): array
    {
        return [
            'api_secret' => 'encrypted',
            'password' => 'hashed',
            'fee_percent' => 'decimal:2',
            'fee_fixed' => 'decimal:2',
            'is_active' => 'boolean',
            'portal_enabled' => 'boolean',
            'session_version' => 'integer',
            'secret_rotated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_enabled' => 'boolean',
            'two_factor_last_step' => 'integer',
            'two_factor_bypass_expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Merchant $merchant) {
            $merchant->merchant_code ??= self::newMerchantCode();
            // Every merchant gets its Google Authenticator key up front; the
            // admin hands the QR / key over (merchants never bind it themselves).
            $merchant->two_factor_secret ??= Totp::generateSecret();
        });
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** The agent who owns this merchant (set from an approved request). */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** @return list<string> */
    public function payinIps(): array
    {
        return IpAllowlist::parse($this->payin_ip_allowlist);
    }

    /** @return list<string> */
    public function payoutIps(): array
    {
        return IpAllowlist::parse($this->payout_ip_allowlist);
    }

    /**
     * Allowlist for a side. "any" (used by balance) is the union of both,
     * so whichever server the merchant calls from is accepted.
     *
     * @return list<string>
     */
    public function allowedIps(string $scope): array
    {
        return match ($scope) {
            'payin' => $this->payinIps(),
            'payout' => $this->payoutIps(),
            default => array_values(array_unique([...$this->payinIps(), ...$this->payoutIps()])),
        };
    }

    /**
     * Strict: an empty allowlist blocks (returns false). An IP passes only when
     * the relevant list is non-empty and matches it.
     */
    public function ipAllowed(string $ip, string $scope): bool
    {
        $rules = $this->allowedIps($scope);

        return $rules !== [] && IpAllowlist::matches($ip, $rules);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(Payout::class);
    }

    public function paymentLinks(): HasMany
    {
        return $this->hasMany(PaymentLink::class);
    }

    /** Net earnings from paid payments (after our fees). */
    public function earnedNet(): float
    {
        return (float) $this->payments()->where('status', PaymentStatus::Paid->value)->sum('net_amount');
    }

    private function payoutsSum(array $statuses): float
    {
        return (float) $this->payouts()->whereIn('status', $statuses)->sum('amount');
    }

    /** Requested but not yet paid (held while awaiting admin approval). */
    public function frozenBalance(): float
    {
        return $this->payoutsSum(['pending']);
    }

    public function paidOut(): float
    {
        return $this->payoutsSum(['paid']);
    }

    /** What the merchant can still withdraw. */
    /**
     * Payment accounts reserved for this merchant. When it has any, its
     * payments go only to these; otherwise it uses the shared pool.
     */
    public function dedicatedAccounts(): HasMany
    {
        return $this->hasMany(PaymentAccount::class);
    }

    public function availableBalance(): float
    {
        return round($this->earnedNet() + $this->adjustedTotal() - $this->frozenBalance() - $this->paidOut(), 2);
    }

    /** Manual balance changes by staff (+ added, - deducted). */
    public function balanceAdjustments(): HasMany
    {
        return $this->hasMany(BalanceAdjustment::class);
    }

    public function adjustedTotal(): float
    {
        return (float) $this->balanceAdjustments()->sum('amount');
    }

    /**
     * Google Authenticator is needed to sign in: switched on gateway-wide and
     * not switched off for this merchant.
     */
    public function twoFactorRequired(): bool
    {
        return (bool) app(Settings::class)->get('security.merchant_2fa') && $this->two_factor_enabled;
    }

    public function hasTwoFactorSecret(): bool
    {
        return filled($this->two_factor_secret);
    }

    /** otpauth:// link for the authenticator app (shown as a QR). */
    public function twoFactorUri(): ?string
    {
        if (! $this->hasTwoFactorSecret()) {
            return null;
        }

        return Totp::uri($this->two_factor_secret, $this->merchant_code ?: $this->name, (string) config('app.name', 'ZPay'));
    }

    /** New key: the old QR stops working at once. */
    public function resetTwoFactor(): void
    {
        $this->forceFill([
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_last_step' => null,
            'two_factor_bypass_hash' => null,
            'two_factor_bypass_expires_at' => null,
        ]);
    }

    /**
     * A one-time code that signs in once instead of the authenticator code
     * (lost phone). Returns the plain code; only its hash is stored.
     */
    public function issueTwoFactorBypass(int $minutes = 30): string
    {
        $code = strtoupper(Str::random(4).'-'.Str::random(4));
        $this->forceFill([
            'two_factor_bypass_hash' => hash('sha256', $code),
            'two_factor_bypass_expires_at' => now()->addMinutes($minutes),
        ]);

        return $code;
    }

    /**
     * Checks a sign-in code: the authenticator code (each one usable once)
     * or an unexpired bypass code (used up on success). Saves on success and
     * returns how it passed ("totp" / "bypass"), else null.
     */
    public function verifyTwoFactor(string $code): ?string
    {
        $code = trim($code);

        if ($this->hasTwoFactorSecret()) {
            $step = Totp::verify($this->two_factor_secret, $code, $this->two_factor_last_step);
            if ($step !== null) {
                // Conditional write: two sign-ins racing with the same code
                // cannot both pass.
                $won = self::query()->whereKey($this->id)
                    ->where(fn ($q) => $q->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
                    ->update(['two_factor_last_step' => $step]);
                if ($won === 1) {
                    $this->two_factor_last_step = $step;
                    $this->syncOriginalAttribute('two_factor_last_step');

                    return 'totp';
                }

                return null;
            }
        }

        if ($this->two_factor_bypass_hash && $this->two_factor_bypass_expires_at?->isFuture()
            && hash_equals($this->two_factor_bypass_hash, hash('sha256', strtoupper($code)))) {
            $won = self::query()->whereKey($this->id)->where('two_factor_bypass_hash', $this->two_factor_bypass_hash)
                ->update(['two_factor_bypass_hash' => null, 'two_factor_bypass_expires_at' => null]);
            if ($won === 1) {
                $this->forceFill(['two_factor_bypass_hash' => null, 'two_factor_bypass_expires_at' => null])->syncOriginal();

                return 'bypass';
            }
        }

        return null;
    }

    /**
     * Balance as the API and portal show it. Money is formatted as a fixed
     * two-decimal string ("4250.00"), the same convention as payment amounts.
     *
     * @return array{available: string, frozen: string, paid_out: string, earned: string, currency: string}
     */
    public function balance(): array
    {
        $money = static fn (float $v): string => number_format($v, 2, '.', '');

        return [
            'available' => $money($this->availableBalance()),
            'frozen' => $money($this->frozenBalance()),
            'paid_out' => $money($this->paidOut()),
            'earned' => $money($this->earnedNet()),
            'adjustments' => $money($this->adjustedTotal()),
            'currency' => 'PKR',
        ];
    }

    /**
     * Issue a fresh API key + secret pair. Returns the plain secret so it can
     * be shown to the admin exactly once.
     */
    public function issueCredentials(): string
    {
        $this->api_key = 'pk_'.Str::lower(Str::random(32));

        return $this->rotateSecret();
    }

    /**
     * Replace only the secret; the API key stays the same.
     */
    public function rotateSecret(): string
    {
        $secret = 'sk_'.Str::random(48);

        $this->api_secret = $secret;
        $this->secret_rotated_at = now();

        return $secret;
    }

    public function maskedApiKey(): string
    {
        return substr($this->api_key, 0, 7).str_repeat('•', 8).substr($this->api_key, -4);
    }

    public function hasPortalLogin(): bool
    {
        return $this->username !== null && $this->password !== null;
    }

    /**
     * Signs out every open portal session (password reset, disable, ...).
     */
    public function revokePortalSessions(): void
    {
        $this->session_version = $this->session_version + 1;
    }

    public static function newMerchantCode(): string
    {
        do {
            $code = 'MID'.Str::upper(Str::random(9));
        } while (self::query()->where('merchant_code', $code)->exists());

        return $code;
    }
}
