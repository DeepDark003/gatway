<?php

namespace App\Models;

use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A role template: a named set of permissions and limits built on a level
 * (admin / manager / agent). Staff who follow a role get exactly its
 * permissions; the Super Admin edits roles in Staff management → Roles.
 */
class StaffRole extends Model
{
    protected $fillable = ['name', 'level', 'description', 'permissions', 'limits', 'contact_telegram'];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'limits' => 'array',
            'is_system' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return list<string> */
    public function permissionList(): array
    {
        return array_values(array_intersect((array) ($this->permissions ?? []), Permissions::all()));
    }

    public function limit(string $key): int|float|null
    {
        $value = ($this->limits ?? [])[$key] ?? null;

        return is_numeric($value) ? $value + 0 : null;
    }

    public function levelLabel(): string
    {
        return Permissions::LEVELS[$this->level] ?? $this->level;
    }

    /** The built-in role for a level (Admin / Manager / Agent). */
    public static function systemFor(string $level): ?self
    {
        return self::query()->where('level', $level)->where('is_system', true)->orderBy('id')->first();
    }

    /** Telegram username without "@", ready to show as a link. */
    public function contactHandle(): ?string
    {
        $handle = ltrim(trim((string) $this->contact_telegram), '@');

        return $handle !== '' ? $handle : null;
    }
}
