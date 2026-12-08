<?php

use App\Enums\WalletTransactionDirection;
use App\Enums\WalletTransactionType;
use App\Models\PaymentMethod;
use App\Models\TopupRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\WebsiteSetting;
use App\Support\WalletTransactionPublicRef;
use Livewire\Livewire;

it('opens owned transactions from the wallet and rejects foreign references', function () {
    $owner = User::factory()->create();
    $transaction = WalletTransaction::query()->create([
        'wallet_id' => Wallet::forUser($owner)->id,
        'type' => WalletTransactionType::Purchase,
        'direction' => WalletTransactionDirection::Debit,
        'amount' => 7,
        'status' => WalletTransaction::STATUS_POSTED,
        'public_ref' => WalletTransactionPublicRef::generate(),
        'posted_at' => now(),
    ]);

    $detail = route('wallet.transactions.show', ['transaction' => $transaction->public_ref]);

    $this->actingAs($owner)->get(route('wallet'))->assertOk()
        ->assertSee(route('wallet.transactions.index'))
        ->assertSee(route('wallet.transactions.show', ['transaction' => $transaction->public_ref], false));
    $this->get(route('wallet.transactions.index'))->assertOk()->assertSee($transaction->public_ref);
    $this->get($detail)->assertOk()->assertSee($transaction->public_ref);
    $this->actingAs(User::factory()->create())->get($detail)->assertNotFound();
});

it('does not offer a top-up submit button when all payment methods are inactive', function () {
    PaymentMethod::query()->update(['is_active' => false]);

    Livewire::actingAs(User::factory()->create())
        ->test('pages::frontend.wallet-topup')
        ->assertSeeHtml('data-test="wallet-topup-no-methods"')
        ->assertDontSeeHtml('data-test="wallet-topup-submit"');
});

it('records the currency shown to a TRY customer when no conversion rate is available', function () {
    \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    WebsiteSetting::instance()->update(['usd_try_rate' => null]);
    $user = User::factory()->create(['preferred_currency' => 'TRY']);
    $method = PaymentMethod::factory()->create(['is_active' => true]);

    Livewire::actingAs($user)
        ->test('pages::frontend.wallet-topup')
        ->set('paymentMethodId', $method->id)
        ->set('topupAmount', '10')
        ->call('submitTopup')
        ->assertHasNoErrors()
        ->assertRedirect(route('wallet'));

    $request = TopupRequest::query()->where('user_id', $user->id)->firstOrFail();
    $payment = WalletTransaction::query()->whereMorphedTo('reference', $request)->firstOrFail();
    expect($payment->meta['entered_currency'])->toBe('USD')
        ->and((float) $request->amount)->toBe(10.0);
});
