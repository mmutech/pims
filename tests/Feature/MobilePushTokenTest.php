<?php

use App\Models\User;
use App\Models\UserPushToken;

it('registers and updates the current device push token', function () {
    $user = User::factory()->create();

    $login = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $token = $login->json('token');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->postJson('/api/v1/push-tokens', [
            'expo_push_token' => 'ExponentPushToken[device-one]',
            'device_platform' => 'android',
        ])
        ->assertCreated()
        ->assertJsonPath('message', 'Push notifications enabled.');

    $record = UserPushToken::query()->sole();
    expect($record->user_id)->toBe($user->id)
        ->and($record->device_platform)->toBe('android')
        ->and($record->personal_access_token_id)->not->toBeNull();

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->postJson('/api/v1/push-tokens', [
            'expo_push_token' => 'ExponentPushToken[device-one]',
            'device_platform' => 'ios',
        ])
        ->assertCreated();

    expect(UserPushToken::query()->count())->toBe(1)
        ->and(UserPushToken::query()->sole()->device_platform)->toBe('ios');
});

it('unregisters the current device push token', function () {
    $user = User::factory()->create();

    $login = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $token = $login->json('token');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->postJson('/api/v1/push-tokens', [
            'expo_push_token' => 'ExponentPushToken[device-one]',
            'device_platform' => 'android',
        ])
        ->assertCreated();

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->deleteJson('/api/v1/push-tokens', [
            'expo_push_token' => 'ExponentPushToken[device-one]',
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Push notifications disabled.');

    expect(UserPushToken::query()->count())->toBe(0);
});

it('validates expo push tokens', function () {
    $user = User::factory()->create();

    $login = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $this->app['auth']->forgetGuards();
    $this->withToken($login->json('token'))
        ->postJson('/api/v1/push-tokens', [
            'expo_push_token' => 'not-an-expo-token',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('expo_push_token');

    expect(UserPushToken::query()->count())->toBe(0);
});

it('does not unregister a push token owned by another user', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();

    UserPushToken::query()->create([
        'user_id' => $owner->id,
        'expo_push_token' => 'ExponentPushToken[owner-device]',
        'device_platform' => 'android',
        'last_registered_at' => now(),
    ]);

    $login = $this->postJson('/api/v1/login', [
        'email' => $otherUser->email,
        'password' => 'password',
    ])->assertOk();

    $this->app['auth']->forgetGuards();
    $this->withToken($login->json('token'))
        ->deleteJson('/api/v1/push-tokens', [
            'expo_push_token' => 'ExponentPushToken[owner-device]',
        ])
        ->assertOk();

    expect(UserPushToken::query()->sole()->user_id)->toBe($owner->id);
});
