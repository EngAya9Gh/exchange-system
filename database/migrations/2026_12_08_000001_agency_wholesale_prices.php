<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A special wholesale price for one agent (owner's request, 2026-12-05 «سعر جملة خاص لكل وكيل، الافتراضي على الكل»):
 * what an agency's owner pays us for a package instead of the general wholesale price (sim_packages.wholesale_price).
 * No row = the general one. Set in «الوكالات» ← «سعر الجملة للوكيل». Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('agency_wholesale_prices')) {
            Schema::create('agency_wholesale_prices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agency_id')->constrained('agencies')->cascadeOnDelete();
                $table->unsignedBigInteger('sim_package_id')->index();
                $table->decimal('price', 12, 2);
                $table->timestamps();
                $table->unique(['agency_id', 'sim_package_id'], 'agency_wholesale_prices_agency_package_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_wholesale_prices');
    }
};
