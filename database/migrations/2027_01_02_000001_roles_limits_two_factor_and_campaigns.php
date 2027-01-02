<?php

use App\Support\Permissions;
use App\Support\Totp;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Role templates: a named set of permissions + limits that staff follow.
        Schema::create('staff_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('level', 20); // admin | manager | agent
            $table->string('description', 255)->nullable();
            $table->json('permissions')->nullable();
            $table->json('limits')->nullable();
            $table->string('contact_telegram', 64)->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('staff_role_id')->nullable()->after('role')->constrained('staff_roles')->nullOnDelete();
            $table->json('limits')->nullable()->after('permissions');
        });

        Schema::table('payment_accounts', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approval_status', 12)->default('approved')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('approval_note', 255)->nullable();
        });

        Schema::table('merchants', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->boolean('two_factor_enabled')->default(true);
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
            $table->string('two_factor_bypass_hash', 64)->nullable();
            $table->timestamp('two_factor_bypass_expires_at')->nullable();
        });

        Schema::create('balance_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2); // + adds to the balance, - deducts
            $table->string('reason', 255);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('telegram_campaigns', function (Blueprint $table) {
            $table->id();
            $table->text('message');
            $table->string('audience', 20);
            $table->json('target_ids')->nullable();
            $table->unsignedInteger('recipients')->default(0);
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // The three built-in roles, seeded with today's defaults. Existing staff
        // keep their exact permission lists (stored on their record), so
        // nobody gains or loses access by this change.
        $now = now();
        $limits = [
            'admin' => [],
            'manager' => ['accounts_max' => 5, 'accounts_per_bank' => 1],
            'agent' => ['accounts_max' => 3, 'accounts_per_bank' => 1],
        ];
        foreach (['admin' => 'Admin', 'manager' => 'Manager', 'agent' => 'Agent'] as $level => $name) {
            $id = DB::table('staff_roles')->insertGetId([
                'name' => $name,
                'level' => $level,
                'description' => null,
                'permissions' => json_encode(Permissions::defaultsFor($level)),
                'limits' => json_encode($limits[$level]),
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('users')->where('role', $level)->update(['staff_role_id' => $id]);
        }

        // Existing merchants get their Google Authenticator key now, so the
        // admin can hand it over (encrypted like the model's cast does).
        DB::table('merchants')->whereNull('two_factor_secret')->orderBy('id')->pluck('id')->each(function ($id) {
            DB::table('merchants')->where('id', $id)->update(['two_factor_secret' => Crypt::encryptString(Totp::generateSecret())]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_campaigns');
        Schema::dropIfExists('balance_adjustments');

        Schema::table('merchants', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_enabled', 'two_factor_last_step', 'two_factor_bypass_hash', 'two_factor_bypass_expires_at']);
        });

        Schema::table('payment_accounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approval_status', 'approved_at', 'approval_note']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('staff_role_id');
            $table->dropColumn('limits');
        });

        Schema::dropIfExists('staff_roles');
    }
};
