<?php

namespace App\Services;

use App\Exceptions\AgencyBalanceException;
use App\Models\BalanceTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * An agency owner moves balance to / from one of his own users (owner's request, 2026-12-05):
 *  - top up («شحن»): from the owner's balance (his credit limit counts, like for an order) to the user;
 *  - take back («سحب»): from the user (never below zero) to the owner.
 * Both rows are locked in id order and each side gets a BalanceTransaction, so their statements always match.
 * Orders keep charging the user's own balance as usual: nothing else changes in how money flows.
 */
class AgencyBalanceService
{
    public const TOP_UP = 'in';
    public const TAKE_BACK = 'out';

    /** @throws AgencyBalanceException */
    public function transfer(User $owner, User $member, float $amount, string $direction, ?string $note = null): void
    {
        $amount = round($amount, 2);
        $agency = $owner->ownedAgency;

        if (!$agency || $member->agency_id !== $agency->id || $member->id === $owner->id) {
            throw new AgencyBalanceException(__('messages.agency_member_not_found'));
        }
        if ($amount <= 0) {
            throw new AgencyBalanceException(__('messages.agency_amount_invalid'));
        }
        // «للاطلاع فقط»: an account not activated yet moves no balance, in either direction
        if ($owner->isViewOnly() || $member->isViewOnly()) {
            throw new AgencyBalanceException(__('messages.view_only_blocked'));
        }

        DB::transaction(function () use ($owner, $member, $amount, $direction, $note, $agency) {
            // Same lock order everywhere (lower id first): two transfers can never wait on each other
            $locked = User::whereKey([$owner->id, $member->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = $direction === self::TOP_UP ? $locked[$owner->id] : $locked[$member->id];
            $to = $direction === self::TOP_UP ? $locked[$member->id] : $locked[$owner->id];

            if ($direction === self::TOP_UP) {
                $available = $from->has_unlimited_balance ? PHP_FLOAT_MAX : (float) $from->balance + (float) $from->balance_limit;
                if ($amount > $available) {
                    throw new AgencyBalanceException(__('messages.agency_owner_balance_low'));
                }
            } elseif ($amount > (float) $from->balance) {
                throw new AgencyBalanceException(__('messages.agency_member_balance_low', ['balance' => number_format((float) $from->balance, 2)]));
            }

            $extra = filled($note) ? ' — ' . mb_substr(trim($note), 0, 150) : '';
            [$fromNote, $toNote] = $direction === self::TOP_UP
                ? [__('messages.agency_tx_topup_out', ['name' => $to->name], 'ar'), __('messages.agency_tx_topup_in', ['agency' => $agency->name], 'ar')]
                : [__('messages.agency_tx_takeback_out', ['agency' => $agency->name], 'ar'), __('messages.agency_tx_takeback_in', ['name' => $from->name], 'ar')];

            foreach ([[$from, -$amount, 'withdrawal', $fromNote], [$to, $amount, 'deposit', $toNote]] as [$account, $change, $type, $text]) {
                $before = (float) $account->balance;
                $account->balance = $before + $change;
                $account->save();
                BalanceTransaction::create([
                    'user_id' => $account->id,
                    'admin_id' => $owner->id,
                    'type' => $type,
                    'amount' => $change,
                    'balance_before' => $before,
                    'balance_after' => (float) $account->balance,
                    'notes' => $text . $extra,
                ]);
            }
        });
    }
}
