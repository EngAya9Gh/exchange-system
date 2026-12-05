<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «الوكالات» (owner, 2026-12-03): a wholesaler gets his own link (/a/{slug}); his users see HIS name, logo and
 * WhatsApp number instead of ours. Everything else is ours: prices, balances (topped up by us), orders, the group.
 * Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('agencies')) {
            Schema::create('agencies', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('slug', 60)->unique();
                $table->string('whatsapp', 20)->nullable();
                $table->string('logo_path')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }
        if (!Schema::hasColumn('users', 'agency_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('agency_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'agency_id')) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn('agency_id'));
        }
        Schema::dropIfExists('agencies');
    }
};
