<?php

use App\Models\User;
use App\Models\UserAuthActivity;
use Laravel\Sanctum\PersonalAccessToken;

it('records mobile login coordinates and revokes token on logout', function () {
    $user = User::factory()->create(['password' => 'password']);

    $login = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
        'latitude' => -1.286389,
        'longitude' => 36.817223,
        'accuracy' => 12.5,
        'client_time' => now()->toISOString(),
        'device_platform' => 'android',
    ])->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']]);

    $token = $login->json('token');

    $this->assertDatabaseHas('user_auth_activities', [
        'user_id' => $user->id,
        'event' => 'login',
        'platform' => 'android',
    ]);

    $activity = UserAuthActivity::query()->where('user_id', $user->id)->where('event', 'login')->firstOrFail();
    expect((float) $activity->latitude)->toBe(-1.286389)
        ->and((float) $activity->longitude)->toBe(36.817223);

    $this->withToken($token)
        ->deleteJson('/api/v1/logout', [
            'latitude' => -1.2864,
            'longitude' => 36.8173,
            'accuracy' => 10,
            'client_time' => now()->toISOString(),
            'device_platform' => 'android',
        ])
        ->assertOk();

    $this->assertDatabaseHas('user_auth_activities', [
        'user_id' => $user->id,
        'event' => 'logout',
        'platform' => 'android',
    ]);

    $this->assertDatabaseMissing('personal_access_tokens', [
        'tokenable_id' => $user->id,
        'name' => 'mobile',
    ]);
});

it('expires mobile token after 30 minutes of inactivity', function () {
    $user = User::factory()->create(['password' => 'password']);

    $login = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $plain = $login->json('token');
    $token = PersonalAccessToken::findToken($plain);
    expect($token)->not->toBeNull();

    $token->forceFill([
        'last_used_at' => now()->subMinutes(31),
        'created_at' => now()->subMinutes(40),
        'expires_at' => now()->subMinutes(1),
    ])->save();

    $this->withToken($plain)
        ->getJson('/api/v1/me')
        ->assertStatus(401)
        ->assertJsonPath('message', 'Your session expired after 30 minutes of inactivity.');

    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
});

it('keeps mobile token active when used within 30 minutes', function () {
    $user = User::factory()->create(['password' => 'password']);

    $login = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $plain = $login->json('token');
    $token = PersonalAccessToken::findToken($plain);
    expect($token)->not->toBeNull();

    $token->forceFill([
        'last_used_at' => now()->subMinutes(5),
        'created_at' => now()->subMinutes(10),
    ])->save();

    $this->withToken($plain)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('id', $user->id);

    $token->refresh();
    expect($token->expires_at)->not->toBeNull();
});
