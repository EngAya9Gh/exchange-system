<?php

namespace App\Services;

use App\Exceptions\SimOrderException;
use App\Models\BalanceTransaction;
use App\Models\SimOrder;
use App\Models\SimPackage;
use App\Models\User;
use App\Notifications\NewSimOrderNotification;
use App\Notifications\SimOrderStatusNotification;
use App\Services\WhatsApp\SimOrderGroupNotifier;
use App\Support\AgencyPricing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * SIM / internet package sales.
 *
 * Like auto-accepted Vodafone Cash transfers: the order is paid from the user's balance
 * and marked "completed" (activated) immediately.
 *
 *  - Packages with an API product key (operator + tip + code) are sent to kontor86 right away:
 *    refused → refunded immediately; accepted / unknown → tracked by sims:check-api until the
 *    supplier confirms (success) or cancels (refund). Never refunded on a timeout.
 *  - Other packages stay manual: the "Tele CARD" WhatsApp group gets the order and the team
 *    loads it on the supplier panel; if that fails a manager cancels & refunds.
 */
class SimOrderService
{
    /** Supplier choice "manual" (SIM managers, at purchase time): no automatic load at all, the team loads it from the group */
    public const MANUAL_LOAD = 'manual';

    /** The same package to the same number again within these minutes is taken for a repeat, not a new order */
    public const DUPLICATE_MINUTES = 10;

