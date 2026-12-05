<?php

namespace App\Models;

use App\Support\AgencyPricing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An agent's price category («فئة أسعار»): the general one (is_default, every user of his without a category) or one
 * he adds (e.g. «زبون جملة»), each with his own price per package.
 */
class AgencyPriceLevel extends Model
{
    protected $fillable = ['agency_id', 'name', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => AgencyPricing::forget());
        static::deleted(function (self $level) {
            AgencyPricing::forget();
            // Its users go back to the general prices
            User::where('agency_price_level_id', $level->id)->update(['agency_price_level_id' => null]);
        });
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(AgencyPackagePrice::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
