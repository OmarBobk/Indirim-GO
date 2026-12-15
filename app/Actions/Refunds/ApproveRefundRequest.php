<?php

declare(strict_types=1);

namespace App\Actions\Refunds;

use App\Actions\Fulfillments\AppendFulfillmentLog;
use App\Actions\Orders\RefundOrderItem;
use App\Enums\CommissionStatus;
use App\Enums\FulfillmentLogLevel;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderStatus;
use App\Enums\WalletTransactionDirection;
use App\Enums\WalletTransactionType;
use App\Jobs\EvaluateLoyaltyForUser;
use App\Models\Commission;
use App\Models\Fulfillment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Notifications\RefundApprovedNotification;
use App\Services\OperationalIntelligenceService;
use App\Services\SystemEventService;
use App\Support\AdminOpsBroadcaster;
use App\Support\LedgerMoney;
use App\Support\RetailTryPayment;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveRefundRequest
{
    public function handle(User $actor, int $transactionId): WalletTransaction
    {
        if (! $actor->can('process_refunds')) {
            throw new AuthorizationException(__('messages.refund_approve_unauthorized'));
        }

        $adminId = (int) $actor->id;
        $idempotencyKey = null;

        try {
            return DB::transaction(function () use ($transactionId, $adminId, $actor, &$idempotencyKey): WalletTransaction {
                $transaction = WalletTransaction::query()
                    ->whereKey($transactionId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($transaction->status === WalletTransaction::STATUS_POSTED) {
                    return $transaction;
                }

                if ($transaction->status !== WalletTransaction::STATUS_PENDING) {
                    return $transaction;
                }

                if ($transaction->type !== WalletTransactionType::Refund) {
                    throw ValidationException::withMessages([
                        'refund' => __('messages.refund_not_allowed'),
                    ]);
                }

                if ($transaction->direction !== WalletTransactionDirection::Credit) {
                    throw ValidationException::withMessages([
                        'refund' => __('messages.refund_not_allowed'),
                    ]);
                }

                if ((float) $transaction->amount <= 0) {
                    throw ValidationException::withMessages([
                        'refund' => __('messages.refund_not_allowed'),
                    ]);
                }

                if (! in_array($transaction->reference_type, [Fulfillment::class, OrderItem::class, Order::class], true)) {
                    throw ValidationException::withMessages([
                        'refund' => __('messages.refund_not_allowed'),
                    ]);
                }

                $orderId = (int) data_get($transaction->meta, 'order_id', 0);
                $orderItem = null;
                $fulfillment = null;

                if ($transaction->reference_type === Fulfillment::class) {
                    $fulfillment = Fulfillment::query()
                        ->whereKey($transaction->reference_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $orderItem = OrderItem::query()
                        ->whereKey($fulfillment->order_item_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $orderId = $orderItem->order_id;
                }

                if ($transaction->reference_type === OrderItem::class) {
                    $orderItem = OrderItem::query()
                        ->whereKey($transaction->reference_id)
                        ->lockForUpdate()
                        ->firstOrFail();
                    $orderId = $orderItem->order_id;

                    $fulfillmentId = (int) data_get($transaction->meta, 'fulfillment_id', 0);
                    if ($fulfillmentId > 0) {
                        $fulfillment = Fulfillment::query()
                            ->whereKey($fulfillmentId)
                            ->lockForUpdate()
                            ->first();
                    }

                    if ($fulfillment === null) {
                        $fulfillment = Fulfillment::query()
                            ->where('order_item_id', $orderItem->id)
                            ->lockForUpdate()
                            ->oldest('id')
                            ->first();
                    }
                }

                if ($transaction->reference_type === Order::class) {
                    $orderId = (int) $transaction->reference_id;
                }

                if ($orderId === 0) {
                    throw ValidationException::withMessages([
                        'refund' => __('messages.refund_not_allowed'),
                    ]);
                }

                $order = Order::query()
                    ->whereKey($orderId)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($order->status === OrderStatus::Refunded) {
                    return $transaction;
                }

                if (in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Cancelled], true)) {
                    throw ValidationException::withMessages([
                        'refund' => __('messages.refund_not_allowed'),
                    ]);
                }

                $orderStatusFrom = $order->status;

                if ($order->currency !== 'USD') {
                    throw ValidationException::withMessages([
                        'refund' => __('messages.refund_not_allowed'),
                    ]);
                }

                $purchase = RetailTryPayment::postedForOrder($order);
                $walletQuery = Wallet::query()->where('user_id', $order->user_id);
                $wallet = ($purchase === null ? $walletQuery->where('currency', $order->currency) : $walletQuery->whereKey($purchase->wallet_id))
                    ->lockForUpdate()->first();

                if ($purchase !== null && (
                    $wallet === null
                    || $transaction->reference_type !== Fulfillment::class
                    || $fulfillment === null
                    || (int) data_get($transaction->meta, 'purchase_transaction_id') !== (int) $purchase->id
                    || ! LedgerMoney::equals((string) $transaction->amount, RetailTryPayment::refundShare($purchase, $fulfillment))
                )) {
                    throw ValidationException::withMessages(['refund' => __('messages.refund_not_allowed')]);
                }

                if ($wallet === null) {
                    $user = User::query()->find($order->user_id);

                    if ($user === null) {
                        throw ValidationException::withMessages([
                            'refund' => __('messages.refund_not_allowed'),
                        ]);
                    }

                    $wallet = Wallet::forUser($user);
                    $wallet = Wallet::query()
                        ->whereKey($wallet->id)
                        ->lockForUpdate()
                        ->firstOrFail();
                }

                if ($wallet->currency !== ($purchase === null ? 'USD' : 'TRY') || (int) $transaction->wallet_id !== (int) $wallet->id) {
                    throw ValidationException::withMessages([
                        'refund' => __('messages.refund_not_allowed'),
                    ]);
                }

                if ($fulfillment !== null && $fulfillment->status !== FulfillmentStatus::Failed) {
                    throw ValidationException::withMessages([
                        'refund' => __('messages.refund_not_allowed'),
                    ]);
                }

                $existingPostedRefund = WalletTransaction::query()
                    ->where('id', '!=', $transaction->id)
                    ->where('type', WalletTransactionType::Refund)
                    ->where('status', WalletTransaction::STATUS_POSTED)
                    ->where(function ($query) use ($fulfillment, $orderItem, $order): void {
                        if ($fulfillment !== null) {
                            $query->orWhere(function ($q) use ($fulfillment): void {
                                $q->where('reference_type', Fulfillment::class)
                                    ->where('reference_id', $fulfillment->id);
                            });
                        }
                        if ($orderItem !== null) {
                            $query->orWhere(function ($q) use ($orderItem): void {
                                $q->where('reference_type', OrderItem::class)
                                    ->where('reference_id', $orderItem->id);
                            });
                        }
                        $query->orWhere(function ($q) use ($order): void {
                            $q->where('reference_type', Order::class)
                                ->where('reference_id', $order->id);
                        });
                    })
                    ->first();

                if ($existingPostedRefund !== null) {
                    return $existingPostedRefund;
                }

                $this->assertWithinPaidAmount($transaction, $wallet, $order, $orderItem, $fulfillment, $purchase);

                $idempotencyKey = $fulfillment !== null
                    ? 'refund:fulfillment:'.$fulfillment->id
                    : ($orderItem !== null ? 'refund:order_item:'.$orderItem->id : 'refund:order:'.$order->id);
                $approvedReason = data_get($transaction->meta, 'reason') ?? data_get($transaction->meta, 'note');

                $transaction->status = WalletTransaction::STATUS_POSTED;
                $transaction->idempotency_key = $idempotencyKey;
                $transaction->meta = array_merge($transaction->meta ?? [], array_filter([
                    'state' => 'refund_posted',
                    'currency' => $wallet->currency,
                    'admin_id' => $adminId,
                    'approved_by' => $adminId,
                    'approved_at' => now()->toIso8601String(),
                    'reason' => $approvedReason,
                    'order_id' => $order->id,
                ], fn ($value) => $value !== null && $value !== ''));
                $transaction->save();

                $wallet->increment('balance', $transaction->amount);

                $orderRefunded = false;
                if ($transaction->reference_type === Order::class && $order->status !== OrderStatus::Refunded) {
                    $order->update(['status' => OrderStatus::Refunded]);
                    $orderRefunded = true;
                }

                if ($fulfillment !== null) {
                    $fulfillmentMeta = $fulfillment->meta ?? [];
                    $fulfillmentMeta['refund'] = array_merge($fulfillmentMeta['refund'] ?? [], [
                        'status' => WalletTransaction::STATUS_POSTED,
                        'approved_by' => $adminId,
                        'approved_at' => now()->toIso8601String(),
                    ]);
                    $fulfillment->update(['meta' => $fulfillmentMeta]);

                    app(AppendFulfillmentLog::class)->handle(
                        $fulfillment,
                        FulfillmentLogLevel::Info,
                        'Refund approved',
                        [
                            'action' => 'refunded',
                            'actor_type' => 'admin',
                            'actor_id' => $adminId,
                            'transaction_id' => $transaction->id,
                        ]
                    );
                }

                if ($fulfillment !== null && ! $orderRefunded) {
                    $orderFulfillments = Fulfillment::query()
                        ->where('order_id', $order->id)
                        ->lockForUpdate()
                        ->get();

                    $allRefunded = $orderFulfillments->isNotEmpty()
                        && $orderFulfillments->every(
                            fn (Fulfillment $item) => data_get($item->meta, 'refund.status') === WalletTransaction::STATUS_POSTED
                        );

                    if ($allRefunded && $order->status !== OrderStatus::Refunded) {
                        $order->update(['status' => OrderStatus::Refunded]);
                        $orderRefunded = true;
                    }
                }

                activity()
                    ->inLog('payments')
                    ->event('refund.approved')
                    ->performedOn($transaction)
                    ->causedBy($actor)
                    ->withProperties(array_filter([
                        'transaction_id' => $transaction->id,
                        'idempotency_key' => $transaction->idempotency_key,
                        'order_id' => $order->id,
                        'wallet_id' => $wallet->id,
                        'amount' => $transaction->amount,
                        'currency' => $wallet->currency,
                        'reason' => $approvedReason,
                    ], fn ($value) => $value !== null && $value !== ''))
                    ->log('Refund approved');

                activity()
                    ->inLog('payments')
                    ->event('wallet.credited')
                    ->performedOn($wallet)
                    ->causedBy($actor)
                    ->withProperties([
                        'wallet_id' => $wallet->id,
                        'user_id' => $wallet->user_id,
                        'amount' => $transaction->amount,
                        'currency' => $wallet->currency,
                        'transaction_id' => $transaction->id,
                        'source' => 'refund',
                    ])
                    ->log('Wallet credited');

                app(SystemEventService::class)->record(
                    'wallet.refund.credited',
                    $transaction,
                    $actor,
                    [
                        'amount' => (float) $transaction->amount,
                        'order_id' => $order->id,
                    ],
                    'info',
                    true,
                );

                if ($orderRefunded) {
                    activity()
                        ->inLog('orders')
                        ->event('order.refunded')
                        ->performedOn($order)
                        ->causedBy($actor)
                        ->withProperties(array_filter([
                            'order_id' => $order->id,
                            'order_number' => $order->order_number,
                            'status_from' => $orderStatusFrom->value,
                            'status_to' => OrderStatus::Refunded->value,
                            'amount' => $transaction->amount,
                            'currency' => $wallet->currency,
                            'transaction_id' => $transaction->id,
                        ], fn ($value) => $value !== null && $value !== ''))
                        ->log('Order refunded');
                }

                if ($fulfillment !== null) {
                    // Commission credits are NOT reversed on refund in Phase 1.
                    Commission::query()
                        ->where('fulfillment_id', $fulfillment->id)
                        ->where('status', CommissionStatus::Pending)
                        ->update(['status' => CommissionStatus::Failed]);
                } else {
                    // Commission credits are NOT reversed on refund in Phase 1.
                    Commission::query()
                        ->where('order_id', $order->id)
                        ->whereNull('fulfillment_id')
                        ->where('status', CommissionStatus::Pending)
                        ->update(['status' => CommissionStatus::Failed]);
                }

                $userId = $order->user_id;
                $approvedTransactionId = $transaction->id;
                $adminIdForEvent = $adminId;
                DB::afterCommit(function () use ($userId, $approvedTransactionId, $adminIdForEvent): void {
                    $tx = WalletTransaction::query()->find($approvedTransactionId);
                    if ($tx !== null) {
                        $admin = User::query()->find($adminIdForEvent);
                        app(SystemEventService::class)->record(
                            'refund.approved',
                            $tx,
                            $admin,
                            [
                                'order_id' => data_get($tx->meta, 'order_id'),
                                'amount' => (float) $tx->amount,
                            ],
                            'info',
                            false,
                        );
                        app(OperationalIntelligenceService::class)->detectWalletVelocity($tx);
                        app(OperationalIntelligenceService::class)->detectRefundAbuse((int) $userId);
                        $owner = User::query()->find($userId);
                        if ($owner !== null) {
                            $owner->notify(RefundApprovedNotification::fromRefundTransaction($tx));
                        }
                    }
                    dispatch(new EvaluateLoyaltyForUser((int) $userId));
                });

                AdminOpsBroadcaster::dispatch('refund-approved');

                return $transaction;
            });
        } catch (QueryException $exception) {
            if ($this->isIdempotencyConflict($exception, $idempotencyKey)) {
                $existing = WalletTransaction::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }

    private function isIdempotencyConflict(QueryException $exception, ?string $idempotencyKey): bool
    {
        if ($idempotencyKey === null) {
            return false;
        }

        $code = (string) $exception->getCode();

        if ($code !== '23000') {
            return false;
        }

        return str_contains($exception->getMessage(), 'idempotency_key');
    }

    private function assertWithinPaidAmount(
        WalletTransaction $transaction,
        Wallet $wallet,
        Order $order,
        ?OrderItem $orderItem,
        ?Fulfillment $fulfillment,
        ?WalletTransaction $purchase = null,
    ): void {
        if ($fulfillment !== null && $orderItem !== null
            && (int) $fulfillment->order_item_id !== (int) $orderItem->id) {
            throw ValidationException::withMessages(['refund' => __('messages.refund_not_allowed')]);
        }

        $ledger = WalletTransaction::query()->where('wallet_id', $wallet->id)
            ->where('status', WalletTransaction::STATUS_POSTED);
        $purchaseDebits = (clone $ledger)->where('type', WalletTransactionType::Purchase)
            ->where('direction', WalletTransactionDirection::Debit)
            ->where('reference_type', Order::class)->where('reference_id', $order->id);
        $recordedPaid = (string) $purchaseDebits->sum('amount');
        $orderCap = $purchase === null ? (string) $order->total : (string) $purchase->amount;

        // Some legacy paid orders lack a debit entry. Never exceed the order snapshot,
        // and use the lower amount when an actual recorded debit is available.
        if ($purchaseDebits->exists() && LedgerMoney::compare($recordedPaid, $orderCap) < 0) {
            $orderCap = $recordedPaid;
        }

        $refunds = (clone $ledger)->where('type', WalletTransactionType::Refund)
            ->where('direction', WalletTransactionDirection::Credit);
        $postedForOrder = (clone $refunds)->where(fn ($query) => $query
            ->where('meta->order_id', $order->id)
            ->orWhere(fn ($q) => $q->where('reference_type', Order::class)->where('reference_id', $order->id))
            ->orWhere(fn ($q) => $q->where('reference_type', OrderItem::class)
                ->whereIn('reference_id', OrderItem::query()->select('id')->where('order_id', $order->id)))
            ->orWhere(fn ($q) => $q->where('reference_type', Fulfillment::class)
                ->whereIn('reference_id', Fulfillment::query()->select('id')->where('order_id', $order->id))))
            ->sum('amount');

        $amount = (string) $transaction->amount;
        $exceedsCap = LedgerMoney::compare(LedgerMoney::add((string) $postedForOrder, $amount), $orderCap) > 0;

        if ($orderItem !== null) {
            $postedForLine = (clone $refunds)->where(fn ($query) => $query
                ->where('meta->order_item_id', $orderItem->id)
                ->orWhere(fn ($q) => $q->where('reference_type', OrderItem::class)->where('reference_id', $orderItem->id))
                ->orWhere(fn ($q) => $q->where('reference_type', Fulfillment::class)
                    ->whereIn('reference_id', Fulfillment::query()->select('id')->where('order_item_id', $orderItem->id))))
                ->sum('amount');

            $lineCap = $purchase === null
                ? (string) $orderItem->line_total
                : ($purchase->settlement_snapshot['lines'][$orderItem->id] ?? LedgerMoney::ZERO);
            $exceedsCap = $exceedsCap
                || LedgerMoney::compare(LedgerMoney::add((string) $postedForLine, $amount), $lineCap) > 0;

            if ($transaction->reference_type === Fulfillment::class && $fulfillment !== null) {
                $share = $purchase === null
                    ? app(RefundOrderItem::class)->refundAmountForFulfillment($orderItem, $fulfillment)
                    : RetailTryPayment::refundShare($purchase, $fulfillment);
                $exceedsCap = $exceedsCap || LedgerMoney::compare($amount, $share) > 0;
            }
        }

        if ($exceedsCap) {
            throw ValidationException::withMessages(['refund' => __('ops_refund.exceeds_paid')]);
        }
    }
}
