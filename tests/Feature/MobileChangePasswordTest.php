<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

it('changes the mobile account password and keeps the current token active', function () {
    $user = User::factory()->create(['password' => 'password']);

    $login = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $token = $login->json('token');

    $this->withToken($token)
        ->postJson('/api/v1/change-password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Password changed.');

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue()
        ->and(Hash::check('password', $user->password))->toBeFalse();

    $this->withToken($token)
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('id', $user->id);
});

it('rejects an incorrect current password', function () {
    $user = User::factory()->create(['password' => 'password']);

    $login = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $this->withToken($login->json('token'))
        ->postJson('/api/v1/change-password', [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('current_password');

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

it('validates the new password and its confirmation', function () {
    $user = User::factory()->create(['password' => 'password']);

    $login = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $this->withToken($login->json('token'))
        ->postJson('/api/v1/change-password', [
            'current_password' => 'password',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    expect(Hash::check('password', $user->refresh()->password))->toBeTrue();
});

it('revokes other mobile tokens after changing the password', function () {
    $user = User::factory()->create(['password' => 'password']);

    $login = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $currentToken = $login->json('token');
    $otherToken = $user->createToken('mobile', ['*'], now()->addMinutes(30))->plainTextToken;

    $this->withToken($currentToken)
        ->postJson('/api/v1/change-password', [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])
        ->assertOk();

    $currentRecord = PersonalAccessToken::findToken($currentToken);
    $otherRecord = PersonalAccessToken::findToken($otherToken);

    expect($currentRecord)->not->toBeNull()
        ->and($otherRecord)->toBeNull();
});
