<main class="storefront-page customer-inner-page mx-auto w-full space-y-5" data-test="try-pilot">
    <header class="storefront-card storefront-card--pad-md">
        <a class="text-sm underline" href="{{ route('wallet') }}" wire:navigate>{{ __('messages.wallet') }}</a>
        <h1 class="mt-2 text-2xl font-bold">{{ __('wallet_settlement.pilot_title') }}</h1>
        <p class="mt-1 text-sm customer-page-muted">{{ __('wallet_settlement.pilot_hint') }}</p>
        <div class="mt-4">
            <p class="text-sm customer-page-muted">{{ __('wallet_settlement.pilot_balance') }}</p>
            <bdi class="text-3xl font-semibold tabular-nums" data-test="try-pilot-balance">₺{{ number_format((float) $balance, 2, ',', '.') }}</bdi>
        </div>
    </header>

    @if ($notice)
        <p class="storefront-card storefront-card--pad-md" role="status">{{ $notice }}</p>
    @endif
    @if ($errors->any())
        <div class="storefront-card storefront-card--pad-md" role="alert">
            {{ $errors->first() }}
        </div>
    @endif

    @if ($method && $product)
        <div class="grid gap-4 lg:grid-cols-2">
            <form wire:submit="submitTopup" class="storefront-card storefront-card--pad-md space-y-3">
                <h2 class="text-lg font-semibold">{{ __('wallet_settlement.pilot_topup') }}</h2>
                <p class="text-sm customer-page-muted">{{ __('wallet_settlement.pilot_no_transfer') }}</p>
                <flux:input
                    wire:model="topupAmount"
                    :label="__('wallet_settlement.pilot_enter_try')"
                    inputmode="decimal"
                    placeholder="1000,00"
                    class="text-base"
                />
                <flux:button type="submit" wire:loading.attr="disabled" wire:target="submitTopup">{{ __('wallet_settlement.pilot_request_topup') }}</flux:button>
            </form>

            <section class="storefront-card storefront-card--pad-md space-y-3">
                <h2 class="text-lg font-semibold">{{ __('wallet_settlement.pilot_purchase') }}</h2>
                <p class="font-medium">{{ $product->name }}</p>
                <form wire:submit="reviewPayment" class="space-y-3">
                    <flux:input type="number" min="1" max="10" wire:model.live="quantity" :label="__('messages.quantity')" class="text-base" />
                    <flux:button type="submit" wire:loading.attr="disabled" wire:target="reviewPayment,confirmPayment">{{ __('wallet_settlement.pilot_review') }}</flux:button>
                </form>
                @if ($quote)
                    <div class="rounded-xl border p-3" data-test="try-pilot-quote">
                        <p>{{ __('wallet_settlement.pilot_charge') }}</p>
                        <bdi class="text-xl font-bold tabular-nums">₺{{ number_format((float) $quote['amount'], 2, ',', '.') }}</bdi>
                        <p class="text-sm customer-page-muted">{{ __('messages.quantity') }}: {{ $quote['quantity'] }}</p>
                        <flux:button class="mt-3 w-full" variant="primary" type="button" wire:click="confirmPayment" wire:loading.attr="disabled" wire:target="confirmPayment">
                            {{ __('wallet_settlement.pilot_confirm_try') }}
                        </flux:button>
                    </div>
                @endif
            </section>
        </div>
    @else
        <p class="storefront-card storefront-card--pad-md">{{ __('wallet_settlement.pilot_unavailable') }}</p>
    @endif

    <section class="storefront-card storefront-card--pad-md">
        <h2 class="text-lg font-semibold">{{ __('wallet_settlement.pilot_orders') }}</h2>
        <div class="mt-3 divide-y">
            @forelse ($purchases as $payment)
                @php($order = $orders->get($payment->reference_id))
                @if ($order)
                    <article class="space-y-2 py-3" wire:key="try-pilot-order-{{ $order->id }}" id="try-order-{{ $order->order_number }}">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <bdi>{{ $order->order_number }}</bdi>
                            <bdi class="font-semibold tabular-nums">₺{{ number_format((float) $payment->amount, 2, ',', '.') }}</bdi>
                        </div>
                        @foreach ($order->fulfillments as $unit)
                            @php($refund = $refunds->get($unit->id)?->first())
                            <div class="flex flex-wrap items-center justify-between gap-2 text-sm" wire:key="try-pilot-unit-{{ $unit->id }}">
                                <span>#{{ $unit->id }} · {{ __('messages.fulfillment_status_'.$unit->status->value) }}</span>
                                @if ($refund)
                                    <span>{{ __('wallet_settlement.pilot_refund') }}: <bdi>₺{{ number_format((float) $refund->amount, 2, ',', '.') }}</bdi> · {{ __('messages.'.$refund->status) }}</span>
                                @elseif ($unit->status === \App\Enums\FulfillmentStatus::Failed && isset($payment->settlement_snapshot['fulfillments'][$unit->id]))
                                    <flux:button size="sm" type="button" wire:click="requestRefund({{ $unit->id }})" wire:loading.attr="disabled">
                                        {{ __('wallet_settlement.pilot_refund') }}
                                        <bdi>₺{{ number_format((float) $payment->settlement_snapshot['fulfillments'][$unit->id], 2, ',', '.') }}</bdi>
                                    </flux:button>
                                @endif
                            </div>
                        @endforeach
                    </article>
                @endif
            @empty
                <p class="py-3 text-sm customer-page-muted">{{ __('wallet_settlement.pilot_empty') }}</p>
            @endforelse
        </div>
    </section>

    <section class="storefront-card storefront-card--pad-md">
        <h2 class="text-lg font-semibold">{{ __('wallet_settlement.pilot_movements') }}</h2>
        <div class="mt-3 divide-y">
            @forelse ($activity as $movement)
                <div class="flex flex-wrap justify-between gap-2 py-2 text-sm" wire:key="try-pilot-movement-{{ $movement->id }}">
                    <span>{{ __('wallet_settlement.movement_'.$movement->type->value) }} · {{ __('messages.'.$movement->status) }}</span>
                    <bdi class="tabular-nums">{{ $movement->direction->value === 'debit' ? '−' : '+' }}₺{{ number_format((float) $movement->amount, 2, ',', '.') }}</bdi>
                </div>
            @empty
                <p class="py-3 text-sm customer-page-muted">{{ __('wallet_settlement.pilot_empty') }}</p>
            @endforelse
        </div>
    </section>
</main>
