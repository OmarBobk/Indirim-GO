<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\ProductAmountMode;
use App\Enums\WalletTransactionDirection;
use App\Enums\WalletTransactionType;
use App\Models\Fulfillment;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\WebsiteSetting;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

final class RetailTryPayment
{
    public static function authorize(User $user): void
    {
        if (! $user->hasRole('customer') || $user->hasAnyRole(['salesperson', 'admin', 'supervisor'])) {
            throw new AuthorizationException;
        }
    }

    /**
     * Convert the total once and allocate it deterministically to order lines.
     *
     * @return array{currency: string, amount: string, rate: string, lines: array<int, string>}
     */
    public static function confirmedQuote(Order $order, string $amount, string $rate): array
    {
        $currentRate = WebsiteSetting::instance()->fresh()?->usd_try_rate;
        if ($order->currency !== 'USD'
            || ! is_string($currentRate)
            || ! preg_match('/^\d{1,12}(?:\.\d{1,6})?$/D', $rate)
            || bccomp($currentRate, '0', 6) <= 0
            || bccomp($rate, $currentRate, 6) !== 0
            || ! LedgerMoney::equals((string) $order->fee, LedgerMoney::ZERO)) {
            self::invalidQuote();
        }

        $cumulativeUsd = LedgerMoney::ZERO;
        $previousTry = LedgerMoney::ZERO;
        $lines = [];

        foreach ($order->items()->orderBy('id')->get() as $item) {
            $line = LedgerMoney::normalize((string) $item->line_total);
            if (LedgerMoney::compare($line, LedgerMoney::ZERO) <= 0) {
                self::invalidQuote();
            }

            $cumulativeUsd = LedgerMoney::add($cumulativeUsd, $line);
            $converted = bcadd(bcmul($cumulativeUsd, $currentRate, 8), '0.005', 2);
            $lines[$item->id] = LedgerMoney::sub($converted, $previousTry);
            $previousTry = $converted;
        }

        if ($lines === []
            || ! LedgerMoney::equals($cumulativeUsd, (string) $order->total)
            || ! preg_match('/^\d{1,8}\.\d{2}$/D', $amount)
            || $previousTry !== $amount) {
            self::invalidQuote();
        }

        return [
            'currency' => 'TRY',
            'amount' => LedgerMoney::normalizePositive($previousTry),
            'rate' => $currentRate,
            'lines' => $lines,
        ];
    }

    /** @param array{currency: string, amount: string, rate: string, lines: array<int, string>} $quote */
    public static function freezeFulfillments(Order $order, array $quote): array
    {
        $allocations = [];
        foreach ($order->items()->orderBy('id')->get() as $item) {
            $ids = Fulfillment::query()->where('order_id', $order->id)->where('order_item_id', $item->id)
                ->orderBy('id')->pluck('id');
            $units = ($item->amount_mode ?? ProductAmountMode::Fixed) === ProductAmountMode::Custom ? 1 : (int) $item->quantity;
            $cents = (int) bcmul($quote['lines'][$item->id], '100', 0);
            if ($units < 1 || $ids->count() !== $units || $cents < $units) {
                self::invalidQuote();
            }

            foreach ($ids as $position => $id) {
                $share = intdiv($cents, $units) + ($position < $cents % $units ? 1 : 0);
                $allocations[$id] = bcdiv((string) $share, '100', 2);
            }
        }

        return $quote + ['fulfillments' => $allocations, 'source_currency' => $order->currency, 'source_amount' => $order->total];
    }

    /**
     * Recognize native TRY by its actual posted debit, not by the order display currency.
     * A malformed native debit must never fall back to a USD refund.
     */
    public static function postedForOrder(Order $order): ?WalletTransaction
    {
        $candidates = WalletTransaction::query()
            ->where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->where('status', WalletTransaction::STATUS_POSTED)
            ->where('type', WalletTransactionType::Purchase)
            ->where('direction', WalletTransactionDirection::Debit)
            ->with('wallet')
            ->limit(2)
            ->get();

        $native = $candidates->first(fn (WalletTransaction $tx): bool => $tx->wallet?->currency === 'TRY' || $tx->settlement_snapshot !== null);
        if ($native === null) {
            return null;
        }

        if ($candidates->count() !== 1
            || $native->wallet?->currency !== 'TRY'
            || (int) $native->wallet->user_id !== (int) $order->user_id
            || data_get($native->settlement_snapshot, 'currency') !== 'TRY'
            || data_get($native->settlement_snapshot, 'amount') !== $native->amount) {
            self::invalidRefund();
        }

        return $native;
    }

    public static function refundShare(WalletTransaction $purchase, Fulfillment $fulfillment): string
    {
        $share = $purchase->settlement_snapshot['fulfillments'][$fulfillment->id] ?? null;
        if ((int) $purchase->reference_id !== (int) $fulfillment->order_id || ! is_string($share)) {
            self::invalidRefund();
        }

        return LedgerMoney::normalizePositive($share);
    }

    private static function invalidQuote(): never
    {
        throw ValidationException::withMessages(['wallet' => __('wallet_settlement.try_quote_changed')]);
    }

    private static function invalidRefund(): never
    {
        throw ValidationException::withMessages(['refund' => __('messages.refund_not_allowed')]);
    }
}
