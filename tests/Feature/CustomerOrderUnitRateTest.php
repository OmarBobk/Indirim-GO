<?php

use App\Actions\Orders\GetCustomerOrderDetail;
use App\Enums\OrderItemStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductAmountMode;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Package;
use App\Models\Product;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Support\CustomerOrderDetailPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function orderWithUnitRate(array $overrides = [], string $currency = 'USD'): Order
{
    $user = User::factory()->create(['preferred_currency' => 'TRY']);
    $package = Package::factory()->create();
    $product = Product::factory()->create(['package_id' => $package->id, 'entry_price' => 69]);
    $order = Order::create([
        'user_id' => $user->id,
        'order_number' => Order::temporaryOrderNumber(),
        'currency' => $currency,
        'subtotal' => 1,
        'fee' => 0,
        'total' => 1,
        'status' => OrderStatus::Paid,
    ]);

    OrderItem::create(array_replace([
        'order_id' => $order->id,
        'product_id' => $product->id,
        'package_id' => $package->id,
        'name' => 'Purchased Snapshot',
        'unit_price' => 0,
        'quantity' => 1,
        'amount_mode' => ProductAmountMode::Custom,
        'requested_amount' => 250,
        'amount_unit_label' => 'كوينز',
        'line_total' => 1,
        'status' => OrderItemStatus::Pending,
    ], $overrides));

    return $order;
}

function presentCustomerUnitRate(Order $order): array
{
    $loaded = app(GetCustomerOrderDetail::class)->handle($order, (int) $order->user_id);

    return CustomerOrderDetailPresenter::for($order->user)->present($loaded)['items'][0];
}

test('rendering a paid custom order recovers the rate without changing the order', function () {
    WebsiteSetting::instance()->update(['prices_visible' => true, 'usd_try_rate' => null]);
    $order = orderWithUnitRate();

    $this->actingAs($order->user)
        ->get(route('orders.show', $order->order_number))
        ->assertOk()
        ->assertSee(__('order_details.price_per_coin'))
        ->assertSee('$0.004')
        ->assertSee('$1.00');

    expect($order->fresh()->total)->toBe('1.00')
        ->and($order->items()->firstOrFail()->unit_price)->toBe('0.00');
});

test('the historical USD rate does not use the current TRY rate', function () {
    WebsiteSetting::instance()->update(['prices_visible' => true, 'usd_try_rate' => 50]);
    $item = presentCustomerUnitRate(orderWithUnitRate());

    expect($item['formattedUnitPrice'])->toBe('$0.004')
        ->and($item['formattedLineTotal'])->toContain('50');
});

test('the historical TRY rate retains its currency and does not call crystals coins', function () {
    WebsiteSetting::instance()->update(['prices_visible' => true]);
    $item = presentCustomerUnitRate(orderWithUnitRate(['amount_unit_label' => 'Crystal'], 'TRY'));

    expect($item['formattedUnitPrice'])->toMatch('/(?:0,004|0\.004)/')
        ->and($item['unitPriceLabel'])->toBe(__('messages.unit_price'));
});

test('custom unit rates do not show false zero for tiny rates or invalid quantities', function (?int $units, ?string $expected) {
    WebsiteSetting::instance()->update(['prices_visible' => true]);
    $item = presentCustomerUnitRate(orderWithUnitRate(['requested_amount' => $units]));

    expect($item['formattedUnitPrice'])->toBe($expected);
})->with([
    'under precision limit' => [1000000000, '< $0.00000001'],
    'zero quantity' => [0, null],
    'missing quantity' => [null, null],
]);

test('fixed packs still use their original unit price and label', function () {
    WebsiteSetting::instance()->update(['prices_visible' => true, 'usd_try_rate' => null]);
    $item = presentCustomerUnitRate(orderWithUnitRate([
        'amount_mode' => ProductAmountMode::Fixed,
        'requested_amount' => null,
        'unit_price' => 1,
    ]));

    expect($item['formattedUnitPrice'])->toBe('$1.00')
        ->and($item['unitPriceLabel'])->toBe(__('messages.unit_price'));
});

test('the custom unit rate respects the existing hidden-prices setting', function () {
    WebsiteSetting::instance()->update(['prices_visible' => false]);
    $order = orderWithUnitRate();

    expect(presentCustomerUnitRate($order)['formattedUnitPrice'])->toBeNull();

    $this->actingAs($order->user)
        ->get(route('orders.show', $order->order_number))
        ->assertOk()
        ->assertDontSee('$0.004');
});
