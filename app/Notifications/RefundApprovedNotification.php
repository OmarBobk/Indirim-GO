<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\WalletTransaction;
use App\Support\RetailTryPilot;
use Illuminate\Support\Facades\Route;

class RefundApprovedNotification extends BaseNotification
{
    public static function fromRefundTransaction(WalletTransaction $transaction): self
    {
        $amount = number_format((float) $transaction->amount, 2);
        $amountDisplay = data_get($transaction->meta, 'currency') === 'TRY'
            ? '₺'.$amount
            : config('billing.currency_symbol', '$').$amount;
        $orderNumber = data_get($transaction->meta, 'order_number', '');

        $nativeTry = data_get($transaction->meta, 'currency') === 'TRY';
        $pilotUrl = $nativeTry && Route::has('wallet.try-pilot') && RetailTryPilot::allows($transaction->wallet?->user)
            ? route('wallet.try-pilot').'#try-order-'.rawurlencode((string) $orderNumber)
            : null;

        return new self(
            sourceType: WalletTransaction::class,
            sourceId: $transaction->id,
            titleKey: 'notifications.refund_approved_title',
            messageKey: 'notifications.refund_approved_message',
            messageParams: [
                'amount_display' => $amountDisplay,
                'order_number' => $orderNumber,
            ],
            url: $pilotUrl ?? (filled($transaction->public_ref) && Route::has('wallet.refunds.show')
                ? route('wallet.refunds.show', ['refund' => $transaction->public_ref])
                : (Route::has('wallet.refunds.index') ? route('wallet.refunds.index') : (Route::has('wallet') ? route('wallet') : null)))
        );
    }
}
