<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 2026-12-01: the Turkcell and Vodafone packages load on «50» lines, so the word «eSIM» comes off their
 * names and descriptions («باقة Turkcell 2 جيجا - 30 يوم (eSIM)» → «باقة Turkcell 2 جيجا - 30 يوم»).
 * Only those two networks; names typed differently are left as they are. Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $packages = DB::table('sim_packages')
            ->where('region', 'local')
            ->where('sim_type', 'esim')
            ->whereIn('network_name', ['Turkcell', 'Vodafone'])
            ->get(['id', 'name_ar', 'name_tr', 'description_ar', 'description_tr']);

        foreach ($packages as $package) {
            $clean = fn (?string $text, array $from, array $to) => $text === null ? null : trim(str_replace($from, $to, $text));
            DB::table('sim_packages')->where('id', $package->id)->update([
                'name_ar' => $clean($package->name_ar, [' (eSIM)'], ['']),
                'name_tr' => $clean($package->name_tr, [' (E-SIM)', ' (eSIM)'], ['', '']),
                'description_ar' => $clean($package->description_ar, ['، على eSIM.'], ['.']),
                'description_tr' => $clean($package->description_tr, [', E-SIM.'], ['.']),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Names stay as they are (they can be edited in «إدارة الباقات والأسعار»).
    }
};
