<?php

use App\Enums\ProductAmountMode;
use App\Models\Package;
use App\Models\PackageRequirement;
use App\Models\PricingRule;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('loads custom amount mode and pricing fields for package overlay products', function (): void {
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 999999.99,
        'wholesale_percentage' => 0,
        'retail_percentage' => 0,
        'priority' => 0,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create([
        'is_active' => true,
        'name' => 'Overlay Package',
    ]);

    Product::factory()->for($package)->create([
        'name' => 'Custom Amount Row',
        'is_active' => true,
        'order' => 1,
        'amount_mode' => ProductAmountMode::Custom,
        'amount_unit_label' => 'Crystal',
        'custom_amount_min' => 1000,
        'custom_amount_max' => 500_000,
        'custom_amount_step' => 500,
        'entry_price' => 0.01,
    ]);

    $component = Livewire::actingAs($user)
        ->test('main.buy-now-modal', ['desktopStore' => true])
        ->call('openPackageOverlay', $package->id);

    $rows = $component->get('packageProducts');
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['amount_mode'])->toBe('custom')
        ->and($rows[0]['custom_amount_min'])->toBe(1000);

    $live = $component->get('packageOverlayLivePrices');
    $productId = (int) $rows[0]['id'];
    expect($live[$productId]['final'] ?? null)->not->toBeNull()
        ->and($live[$productId]['per_unit'] ?? null)->not->toBeNull();

    $component->assertSee('Custom Amount Row')
        ->assertSeeHtml('data-test="package-cart-feedback"')
        ->assertSeeHtml('data-test="package-dialog-close"')
        ->assertSee(__('messages.amount'))
        ->assertSee(__('messages.unit_price'))
        ->assertSee(__('messages.estimated_total'))
        ->assertSeeHtml('data-test="desktop-fixed-package-picker"')
        ->assertDontSeeHtml('data-test="legacy-package-list"');
});

it('shows package products list when opening package overlay', function () {
    $package = Package::factory()->create([
        'is_active' => true,
        'name' => 'Soul Crystal',
    ]);

    Product::factory()->for($package)->create([
        'name' => 'Soul 1000 Crystal',
        'is_active' => true,
        'order' => 1,
    ]);

    Livewire::test('main.buy-now-modal')
        ->call('openPackageOverlay', $package->id)
        ->assertSet('showPackageProducts', true)
        ->assertSet('showBuyNowModal', true)
        ->assertSet('selectedPackageName', 'Soul Crystal')
        ->assertSee('Soul 1000 Crystal')
        ->assertDontSee(__('messages.no_products_yet'));
});

it('prepares active options without opening the server-bound dialog', function (): void {
    $active = Package::factory()->create(['is_active' => true]);
    $inactive = Package::factory()->create(['is_active' => false]);

    Livewire::test('main.buy-now-modal')
        ->call('preparePackageOverlay', $inactive->id)
        ->assertReturned(false)
        ->assertSet('showBuyNowModal', false)
        ->assertSet('selectedPackageId', null)
        ->call('preparePackageOverlay', $active->id)
        ->assertReturned(true)
        ->assertSet('showBuyNowModal', false)
        ->assertSet('showPackageProducts', true)
        ->assertSet('selectedPackageId', $active->id);
});

it('reuses the initial custom quote and pricing rules across package rows', function (): void {
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 999999.99,
        'wholesale_percentage' => 0,
        'retail_percentage' => 10,
        'priority' => 0,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true]);
    $products = collect([0.01, 0.02])->map(fn (float $entry) => Product::factory()->for($package)->create([
        'is_active' => true,
        'amount_mode' => ProductAmountMode::Custom,
        'custom_amount_min' => 100,
        'custom_amount_max' => 1000,
        'custom_amount_step' => 100,
        'entry_price' => $entry,
    ]));

    $component = Livewire::actingAs($user)->test('main.buy-now-modal');
    $db = \Illuminate\Support\Facades\DB::connection();
    $db->flushQueryLog();
    $db->enableQueryLog();
    try {
        $component->call('preparePackageOverlay', $package->id)->assertReturned(true);
        $sql = collect($db->getQueryLog())->pluck('query');
    } finally {
        $db->disableQueryLog();
    }

    expect($sql->filter(fn (string $query) => preg_match('/from [`"]?products[`"]?\b/i', $query))->count())->toBe(1);
    $prices = $component->get('packageOverlayLivePrices');
    $contexts = $component->get('packageOverlayClientPricingContexts');
    $entries = [0.01, 0.02];
    foreach ($products->values() as $index => $product) {
        $quote = app(\App\Domain\Pricing\PricingEngine::class)->quote($product, 1, 100, $user);
        expect($prices[$product->id])->toBe(['final' => $quote->finalTotal, 'per_unit' => $quote->unitPrice, 'error' => null])
            ->and($contexts[$product->id]['entry_price_per_unit'])->toBe($entries[$index])
            ->and($contexts[$product->id])->toBe(\App\Support\BuyNowClientPricingContext::build($user, $product));
    }
});

