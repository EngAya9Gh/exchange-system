<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agency run by its owner (owner's review, 2026-12-06):
 *  - the agent sets his own brand color and the payment methods his users pay him through («إعدادات الوكالة»);
 *  - a deposit request of an agency user goes to that agency (agency_id), not to us: the agent approves it and the
 *    amount moves from his balance to the user's.
 * Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agencies', function (Blueprint $table) {
            if (!Schema::hasColumn('agencies', 'color')) {
                $table->string('color', 7)->nullable()->after('logo_path');
            }
            if (!Schema::hasColumn('agencies', 'payment_methods')) {
                $table->json('payment_methods')->nullable()->after('color');
            }
        });

        if (!Schema::hasColumn('deposit_requests', 'agency_id')) {
            Schema::table('deposit_requests', function (Blueprint $table) {
                $table->unsignedBigInteger('agency_id')->nullable()->index()->after('user_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('deposit_requests', 'agency_id')) {
            Schema::table('deposit_requests', fn (Blueprint $table) => $table->dropColumn('agency_id'));
        }
        foreach (['payment_methods', 'color'] as $column) {
            if (Schema::hasColumn('agencies', $column)) {
                Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
