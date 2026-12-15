<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Fulfillments\CreateFulfillmentsForOrder;
use App\Enums\CommissionStatus;
use App\Enums\CustomerActivityInvalidationReason;
use App\Enums\OrderStatus;
use App\Enums\WalletTransactionDirection;
use App\Enums\WalletTransactionType;
use App\Exceptions\WalletSpendDeniedException;
use App\Models\Commission;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\WebsiteSetting;
use App\Services\OperationalIntelligenceService;
use App\Services\SystemEventService;
use App\Services\WalletSpendPolicy;
use App\Support\CustomerActivityBroadcaster;
use App\Support\LedgerMoney;
use App\Support\RetailTryPayment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayOrderWithWallet
{
    public function __construct(
        private readonly WalletSpendPolicy $spendPolicy = new WalletSpendPolicy,
    ) {}

    /**
     * Debit the wallet only after posting a ledger transaction.
     */
    public function handle(Order $order, Wallet $wallet, bool $useTransaction = true): Order
    {
        return $this->pay($order, $wallet, $useTransaction, null, null);
    }

    /** Internal retail checkout. Not wired to public or mobile routes. */
    public function handleRetailTry(Order $order, Wallet $wallet, string $quotedAmount, string $quotedRate): Order
    {
        RetailTryPayment::authorize(User::query()->findOrFail($order->user_id));

        return $this->pay($order, $wallet, true, $quotedAmount, $quotedRate);
    }

    private function pay(Order $order, Wallet $wallet, bool $useTransaction, ?string $quotedAmount, ?string $quotedRate): Order
    {
        $operation = function () use ($order, $wallet, $quotedAmount, $quotedRate): Order {
            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === OrderStatus::Paid) {
                return $lockedOrder;
            }

            if ($lockedOrder->status !== OrderStatus::PendingPayment) {
                return $lockedOrder;
            }

            if ($lockedOrder->user_id !== $wallet->user_id) {
                throw ValidationException::withMessages([
                    'wallet' => 'Wallet does not belong to order owner.',
                ]);
            }

            $lockedWallet = Wallet::query()
                ->whereKey($wallet->id)
                ->lockForUpdate()
                ->firstOrFail();

            $nativeTry = $quotedAmount !== null && $quotedRate !== null;
            if ($lockedOrder->currency !== config('billing.currency', 'USD')
                || $lockedWallet->currency !== ($nativeTry ? 'TRY' : $lockedOrder->currency)) {
                throw ValidationException::withMessages([
                    'wallet' => __('wallet_settlement.wallet_payment_mismatch'),
                ]);
            }

            $idempotencyKey = 'purchase:order:'.$lockedOrder->id;
            $existingTransaction = WalletTransaction::query()
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existingTransaction === null) {
                $existingTransaction = WalletTransaction::query()
                    ->where('reference_type', Order::class)
                    ->where('reference_id', $lockedOrder->id)
                    ->lockForUpdate()
                    ->first();
            }

            if ($existingTransaction !== null && (
                (int) $existingTransaction->wallet_id !== (int) $lockedWallet->id
                || $existingTransaction->type !== WalletTransactionType::Purchase
                || $existingTransaction->direction !== WalletTransactionDirection::Debit
            )) {
                throw ValidationException::withMessages([
                    'wallet' => __('wallet_settlement.wallet_payment_mismatch'),
                ]);
            }

            if ($existingTransaction !== null && $existingTransaction->status === WalletTransaction::STATUS_POSTED) {
                $lockedOrder->fill([
                    'status' => OrderStatus::Paid,
                    'paid_at' => $lockedOrder->paid_at ?? now(),
                ])->save();

                (new CreateFulfillmentsForOrder)->handle($lockedOrder);

                $this->logOrderPaid($lockedOrder, $lockedWallet, $existingTransaction);
                $this->queueReferralCommissionAfterCommit($lockedOrder);
                $this->invalidateCustomerActivityOnPaid($lockedOrder);

                return $lockedOrder;
            }

            $quote = $nativeTry ? RetailTryPayment::confirmedQuote($lockedOrder, $quotedAmount, $quotedRate) : null;
            $debit = $quote['amount'] ?? (string) $lockedOrder->total;
            if ($nativeTry && $existingTransaction !== null) {
                throw ValidationException::withMessages(['wallet' => __('wallet_settlement.wallet_payment_mismatch')]);
            }

            if ($nativeTry && LedgerMoney::compare((string) $lockedWallet->balance, $debit) < 0) {
                throw ValidationException::withMessages([
                    'wallet' => __('messages.wallet_spend_insufficient', [
                        'available' => (string) $lockedWallet->balance,
                        'currency' => 'TRY',
                    ]),
                ]);
            }

            try {
                $this->spendPolicy->assertCanDebit($lockedWallet, $debit);
            } catch (WalletSpendDeniedException $exception) {
                throw ValidationException::withMessages([
                    'wallet' => $exception->getMessage(),
                ]);
            }

            // The fulfillment IDs and refund allocations must be frozen before posting.
            $settlement = null;
            if ($quote !== null) {
                $lockedOrder->fill(['status' => OrderStatus::Paid, 'paid_at' => now()])->save();
                (new CreateFulfillmentsForOrder)->handle($lockedOrder);
                $settlement = RetailTryPayment::freezeFulfillments($lockedOrder, $quote);
            }

            if ($existingTransaction === null) {
                $existingTransaction = WalletTransaction::create([
                    'wallet_id' => $lockedWallet->id,
                    'type' => WalletTransactionType::Purchase,
                    'direction' => WalletTransactionDirection::Debit,
                    'amount' => $debit,
                    'status' => WalletTransaction::STATUS_POSTED,
                    'settlement_snapshot' => $settlement,
                    'reference_type' => Order::class,
                    'reference_id' => $lockedOrder->id,
                    'idempotency_key' => $idempotencyKey,
                    'meta' => [
                        'order_number' => $lockedOrder->order_number,
                    ],
                ]);
            } elseif ($existingTransaction->status === WalletTransaction::STATUS_PENDING) {
                $existingTransaction->status = WalletTransaction::STATUS_POSTED;
                $existingTransaction->idempotency_key = $idempotencyKey;
                $existingTransaction->save();
            }

            $lockedWallet->decrement('balance', $debit);

            if ($settlement === null) {
                $lockedOrder->fill([
                    'status' => OrderStatus::Paid,
                    'paid_at' => now(),
                ])->save();

                (new CreateFulfillmentsForOrder)->handle($lockedOrder);
            }

            $this->logOrderPaid($lockedOrder, $lockedWallet, $existingTransaction);
            $this->queueReferralCommissionAfterCommit($lockedOrder);
            $this->invalidateCustomerActivityOnPaid($lockedOrder);

            $orderUser = User::query()->find($lockedOrder->user_id);
            app(SystemEventService::class)->record(
                'wallet.purchase.debited',
                $lockedOrder,
                $orderUser,
                [
                    'amount' => (float) $debit,
                    'currency' => $lockedWallet->currency,
                    'wallet_id' => $lockedWallet->id,
                    'transaction_id' => $existingTransaction->id,
                ],
                'info',
                true,
            );

            $postedTxId = $existingTransaction->id;
            DB::afterCommit(function () use ($postedTxId): void {
                $tx = WalletTransaction::query()->find($postedTxId);
                if ($tx !== null) {
                    app(OperationalIntelligenceService::class)->detectWalletVelocity($tx);
                }
            });

            return $lockedOrder;
        };

        return $useTransaction
            ? DB::transaction($operation)
            : $operation();
    }

    private function queueReferralCommissionAfterCommit(Order $order): void
    {
        $orderId = $order->id;
        DB::afterCommit(function () use ($orderId): void {
            try {
                $this->ensureReferralCommission($orderId);
            } catch (\Throwable) {
                // Never break payment flow because of commission side-effects.
            }
        });
    }

    private function ensureReferralCommission(int $orderId): void
    {
        $order = Order::query()
            ->with(['items:id,order_id,unit_price,quantity,line_total', 'items.fulfillments:id,order_id,order_item_id,status'])
            ->find($orderId);
        if ($order === null || $order->status !== OrderStatus::Paid) {
            return;
        }

        $referral = data_get($order->meta, 'referral');

        if (! is_array($referral)) {
            return;
        }

        $salespersonId = (int) data_get($referral, 'salesperson_id', 0);

        if ($salespersonId <= 0) {
            return;
        }

        if ($salespersonId === $order->user_id) {
            return;
        }

        $referralCode = (string) data_get($referral, 'code', '');
        $commissionRatePercent = $this->resolveCommissionRatePercent($salespersonId);
        $commissionMultiplier = bcdiv($commissionRatePercent, '100', 4);

        foreach ($order->items as $item) {
            $lineTotal = number_format((float) $item->line_total, 2, '.', '');
            $quantity = max(1, (int) $item->quantity);
            $unitTotal = bcdiv($lineTotal, (string) $quantity, 2);

            foreach ($item->fulfillments as $fulfillment) {
                $orderTotal = $unitTotal;
                $commissionAmount = bcmul($orderTotal, $commissionMultiplier, 2);

                $this->createCommissionForFulfillment(
                    $order->id,
                    (int) $fulfillment->id,
                    $salespersonId,
                    (int) $order->user_id,
                    $referralCode,
                    $orderTotal,
                    $commissionAmount,
                    $commissionRatePercent
                );
            }
        }
    }

    private function createCommissionForFulfillment(
        int $orderId,
        int $fulfillmentId,
        int $salespersonId,
        int $customerId,
        string $referralCode,
        string $orderTotal,
        string $commissionAmount,
        string $commissionRatePercent
    ): void {
        try {
            Commission::query()->create([
                'order_id' => $orderId,
                'fulfillment_id' => $fulfillmentId,
                'salesperson_id' => $salespersonId,
                'customer_id' => $customerId,
                'referral_code' => $referralCode,
                'order_total' => $orderTotal,
                'commission_amount' => $commissionAmount,
                'commission_rate_percent' => $commissionRatePercent,
                'status' => CommissionStatus::Pending,
                'paid_at' => null,
            ]);
        } catch (QueryException $exception) {
            // Duplicate fulfillment_id (unique) can happen under race; keep idempotent.
            if ($exception->getCode() !== '23000') {
                throw $exception;
            }
        }
    }

    private function resolveCommissionRatePercent(int $salespersonId): string
    {
        $defaultRate = WebsiteSetting::getDefaultCommissionRatePercent();
        $salesperson = User::query()->select(['id', 'commission_rate_percent'])->find($salespersonId);
        $customRate = $salesperson?->commission_rate_percent;

        if ($customRate === null || $customRate === '') {
            return $defaultRate;
        }

        $normalized = number_format((float) $customRate, 2, '.', '');

        if ((float) $normalized <= 0 || (float) $normalized > 100) {
            return $defaultRate;
        }

        return $normalized;
    }

    private function logOrderPaid(Order $order, Wallet $wallet, WalletTransaction $transaction): void
    {
        $causer = User::query()->find($order->user_id);

        activity()
            ->inLog('orders')
            ->event('order.paid')
            ->performedOn($order)
            ->causedBy($causer)
            ->withProperties([
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'amount' => $order->total,
                'currency' => $order->currency,
                'status_from' => OrderStatus::PendingPayment->value,
                'status_to' => OrderStatus::Paid->value,
                'transaction_id' => $transaction->id,
                'wallet_id' => $wallet->id,
            ])
            ->log('Order paid');

        activity()
            ->inLog('payments')
            ->event('wallet.debited')
            ->performedOn($transaction)
            ->causedBy($causer)
            ->withProperties([
                'wallet_id' => $wallet->id,
                'order_id' => $order->id,
                'transaction_id' => $transaction->id,
                'amount' => $transaction->amount,
                'currency' => $wallet->currency,
                'direction' => WalletTransactionDirection::Debit->value,
            ])
            ->log('Wallet debited');
    }

    private function invalidateCustomerActivityOnPaid(Order $order): void
    {
        $userId = (int) $order->user_id;
        if ($userId <= 0) {
            return;
        }

        CustomerActivityBroadcaster::dispatch($userId, CustomerActivityInvalidationReason::OrderPaid);
    }
}
