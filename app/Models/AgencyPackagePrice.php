<?php

namespace App\Models;

use App\Support\AgencyPricing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The agent's price for one package in one of his price categories */
class AgencyPackagePrice extends Model
{
    protected $fillable = ['agency_price_level_id', 'sim_package_id', 'price'];

    protected $casts = ['price' => 'decimal:2'];

    protected static function booted(): void
    {
        static::saved(fn () => AgencyPricing::forget());
        static::deleted(fn () => AgencyPricing::forget());
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(AgencyPriceLevel::class, 'agency_price_level_id');
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(SimPackage::class, 'sim_package_id');
    }
}
