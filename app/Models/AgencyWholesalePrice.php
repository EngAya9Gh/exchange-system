<?php

namespace App\Models;

use App\Support\AgentWholesale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an agency's owner pays us for one package instead of the general wholesale price */
class AgencyWholesalePrice extends Model
{
    protected $fillable = ['agency_id', 'sim_package_id', 'price'];

    protected $casts = ['price' => 'decimal:2'];

    protected static function booted(): void
    {
        static::saved(fn () => AgentWholesale::forget());
        static::deleted(fn () => AgentWholesale::forget());
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(SimPackage::class, 'sim_package_id');
    }
}
