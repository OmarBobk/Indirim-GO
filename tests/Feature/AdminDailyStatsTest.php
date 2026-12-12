<?php

use App\Actions\Dashboard\GetAdminDailyStats;
use App\Enums\OrderStatus;
use App\Enums\TopupRequestStatus;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('admin daily stats returns cached kpis and chart series', function () {
    Cache::flush();

    $user = User::factory()->create();
    $wallet = Wallet::forUser($user);

    $order = Order::create([
        'user_id' => $user->id,
        'order_number' => Order::temporaryOrderNumber(),
        'currency' => 'USD',
        'subtotal' => 50,
        'fee' => 0,
        'total' => 50,
        'status' => OrderStatus::Paid,
        'created_at' => now(),
    ]);

    DB::table('wallet_transactions')->insert([
        'wallet_id' => $wallet->id, 'type' => 'purchase', 'direction' => 'debit',
        'status' => 'posted', 'amount' => '50.00', 'reference_type' => Order::class,
        'reference_id' => $order->id, 'created_at' => now(),
    ]);

    $stats = app(GetAdminDailyStats::class)->handle('today');

    expect($stats['range'])->toBe('today')
        ->and($stats['kpis'])->toHaveCount(6)
        ->and(collect($stats['kpis'])->firstWhere('key', 'orders')['value'])->toBe(1)
        ->and((float) collect($stats['kpis'])->firstWhere('key', 'revenue')['value'])->toBe(50.0)
        ->and($stats['chart']['labels'])->not->toBeEmpty()
        ->and($stats['chart']['orders'])->toBeArray();
});

test('net sales follows posted purchases and refund approval dates with the same range for card and chart', function () {
    $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
    $user = User::factory()->create();
    $wallet = Wallet::forUser($user);

    $makeOrder = fn (string $amount, string $paidAt, OrderStatus $status) => Order::create([
        'user_id' => $user->id, 'order_number' => Order::temporaryOrderNumber(),
        'currency' => 'USD', 'subtotal' => $amount, 'fee' => 0, 'total' => $amount,
        'status' => $status, 'created_at' => '2026-12-01 00:00:00', 'paid_at' => $paidAt,
    ]);
    $old = $makeOrder('8.16', '2026-12-02 22:09:37', OrderStatus::Refunded);
    $recent = $makeOrder('100.00', '2026-12-19 22:00:00', OrderStatus::Failed);
    $tx = fn (Order $order, string $type, string $direction, string $amount, array $extra = []) => DB::table('wallet_transactions')->insert($extra + [
        'wallet_id' => $wallet->id, 'type' => $type, 'direction' => $direction, 'amount' => $amount,
        'status' => 'posted', 'reference_type' => Order::class, 'reference_id' => $order->id,
        'created_at' => '2026-12-01 00:00:00',
    ]);

    $tx($old, 'purchase', 'debit', '8.16');
    foreach (range(1, 10) as $i) {
        $tx($old, 'refund', 'credit', '0.82', ['meta' => json_encode(['approved_at' => '2026-12-02T22:13:32+03:00'])]);
    }

    $tx($recent, 'purchase', 'debit', '100.00');
    $tx($recent, 'refund', 'credit', '30.00', [
        'posted_at' => '2026-12-19 23:00:00',
        'meta' => json_encode(['approved_at' => '2026-12-19T21:15:00Z']),
    ]);
    $tx($recent, 'refund', 'credit', '2.50', ['posted_at' => '2026-12-20 01:00:00']);
    $tx($recent, 'refund', 'credit', '15.00', [
        'posted_at' => '2026-12-20 01:00:00',
        'meta' => json_encode(['approved_at' => '2026-12-21T01:00:00+03:00']),
    ]);
    foreach (['pending', 'rejected'] as $status) {
        $tx($recent, 'refund', 'credit', '70.00', ['status' => $status, 'posted_at' => '2026-12-20 02:00:00']);
    }
    $tx($recent, 'topup', 'credit', '50.00', ['posted_at' => '2026-12-20 02:00:00']);
    $tx($recent, 'refund', 'credit', '1.00', ['created_at' => '2026-12-20 02:00:00']);

    $stats = app(GetAdminDailyStats::class);
    $today = $stats->handle('today');
    $week = $stats->handle('7d');
    $month = $stats->handle('this_month');
    $kpi = fn (array $data) => collect($data['kpis'])->firstWhere('key', 'revenue');

    expect($kpi($today)['formatted'])->toBe('−$32.50')
        ->and($today['chart']['revenue'])->toBe([-32.5])
        ->and($kpi($week)['value'])->toBe(67.5)
        ->and($week['chart']['revenue'][5])->toBe(100.0)
        ->and($week['chart']['revenue'][6])->toBe(-32.5)
        ->and($month['chart']['labels'])->toHaveCount(20)
        ->and($month['chart']['revenue'][1])->toBe(-0.04)
        ->and($kpi($month)['value'])->toBe(67.46);
});

test('full admin dashboard shows daily stats panel', function () {
    $permissions = [
        'view_dashboard', 'manage_users', 'view_orders', 'view_fulfillments', 'manage_fulfillments',
    ];
    foreach ($permissions as $permission) {
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $permission]);
    }
    $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin']);
    $role->syncPermissions($permissions);
    $admin = User::factory()->create();
    $admin->assignRole($role);

    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('data-test="admin-daily-stats"', false)
        ->assertSee('data-test="admin-stat-orders"', false)
        ->assertSee(__('messages.admin_stats_title'), false);
});

test('topups page respects statusFilter query string', function () {
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'manage_topups']);
    $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin']);
    $role->givePermissionTo('manage_topups');
    $admin = User::factory()->create();
    $admin->assignRole($role);

    Livewire::actingAs($admin)
        ->withQueryParams(['statusFilter' => TopupRequestStatus::Pending->value])
        ->test('pages::backend.topups.index')
        ->assertSet('statusFilter', TopupRequestStatus::Pending->value);
});

test('orders page respects fulfillmentFilter query string', function () {
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'view_orders']);
    $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin']);
    $role->givePermissionTo('view_orders');
    $admin = User::factory()->create();
    $admin->assignRole($role);

    Livewire::actingAs($admin)
        ->withQueryParams(['fulfillmentFilter' => 'failed'])
        ->test('pages::backend.orders.index')
        ->assertSet('fulfillmentFilter', 'failed');
});

test('payout requests page respects statusFilter query string', function () {
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'manage_settlements']);
    $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin']);
    $role->givePermissionTo('manage_settlements');
    $admin = User::factory()->create();
    $admin->assignRole($role);

    Livewire::actingAs($admin)
        ->withQueryParams(['statusFilter' => 'pending'])
        ->test(\App\Livewire\Admin\PayoutRequestsTable::class)
        ->assertSet('statusFilter', 'pending');
});
