<?php

declare(strict_types=1);

namespace App\Actions\Refunds;

use App\Actions\Orders\RefundOrderItem;
use App\Enums\FulfillmentAutomationRunStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderStatus;
use App\Enums\WalletTransactionDirection;
use App\Enums\WalletTransactionType;
use App\Models\Fulfillment;
use App\Models\FulfillmentAutomationRun;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RefundFailedFulfillment
{
    public function __construct(
        private RefundOrderItem $request,
        private ApproveRefundRequest $approve,
    ) {}

    /** @return array{state: string, amount: ?string} */
    public function preview(Fulfillment $fulfillment): array
    {
        return $this->inspect($fulfillment, $fulfillment->order, $fulfillment->orderItem);
    }

    public function handle(User $actor, int $fulfillmentId, string $confirmedAmount): WalletTransaction
    {
        Gate::forUser($actor)->authorize('process_refunds');

        return DB::transaction(function () use ($actor, $fulfillmentId, $confirmedAmount): WalletTransaction {
            $fulfillment = Fulfillment::query()->lockForUpdate()->findOrFail($fulfillmentId);
            Gate::forUser($actor)->authorize('view', $fulfillment);

            $item = OrderItem::query()->lockForUpdate()->findOrFail($fulfillment->order_item_id);
            $order = Order::query()->lockForUpdate()->findOrFail($item->order_id);
            $quote = $this->inspect($fulfillment, $order, $item);

            if ($quote['state'] !== 'available' || $quote['amount'] !== $confirmedAmount) {
                throw ValidationException::withMessages([
                    'opsRefund' => __('ops_refund.'.($quote['state'] === 'available' ? 'changed' : $quote['state'])),
                ]);
            }

            $request = $this->request->handle($fulfillment, $actor->id, 'Admin confirmed failed fulfillment refund.');
            $posted = $this->approve->handle($actor, $request->id);

            if ($posted->id !== $request->id || $posted->status !== WalletTransaction::STATUS_POSTED) {
                throw ValidationException::withMessages(['opsRefund' => __('ops_refund.unavailable')]);
            }

            return $posted;
        }, 3);
    }

    /** @return array{state: string, amount: ?string} */
    private function inspect(Fulfillment $fulfillment, ?Order $order, ?OrderItem $item): array
    {
        if ($fulfillment->status !== FulfillmentStatus::Failed || $order === null || $item === null) {
            return ['state' => 'unavailable', 'amount' => null];
        }

        $wallet = Wallet::query()->inBillingCurrency()->where('user_id', $order->user_id)->first(['id', 'currency']);
        if ($wallet === null || $wallet->currency !== 'USD' || $order->currency !== 'USD') {
            return ['state' => 'unavailable', 'amount' => null];
        }

        $ledger = WalletTransaction::query()->where('wallet_id', $wallet->id);
        $refunds = (clone $ledger)->where('type', WalletTransactionType::Refund)
            ->where('direction', WalletTransactionDirection::Credit);
        $current = (clone $refunds)->where('reference_type', Fulfillment::class)
            ->where('reference_id', $fulfillment->id)
            ->whereIn('status', [WalletTransaction::STATUS_PENDING, WalletTransaction::STATUS_POSTED])
            ->orderByRaw('case when status = ? then 0 else 1 end', [WalletTransaction::STATUS_POSTED])
            ->first();

        if ($current?->status === WalletTransaction::STATUS_POSTED) {
            return ['state' => 'posted', 'amount' => null];
        }
        if ($order->status === OrderStatus::Refunded) {
            return ['state' => 'posted', 'amount' => null];
        }
        if (in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Cancelled], true)) {
            return ['state' => 'unavailable', 'amount' => null];
        }

        if (! $this->hasSafeSupplierOutcome($fulfillment)) {
            return ['state' => 'supplier_review', 'amount' => null];
        }

        $paid = (clone $ledger)->where('type', WalletTransactionType::Purchase)
            ->where('direction', WalletTransactionDirection::Debit)->where('status', WalletTransaction::STATUS_POSTED)
            ->where('reference_type', Order::class)->where('reference_id', $order->id)->sum('amount');
        $overlap = (clone $refunds)->whereIn('status', [WalletTransaction::STATUS_PENDING, WalletTransaction::STATUS_POSTED])
            ->where(function ($query) use ($order, $item): void {
                $query->where(fn ($q) => $q->where('reference_type', Order::class)->where('reference_id', $order->id))
                    ->orWhere(fn ($q) => $q->where('reference_type', OrderItem::class)->where('reference_id', $item->id));
            })->exists();
        if ($overlap) {
            return ['state' => 'existing_request', 'amount' => null];
        }

        $refunded = (clone $refunds)->where('status', WalletTransaction::STATUS_POSTED)
            ->where(function ($query) use ($order): void {
                $query->where('meta->order_id', $order->id)
                    ->orWhere(fn ($q) => $q->where('reference_type', Fulfillment::class)
                        ->whereIn('reference_id', Fulfillment::query()->select('id')->where('order_id', $order->id)))
                    ->orWhere(fn ($q) => $q->where('reference_type', OrderItem::class)
                        ->whereIn('reference_id', OrderItem::query()->select('id')->where('order_id', $order->id)));
            })->sum('amount');

        $expected = $this->request->refundAmountForFulfillment($item, $fulfillment);
        $cents = static fn ($amount): int => (int) round((float) $amount * 100);
        if ($cents($expected) <= 0 || $cents($expected) + $cents($refunded) > $cents($paid)
            || ($current !== null && $cents($current->amount) !== $cents($expected))) {
            return ['state' => 'unavailable', 'amount' => null];
        }

        return ['state' => 'available', 'amount' => $expected];
    }

    private function hasSafeSupplierOutcome(Fulfillment $fulfillment): bool
    {
        if (data_get($fulfillment->meta, 'automation.requires_review')
            || data_get($fulfillment->meta, 'automation.awaiting_wasim_reconcile')) {
            return false;
        }

        $runs = $fulfillment->automationRuns()->orderByDesc('id')->get([
            'id', 'supplier_key', 'status', 'error_code', 'result_payload', 'external_order_id', 'callback_received_at',
        ]);
        if ($runs->isEmpty()) {
            return ! $fulfillment->isBrowserAutomated() && blank(data_get($fulfillment->meta, 'automation.supplier_order_id'));
        }

        $latest = $runs->first();
        $cancelledId = $latest->supplier_key === 'wasim'
            && $latest->status === FulfillmentAutomationRunStatus::Failed
            && $latest->error_code === 'supplier_order_cancelled'
            && $latest->callback_received_at !== null
            && data_get($latest->result_payload, 'checkpoint') === 'reconcile_cancelled'
            ? data_get($latest->result_payload, 'supplier_order_id') : null;
        $storedSupplierId = data_get($fulfillment->meta, 'automation.supplier_order_id');

        if (filled($storedSupplierId) && (string) $storedSupplierId !== (string) $cancelledId) {
            return false;
        }

        return $runs->every(function (FulfillmentAutomationRun $run) use ($latest, $cancelledId): bool {
            if ($run->supplier_key !== 'wasim' || $run->callback_received_at === null) {
                return false;
            }

            $externalId = $run->external_order_id ?? data_get($run->result_payload, 'supplier_order_id');
            if (filled($cancelledId) && (string) $externalId === (string) $cancelledId) {
                // Only the cancellation itself and the corresponding accepted purchase may share this ID.
                return $run->id === $latest->id
                    || ($run->status === FulfillmentAutomationRunStatus::Succeeded
                        && in_array(data_get($run->result_payload, 'checkpoint'), ['purchase_submitted', 'purchase_submitted_pending'], true)
                        && data_get($run->result_payload, 'phase') === 'purchase');
            }

            return blank($externalId)
                && $run->status === FulfillmentAutomationRunStatus::Failed
                && in_array($run->error_code, [
                    'margin_insufficient', 'requirements_missing_player_id', 'payload_missing_custom_amount',
                ], true);
        });
    }
}