    /**
     * @param int|null $repeatOf the earlier order (id) of the same package to the same number that this one repeats on
     *                       purpose; any other such order within DUPLICATE_MINUTES refuses it as a repeat (double tap,
     *                       sent again after a slow answer). Only that one: tapping «again» twice still makes one order.
     * @throws SimOrderException when the package is unavailable, the balance is insufficient or it repeats an order
     */
    public function placeOrder(
        User $user,
        int $packageId,
        string $phoneNumber,
        ?string $customerName = null,
        ?string $notes = null,
        ?string $clientReference = null,
        ?string $supplier = null,
        ?int $repeatOf = null
    ): SimOrder {
        $order = DB::transaction(function () use ($user, $packageId, $phoneNumber, $customerName, $notes, $clientReference, $supplier, $repeatOf) {
            $package = SimPackage::active()->find($packageId);
            if (!$package) {
                throw new SimOrderException(__('messages.sim_package_unavailable'), 'package_unavailable');
            }

            // A supplier picked at purchase time must carry this package and be connected (checked before charging)
            if ($supplier !== null && $supplier !== self::MANUAL_LOAD && (
                !in_array($supplier, KontorApiService::SUPPLIERS, true)
                || !$package->isApiReadyFor($supplier)
                || !KontorApiService::for($supplier)->isConfigured()
            )) {
                throw new SimOrderException(__('messages.sim_supplier_choice_unavailable'), 'supplier_unavailable');
            }

            // Lock the user row so two simultaneous orders can't both pass the balance check; an agency's user's
            // agent too (he is paid the difference), always lower id first like every other balance move
            $locked = User::whereKey(array_filter([$user->id, AgencyPricing::agentIdFor($user)]))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $buyer = $locked[$user->id] ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(User::class, [$user->id]);
            if (!$buyer->isAvailable()) {
                throw new SimOrderException($buyer->unavailableMessage(), 'account_unavailable');
            }
            // «للاطلاع فقط» (registered by himself, not activated yet): sees the packages, orders nothing
            if ($buyer->isViewOnly()) {
                throw new SimOrderException(__('messages.view_only_blocked'), 'view_only');
            }
            // The same order sent twice (a double tap, or sent again after a slow answer while the first went through):
            // checked under the account's lock, so a parallel request waits and then sees the first order
            $previous = $this->recentSameOrder($buyer->id, $package->id, $phoneNumber);
            if ($previous && $previous->id !== $repeatOf) {
                throw new SimOrderException(__('messages.sim_duplicate_order', [
                    'order' => $previous->order_number,
                    'time' => $previous->created_at->format('H:i'),
                ]), 'duplicate_order', $previous->id);
            }
            $isExempt = $this->isExemptFromCharge($buyer);
            // An agency's user: his agent's price; «حساب جملة»: the package's wholesale price
            $price = $package->priceFor($buyer, fresh: true);

            if (!$isExempt) {
                $availableCredit = $buyer->has_unlimited_balance
                    ? PHP_FLOAT_MAX
                    : ((float) $buyer->balance + (float) $buyer->balance_limit);

                if ($price > $availableCredit) {
                    throw new SimOrderException(__('messages.sim_insufficient_balance'), 'insufficient_balance');
                }
            }

            // The agent pays us his own price for the package and keeps the difference (below his cost: he covers it)
            $agent = null;
            $agencyCost = $agencyProfit = null;
            if (!$isExempt && ($agentId = AgencyPricing::agentIdFor($buyer))) {
                $agent = $locked[$agentId] ?? User::whereKey($agentId)->lockForUpdate()->firstOrFail();
                $agencyCost = $package->ourPriceFor($agent, fresh: true);
                $agencyProfit = round($price - $agencyCost, 2);
                $agentCredit = $agent->has_unlimited_balance ? PHP_FLOAT_MAX : (float) $agent->balance + (float) $agent->balance_limit;
                if ($agencyProfit < 0 && -$agencyProfit > $agentCredit) {
                    $agency = $buyer->agency;
                    throw new SimOrderException(__('messages.sim_agency_cannot_cover', ['agency' => $agency->name, 'phone' => '+' . $agency->whatsapp]), 'agency_balance_low');
                }
            }

            $order = SimOrder::create([
                'user_id' => $buyer->id,
                'sim_package_id' => $package->id,
                'package_name_ar' => $package->name_ar,
                'package_name_tr' => $package->name_tr,
                'region' => $package->region,
                'sim_type' => $package->sim_type,
                'network_name' => $package->network_name,
                'price' => $price,
                // Our side of the sale: for an agency's user, the agent's price with us
                'wholesale' => $package->isWholesaleFor($agent ?? $buyer),
                'charged_amount' => $isExempt ? 0 : $price,
                'agency_id' => $agent ? $buyer->agency_id : null,
                'agency_owner_id' => $agent?->id,
                'agency_cost' => $agencyCost,
                'agency_profit' => $agencyProfit,
                'phone_number' => $phoneNumber,
                'customer_name' => $customerName ?: null,
                'notes' => $notes ?: null,
                'client_reference' => $clientReference ?: null, // partner API (unique per account)
                'status' => SimOrder::STATUS_COMPLETED, // activated immediately
                'processed_at' => now(),
            ]);

            if (!$isExempt) {
                $balanceBefore = (float) $buyer->balance;
                $buyer->balance = $balanceBefore - $price;
                $buyer->save();

                BalanceTransaction::create([
                    'user_id' => $buyer->id,
                    'admin_id' => auth()->id() ?? $buyer->id,
                    'type' => 'withdrawal',
                    'amount' => -$price,
                    'balance_before' => $balanceBefore,
                    'balance_after' => (float) $buyer->balance,
                    'notes' => 'شراء باقة: ' . $package->name_ar . ' (طلب ' . $order->order_number . ')',
                ]);
            }

            if ($agent && $agencyProfit != 0) {
                $this->moveAgencyDifference($agent, $agencyProfit, $order, $buyer, $package->name_ar, false);
            }

            return $order;
        });

        if ($supplier === self::MANUAL_LOAD) {
            $order->update(['api_supplier_forced' => true]); // chosen manual load: no supplier is called
        } else {
            $this->sendToSupplier($order, $supplier);
        }
        $order->refresh();

        $this->notifyManagers($order);

        return $order;
    }

