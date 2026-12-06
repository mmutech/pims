<?php

use App\Domain\Notifications\NotificationCategory;
use App\Domain\Notifications\NotificationService;
use App\Livewire\Notifications\Bell;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

function sendBellNotification(User $user, string $title, string $category = NotificationCategory::SYSTEM): void
{
    app(NotificationService::class)->send($user, $title, 'Message for '.$title, [
        'category' => $category,
    ]);
}

it('shows the unread badge and latest notifications in the header bell', function () {
    $user = User::factory()->create();
    sendBellNotification($user, 'First alert');
    sendBellNotification($user, 'Second alert');

    $this->actingAs($user);

    Livewire::test(Bell::class)
        ->assertSee('First alert')
        ->assertSee('Second alert')
        ->assertSee('2 unread')
        ->assertSeeHtml('aria-label="Notifications (2 unread)"');
});

it('marks one notification read from the bell and refreshes the inbox', function () {
    $user = User::factory()->create();
    sendBellNotification($user, 'Read me');

    $notification = $user->notifications()->sole();

    $this->actingAs($user);

    Livewire::test(Bell::class)
        ->call('markRead', $notification->id)
        ->assertDispatched('notifications-updated')
        ->assertDontSee('1 unread');

    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('marks every unread notification as read from the bell', function () {
    $user = User::factory()->create();
    sendBellNotification($user, 'First');
    sendBellNotification($user, 'Second');

    $this->actingAs($user);

    Livewire::test(Bell::class)
        ->call('markAllRead')
        ->assertDispatched('notifications-updated')
        ->assertSee('You are all caught up');

    expect($user->fresh()->unreadNotifications()->count())->toBe(0);
});

it('never marks another user notifications as read from the bell', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    sendBellNotification($other, 'Theirs');

    $notification = $other->notifications()->sole();

    $this->actingAs($user);

    Livewire::test(Bell::class)->call('markRead', $notification->id);

    expect($notification->fresh()->read_at)->toBeNull();
});
