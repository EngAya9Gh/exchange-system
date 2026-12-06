<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «إنشاء حساب» (owner's request, 2026-12-06): a visitor registers with his email and a password before we open an
 * account for him, to see what we offer at retail prices. Such an account is view only (no orders, transfers,
 * deposits or bills) until our team activates it in «إدارة المستخدمين». Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'view_only')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('view_only')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'view_only')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('view_only');
            });
        }
    }
};
