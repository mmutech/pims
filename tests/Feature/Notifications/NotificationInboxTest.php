<?php

use App\Domain\Notifications\NotificationCategory;
use App\Domain\Notifications\NotificationService;
use App\Livewire\Notifications\Index as NotificationsIndex;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

function sendInboxNotification(User $user, string $title, string $category = NotificationCategory::SYSTEM, ?string $url = null): void
{
    app(NotificationService::class)->send($user, $title, 'Message for '.$title, [
        'category' => $category,
        'url' => $url,
    ]);
}

it('renders the notification inbox for the signed in user', function () {
    $user = User::factory()->create();
    sendInboxNotification($user, 'Welcome aboard');

    $this->actingAs($user)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertSee('Notifications')
        ->assertSee('Welcome aboard');
});

it('marks a single notification read and unread', function () {
    $user = User::factory()->create();
    sendInboxNotification($user, 'A notification');

    $notification = $user->notifications()->sole();

    $this->actingAs($user);

    Livewire::test(NotificationsIndex::class)
        ->call('markRead', $notification->id)
        ->assertDispatched('notifications-updated');

    expect($notification->fresh()->read_at)->not->toBeNull();

    Livewire::test(NotificationsIndex::class)
        ->call('markUnread', $notification->id);

    expect($notification->fresh()->read_at)->toBeNull();
});

it('marks every notification as read', function () {
    $user = User::factory()->create();
    sendInboxNotification($user, 'First');
    sendInboxNotification($user, 'Second');

    $this->actingAs($user);

    Livewire::test(NotificationsIndex::class)
        ->call('markAllRead')
        ->assertDispatched('notifications-updated');

    expect($user->fresh()->unreadNotifications()->count())->toBe(0);
});

it('deletes only the current user notifications', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    sendInboxNotification($user, 'Mine');
    sendInboxNotification($other, 'Theirs');

    $mine = $user->notifications()->sole();
    $theirs = $other->notifications()->sole();

    $this->actingAs($user);

    Livewire::test(NotificationsIndex::class)
        ->call('delete', $theirs->id)
        ->assertNotDispatched('notifications-updated');

    expect($theirs->fresh())->not->toBeNull();

    Livewire::test(NotificationsIndex::class)
        ->call('delete', $mine->id)
        ->assertDispatched('notifications-updated');

    expect($mine->fresh())->toBeNull();
});

it('filters notifications by read status and category', function () {
    $user = User::factory()->create();

    sendInboxNotification($user, 'Unread document', NotificationCategory::DOCUMENT);
    sendInboxNotification($user, 'Read stock alert', NotificationCategory::INVENTORY);

    $user->notifications()
        ->where('data->title', 'Read stock alert')
        ->sole()
        ->markAsRead();

    $this->actingAs($user);

    Livewire::test(NotificationsIndex::class)
        ->set('status', 'unread')
        ->assertSee('Unread document')
        ->assertDontSee('Read stock alert');

    Livewire::test(NotificationsIndex::class)
        ->set('category', NotificationCategory::DOCUMENT)
        ->assertSee('Unread document')
        ->assertDontSee('Read stock alert');
});

it('marks a notification read and redirects when opened', function () {
    $user = User::factory()->create();
    sendInboxNotification($user, 'Open me', NotificationCategory::APPROVAL, '/approvals/42');

    $notification = $user->notifications()->sole();

    $this->actingAs($user);

    Livewire::test(NotificationsIndex::class)
        ->call('open', $notification->id)
        ->assertRedirect('/approvals/42');

    expect($notification->fresh()->read_at)->not->toBeNull();
});
