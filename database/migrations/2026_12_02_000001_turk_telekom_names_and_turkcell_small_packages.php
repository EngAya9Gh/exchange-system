<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 2026-12-02:
 *  1. The Turkey physical (line) packages are named «ترك تلكوم» instead of «تركيا»:
 *     «باقة تركيا 5 جيجا - 30 يوم (فيزيائية)» → «باقة ترك تلكوم 5 جيجا - 30 يوم (فيزيائية)», «Türkiye 5 GB …» → «Türk Telekom 5 GB …».
 *     Only names that start that way; fast (HIZLI) packages and names typed differently are left alone.
 *  2. Turkcell 2 GB and 5 GB (30 days) are on sale again (marked on telekomtl's TURKCELL-ESIM tile): added when no
 *     Turkcell package of that size is left (the earlier ones were deleted). Key Callback / eSIM / 95 and 99, «50» lines.
 * Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $lines = DB::table('sim_packages')
            ->whereNull('deleted_at')
            ->where('region', 'local')
            ->where('sim_type', 'physical')
            ->where('is_fast', false)
            ->get(['id', 'name_ar', 'name_tr']);
        foreach ($lines as $package) {
            $nameAr = str_starts_with($package->name_ar, 'باقة تركيا ') ? 'باقة ترك تلكوم ' . mb_substr($package->name_ar, mb_strlen('باقة تركيا ')) : $package->name_ar;
            $nameTr = str_starts_with($package->name_tr, 'Türkiye ') ? 'Türk Telekom ' . mb_substr($package->name_tr, mb_strlen('Türkiye ')) : $package->name_tr;
            if ($nameAr !== $package->name_ar || $nameTr !== $package->name_tr) {
                DB::table('sim_packages')->where('id', $package->id)->update(['name_ar' => $nameAr, 'name_tr' => $nameTr, 'updated_at' => now()]);
            }
        }

        $sort = (int) DB::table('sim_packages')->max('sort_order');
        foreach ([[2, 175, '95'], [5, 300, '99']] as [$gb, $price, $apiCode]) {
            $exists = DB::table('sim_packages')
                ->whereNull('deleted_at')
                ->where('region', 'local')
                ->where('sim_type', 'esim')
                ->where('network_name', 'Turkcell')
                ->where('data_gb', $gb)
                ->where('validity_days', 30)
                ->exists();
            if ($exists) {
                continue;
            }

            DB::table('sim_packages')->insert([
                'region' => 'local',
                'sim_type' => 'esim',
                'network_name' => 'Turkcell',
                'data_gb' => $gb,
                'validity_days' => 30,
                'price' => $price,
                'name_ar' => "باقة Turkcell {$gb} جيجا - 30 يوم",
                'name_tr' => "Turkcell {$gb} GB - 30 Gün",
                'description_ar' => "{$gb} جيجا إنترنت على شبكة Turkcell، صالحة لمدة 30 يوماً.",
                'description_tr' => "Turkcell şebekesinde 30 gün geçerli {$gb} GB internet.",
                'supplier_code' => "TURKCELL_ESIM_{$gb}gb_30gun",
                'telekomtl_operator' => 'Callback',
                'telekomtl_tip' => 'eSIM',
                'telekomtl_code' => $apiCode,
                'preferred_supplier' => 'telekomtl',
                'is_active' => true,
                'sort_order' => ++$sort,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Names and packages stay (they can be edited in «إدارة الباقات والأسعار»).
    }
};
