<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The agent sets his own package prices (owner's request, 2026-12-05 «الوكيل يقدر يغير السعر، كل زبون سعر»):
 *  - agency_price_levels: his price categories («فئات الأسعار»): the general one (is_default, all his users) and any
 *    he adds (e.g. a big customer) — each of his users is in one (users.agency_price_level_id, null = general);
 *  - agency_package_prices: his price for a package in a category (none = the general one, then our normal price);
 *  - sim_orders: an order of an agency user keeps what the agent paid us (agency_cost) and his difference
 *    (agency_profit = user's price − agency_cost, credited to agency_owner_id; reversed if the order is refunded).
 * Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('agency_price_levels')) {
            Schema::create('agency_price_levels', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agency_id')->constrained('agencies')->cascadeOnDelete();
                $table->string('name', 60);
                $table->boolean('is_default')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('agency_package_prices')) {
            Schema::create('agency_package_prices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agency_price_level_id')->constrained('agency_price_levels')->cascadeOnDelete();
                $table->unsignedBigInteger('sim_package_id')->index();
                $table->decimal('price', 12, 2);
                $table->timestamps();
                $table->unique(['agency_price_level_id', 'sim_package_id'], 'agency_package_prices_level_package_unique');
            });
        }

        if (!Schema::hasColumn('users', 'agency_price_level_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('agency_price_level_id')->nullable()->index()->after('agency_id');
            });
        }

        Schema::table('sim_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('sim_orders', 'agency_id')) {
                $table->unsignedBigInteger('agency_id')->nullable()->index()->after('user_id');
            }
            if (!Schema::hasColumn('sim_orders', 'agency_owner_id')) {
                $table->unsignedBigInteger('agency_owner_id')->nullable()->after('agency_id');
            }
            if (!Schema::hasColumn('sim_orders', 'agency_cost')) {
                $table->decimal('agency_cost', 12, 2)->nullable()->after('charged_amount');
            }
            if (!Schema::hasColumn('sim_orders', 'agency_profit')) {
                $table->decimal('agency_profit', 12, 2)->nullable()->after('agency_cost');
            }
        });
    }

    public function down(): void
    {
        foreach (['agency_profit', 'agency_cost', 'agency_owner_id', 'agency_id'] as $column) {
            if (Schema::hasColumn('sim_orders', $column)) {
                Schema::table('sim_orders', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
        if (Schema::hasColumn('users', 'agency_price_level_id')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('agency_price_level_id'));
        }
        Schema::dropIfExists('agency_package_prices');
        Schema::dropIfExists('agency_price_levels');
    }
};
