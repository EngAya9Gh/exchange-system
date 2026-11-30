<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Wholesale accounts (owner, 2026-11-30): «حساب جملة» on a customer makes him see and pay each package's
 * wholesale price (from his balance, like any order); packages without one keep their normal price.
 *  - users.is_wholesale, sim_packages.wholesale_price (null = none), sim_orders.wholesale (charged at it).
 *  - The owner's wholesale list for the Turkey physical (Tele CARD line) packages:
 *    5 GB 140 · 10 GB 200 · 20 GB 330 · 30 GB 500 · 50 GB 620 · 50 GB / 180 days 800 · 100 GB 1300 (30 days unless said).
 *    Set only where a package has none yet and its normal price is higher. Idempotent.
 */
return new class extends Migration
{
    private const OWNER_LIST = [
        [5, 30, 140], [10, 30, 200], [20, 30, 330], [30, 30, 500], [50, 30, 620], [50, 180, 800], [100, 30, 1300],
    ];

    public function up(): void
    {
        if (!Schema::hasColumn('users', 'is_wholesale')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_wholesale')->default(false);
            });
        }
        if (!Schema::hasColumn('sim_packages', 'wholesale_price')) {
            Schema::table('sim_packages', function (Blueprint $table) {
                $table->decimal('wholesale_price', 15, 2)->nullable()->after('price');
            });
        }
        if (!Schema::hasColumn('sim_orders', 'wholesale')) {
            Schema::table('sim_orders', function (Blueprint $table) {
                $table->boolean('wholesale')->default(false)->after('price');
            });
        }

        foreach (self::OWNER_LIST as [$gb, $days, $wholesale]) {
            DB::table('sim_packages')
                ->whereNull('deleted_at')
                ->whereNull('wholesale_price')
                ->where('region', 'local')
                ->where('sim_type', 'physical')
                ->where('is_fast', false)
                ->where(fn ($q) => $q->whereNull('network_name')->orWhere('network_name', 'Tele CARD'))
                ->where('data_gb', $gb)
                ->where('validity_days', $days)
                ->where('price', '>', $wholesale)
                ->update(['wholesale_price' => $wholesale, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['users' => 'is_wholesale', 'sim_packages' => 'wholesale_price', 'sim_orders' => 'wholesale'] as $table => $column) {
            if (Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
