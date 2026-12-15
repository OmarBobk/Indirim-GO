<?php

declare(strict_types=1);

namespace App\Livewire\Wallet;

use App\Actions\Orders\RefundOrderItem;
use App\Actions\Topups\SubmitCustomerTopupRequest;
use App\Enums\WalletTransactionType;
use App\Models\Fulfillment;
use App\Models\Order;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\RetailTryPayment;
use App\Support\RetailTryPilot;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts::frontend')]
final class RetailTryPilotPage extends Component
{
    public string $topupAmount = '';

    public string $quantity = '1';

    #[Locked]
    public ?array $quote = null;

    #[Locked]
    public ?string $attempt = null;

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        RetailTryPilot::authorize(auth()->user());
    }

    public function submitTopup(): void
    {
        $this->reset('notice');
        $amount = $this->validate(['topupAmount' => ['required', 'regex:/^\d{1,8}([.,]\d{1,2})?$/D']])['topupAmount'];
        app(SubmitCustomerTopupRequest::class)->handleRetailTry(
            auth()->user(),
            str_replace(',', '.', $amount),
            RetailTryPilot::paymentMethod()->id,
            false,
        );
        $this->reset('topupAmount');
        $this->notice = __('wallet_settlement.pilot_topup_requested');
    }

    public function updatedQuantity(): void
    {
        $this->reset('quote', 'attempt');
    }

    public function reviewPayment(): void
    {
        $this->reset('quote', 'attempt', 'notice');
        $quantity = (int) $this->validate(['quantity' => 'required|integer|min:1|max:10'])['quantity'];
        $this->quote = RetailTryPilot::quote(auth()->user(), $quantity);
        $this->attempt = (string) Str::uuid();
    }

    public function confirmPayment(): void
    {
        $this->reset('notice');
        if ($this->quote === null || $this->attempt === null || $this->quote['quantity'] !== (int) $this->quantity) {
            throw ValidationException::withMessages(['pilot' => __('wallet_settlement.try_quote_changed')]);
        }

        try {
            $order = RetailTryPilot::pay(auth()->user(), $this->quote, $this->attempt)->order;
        } catch (ValidationException $exception) {
            $this->reset('quote', 'attempt');
            $this->addError('pilot', $exception->validator->errors()->first());

            return;
        }

        $this->notice = __('wallet_settlement.pilot_paid', ['order' => $order->order_number]);
        $this->reset('quote', 'attempt');
    }

    public function requestRefund(int $fulfillmentId): void
    {
        $this->reset('notice');

        $fulfillment = Fulfillment::query()->whereHas('order', fn ($q) => $q->where('user_id', auth()->id()))->findOrFail($fulfillmentId);
        abort_unless(RetailTryPayment::postedForOrder($fulfillment->order) !== null, 404);
        app(RefundOrderItem::class)->handle($fulfillment, (int) auth()->id());
        $this->notice = __('wallet_settlement.pilot_refund_requested');
    }

    public function render(): View
    {
        $wallet = Wallet::query()->where('user_id', auth()->id())->where('currency', 'TRY')->first();
        $activity = $wallet?->transactions()->latest('id')->limit(12)->get() ?? collect();
        $purchases = $wallet?->transactions()
            ->where('type', WalletTransactionType::Purchase)
            ->where('reference_type', Order::class)
            ->whereNotNull('settlement_snapshot')
            ->latest('id')->limit(8)->get() ?? collect();

        $orders = Order::query()->where('user_id', auth()->id())->whereIn('id', $purchases->pluck('reference_id'))
            ->with('fulfillments')->get()->keyBy('id');
        $refunds = $wallet?->transactions()->where('type', WalletTransactionType::Refund)
            ->where('reference_type', Fulfillment::class)->whereIn('status', [WalletTransaction::STATUS_PENDING, WalletTransaction::STATUS_POSTED])
            ->whereIn('reference_id', $orders->flatMap(fn (Order $order) => $order->fulfillments->modelKeys()))
            ->latest('id')->get()->groupBy('reference_id') ?? collect();

        try {
            $method = RetailTryPilot::paymentMethod();
            $product = RetailTryPilot::product();
        } catch (ValidationException) {
            $method = $product = null;
        }

        return view('livewire.wallet.retail-try-pilot-page', [
            'balance' => $wallet?->balance ?? '0.00',
            'activity' => $activity,
            'purchases' => $purchases,
            'orders' => $orders,
            'refunds' => $refunds,
            'method' => $method,
            'product' => $product,
        ])->title(__('wallet_settlement.pilot_title'));
    }
}