it('shows no products yet when package has no active products', function () {
    $package = Package::factory()->create([
        'is_active' => true,
        'name' => 'Empty Package',
    ]);

    Livewire::test('main.buy-now-modal')
        ->call('openPackageOverlay', $package->id)
        ->assertSet('showPackageProducts', true)
        ->assertSee(__('messages.no_products_yet'));
});

it('allows buy now submit for client tier pricing when server per unit rate is unset', function (): void {
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 999999.99,
        'wholesale_percentage' => 0,
        'retail_percentage' => 0,
        'priority' => 0,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true, 'name' => 'Pkg']);
    PackageRequirement::factory()->create([
        'package_id' => $package->id,
        'key' => 'player_id',
        'label' => 'Player ID',
        'type' => 'string',
        'is_required' => true,
        'validation_rules' => 'required|string',
        'order' => 1,
    ]);
    $product = Product::factory()->for($package)->create([
        'name' => 'Custom With Req',
        'is_active' => true,
        'order' => 1,
        'amount_mode' => ProductAmountMode::Custom,
        'custom_amount_min' => 10_000,
        'custom_amount_max' => 1_000_000_000,
        'custom_amount_step' => 1,
        'entry_price' => 0.00012,
    ]);

    $component = Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openPackageOverlay', $package->id)
        ->call('openBuyNow', $product->id, true, 1);

    expect($component->instance()->buyNowClientPricingContext()['client_pricable'] ?? false)->toBeTrue();

    $component->set('buyNowFinalPerUnitRate', null);
    $component->set('buyNowLineFinalPrice', null);
    $component->set('buyNowRequirements.player_id', '1231231231');

    expect($component->get('buyNowCanSubmit'))->toBeTrue();
});

it('shows requirement fields when opening buy now from package overlay', function () {
    $user = User::factory()->create();
    $package = Package::factory()->create([
        'is_active' => true,
        'name' => 'Package With Requirements',
    ]);

    PackageRequirement::factory()->create([
        'package_id' => $package->id,
        'key' => 'player_id',
        'label' => 'Player ID',
        'type' => 'string',
        'is_required' => true,
        'validation_rules' => 'required|string',
        'order' => 1,
    ]);

    $product = Product::factory()->for($package)->create([
        'name' => 'Product One',
        'is_active' => true,
        'order' => 1,
    ]);

    Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openPackageOverlay', $package->id)
        ->assertSet('showPackageProducts', true)
        ->call('openBuyNow', $product->id, true, 1)
        ->assertSet('showPackageProducts', false)
        ->assertSet('buyNowProductId', $product->id)
        ->assertSee('Player ID')
        ->assertSee('Product One');
});

it('reprice buy now custom amount on blur matches server tiers like cart reprice', function (): void {
    PricingRule::query()->delete();
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 100,
        'wholesale_percentage' => 0,
        'retail_percentage' => 10,
        'priority' => 0,
        'is_active' => true,
    ]);
    PricingRule::create([
        'min_price' => 100,
        'max_price' => 1000,
        'wholesale_percentage' => 0,
        'retail_percentage' => 5,
        'priority' => 1,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true]);
    $product = Product::factory()->for($package)->create([
        'is_active' => true,
        'amount_mode' => ProductAmountMode::Custom,
        'amount_unit_label' => 'Unit',
        'custom_amount_min' => 1000,
        'custom_amount_max' => 1_000_000,
        'custom_amount_step' => 1000,
        'entry_price' => 0.01,
    ]);

    $component = Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openBuyNow', $product->id, false, 1);

    expect((float) $component->get('buyNowLineFinalPrice'))->toBe(11.0)
        ->and((float) $component->get('buyNowFinalPerUnitRate'))->toBe(0.011);

    $component->call('repriceBuyNowCustomAmount', 20_000);

    expect((float) $component->get('buyNowLineFinalPrice'))->toBe(210.0)
        ->and((float) $component->get('buyNowFinalPerUnitRate'))->toBe(0.0105)
        ->and($component->get('buyNowRequestedAmount'))->toBe(20_000);
});

