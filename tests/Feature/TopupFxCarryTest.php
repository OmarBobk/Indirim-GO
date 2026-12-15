<?php

use App\Actions\Topups\ApproveTopupRequest;
use App\Actions\Topups\CreateTopupRequestAction;
use App\Actions\Topups\GetCustomerTopupDetail;
use App\Actions\Topups\RejectTopupRequest;
use App\Actions\Topups\SubmitCustomerTopupRequest;
use App\Enums\TopupRequestStatus;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\WebsiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->customer = User::factory()->create(['preferred_currency' => 'TRY']);
    $this->wallet = Wallet::forUser($this->customer);
    Role::firstOrCreate(['name' => 'admin']);
    $this->manager = User::factory()->create();
    $this->manager->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_topups']));
    $this->methodId = PaymentMethod::query()->where('name', 'Sham Cash')->firstOrFail()->id;
    $this->submitTry = fn (string $amount) => app(SubmitCustomerTopupRequest::class)
        ->handle($this->customer, $amount, $this->methodId, false, null, 'TRY');
});

test('seven transfers conserve the exact converted value and only post once each', function () {
    WebsiteSetting::instance()->update(['usd_try_rate' => '52.000000', 'prices_visible' => true]);

    $approve = app(ApproveTopupRequest::class);

    foreach (range(1, 7) as $i) {
        $before = $this->wallet->fresh()->topup_fx_remainder;
        $request = ($this->submitTry)('2000.00');
        expect($request->amount)->toBe($i === 7 ? '38.47' : '38.46')
            ->and($request->walletTransaction->meta['entered_amount'])->toBe('2000.00')
            ->and($this->wallet->fresh()->topup_fx_remainder)->toBe($before);

        if ($i === 1) {
            Livewire::actingAs($this->manager)
                ->test('pages::backend.topups.index')
                ->assertSee('2000.00 TRY')
                ->assertSee('38.46 USD');
        }

        // The first approval must not revalue the already submitted transfer.
        WebsiteSetting::instance()->update(['usd_try_rate' => '53.000000']);
        $approve->handle($this->manager, $request);
        $approve->handle($this->manager, $request);
        WebsiteSetting::instance()->update(['usd_try_rate' => '52.000000']);
    }

    $receipt = app(GetCustomerTopupDetail::class)->handle($this->customer, $request->public_ref);
    expect($this->wallet->fresh()->balance)->toBe('269.23')
        ->and($this->wallet->fresh()->topup_fx_remainder)->toBe('1/13')
        ->and($request->fresh()->walletTransaction->meta['fx_carry_released_usd'])->toBe('0.01')
        ->and($request->fresh()->walletTransaction->posted_at)->not->toBeNull()
        ->and($receipt->enteredTryAmount)->toBe('2000.00')
        ->and($receipt->hasFxRemainder)->toBeTrue()
        ->and(WalletTransaction::where('wallet_id', $this->wallet->id)->where('status', 'posted')->count())->toBe(7);

    Livewire::actingAs($this->customer)
        ->test('pages::frontend.wallet-topup-detail', ['topup' => $request->public_ref])
        ->assertSeeHtml('data-test="topup-entered-try"')
        ->assertSee('$38.47')
        ->assertSee('$0.01');
});

test('different rates reach an exact cent boundary and rejected transfers do not affect carry', function () {
    WebsiteSetting::instance()->update(['usd_try_rate' => '3.000000']);
    $approve = app(ApproveTopupRequest::class);
    $approve->handle($this->manager, ($this->submitTry)('1.00'));

    expect($this->wallet->fresh()->topup_fx_remainder)->toBe('1/3');
    WebsiteSetting::instance()->update(['usd_try_rate' => '6.000000']);
    $rejected = ($this->submitTry)('1.00');
    app(RejectTopupRequest::class)->handle($rejected, $this->manager->id, 'Transfer not received');
    $approve->handle($this->manager, $rejected);

    expect($this->wallet->fresh()->topup_fx_remainder)->toBe('1/3')
        ->and($this->wallet->fresh()->balance)->toBe('0.33');

    $second = ($this->submitTry)('1.00');
    expect($second->amount)->toBe('0.17');
    $approve->handle($this->manager, $second);
    expect($this->wallet->fresh()->balance)->toBe('0.50')
        ->and($this->wallet->fresh()->topup_fx_remainder)->toBeNull();
});

test('a legacy converted request without its rate cannot post at a guessed rate', function () {
    WebsiteSetting::instance()->update(['usd_try_rate' => '52.000000']);
    $legacy = app(CreateTopupRequestAction::class)->handle([
        'user_id' => $this->customer->id,
        'wallet_id' => $this->wallet->id,
        'payment_method_id' => $this->methodId,
        'amount' => '38.47',
        'currency' => 'USD',
        'entered_amount' => '2000.00',
        'entered_currency' => 'TRY',
    ]);

    expect(fn () => app(ApproveTopupRequest::class)->handle($this->manager, $legacy))
        ->toThrow(ValidationException::class, __('messages.topup_fx_legacy_review'));
    expect($legacy->fresh()->status)->toBe(TopupRequestStatus::Pending)
        ->and($this->wallet->fresh()->balance)->toBe('0.00');
});
