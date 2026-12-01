<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 2026-12-01: the Turkey physical packages say «Türk Telekom» instead of «Tele CARD» (they load from telekomtl's
 * TURKTELEKOM products). Only the shown network name changes: still physical «50» lines, same keys and linking
 * (SimPackage::matchNetwork treats any physical Turkey package as a line). The fast (HIZLI) packages keep «Tele CARD»:
 * they load from kontor86's Tele CARD tile. Orders keep the network they were bought with. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sim_packages')
            ->whereNull('deleted_at')
            ->where('region', 'local')
            ->where('sim_type', 'physical')
            ->where('is_fast', false)
            ->where(fn ($q) => $q->whereNull('network_name')->orWhere('network_name', 'Tele CARD'))
            ->update(['network_name' => 'Türk Telekom', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('sim_packages')
            ->where('region', 'local')
            ->where('sim_type', 'physical')
            ->where('is_fast', false)
            ->where('network_name', 'Türk Telekom')
            ->update(['network_name' => 'Tele CARD', 'updated_at' => now()]);
    }
};
