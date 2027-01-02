<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff only see their own data unless they have "data.all" (see
 * App\Support\DataScope). SMS phones get an owner, and admin-level roles and
 * admins with custom permissions — who saw everything until now — keep that.
 */
return new class extends Migration
{
    private const PERMISSION = 'data.all';

    public function up(): void
    {
        if (! Schema::hasColumn('sms_devices', 'created_by')) {
            Schema::table('sms_devices', function (Blueprint $table) {
                $table->foreignId('created_by')->nullable()->after('is_active')->constrained('users')->nullOnDelete();
            });
        }

        $this->change(DB::table('staff_roles')->where('level', 'admin'), 'staff_roles', add: true);
        $this->change(DB::table('users')->where('role', 'admin')->whereNotNull('permissions'), 'users', add: true);
    }

    public function down(): void
    {
        $this->change(DB::table('staff_roles'), 'staff_roles', add: false);
        $this->change(DB::table('users')->whereNotNull('permissions'), 'users', add: false);

        if (Schema::hasColumn('sms_devices', 'created_by')) {
            Schema::table('sms_devices', function (Blueprint $table) {
                $table->dropConstrainedForeignId('created_by');
            });
        }
    }

    private function change($query, string $table, bool $add): void
    {
        foreach ($query->get(['id', 'permissions']) as $row) {
            $perms = json_decode((string) $row->permissions, true);
            $perms = is_array($perms) ? array_values($perms) : [];
            $has = in_array(self::PERMISSION, $perms, true);

            if ($add && ! $has) {
                $perms[] = self::PERMISSION;
            } elseif (! $add && $has) {
                $perms = array_values(array_diff($perms, [self::PERMISSION]));
            } else {
                continue;
            }

            DB::table($table)->where('id', $row->id)->update(['permissions' => json_encode($perms)]);
        }
    }
};
