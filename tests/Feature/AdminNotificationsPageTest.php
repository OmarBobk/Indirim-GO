<?php

use App\Models\Fulfillment;
use App\Models\User;
use App\Notifications\FulfillmentCreatedNotification;
use App\Notifications\FulfillmentProcessFailedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $role = Role::firstOrCreate(['name' => 'admin']);
    $role->givePermissionTo(Permission::firstOrCreate(['name' => 'view_dashboard']));

    $this->admin = User::factory()->create();
    $this->admin->assignRole($role);
});

test('mark all as read clears unread notifications for the admin', function (): void {
    $this->admin->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\TopupRequestedNotification',
        'data' => ['title' => 'One', 'message' => 'M1'],
    ]);
    $this->admin->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\TopupRequestedNotification',
        'data' => ['title' => 'Two', 'message' => 'M2'],
    ]);

    expect($this->admin->unreadNotifications()->count())->toBe(2);

    Livewire::actingAs($this->admin)
        ->test('pages::backend.notifications.index')
        ->call('markAllAsRead');

    expect($this->admin->unreadNotifications()->count())->toBe(0)
        ->and($this->admin->notifications()->whereNotNull('read_at')->count())->toBe(2);
});

test('admin notifications page shows mark all as read when unread exist', function (): void {
    $this->admin->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => 'App\\Notifications\\TopupRequestedNotification',
        'data' => ['title' => 'One', 'message' => 'M1'],
    ]);

    Livewire::actingAs($this->admin)
        ->test('pages::backend.notifications.index')
        ->assertSee(__('messages.mark_all_read'), false);
});

test('admin can open the notifications admin route', function (): void {
    $this->actingAs($this->admin)
        ->get(route('admin.notifications.index'))
        ->assertSuccessful()
        ->assertSeeLivewire('pages::backend.notifications.index');
});

test('stored operational notifications link to their exact fulfillment', function (string $type): void {
    $this->admin->notifications()->create([
        'id' => (string) Str::uuid(),
        'type' => $type,
        'data' => [
            'title' => 'Fulfillment update',
            'message' => 'The legacy URL only opens the list.',
            'source_type' => Fulfillment::class,
            'source_id' => 410,
            'url' => route('fulfillments'),
        ],
    ]);

    Livewire::actingAs($this->admin)
        ->test('pages::backend.notifications.index')
        ->assertSeeHtml('href="'.route('fulfillments', ['fulfillment' => 410]).'"');
})->with([FulfillmentCreatedNotification::class, FulfillmentProcessFailedNotification::class]);

test('new operational notifications carry the fulfillment in the web and push link', function (): void {
    $fulfillment = new Fulfillment;
    $fulfillment->forceFill(['id' => 410, 'order_id' => 342]);

    foreach ([
        FulfillmentCreatedNotification::fromFulfillment($fulfillment),
        FulfillmentProcessFailedNotification::fromFulfillment($fulfillment, 'Unavailable'),
    ] as $notification) {
        expect($notification->toArray($this->admin)['url'])->toBe(route('fulfillments', ['fulfillment' => 410]))
            ->and($notification->toFcm($this->admin)['url'])->toBe(route('fulfillments', ['fulfillment' => 410], false));
    }
});
