<?php

use App\Actions\Orders\CheckoutFromPayload;
use App\Actions\Orders\RefundOrderItem;
use App\Actions\Refunds\ApproveRefundRequest;
use App\Actions\Topups\ApproveTopupRequest;
use App\Actions\Topups\SubmitCustomerTopupRequest;
use App\Enums\CreditFacilityStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderStatus;
use App\Exceptions\PostedWalletTransactionImmutableException;
use App\Models\Fulfillment;
use App\Models\Order;
use App\Models\Package;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WebsiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    Notification::fake();
    Role::firstOrCreate(['name' => 'admin']);
    $this->buyer = User::factory()->create(['preferred_currency' => 'TRY']);
    $this->buyer->assignRole(Role::firstOrCreate(['name' => 'customer']));
    $this->reviewer = User::factory()->create();
    foreach (['manage_topups', 'process_refunds'] as $permission) {
        $this->reviewer->givePermissionTo(Permission::firstOrCreate(['name' => $permission]));
    }
    $this->package = Package::factory()->create();
    $this->product = Product::factory()->create(['package_id' => $this->package->id, 'entry_price' => '2.00']);
    $this->method = PaymentMethod::query()->active()->firstOrFail();
    WebsiteSetting::instance()->update(['usd_try_rate' => '50.000000']);
});

test('funds, pays and refunds in lira despite an exchange rate change without touching USD', function () {
    $topup = app(SubmitCustomerTopupRequest::class)->handleRetailTry($this->buyer, '1000.00', $this->method->id, false);
    app(ApproveTopupRequest::class)->handle($this->reviewer, $topup);
    $try = Wallet::forRetailTry($this->buyer);
    $usd = Wallet::forUser($this->buyer);
    $usd->update(['balance' => '75.00']);
    $cart = [['id' => $this->product->id, 'quantity' => 3]];
    $checkout = app(CheckoutFromPayload::class);

    expect($try->balance)->toBe('1000.00');
    $order = $checkout->handleRetailTry($this->buyer, $cart, '300.00', '50.000000', 'test-retail-attempt-01')->order;
    expect($order->total)->toBe('6.00')
        ->and($order->currency)->toBe('USD')
        ->and($order->status)->toBe(OrderStatus::Paid)
        ->and($try->refresh()->balance)->toBe('700.00');
    $purchase = $try->transactions()->where('reference_type', Order::class)->sole();
    expect($purchase->amount)->toBe('300.00')
        ->and($purchase->settlement_snapshot['rate'])->toBe('50.000000')
        ->and(fn () => $purchase->update(['settlement_snapshot' => []]))->toThrow(PostedWalletTransactionImmutableException::class);

    WebsiteSetting::instance()->update(['usd_try_rate' => '52.000000']);
    expect($checkout->handleRetailTry($this->buyer, $cart, '300.00', '50.000000', 'test-retail-attempt-01')->order->id)
        ->toBe($order->id)
        ->and($try->refresh()->balance)->toBe('700.00');

    $fulfillments = Fulfillment::query()->where('order_id', $order->id)->orderByDesc('id')->get();
    foreach ($fulfillments as $fulfillment) {
        $fulfillment->update(['status' => FulfillmentStatus::Failed]);
        $pending = app(RefundOrderItem::class)->handle($fulfillment, $this->buyer->id);

        expect($pending->amount)->toBe('100.00')
            ->and($pending->wallet_id)->toBe($try->id)
            ->and($pending->meta['currency'])->toBe('TRY');
        $approve = app(ApproveRefundRequest::class);
        $approve->handle($this->reviewer, $pending->id);
        $approve->handle($this->reviewer, $pending->id);
    }

    expect($try->refresh()->balance)->toBe('1000.00')
        ->and($usd->refresh()->balance)->toBe('75.00')
        ->and($order->refresh()->status)->toBe(OrderStatus::Refunded);
});

test('rejects a stale quote and never falls back to a funded dollar wallet', function () {
    Wallet::forUser($this->buyer)->update(['balance' => '75.00']);
    $cart = [['id' => $this->product->id, 'quantity' => 3]];
    $checkout = app(CheckoutFromPayload::class);

    expect(fn () => $checkout->handleRetailTry($this->buyer, $cart, '306.00', '51.000000', 'test-retail-attempt-02'))
        ->toThrow(ValidationException::class, __('wallet_settlement.try_quote_changed'));
    Wallet::forRetailTry($this->buyer)->update([
        'credit_enabled' => true,
        'credit_status' => CreditFacilityStatus::Active,
        'credit_limit' => '1000.00',
    ]);
    expect(fn () => $checkout->handleRetailTry($this->buyer, $cart, '300.00', '50.000000', 'test-retail-attempt-03'))
        ->toThrow(ValidationException::class);
    expect(Order::query()->where('user_id', $this->buyer->id)->count())->toBe(0)
        ->and(Wallet::forUser($this->buyer)->balance)->toBe('75.00')
        ->and(Wallet::forRetailTry($this->buyer)->transactions()->count())->toBe(0);
});

test('partial shares add up to the paid kurus and forged requests cannot over-credit', function () {
    $try = Wallet::forRetailTry($this->buyer);
    $try->update(['balance' => '1000.00']);
    WebsiteSetting::instance()->update(['usd_try_rate' => '50.001000']);
    $order = app(CheckoutFromPayload::class)->handleRetailTry($this->buyer, [
        ['id' => $this->product->id, 'quantity' => 3],
    ], '300.01', '50.001000', 'test-retail-attempt-04')->order;
    $fulfillments = Fulfillment::query()->where('order_id', $order->id)->orderBy('id')->get();
    $expected = ['100.01', '100.00', '100.00'];
    $approve = app(ApproveRefundRequest::class);

    foreach ($fulfillments as $index => $fulfillment) {
        $fulfillment->update(['status' => FulfillmentStatus::Failed]);
        $pending = app(RefundOrderItem::class)->handle($fulfillment, $this->buyer->id);
        expect($pending->amount)->toBe($expected[$index]);

        if ($index === 0) {
            $pending->update(['amount' => '100.02']);
            expect(fn () => $approve->handle($this->reviewer, $pending->id))->toThrow(ValidationException::class);
            expect($try->refresh()->balance)->toBe('699.99');
            $pending->update(['amount' => '100.01']);
        }
        $approve->handle($this->reviewer, $pending->id);
    }

    expect($try->refresh()->balance)->toBe('1000.00');
});

test('USD checkout of the same cart does not reuse a TRY purchase or debit its pocket', function () {
    Wallet::forRetailTry($this->buyer)->update(['balance' => '1000.00']);
    Wallet::forUser($this->buyer)->update(['balance' => '75.00']);

    $cart = [['id' => $this->product->id, 'quantity' => 3]];
    $checkout = app(CheckoutFromPayload::class);
    $tryOrder = $checkout->handleRetailTry($this->buyer, $cart, '300.00', '50.000000', 'test-retail-attempt-05')->order;
    $usdOrder = $checkout->handle($this->buyer, $cart)->order;
    expect($tryOrder->id)->not->toBe($usdOrder->id)
        ->and(Wallet::forRetailTry($this->buyer)->balance)->toBe('700.00')
        ->and(Wallet::forUser($this->buyer)->balance)->toBe('69.00');

    expect(fn () => $checkout->handleRetailTry(
        $this->buyer, [['id' => $this->product->id, 'quantity' => 4]], '400.00', '50.000000', 'test-retail-attempt-05',
    ))->toThrow(ValidationException::class);
    expect(Wallet::forRetailTry($this->buyer)->balance)->toBe('700.00');
});
