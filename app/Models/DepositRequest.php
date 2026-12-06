<?php

namespace App\Models;

use App\Models\Concerns\RefusesViewOnlyAccounts;
use Illuminate\Database\Eloquent\Model;

class DepositRequest extends Model
{
    use RefusesViewOnlyAccounts;

    protected $fillable = [
        'user_id',
        'agency_id', // an agency user's request: handled by that agency, not by us
        'amount',
        'method',
        'receipt_image',
        'status',
        'admin_notes',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function agency()
    {
        return $this->belongsTo(Agency::class);
    }
}
