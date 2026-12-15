<?php

use App\Enums\FulfillmentStatus;
use App\Livewire\Wallet\RetailTryPilotPage;
use App\Models\Fulfillment;
use App\Models\Order;
use App\Models\Package;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\TopupRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\WebsiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Bus::fake();
    Notification::fake();
    $adminRole = Role::firstOrCreate(['name' => 'admin']);
    $customerRole = Role::firstOrCreate(['name' => 'customer']);
    $this->tester = User::factory()->create(['locale' => 'ar']);
    $this->other = User::factory()->create();
    $this->reviewer = User::factory()->create();
    $this->tester->assignRole($customerRole);
    $this->other->assignRole($customerRole);
    $this->reviewer->assignRole($adminRole);
    foreach (['manage_topups', 'process_refunds', 'view_refunds'] as $permission) {
        $this->reviewer->givePermissionTo(Permission::firstOrCreate(['name' => $permission]));
    }
    $this->package = Package::factory()->create(['is_active' => true, 'fulfillment_provider' => 'manual']);
    $this->product = Product::factory()->create(['is_active' => true, 'package_id' => $this->package->id, 'entry_price' => '6.00']);
    $this->method = PaymentMethod::query()->active()->firstOrFail();
    config([
        'retail_try_pilot.enabled' => true,
        'retail_try_pilot.user_id' => $this->tester->id,
        'retail_try_pilot.product_id' => $this->product->id,
        'retail_try_pilot.payment_method_id' => $this->method->id,
    ]);
    WebsiteSetting::instance()->update(['usd_try_rate' => '50.000000', 'prices_visible' => true]);
});

test('the pilot is visible to only its designated account and fails closed when switched off', function () {
    $this->actingAs($this->other)->get(route('wallet.try-pilot'))->assertNotFound();
    $this->actingAs($this->tester)->get(route('wallet.try-pilot'))->assertOk()->assertSee('try-pilot-balance');
    $component = Livewire::actingAs($this->tester)->test(RetailTryPilotPage::class);
    config(['retail_try_pilot.enabled' => false]);

    $this->get(route('wallet.try-pilot'))->assertNotFound();
    $component->call('submitTopup')->assertStatus(404);
    expect(TopupRequest::query()->where('user_id', $this->tester->id)->count())->toBe(0);
});

test('the customer and the admin complete the lira pilot and see the recorded currency', function () {
    Livewire::actingAs($this->tester)->test(RetailTryPilotPage::class)
        ->set('topupAmount', '1000,00')->call('submitTopup')->assertHasNoErrors()->assertSee('₺0,00');
    $topup = TopupRequest::query()->where('user_id', $this->tester->id)->sole();

    Livewire::actingAs($this->reviewer)->test('pages::backend.topups.index')
        ->assertSee('1000.00 TRY')
        ->call('approveTopup', $topup->id);
    expect(Wallet::forRetailTry($this->tester)->balance)->toBe('1000.00');

    Livewire::actingAs($this->tester)->test(RetailTryPilotPage::class)
        ->assertSee('₺1.000,00')
        ->call('reviewPayment')->assertHasNoErrors()->assertSee('₺300,00')
        ->call('confirmPayment')->assertHasNoErrors()->assertSee('₺700,00');

    $order = Order::query()->where('user_id', $this->tester->id)->sole();
    $fulfillment = Fulfillment::query()->where('order_id', $order->id)->sole();
    expect($fulfillment->provider)->toBe('manual');
    $fulfillment->update(['status' => FulfillmentStatus::Failed]);
    WebsiteSetting::instance()->update(['usd_try_rate' => '52.000000']);

    Livewire::actingAs($this->tester)->test(RetailTryPilotPage::class)
        ->call('requestRefund', $fulfillment->id)->assertHasNoErrors()->assertSee('₺300,00');
    $refund = WalletTransaction::query()->where('wallet_id', Wallet::forRetailTry($this->tester)->id)
        ->where('type', 'refund')->sole();

    Livewire::actingAs($this->reviewer)->test('pages::backend.refunds.index')
        ->assertSee('₺300,00 TRY')
        ->call('approveRefund', $refund->id);

    Livewire::actingAs($this->tester)->test(RetailTryPilotPage::class)->assertSee('₺1.000,00');
    expect($refund->refresh()->meta['currency'])->toBe('TRY');
    Notification::assertSentTo($this->tester, \App\Notifications\RefundApprovedNotification::class);
    expect(Wallet::forUser($this->tester)->balance)->toBe('0.00');
});

test('the test page will not buy from an automated supplier even after showing a valid quote', function () {
    Wallet::forRetailTry($this->tester)->update(['balance' => '1000.00']);
    $page = Livewire::actingAs($this->tester)->test(RetailTryPilotPage::class)
        ->call('reviewPayment')->assertHasNoErrors();
    $this->package->update(['fulfillment_provider' => 'browser:wasim']);

    $page->call('confirmPayment')->assertHasErrors(['pilot']);
    expect(Order::query()->where('user_id', $this->tester->id)->count())->toBe(0);
    expect(Wallet::forRetailTry($this->tester)->balance)->toBe('1000.00');
});
