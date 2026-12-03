<?php

use App\Models\SimPackage;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner, 2026-12-03:
 *  1. Vodafone (and Turkcell) packages sit in their own category card, however they were added: a package whose
 *     network, linked telekomtl product or name says Vodafone / Turkcell (SimPackage::brandKey) gets that network name,
 *     and a name the «ترك تلكوم» rename gave it by mistake («باقة ترك تلكوم …» / «Türk Telekom …») gets the brand back.
 *  2. Türk Telekom line packages 25 GB and 30 GB (30 days), marked on telekomtl's TURKTELEKOM tile, 600 ₺ each
 *     (the tile's price): telekomtl Callback / eSIM / 440 and 480 (cost 461 / 500), kontor86 FİZİKSEL 26255 / 26257 as backup;
 *     the 30 GB takes the owner's wholesale price 500 (list of 2026-11-30).
 * Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        // deploy.sh runs migrate before rebuilding the config cache: read the product list from its file
        config(['sim_supplier_products' => require config_path('sim_supplier_products.php')]);

        $brandNames = ['turkcell' => 'Turkcell', 'vodafone' => 'Vodafone'];
        foreach (SimPackage::where('region', SimPackage::REGION_LOCAL)->where('is_fast', false)->get() as $package) {
            $brand = $package->brandKey();
            if ($brand === '') {
                continue;
            }
            $name = $brandNames[$brand];
            $changes = [];
            if (!str_contains(SimPackage::networkKey($package->network_name), $brand)) {
                $changes['network_name'] = $name;
            }
            if (str_starts_with($package->name_ar, 'باقة ترك تلكوم ')) {
                $changes['name_ar'] = 'باقة ' . $name . ' ' . mb_substr($package->name_ar, mb_strlen('باقة ترك تلكوم '));
            }
            if (str_starts_with($package->name_tr, 'Türk Telekom ')) {
                $changes['name_tr'] = $name . ' ' . mb_substr($package->name_tr, mb_strlen('Türk Telekom '));
            }
            if ($changes) {
                DB::table('sim_packages')->where('id', $package->id)->update($changes + ['updated_at' => now()]);
            }
        }

        $sort = (int) DB::table('sim_packages')->max('sort_order');
        // [GB, telekomtl code, kontor86 code, wholesale price from the owner's list of 2026-11-30 (30 GB → 500)]
        foreach ([[25, '440', '26255', null], [30, '480', '26257', 500]] as [$gb, $telekomtlCode, $kontorCode, $wholesale]) {
            $code = "TURKTELEKOM_LINE_{$gb}gb_30gun";
            if (DB::table('sim_packages')->whereNull('deleted_at')->where('supplier_code', $code)->exists()) {
                continue;
            }
            DB::table('sim_packages')->insert([
                'region' => 'local',
                'sim_type' => 'physical',
                'network_name' => 'Türk Telekom',
                'data_gb' => $gb,
                'validity_days' => 30,
                'price' => 600,
                'wholesale_price' => $wholesale,
                'name_ar' => "باقة ترك تلكوم {$gb} جيجا - 30 يوم (فيزيائية)",
                'name_tr' => "Türk Telekom {$gb} GB - 30 Gün (Fiziksel)",
                'description_ar' => "{$gb} جيجا إنترنت صالحة لمدة 30 يوماً، تُحمّل على شريحة فيزيائية.",
                'description_tr' => "Fiziksel SIM'e yüklenen 30 günlük {$gb} GB internet.",
                'supplier_code' => $code,
                'api_operator' => 'callback', // same letters as the other line packages (verified live)
                'api_tip' => 'telecard',
                'api_code' => $kontorCode,
                'telekomtl_operator' => 'Callback',
                'telekomtl_tip' => 'eSIM',
                'telekomtl_code' => $telekomtlCode,
                'is_active' => true,
                'sort_order' => ++$sort,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Packages and names stay (they can be edited in «إدارة الباقات والأسعار»).
    }
};