it('computes live line total when opening buy now for custom amount product', function (): void {
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 999999.99,
        'wholesale_percentage' => 0,
        'retail_percentage' => 0,
        'priority' => 0,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true]);
    $product = Product::factory()->for($package)->create([
        'is_active' => true,
        'amount_mode' => ProductAmountMode::Custom,
        'amount_unit_label' => 'Crystal',
        'custom_amount_min' => 500,
        'custom_amount_max' => 1_000_000,
        'custom_amount_step' => 500,
        'entry_price' => 0.01,
    ]);

    $component = Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openBuyNow', $product->id, false, 1);

    $component->assertSet('buyNowRequestedAmount', 500);
    $component->assertSet('buyNowRequestedAmountInput', '500');
    expect($component->get('buyNowLineFinalPrice'))->toBe(5.0);
    expect($component->get('buyNowFinalPerUnitRate'))->toBe(0.01);
});

it('uses overlay custom amount when opening buy now from package list if valid', function (): void {
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 999999.99,
        'wholesale_percentage' => 0,
        'retail_percentage' => 0,
        'priority' => 0,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true]);
    $product = Product::factory()->for($package)->create([
        'is_active' => true,
        'amount_mode' => ProductAmountMode::Custom,
        'amount_unit_label' => 'Crystal',
        'custom_amount_min' => 500,
        'custom_amount_max' => 1_000_000,
        'custom_amount_step' => 500,
        'entry_price' => 0.01,
    ]);

    $component = Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openBuyNow', $product->id, true, 1, 2500);

    $component->assertSet('buyNowRequestedAmount', 2500)
        ->assertSet('showPackageProducts', false);

    expect((float) $component->get('buyNowLineFinalPrice'))->toBe(25.0);
});

it('falls back to minimum custom amount when overlay amount fails validation', function (): void {
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 999999.99,
        'wholesale_percentage' => 0,
        'retail_percentage' => 0,
        'priority' => 0,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true]);
    $product = Product::factory()->for($package)->create([
        'is_active' => true,
        'amount_mode' => ProductAmountMode::Custom,
        'custom_amount_min' => 500,
        'custom_amount_max' => 1_000_000,
        'custom_amount_step' => 500,
        'entry_price' => 0.01,
    ]);

    Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openBuyNow', $product->id, true, 1, 499)
        ->assertSet('buyNowRequestedAmount', 500);

    Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openBuyNow', $product->id, true, 1, 501)
        ->assertSet('buyNowRequestedAmount', 500);
});

it('shows no additional requirements message when package has no requirements', function () {
    $user = User::factory()->create();
    $package = Package::factory()->create([
        'is_active' => true,
        'name' => 'Package No Reqs',
    ]);

    $product = Product::factory()->for($package)->create([
        'name' => 'Simple Product',
        'is_active' => true,
        'order' => 1,
    ]);

    Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openPackageOverlay', $package->id)
        ->call('openBuyNow', $product->id, true, 1)
        ->assertSee(__('messages.no_additional_requirements'));
});

it('computes fixed buy now line total using total-based pricing', function (): void {
    PricingRule::query()->delete();
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 100,
        'wholesale_percentage' => 0,
        'retail_percentage' => 50,
        'priority' => 0,
        'is_active' => true,
    ]);
    PricingRule::create([
        'min_price' => 100,
        'max_price' => 1000,
        'wholesale_percentage' => 0,
        'retail_percentage' => 10,
        'priority' => 1,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true]);
    $product = Product::factory()->for($package)->create([
        'is_active' => true,
        'amount_mode' => ProductAmountMode::Fixed,
        'entry_price' => 90,
    ]);

    $component = Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openBuyNow', $product->id, false, 1)
        ->set('buyNowQuantity', 2);

    expect((float) $component->get('buyNowLineFinalPrice'))->toBe(198.0);
});

it('treats cleared fixed quantity as empty without error and clears line price until re-entered', function (): void {
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 999999.99,
        'wholesale_percentage' => 0,
        'retail_percentage' => 0,
        'priority' => 0,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true]);
    $product = Product::factory()->for($package)->create([
        'is_active' => true,
        'amount_mode' => ProductAmountMode::Fixed,
        'entry_price' => 10,
        'retail_price' => 12,
    ]);

    $component = Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openBuyNow', $product->id, false, 1);

    expect($component->get('buyNowLineFinalPrice'))->not->toBeNull();

    $component->set('buyNowQuantity', '');

    expect($component->get('buyNowQuantity'))->toBe('')
        ->and($component->get('buyNowLineFinalPrice'))->toBeNull();

    $component->assertStatus(200);

    $component->set('buyNowQuantity', 3);

    expect((float) $component->get('buyNowLineFinalPrice'))->toBeGreaterThan(0);
});

