<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «الوكالات» complete (owner, 2026-12-05): each agency has an owner account (the wholesaler). He manages his own
 * users from «إدارة مستخدميني»: opens accounts, tops them up from his own balance, gives them API keys.
 * Two levels only (owner → his users). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('agencies', 'owner_user_id')) {
            Schema::table('agencies', function (Blueprint $table) {
                $table->unsignedBigInteger('owner_user_id')->nullable()->index()->after('slug');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('agencies', 'owner_user_id')) {
            Schema::table('agencies', fn (Blueprint $table) => $table->dropColumn('owner_user_id'));
        }
    }
};
