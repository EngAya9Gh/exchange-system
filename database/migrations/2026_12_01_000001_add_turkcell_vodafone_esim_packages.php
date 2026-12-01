<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Turkcell and Vodafone eSIM packages sold through telekomtl (panel tiles "TURKCELL-ESIM" and "VODAFONE-ESIM",
 * owner's request 2026-12-01), each network in its own category card («eSIM تركسل», «eSIM فودافون»).
 * Key = telekomtl's «Kontor Fiyat Ayarları» list (Callback / eSIM / API code, config/sim_supplier_products.php),
 * never the number shown on the tile. Prices = the sale prices on the tiles; the owner adjusts them.
 * Costs: Turkcell 125 / 248 / 360 / 690 / 730 / 1710 · Vodafone 235 / 399.
 * Existing rows (same supplier_code) are left untouched. Idempotent.
 */
return new class extends Migration
{
    private const PACKAGES = [
        // supplier code                 network      GB   days  price  API code
        ['TURKCELL_ESIM_2gb_30gun',   'Turkcell',  2,   30,   175,   '95'],
        ['TURKCELL_ESIM_5gb_30gun',   'Turkcell',  5,   30,   300,   '99'],
        ['TURKCELL_ESIM_10gb_30gun',  'Turkcell',  10,  30,   450,   '100.01'],
        ['TURKCELL_ESIM_20gb_30gun',  'Turkcell',  20,  30,   850,   '100.03'],
        ['TURKCELL_ESIM_20gb_90gun',  'Turkcell',  20,  90,   850,   '700.01'],
        ['TURKCELL_ESIM_50gb_30gun',  'Turkcell',  50,  30,   2000,  '1670'],
        ['VODAFONE_ESIM_10gb_30gun',  'Vodafone',  10,  30,   300,   '200.01'],
        ['VODAFONE_ESIM_20gb_30gun',  'Vodafone',  20,  30,   500,   '200.04'],
    ];

    public function up(): void
    {
        $now = now();
        $sort = (int) DB::table('sim_packages')->max('sort_order');

        foreach (self::PACKAGES as [$code, $network, $gb, $days, $price, $apiCode]) {
            if (DB::table('sim_packages')->where('supplier_code', $code)->exists()) {
                continue;
            }

            [$durationAr, $durationTr, $validAr, $validTr] = match ($days) {
                90 => ['3 أشهر', '3 Ay', 'لمدة 3 أشهر (90 يوماً)', '3 ay (90 gün) geçerli'],
                default => ["{$days} يوم", "{$days} Gün", "لمدة {$days} يوماً", "{$days} gün geçerli"],
            };

            DB::table('sim_packages')->insert([
                'region' => 'local',
                'sim_type' => 'esim',
                'network_name' => $network,
                'data_gb' => $gb,
                'validity_days' => $days,
                'price' => $price,
                'name_ar' => "باقة {$network} {$gb} جيجا - {$durationAr} (eSIM)",
                'name_tr' => "{$network} {$gb} GB - {$durationTr} (E-SIM)",
                'description_ar' => "{$gb} جيجا إنترنت على شبكة {$network}، صالحة {$validAr}، على eSIM.",
                'description_tr' => "{$network} şebekesinde {$validTr} {$gb} GB internet, E-SIM.",
                'supplier_code' => $code,
                'telekomtl_operator' => 'Callback',
                'telekomtl_tip' => 'eSIM',
                'telekomtl_code' => $apiCode,
                'preferred_supplier' => 'telekomtl',
                'is_active' => true,
                'sort_order' => ++$sort,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('sim_packages')->whereIn('supplier_code', array_column(self::PACKAGES, 0))->delete();
    }
};