it('defaults quantity when openBuyNow omits optional quantity argument', function (): void {
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 999999.99,
        'wholesale_percentage' => 0,
        'retail_percentage' => 0,
        'priority' => 0,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true]);
    $product = Product::factory()->for($package)->create([
        'is_active' => true,
        'amount_mode' => ProductAmountMode::Fixed,
        'entry_price' => 5,
        'retail_price' => 6,
    ]);

    Livewire::actingAs($user)
        ->test('main.buy-now-modal')
        ->call('openBuyNow', $product->id, false, null)
        ->assertSet('buyNowQuantity', 1)
        ->assertStatus(200);
});

it('keeps package deep-link init off the remounting buy-now shell', function (): void {
    $source = file_get_contents(resource_path('views/components/main/⚡buy-now-modal.blade.php'));

    expect($source)->toContain('data-test="buy-now-overlay-host"')
        ->and($source)->toContain('Number(new URLSearchParams(window.location.search)')
        ->and($source)->toContain('wire:key="buy-now-shell-');

    $hostPos = strpos($source, 'data-test="buy-now-overlay-host"');
    $deepLinkPos = strpos($source, 'Number(new URLSearchParams(window.location.search)');
    $shellKeyPos = strpos($source, 'wire:key="buy-now-shell-');

    expect($hostPos)->not->toBeFalse()
        ->and($deepLinkPos)->not->toBeFalse()
        ->and($shellKeyPos)->not->toBeFalse()
        ->and($hostPos)->toBeLessThan($deepLinkPos)
        ->and($deepLinkPos)->toBeLessThan($shellKeyPos);
});

it('uses the fixed package chooser for the desktop customer storefront', function (): void {
    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true, 'name' => 'PUBG']);
    $product = Product::factory()->for($package)->create([
        'is_active' => true,
        'name' => '60 UC',
        'amount_mode' => ProductAmountMode::Fixed,
    ]);

    Livewire::actingAs($user)
        ->test('main.buy-now-modal', ['desktopStore' => true])
        ->call('openPackageOverlay', $package->id)
        ->assertSeeHtml('data-test="desktop-fixed-package-picker"')
        ->assertSeeHtml('data-test="package-cart-feedback"')
        ->assertSeeHtml('data-test="package-dialog-close"')
        ->assertSee('60 UC')
        ->assertSeeHtml('data-mobile-single-option')
        ->assertSee(__('main.storefront_order_summary'))
        ->call('openBuyNow', $product->id, true, 1, null)
        ->assertSet('showPackageProducts', false)
        ->assertSet('buyNowProductName', '60 UC');
});

it('shows one chooser for mixed packages while retaining custom amounts and fixed quantities', function (): void {
    PricingRule::create([
        'min_price' => 0,
        'max_price' => 999999.99,
        'wholesale_percentage' => 0,
        'retail_percentage' => 0,
        'priority' => 0,
        'is_active' => true,
    ]);

    $user = User::factory()->create();
    $package = Package::factory()->create(['is_active' => true]);
    $fixed = Product::factory()->for($package)->create([
        'name' => 'Fixed fixture',
        'amount_mode' => ProductAmountMode::Fixed,
        'order' => 1,
        'is_active' => true,
    ]);
    $custom = Product::factory()->for($package)->create([
        'name' => 'Custom fixture',
        'amount_unit_label' => 'coins',
        'amount_mode' => ProductAmountMode::Custom,
        'custom_amount_min' => 1000,
        'custom_amount_max' => 5000,
        'custom_amount_step' => 500,
        'entry_price' => 0.01,
        'order' => 2,
        'is_active' => true,
    ]);

    $component = Livewire::actingAs($user)
        ->test('main.buy-now-modal', ['desktopStore' => true])
        ->call('openPackageOverlay', $package->id)
        ->assertSee('Fixed fixture')
        ->assertSee('Custom fixture')
        ->assertSeeHtml('data-test="desktop-fixed-package-picker"')
        ->assertSeeHtml('id="package-overlay-amount-'.$custom->id.'"')
        ->assertSeeHtml('aria-describedby="package-overlay-quantity-limits-'.$custom->id.'"')
        ->assertSee(__('messages.quantity').' (coins)')
        ->assertDontSeeHtml('data-test="legacy-package-list"')
        ->call('openBuyNow', $custom->id, true, 1, 1500)
        ->assertSet('buyNowRequestedAmount', 1500)
        ->assertSeeHtml('for="buy-now-custom-quantity"')
        ->assertSeeHtml('aria-describedby="buy-now-custom-quantity-limits"')
        ->call('backToPackageProducts')
        ->call('openBuyNow', $fixed->id, true, 3)
        ->assertSet('buyNowQuantity', 3);
});
