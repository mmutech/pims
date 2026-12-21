<?php

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

it('expires web session after 30 minutes of inactivity', function () {
    $user = User::factory()->withRole('Executive')->create();

    $this->actingAs($user)
        ->withSession(['last_activity_at' => now()->subMinutes(31)->timestamp])
        ->get('/dashboard')
        ->assertRedirect('/');

    $this->assertGuest();
});

it('keeps web session active within 30 minutes', function () {
    $user = User::factory()->withRole('Executive')->create();

    $this->actingAs($user)
        ->withSession(['last_activity_at' => now()->subMinutes(5)->timestamp])
        ->get('/dashboard')
        ->assertOk();
});
