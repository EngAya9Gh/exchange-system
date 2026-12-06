<?php

namespace App\Models\Concerns;

use App\Exceptions\ViewOnlyAccountException;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Last line for «للاطلاع فقط» accounts (owner's request, 2026-12-06: «اغلق كل الثغرات… الموضوع حساس»):
 * no record that moves money (transfer, SIM order, deposit request, bill payment) is ever created for one,
 * whatever the path — a screen, the partner API, a console command or code written later.
 * The flag is read from the database at that moment, not from a copy of the account held in memory.
 */
trait RefusesViewOnlyAccounts
{
    protected static function bootRefusesViewOnlyAccounts(): void
    {
        static::creating(function (Model $record) {
            $userId = $record->getAttribute('user_id');
            if ($userId && User::withTrashed()->whereKey($userId)->where('view_only', true)->exists()) {
                throw new ViewOnlyAccountException();
            }
        });
    }
}
