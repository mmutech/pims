<?php

use App\Domain\Administration\Services\SystemSettingService;
use App\Domain\Notifications\NotificationCategory;
use App\Domain\Notifications\NotificationService;
use App\Domain\Notifications\SystemNotification;
use App\Models\User;
use Database\Seeders\SettingsSeeder;

it('writes an in-app notification even when email delivery is disabled', function () {
    $user = User::factory()->create();

    app(NotificationService::class)->send($user, 'Stock received', 'PO/2026/12/00001 was received.', [
        'category' => NotificationCategory::DOCUMENT,
        'type' => 'document_received',
        'icon' => 'document-check',
        'url' => '/purchase-orders/1',
    ]);

    $notification = $user->notifications()->sole();

    expect($notification->data)->toMatchArray([
        'title' => 'Stock received',
        'message' => 'PO/2026/12/00001 was received.',
        'category' => NotificationCategory::DOCUMENT,
        'type' => 'document_received',
        'icon' => 'document-check',
        'url' => '/purchase-orders/1',
    ])->and($notification->read_at)->toBeNull();
});

it('deduplicates notifications that share a dedupe key', function () {
    $user = User::factory()->create();

    $service = app(NotificationService::class);

    $service->send($user, 'Low stock', 'An item is low.', ['dedupeKey' => 'low-stock:1']);
    $service->send($user, 'Low stock', 'An item is low.', ['dedupeKey' => 'low-stock:1']);

    expect($user->notifications()->count())->toBe(1);
});

it('does not deduplicate notifications without a key', function () {
    $user = User::factory()->create();

    $service = app(NotificationService::class);

    $service->send($user, 'Reminder', 'First reminder.');
    $service->send($user, 'Reminder', 'Second reminder.');

    expect($user->notifications()->count())->toBe(2);
});

it('adds the mail channel only when SMTP is configured and enabled', function () {
    $this->seed(SettingsSeeder::class);

    $user = User::factory()->create();
    $notification = new SystemNotification('Hello', 'Body');

    expect($notification->via($user))->toBe(['database']);

    $settings = app(SystemSettingService::class);
    $settings->set('mail.enabled', '1', 'mail', 'boolean');
    $settings->set('mail.host', 'smtp.example.com', 'mail');
    $settings->set('mail.from_address', 'alerts@example.com', 'mail');

    expect($notification->via($user))->toBe(['database', 'mail']);
});

it('keeps an explicitly in-app notification out of the mail channel', function () {
    $this->seed(SettingsSeeder::class);

    $user = User::factory()->create();

    $settings = app(SystemSettingService::class);
    $settings->set('mail.enabled', '1', 'mail', 'boolean');
    $settings->set('mail.host', 'smtp.example.com', 'mail');
    $settings->set('mail.from_address', 'alerts@example.com', 'mail');

    $notification = new SystemNotification('Hello', 'Body', email: false);

    expect($notification->via($user))->toBe(['database']);
});
