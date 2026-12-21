<?php

use App\Domain\Notifications\NotificationCategory;
use App\Domain\Notifications\NotificationService;
use App\Models\User;
use App\Models\UserPushToken;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

function registerPushTokenFor(User $user, string $token): UserPushToken
{
    return UserPushToken::query()->create([
        'user_id' => $user->id,
        'expo_push_token' => $token,
        'device_platform' => 'android',
        'last_registered_at' => now(),
    ]);
}

it('sends a push notification to registered mobile devices', function () {
    Http::fake([
        'exp.host/*' => Http::response(['data' => [['status' => 'ok', 'id' => 'ticket-1']]]),
    ]);

    $user = User::factory()->create();
    registerPushTokenFor($user, 'ExponentPushToken[device-one]');

    app(NotificationService::class)->send($user, 'Approval required', 'A document needs your approval.', [
        'category' => NotificationCategory::APPROVAL,
        'type' => 'approval_assigned',
        'url' => 'https://pims.test/approvals/42',
    ]);

    Http::assertSentCount(1);
    Http::assertSent(function (ClientRequest $request): bool {
        $messages = $request->data();

        return $request->url() === config('push-notifications.endpoint')
            && $messages[0]['to'] === 'ExponentPushToken[device-one]'
            && $messages[0]['title'] === 'Approval required'
            && $messages[0]['body'] === 'A document needs your approval.'
            && $messages[0]['data']['target'] === '/approvals/42'
            && $messages[0]['data']['type'] === 'approval_assigned';
    });

    expect($user->notifications()->count())->toBe(1);
});

it('does not call expo when a user has no registered devices', function () {
    Http::fake();

    $user = User::factory()->create();

    app(NotificationService::class)->send($user, 'Reminder', 'Nothing to send.');

    Http::assertNothingSent();
});

it('does not call expo when push notifications are disabled', function () {
    config()->set('push-notifications.enabled', false);
    Http::fake();

    $user = User::factory()->create();
    registerPushTokenFor($user, 'ExponentPushToken[device-one]');

    app(NotificationService::class)->send($user, 'Reminder', 'Push is disabled.');

    Http::assertNothingSent();
});

it('keeps the in-app notification when expo rejects the push request', function () {
    Http::fake([
        'exp.host/*' => Http::response(['errors' => ['invalid payload']], 400),
    ]);

    $user = User::factory()->create();
    registerPushTokenFor($user, 'ExponentPushToken[device-one]');

    app(NotificationService::class)->send($user, 'Reminder', 'Push failed but this should persist.');

    expect($user->notifications()->count())->toBe(1);

    Http::assertSentCount(1);
});

it('sends large device lists in expo sized chunks', function () {
    Http::fake([
        'exp.host/*' => Http::response(['data' => []]),
    ]);

    $user = User::factory()->create();
    for ($index = 0; $index < 105; $index++) {
        registerPushTokenFor($user, "ExponentPushToken[device-{$index}]");
    }

    app(NotificationService::class)->send($user, 'Reminder', 'Bulk delivery.');

    Http::assertSentCount(2);
    Http::assertSent(function (ClientRequest $request): bool {
        return count($request->data()) <= 100;
    });
});