    /** The account's latest order (not refunded) of this package to this number within DUPLICATE_MINUTES */
    public function recentSameOrder(int $userId, int $packageId, string $phoneNumber): ?SimOrder
    {
        return SimOrder::where('user_id', $userId)
            ->where('sim_package_id', $packageId)
            ->where('phone_number', $phoneNumber)
            ->where('status', '!=', SimOrder::STATUS_REJECTED)
            ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_MINUTES))
            ->latest('id')
            // A locking read: sees an order committed after this transaction began (a plain read might not, in MySQL)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Sends the order to a supplier automatically (kontor86 / telekomtl, same ZNET API).
     *
     * Suppliers are tried in priority order (the admin's primary one first), skipping any supplier that is
     * not set up, paused (emergency switch) or has no product key for this package.
     *  - accepted → tracked at that supplier.
     *  - no answer / "8" → unknown, checked later at that supplier; never sent to another one (it could load twice).
     *  - refused because of the supplier account (no balance, inactive product, credentials): nothing was loaded
     *    or charged there → the next supplier is tried, and the group is told why.
     *  - refused because of the order itself (e.g. same number and amount within 10 minutes) → refund.
     * When every supplier refused for its own reasons: an inactive product → the paid order is loaded by hand;
     * otherwise (balance / credentials everywhere) → refund, as with a single supplier.
     * No supplier available at all → the order stays manual (WhatsApp group), charged as usual.
     */
    public function sendToSupplier(SimOrder $order, ?string $forcedSupplier = null): void
    {
        $package = $order->package;
        if (!$package) {
            return;
        }

        // Supplier picked at purchase time: that supplier only (even while paused), no fallback to another one
        $suppliers = $forcedSupplier !== null
            ? [$forcedSupplier => KontorApiService::for($forcedSupplier)]
            : KontorApiService::inPriorityOrder($package->preferred_supplier);
        if ($forcedSupplier !== null) {
            $order->update(['api_supplier_forced' => true]);
        }

        // tekilnumara must be digits only; the order number is unique ("SIM2611101234" → "2611101234")
        $uniqueId = preg_replace('/\D+/', '', (string) $order->order_number);

        $refusals = [];              // supplier => reason, for suppliers that refused for their own reasons
        $productRefusal = null;      // [supplier, reason] of the last "Aktif Kontor" refusal

        // The package's preferred supplier first (e.g. the cheaper one for it), then the primary one
        foreach ($suppliers as $supplier => $api) {
            $key = $package->productKey($supplier);
            $usable = $forcedSupplier !== null ? $api->isConfigured() : $api->autoSendActive();
            if ($key === null || !$usable) {
                continue;
            }

            // Marked BEFORE the call: if anything breaks mid-request we still know it must be checked (here)
            $order->update([
                'api_status' => SimOrder::API_UNKNOWN,
                'api_supplier' => $supplier,
                'api_unique_id' => $uniqueId,
                'api_note' => $this->refusalNote($refusals),
            ]);

            try {
                $result = $api->sendTopUp($key[0], $key[1], $key[2], (string) $order->phone_number, $uniqueId);
            } catch (\Throwable $e) {
                Log::error("{$supplier} send failed for SIM order {$order->order_number}: " . $e->getMessage());
                $order->update(['api_message' => mb_substr($e->getMessage(), 0, 500), 'api_checked_at' => now()]);
                return;
            }

            if ($result['ok']) {
                $order->update([
                    'api_status' => SimOrder::API_PROCESSING,
                    'api_cost' => $result['cost'],
                    'api_message' => $result['message'],
                    'api_checked_at' => now(),
                ]);
                return;
            }

            if ($result['status'] === KontorApiService::SEND_FAILED && SimOrder::isSupplierSideProblem($result['message'])) {
                $refusals[$supplier] = $result['message'];
                if (SimOrder::isSupplierProductProblem($result['message'])) {
                    // This key is not active there: stop trying it at this supplier until an admin re-enters it
                    $productRefusal = [$supplier, $result['message']];
                    $package->clearProductKey($supplier);
                    Log::warning("{$supplier} refused the product key of package {$package->id} ({$result['message']}); auto-send there disabled for this package.");
                }
                continue;
            }

            if ($result['status'] === KontorApiService::SEND_FAILED) {
                // Definite refusal of this order: nothing was loaded → refund now (the buyer sees the error on screen)
                $order->update(['api_status' => SimOrder::API_FAILED, 'api_message' => $result['message'], 'api_checked_at' => now()]);
                // admin_notes is visible to the buyer → customer-safe reason; the raw one stays in api_message (team only)
                $this->reject($order, null, __('messages.sim_api_refused_reason', ['reason' => SimOrder::publicSupplierReason($result['message'])], 'ar'), false);
                return;
            }

            // 8 / no answer / undocumented answer: we don't know → check later, never refund blindly
            $order->update(['api_message' => $result['message'], 'api_checked_at' => now()]);
            return;
        }

        if ($refusals === []) {
            return; // no supplier available: manual load from the WhatsApp group
        }

        $note = $this->refusalNote($refusals);

        if ($productRefusal !== null) {
            // Our setup problem, not the buyer's: the paid order goes to the team as a manual load (group ⚙️)
            $order->update([
                'api_status' => null,
                'api_supplier' => $productRefusal[0],
                'api_message' => $productRefusal[1],
                'api_note' => count($refusals) > 1 ? $note : null,
                'api_checked_at' => now(),
            ]);
            return;
        }

        // No balance (owner, 2026-12-03): the paid order is not cancelled; it waits until a supplier is topped up and
        // sims:check-api (or «إعادة الإرسال») sends it again. The group gets 🚨 «معلّق».
        $balanceRefusals = array_filter($refusals, fn (string $reason) => SimOrder::isSupplierBalanceProblem($reason));
        if ($balanceRefusals !== []) {
            $waitingAt = array_key_last($balanceRefusals);
            $order->update([
                'api_status' => SimOrder::API_WAITING_BALANCE,
                'api_supplier' => $waitingAt,
                'api_message' => $balanceRefusals[$waitingAt],
                'api_note' => count($refusals) > 1 ? $note : null,
                'api_checked_at' => now(),
            ]);
            return;
        }

        // No access at every supplier (credentials): refund (the team gets 🚨 in the group)
        $lastSupplier = array_key_last($refusals);
        $order->update([
            'api_status' => SimOrder::API_FAILED,
            'api_supplier' => $lastSupplier,
            'api_message' => $refusals[$lastSupplier],
            'api_note' => count($refusals) > 1 ? $note : null,
            'api_checked_at' => now(),
        ]);
        $this->reject($order, null, __('messages.sim_api_refused_reason', ['reason' => SimOrder::publicSupplierReason($refusals[$lastSupplier])], 'ar'), false);
    }

    /**
     * Sends a waiting order («معلّق», no supplier balance) again. With $checkBalance (sims:check-api) it is only sent
     * when a supplier that carries it now has at least its listed cost, so a still-empty account is not asked again
     * and again; the «إعادة الإرسال» button sends right away. Guarded: two runs can never send it twice.
     * The group is told when it leaves the waiting state; a refusal for balance again just keeps it waiting.
     *
     * @return string|null the order's api_status afterwards
     */
    public function retryWaitingOrder(SimOrder $order, bool $checkBalance = true): ?string
    {
        if ($order->api_status !== SimOrder::API_WAITING_BALANCE || $order->status === SimOrder::STATUS_REJECTED) {
            return $order->api_status;
        }

        $forced = $order->api_supplier_forced && $order->api_supplier ? $order->api_supplier : null;

        // Nobody to send it to (all paused / not connected), or — for the cron — nobody with enough balance yet
        if (!$this->aSupplierCanPay($order, $forced, $checkBalance)) {
            $order->update(['api_checked_at' => now()]);
            return SimOrder::API_WAITING_BALANCE;
        }

        // Claim it (another run or a double click finds it already taken)
        if (!$this->moveApiStatus($order, [SimOrder::API_WAITING_BALANCE], ['api_status' => SimOrder::API_UNKNOWN])) {
            return $order->fresh()->api_status;
        }

        $order->refresh();
        $this->sendToSupplier($order, $forced);
        $order->refresh();

        if ($order->api_status !== SimOrder::API_WAITING_BALANCE) {
            try {
                app(SimOrderGroupNotifier::class)->sendWaitingResent($order);
            } catch (\Throwable $e) {
                Log::error('SIM waiting-order group message failed: ' . $e->getMessage(), ['order' => $order->order_number]);
            }
        }

        return $order->api_status;
    }

    /**
     * A supplier that carries the order's package (the forced one only, if any) and can be sent to now; with
     * $needBalance it must also have at least the package's listed cost (or the order price) in its account.
     */
    protected function aSupplierCanPay(SimOrder $order, ?string $forced, bool $needBalance = true): bool
    {
        $package = $order->package;
        if (!$package) {
            return false;
        }

        $suppliers = $forced !== null ? [$forced => KontorApiService::for($forced)] : KontorApiService::inPriorityOrder($package->preferred_supplier);
        foreach ($suppliers as $supplier => $api) {
            $usable = $forced !== null ? $api->isConfigured() : $api->autoSendActive();
            if (!$usable || $package->productKey($supplier) === null) {
                continue;
            }
            if (!$needBalance) {
                return true;
            }
            $balance = $api->cachedBalance(60);
            if ($balance['ok'] && $balance['balance'] >= ($package->listedCost($supplier) ?? $order->ourPrice())) {
                return true;
            }
        }

        return false;
    }

    /** {"kontor86": "Bu İşlem İçin Bakiyeniz Yeterli Değildir…"} (team only, read with SimOrder::apiRefusals()) */
    protected function refusalNote(array $refusals): ?string
    {
        return $refusals === [] ? null : json_encode($refusals, JSON_UNESCAPED_UNICODE);
    }

    /**
     * Asks the supplier of an automatic load about it and mirrors the answer in our system:
     *  - still open (processing / unknown): loaded → done, buyer + group told; cancelled → refund, buyer + group told.
     *  - loaded in the last 24 h (re-checked hourly by sims:check-api): only a later cancellation is applied → refund, buyer + group told.
     * Every change is a guarded transition, so the cron and the «تحقق الآن» button can never apply it twice.
     *
     * @return string the order's api_status after the check
     */
    public function checkSupplierStatus(SimOrder $order): string
    {
        $isOpen = in_array($order->api_status, SimOrder::API_OPEN_STATES, true);
        $isLoaded = $order->api_status === SimOrder::API_SUCCESS && $order->status !== SimOrder::STATUS_REJECTED;

        if ((!$isOpen && !$isLoaded) || blank($order->api_unique_id)) {
            return (string) $order->api_status;
        }

        // Asked at the supplier the load was sent to (orders before 2026-11-22 all went to kontor86)
        $result = KontorApiService::for($order->api_supplier ?: KontorApiService::SUPPLIER_KONTOR86)
            ->checkTopUp((string) $order->api_unique_id);
        $from = $isOpen ? SimOrder::API_OPEN_STATES : [SimOrder::API_SUCCESS];

        if ($result['state'] === 'success' && $isOpen) {
            $changes = ['api_status' => SimOrder::API_SUCCESS];
            // The cost comes from the send reply (documented "Maliyet"). The check's number is undocumented,
            // so it only fills a missing cost (e.g. after a timeout), and only when it looks like a cost.
            if ($order->api_cost === null && $result['cost'] !== null
                && $result['cost'] > 0 && $result['cost'] <= (float) $order->price * 3) {
                $changes['api_cost'] = $result['cost'];
            }
            if ($this->moveApiStatus($order, $from, $changes)) {
                $order->refresh();
                // PAUSED (owner's request, 2026-11-11): no "package loaded" bell / WhatsApp to the buyer.
                // The buyer still sees «تم التحميل» in their orders list. Uncomment to turn it back on.
                // $this->notifyOwner($order, SimOrder::STATUS_COMPLETED);
                $this->postGroupUpdate($order);
            }
        } elseif ($result['state'] === 'cancelled') {
            $reason = $result['reason'] ?: '-';
            if ($this->moveApiStatus($order, $from, ['api_status' => SimOrder::API_FAILED, 'api_message' => $reason])) {
                $order->refresh();
                if ($order->status !== SimOrder::STATUS_REJECTED) {
                    try {
                        $this->reject($order, null, __('messages.sim_api_cancelled_reason', ['reason' => SimOrder::publicSupplierReason($reason)], 'ar'));
                    } catch (SimOrderException) {
                        // A manager cancelled & refunded it at the same moment: nothing left to refund
                    }
                }
                $this->postGroupUpdate($order->fresh());
            }
        } elseif ($result['state'] === 'processing' && $isOpen) {
            $this->moveApiStatus($order, $from, ['api_status' => SimOrder::API_PROCESSING]);
        } else {
            $order->update(['api_checked_at' => now()]);
        }

        return (string) $order->fresh()->api_status;
    }

    /** Changes api_status only while it is still one of $from (atomic). True when this call made the change. */
    protected function moveApiStatus(SimOrder $order, array $from, array $changes): bool
    {
        return SimOrder::whereKey($order->id)
            ->whereIn('api_status', $from)
            ->update($changes + ['api_checked_at' => now()]) === 1;
    }

    /** Tells the "Tele CARD" group how an automatic load ended (loaded / cancelled by the supplier). */
    protected function postGroupUpdate(SimOrder $order): void
    {
        try {
            app(SimOrderGroupNotifier::class)->sendStatusUpdate($order);
        } catch (\Throwable $e) {
            Log::error('Failed to post SIM order update ' . $order->order_number . ' to WhatsApp group: ' . $e->getMessage());
        }
    }

    /**
     * Confirms a legacy "pending" order (placed before instant activation).
     *
     * @throws SimOrderException when the order was already processed
     */
    public function complete(SimOrder $order, User $admin, ?string $adminNotes = null): SimOrder
    {
        $order = DB::transaction(function () use ($order, $admin, $adminNotes) {
            $locked = SimOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (!$locked->isPending()) {
                throw new SimOrderException(__('messages.sim_order_already_processed'));
            }

            $locked->update([
                'status' => SimOrder::STATUS_COMPLETED,
                'admin_notes' => $adminNotes ?: null,
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ]);

            return $locked;
        });

        $this->notifyOwner($order, SimOrder::STATUS_COMPLETED);

        return $order;
    }

    /**
     * Rejects / cancels a pending or activated order and refunds exactly what was charged
     * (e.g. loading on the supplier panel failed). The row lock + status check guarantee
     * the refund can never happen twice.
     *
     * @throws SimOrderException when the order was already rejected
     */
    public function reject(SimOrder $order, ?User $admin, string $reason, bool $notifyOwner = true): SimOrder
    {
        $order = DB::transaction(function () use ($order, $admin, $reason) {
            $locked = SimOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === SimOrder::STATUS_REJECTED) {
                throw new SimOrderException(__('messages.sim_order_already_processed'));
            }

            $locked->update([
                'status' => SimOrder::STATUS_REJECTED,
                'admin_notes' => $reason,
                'processed_by' => $admin?->id,
                'processed_at' => now(),
            ]);

            $refund = (float) $locked->charged_amount;
            $difference = (float) ($locked->agency_profit ?? 0);
            $agentId = $difference != 0 ? $locked->agency_owner_id : null;
            // Buyer and agent locked together, lower id first
            $accounts = User::withTrashed()->whereKey(array_filter([$refund > 0 ? $locked->user_id : null, $agentId]))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($refund > 0) {
                $owner = $accounts[$locked->user_id] ?? throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(User::class, [$locked->user_id]);
                $balanceBefore = (float) $owner->balance;
                $owner->balance = $balanceBefore + $refund;
                $owner->save();

                BalanceTransaction::create([
                    'user_id' => $owner->id,
                    'admin_id' => $admin?->id ?? auth()->id() ?? $owner->id,
                    'type' => 'deposit',
                    'amount' => $refund,
                    'balance_before' => $balanceBefore,
                    'balance_after' => (float) $owner->balance,
                    'notes' => 'استرداد قيمة باقة مرفوضة (طلب ' . $locked->order_number . ')',
                ]);
            }

            // The agent's difference on this order goes back too (his profit is taken back, a loss he covered returned)
            if ($agentId && isset($accounts[$agentId])) {
                $this->moveAgencyDifference($accounts[$agentId], -$difference, $locked, null, $locked->package_name_ar, true, $admin);
            }

            return $locked;
        });

        if ($notifyOwner) {
            $this->notifyOwner($order, SimOrder::STATUS_REJECTED);
        }

        return $order;
    }

    /**
     * Adds the agent's difference on an order of his user to his balance (negative: taken from it), with a line on his
     * statement. $reversal: the order was refunded and the difference goes back.
     */
    protected function moveAgencyDifference(User $agent, float $amount, SimOrder $order, ?User $buyer, string $packageName, bool $reversal, ?User $admin = null): void
    {
        $before = (float) $agent->balance;
        $agent->balance = $before + $amount;
        $agent->save();

        $key = match (true) {
            $reversal => $amount < 0 ? 'agency_tx_profit_reversed' : 'agency_tx_loss_returned',
            default => $amount > 0 ? 'agency_tx_profit' : 'agency_tx_loss',
        };

        BalanceTransaction::create([
            'user_id' => $agent->id,
            'admin_id' => $admin?->id ?? auth()->id() ?? $agent->id,
            'type' => $amount > 0 ? 'deposit' : 'withdrawal',
            'amount' => $amount,
            'balance_before' => $before,
            'balance_after' => (float) $agent->balance,
            'notes' => __('messages.' . $key, [
                'package' => $packageName,
                'name' => $buyer?->name ?? $order->user?->name ?? '-',
                'order' => $order->order_number,
                'price' => SimPackage::formatPrice($order->price),
                'cost' => SimPackage::formatPrice($order->agency_cost),
            ], 'ar'),
        ]);
    }

    /** Same rule as bill payments: Super Admin orders are not charged to a balance. */
    public function isExemptFromCharge(User $user): bool
    {
        return $user->hasRole('Super Admin') || $user->role === 'admin';
    }

    protected function notifyManagers(SimOrder $order): void
    {
        try {
            $managers = User::permission('manage_sims')
                ->where('id', '!=', $order->user_id)
                ->get();

            foreach ($managers as $manager) {
                $manager->notify((new NewSimOrderNotification($order))->locale($this->localeFor($manager)));
            }
        } catch (\Throwable $e) {
            Log::error('Failed to notify managers about SIM order ' . $order->order_number . ': ' . $e->getMessage());
        }

        // One WhatsApp message to the "Tele CARD" group (like the Vodafone Cash transfers group)
        try {
            app(SimOrderGroupNotifier::class)->sendNewOrder($order);
        } catch (\Throwable $e) {
            Log::error('Failed to post SIM order ' . $order->order_number . ' to WhatsApp group: ' . $e->getMessage());
        }
    }

    protected function notifyOwner(SimOrder $order, string $status): void
    {
        try {
            $owner = $order->user()->withTrashed()->first();
            if ($owner && !$owner->trashed()) {
                $owner->notify((new SimOrderStatusNotification($order, $status))->locale($this->localeFor($owner)));
            }
        } catch (\Throwable $e) {
            Log::error('Failed to notify owner about SIM order ' . $order->order_number . ': ' . $e->getMessage());
        }
    }

    protected function localeFor(User $user): string
    {
        return in_array($user->language, ['ar', 'tr', 'en'], true) ? $user->language : 'ar';
    }
}
