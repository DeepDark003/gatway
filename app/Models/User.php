<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Concerns\HasTelegram;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Support\Permissions;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasTelegram, Notifiable;

    public const ROLE_SUPER = 'super_admin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_MANAGER = 'manager';

    public const ROLE_AGENT = 'agent';

    public const ROLES = [
        self::ROLE_SUPER => 'Super Admin',
        self::ROLE_ADMIN => 'Admin',
        self::ROLE_MANAGER => 'Manager',
        self::ROLE_AGENT => 'Agent',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'role',
        'staff_role_id',
        'permissions',
        'limits',
        'parent_id',
        'salary',
        'payin_commission',
        'payout_commission',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'permissions' => 'array',
            'limits' => 'array',
            'salary' => 'decimal:2',
            'payin_commission' => 'decimal:2',
            'payout_commission' => 'decimal:2',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** Staff who report to this user (e.g. a manager's agents). */
    public function team(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Merchants in this staff member's downline: the ones they own directly
     * plus the ones owned by their team (a manager's agents). Used for
     * commission / settlement and read-only tracking.
     *
     * @return list<int>
     */
    public function downlineMerchantIds(): array
    {
        $staffIds = array_merge([$this->id], $this->team()->pluck('id')->all());

        return Merchant::query()->whereIn('agent_id', $staffIds)->pluck('id')->all();
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER;
    }

    /** An Admin: limited to the permissions a Super Admin ticked for them. */
    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * Super Admin or Admin: sees all staff's work (downlines, settlements)
     * where a manager / agent only sees their own.
     */
    public function isAdminLevel(): bool
    {
        return $this->isSuperAdmin() || $this->isAdmin();
    }

    public function isManager(): bool
    {
        return $this->role === self::ROLE_MANAGER;
    }

    public function isAgent(): bool
    {
        return $this->role === self::ROLE_AGENT;
    }

    /** The role template this person follows (Admin, Manager, Agent or a custom one). */
    public function staffRole(): BelongsTo
    {
        return $this->belongsTo(StaffRole::class);
    }

    public function roleLabel(): string
    {
        if (! $this->isSuperAdmin() && $this->staffRole) {
            return $this->staffRole->name;
        }

        return self::ROLES[$this->role] ?? $this->role;
    }

    /**
     * True when this person's permissions come from their role template
     * (nothing custom stored on their own record).
     */
    public function followsRole(): bool
    {
        return $this->permissions === null && $this->staffRole !== null;
    }

    /**
     * What this person may do: a custom list stored on their record, else
     * their role template's list. A super_admin is not limited.
     *
     * @return list<string>
     */
    public function effectivePermissions(): array
    {
        if ($this->isSuperAdmin()) {
            return Permissions::all();
        }

        if ($this->permissions !== null) {
            return array_values((array) $this->permissions);
        }

        return $this->staffRole?->permissionList() ?? [];
    }

    /**
     * A super_admin can do everything; everyone else is limited to their
     * effective permission list.
     */
    public function hasPermission(string $key): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($key, $this->effectivePermissions(), true);
    }

    /**
     * A limit for this person (see Permissions::LIMITS): their own value,
     * else their role's, else null = no limit. A super_admin has none.
     */
    public function limit(string $key): int|float|null
    {
        if ($this->isSuperAdmin()) {
            return null;
        }

        $own = ($this->limits ?? [])[$key] ?? null;
        if (is_numeric($own)) {
            return $own + 0;
        }

        return $this->staffRole?->limit($key);
    }

    /**
     * Who to ask for approval: the Telegram username set on this person's
     * role, else the gateway-wide admin contact (Settings → Telegram).
     */
    public function adminContact(): ?string
    {
        $handle = $this->staffRole?->contactHandle()
            ?? ltrim(trim((string) app(Settings::class)->get('staff.admin_contact', '')), '@');

        return $handle !== '' ? $handle : null;
    }

    /**
     * True when the user has any of the given permissions.
     */
    public function hasAnyPermission(string ...$keys): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        foreach ($keys as $key) {
            if ($this->hasPermission($key)) {
                return true;
            }
        }

        return false;
    }
}
