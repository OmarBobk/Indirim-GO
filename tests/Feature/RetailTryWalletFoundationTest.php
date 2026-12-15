<?php

use App\Actions\Orders\PayOrderWithWallet;
use App\Actions\Topups\ApproveTopupRequest;
use App\Actions\Topups\SubmitCustomerTopupRequest;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Role::firstOrCreate(['name' => 'admin']);
    $this->customer = User::factory()->create(['preferred_currency' => 'TRY']);
    $this->customer->assignRole(Role::firstOrCreate(['name' => 'customer']));
    $this->method = PaymentMethod::query()->active()->firstOrFail();
    $this->manager = User::factory()->create();
    $this->manager->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_topups']));
});

test('one thousand lira posts exactly once to the lira wallet without converting or touching USD', function () {
    $submit = app(SubmitCustomerTopupRequest::class);
    $request = $submit->handleRetailTry($this->customer, '1000', $this->method->id, false);
    $try = Wallet::forRetailTry($this->customer);
    $usd = Wallet::forUser($this->customer);

    expect($request->amount)->toBe('1000.00')
        ->and($request->currency)->toBe('TRY')
        ->and($try->id)->not->toBe($usd->id)
        ->and($request->wallet_id)->toBe($try->id)
        ->and($this->customer->fresh()->wallet->id)->toBe($usd->id)
        ->and($try->balance)->toBe('0.00')
        ->and($request->walletTransaction->meta)->not->toHaveKey('fx_try_per_usd');

    expect(fn () => $submit->handle($this->customer, '10', $this->method->id, false, inputCurrency: 'USD'))
        ->toThrow(ValidationException::class);

    $approve = app(ApproveTopupRequest::class);
    $approve->handle($this->manager, $request);
    $approve->handle($this->manager, $request);

    expect($try->refresh()->availableToSpend())->toBe('1000.00')
        ->and($usd->refresh()->balance)->toBe('0.00')
        ->and($try->transactions()->where('status', WalletTransaction::STATUS_POSTED)->count())->toBe(1);
});

test('legacy USD funding still targets USD even if the lira wallet was created first', function () {
    $try = Wallet::forRetailTry($this->customer);
    $submit = app(SubmitCustomerTopupRequest::class);
    $request = $submit->handle($this->customer, '10.00', $this->method->id, false, inputCurrency: 'USD');
    app(ApproveTopupRequest::class)->handle($this->manager, $request);

    expect($request->currency)->toBe('USD')
        ->and(Wallet::forUser($this->customer)->balance)->toBe('10.00')
        ->and($try->refresh()->balance)->toBe('0.00');
});

test('retail funding refuses fractions of a kurus and excludes wholesale accounts', function () {
    $submit = app(SubmitCustomerTopupRequest::class);
    expect(fn () => $submit->handleRetailTry($this->customer, '1000.001', $this->method->id, false))
        ->toThrow(ValidationException::class);

    $this->customer->assignRole(Role::firstOrCreate(['name' => 'salesperson']));
    expect(fn () => $submit->handleRetailTry($this->customer, '1000', $this->method->id, false))
        ->toThrow(AuthorizationException::class);

    expect(Wallet::query()->where('user_id', $this->customer->id)->where('currency', 'TRY')->exists())->toBeFalse();
});

test('existing checkout cannot debit the lira wallet before native settlement is enabled', function (string $currency) {
    $try = Wallet::forRetailTry($this->customer);
    $try->update(['balance' => '1000.00']);
    $order = Order::query()->create([
        'order_number' => Order::temporaryOrderNumber(),
        'subtotal' => '300.00',
        'fee' => '0.00',
        'user_id' => $this->customer->id,
        'status' => OrderStatus::PendingPayment,
        'currency' => $currency,
        'total' => '300.00',
    ]);

    expect(fn () => app(PayOrderWithWallet::class)->handle($order, $try))
        ->toThrow(ValidationException::class, __('wallet_settlement.wallet_payment_mismatch'));
    expect($try->refresh()->balance)->toBe('1000.00')
        ->and($order->refresh()->status)->toBe(OrderStatus::PendingPayment)
        ->and($try->transactions()->exists())->toBeFalse();
})->with(['USD', 'TRY']);
