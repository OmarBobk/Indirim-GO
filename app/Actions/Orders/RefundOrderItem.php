<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Fulfillments\AppendFulfillmentLog;
use App\Enums\CustomerActivityInvalidationReason;
use App\Enums\FulfillmentLogLevel;
use App\Enums\FulfillmentStatus;
use App\Enums\ProductAmountMode;
use App\Enums\WalletTransactionDirection;
use App\Enums\WalletTransactionType;
use App\Models\Fulfillment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Notifications\RefundRequestedNotification;
use App\Services\NotificationRecipientService;
use App\Services\SystemEventService;
use App\Support\AdminOpsBroadcaster;
use App\Support\CustomerActivityBroadcaster;
use App\Support\LedgerMoney;
use App\Support\RetailTryPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RefundOrderItem
{
    public function handle(Fulfillment $fulfillment, int $actorId, ?string $note = null): WalletTransaction
    {
        return DB::transaction(function () use ($fulfillment, $actorId, $note): WalletTransaction {
            $lockedFulfillment = Fulfillment::query()
                ->whereKey($fulfillment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedItem = OrderItem::query()
                ->whereKey($lockedFulfillment->order_item_id)
                ->lockForUpdate()
                ->firstOrFail();

            $order = Order::query()
                ->whereKey($lockedItem->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $actor = User::query()->find($actorId);

            if ($actor === null) {
                throw ValidationException::withMessages([
                    'order_item' => __('messages.refund_not_allowed'),
                ]);
            }

            if ($order->user_id !== $actorId && ! $actor->can('process_refunds')) {
                throw ValidationException::withMessages([
                    'order_item' => __('messages.refund_not_allowed'),
                ]);
            }

            if ($lockedFulfillment->status !== FulfillmentStatus::Failed) {
                throw ValidationException::withMessages([
                    'order_item' => __('messages.refund_not_allowed'),
                ]);
            }

            $existing = WalletTransaction::query()
                ->where('reference_type', Fulfillment::class)
                ->where('reference_id', $lockedFulfillment->id)
                ->where('type', WalletTransactionType::Refund->value)
                ->whereIn('status', [WalletTransaction::STATUS_PENDING, WalletTransaction::STATUS_POSTED])
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $purchase = RetailTryPayment::postedForOrder($order);
            $walletQuery = Wallet::query()->where('user_id', $order->user_id);
            $wallet = ($purchase === null ? $walletQuery->inBillingCurrency() : $walletQuery->whereKey($purchase->wallet_id))
                ->lockForUpdate()->first();

            if ($purchase !== null && $wallet === null) {
                throw ValidationException::withMessages(['order_item' => __('messages.refund_not_allowed')]);
            }

            if ($wallet === null) {
                $user = User::query()->find($order->user_id);

                if ($user === null) {
                    throw ValidationException::withMessages([
                        'order_item' => __('messages.refund_not_allowed'),
                    ]);
                }

                $wallet = Wallet::forUser($user);
                $wallet = Wallet::query()
                    ->whereKey($wallet->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $refundAmount = $purchase === null
                ? $this->refundAmountForFulfillment($lockedItem, $lockedFulfillment)
                : RetailTryPayment::refundShare($purchase, $lockedFulfillment);

            if (LedgerMoney::compare($refundAmount, LedgerMoney::ZERO) <= 0) {
                throw ValidationException::withMessages([
                    'order_item' => __('messages.refund_not_allowed'),
                ]);
            }

            if ($order->currency !== 'USD' || $wallet->currency !== ($purchase === null ? 'USD' : 'TRY')) {
                throw ValidationException::withMessages([
                    'order_item' => __('messages.refund_not_allowed'),
                ]);
            }

            $transaction = WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'type' => WalletTransactionType::Refund,
                'direction' => WalletTransactionDirection::Credit,
                'amount' => $refundAmount,
                'status' => WalletTransaction::STATUS_PENDING,
                'reference_type' => Fulfillment::class,
                'reference_id' => $lockedFulfillment->id,
                'meta' => array_filter([
                    'state' => 'refund_requested',
                    'requested_at' => now()->toIso8601String(),
                    'requester_id' => $actorId,
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'order_item_id' => $lockedItem->id,
                    'fulfillment_id' => $lockedFulfillment->id,
                    'user_id' => $order->user_id,
                    'currency' => $wallet->currency,
                    'purchase_transaction_id' => $purchase?->id,
                    'note' => $note,
                ], fn ($value) => $value !== null && $value !== ''),
            ]);

            activity()
                ->inLog('payments')
                ->event('refund.requested')
                ->performedOn($transaction)
                ->causedBy($actor)
                ->withProperties(array_filter([
                    'transaction_id' => $transaction->id,
                    'order_id' => $order->id,
                    'order_item_id' => $lockedItem->id,
                    'fulfillment_id' => $lockedFulfillment->id,
                    'wallet_id' => $wallet->id,
                    'amount' => $transaction->amount,
                    'currency' => $wallet->currency,
                    'note' => $note,
                ], fn ($value) => $value !== null && $value !== ''))
                ->log('Refund requested');

            $fulfillmentMeta = $lockedFulfillment->meta ?? [];
            $fulfillmentMeta['refund'] = array_filter([
                'status' => WalletTransaction::STATUS_PENDING,
                'wallet_transaction_id' => $transaction->id,
                'requested_by' => $actorId,
                'requested_at' => now()->toIso8601String(),
                'note' => $note,
            ], fn ($value) => $value !== null && $value !== '');

            $lockedFulfillment->update([
                'meta' => $fulfillmentMeta,
            ]);

            app(AppendFulfillmentLog::class)->handle(
                $lockedFulfillment,
                FulfillmentLogLevel::Info,
                'Refund requested',
                array_filter([
                    'action' => 'refund_requested',
                    'actor_type' => 'user',
                    'actor_id' => $actorId,
                    'order_item_id' => $lockedItem->id,
                    'transaction_id' => $transaction->id,
                    'note' => $note,
                ], fn ($value) => $value !== null && $value !== '')
            );

            $transactionId = $transaction->id;
            $orderOwnerId = (int) $order->user_id;
            DB::afterCommit(function () use ($transactionId, $actorId, $orderOwnerId): void {
                $tx = WalletTransaction::query()->find($transactionId);
                if ($tx === null) {
                    return;
                }
                $actor = User::query()->find($actorId);
                app(SystemEventService::class)->record(
                    'refund.requested',
                    $tx,
                    $actor,
                    [
                        'order_id' => data_get($tx->meta, 'order_id'),
                        'amount' => (float) $tx->amount,
                        'currency' => data_get($tx->meta, 'currency', 'USD'),
                    ],
                    'info',
                    false,
                );
                $notification = RefundRequestedNotification::fromRefundTransaction($tx);
                app(NotificationRecipientService::class)->adminUsers()->each(fn ($admin) => $admin->notify($notification));

                if ($orderOwnerId > 0) {
                    CustomerActivityBroadcaster::dispatch(
                        $orderOwnerId,
                        CustomerActivityInvalidationReason::RefundStateChanged,
                    );
                }
            });

            AdminOpsBroadcaster::dispatch('refund-requested');

            return $transaction;
        });
    }

    public function refundAmountForFulfillment(OrderItem $item, Fulfillment $fulfillment): string
    {
        if ((int) $fulfillment->order_item_id !== (int) $item->id) {
            return LedgerMoney::ZERO;
        }

        $lineTotal = LedgerMoney::normalize((string) $item->line_total);
        if (($item->amount_mode ?? ProductAmountMode::Fixed) === ProductAmountMode::Custom) {
            return $lineTotal;
        }

        $quantity = max(1, (int) $item->quantity);
        $position = Fulfillment::query()->where('order_item_id', $item->id)
            ->where('id', '<', $fulfillment->id)->count();

        if ($position >= $quantity) {
            return LedgerMoney::ZERO;
        }

        // A stable share per unit, independent of the order in which refunds are approved.
        $lineCents = (int) bcmul($lineTotal, '100', 0);
        $unitCents = intdiv($lineCents, $quantity) + ($position < $lineCents % $quantity ? 1 : 0);

        return bcdiv((string) $unitCents, '100', 2);
    }
}
