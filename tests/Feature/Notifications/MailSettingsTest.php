<?php

use App\Domain\Administration\Models\SystemSetting;
use App\Domain\Administration\Services\MailSettings;
use App\Domain\Administration\Services\SystemSettingService;
use App\Livewire\Administration\Settings\Index as SettingsIndex;
use App\Mail\TestMail;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class, SettingsSeeder::class]);
});

it('seeds the SMTP settings administrators can edit', function () {
    $keys = SystemSetting::query()
        ->where('group', 'mail')
        ->pluck('key')
        ->all();

    expect($keys)->toContain('mail.enabled')
        ->toContain('mail.host')
        ->toContain('mail.port')
        ->toContain('mail.username')
        ->toContain('mail.password')
        ->toContain('mail.encryption')
        ->toContain('mail.from_address')
        ->toContain('mail.from_name');
});

it('reports mail as disabled until the host and from address are configured', function () {
    $settings = app(SystemSettingService::class);
    $mail = app(MailSettings::class);

    expect($mail->enabled())->toBeFalse();

    $settings->set('mail.enabled', '1', 'mail', 'boolean');
    expect($mail->enabled())->toBeFalse();

    $settings->set('mail.host', 'smtp.example.com', 'mail');
    $settings->set('mail.from_address', 'alerts@example.com', 'mail');

    expect($mail->enabled())->toBeTrue();
});

it('applies the stored SMTP account to the mail configuration at runtime', function () {
    $settings = app(SystemSettingService::class);
    $settings->set('mail.enabled', '1', 'mail', 'boolean');
    $settings->set('mail.host', 'smtp.example.com', 'mail');
    $settings->set('mail.port', '465', 'mail', 'integer');
    $settings->set('mail.username', 'mailer', 'mail');
    $settings->set('mail.password', 'secret', 'mail', 'string', true);
    $settings->set('mail.encryption', 'ssl', 'mail');
    $settings->set('mail.from_address', 'alerts@example.com', 'mail');
    $settings->set('mail.from_name', 'PIMS Alerts', 'mail');

    app(MailSettings::class)->apply();

    expect(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.example.com')
        ->and(config('mail.mailers.smtp.port'))->toBe(465)
        ->and(config('mail.mailers.smtp.username'))->toBe('mailer')
        ->and(config('mail.mailers.smtp.password'))->toBe('secret')
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtps')
        ->and(config('mail.from.address'))->toBe('alerts@example.com')
        ->and(config('mail.from.name'))->toBe('PIMS Alerts');
});

it('sends a test email through the configured account', function () {
    $settings = app(SystemSettingService::class);
    $settings->set('mail.enabled', '1', 'mail', 'boolean');
    $settings->set('mail.host', 'smtp.example.com', 'mail');
    $settings->set('mail.from_address', 'alerts@example.com', 'mail');

    Mail::fake();

    app(MailSettings::class)->sendTest('operator@example.com');

    Mail::assertSent(TestMail::class, function (TestMail $mail): bool {
        return $mail->hasTo('operator@example.com');
    });
});

it('refuses to send a test email without an SMTP host', function () {
    expect(fn () => app(MailSettings::class)->sendTest('operator@example.com'))
        ->toThrow(RuntimeException::class);
});

it('sends a test email from the settings screen', function () {
    $actor = User::factory()->withRole('System Administrator')->create();

    $settings = app(SystemSettingService::class);
    $settings->set('mail.enabled', '1', 'mail', 'boolean');
    $settings->set('mail.host', 'smtp.example.com', 'mail');
    $settings->set('mail.from_address', 'alerts@example.com', 'mail');

    Mail::fake();

    $this->actingAs($actor);

    Livewire::test(SettingsIndex::class)
        ->set('testRecipient', 'operator@example.com')
        ->call('sendTestEmail')
        ->assertHasNoErrors();

    Mail::assertSent(TestMail::class, function (TestMail $mail): bool {
        return $mail->hasTo('operator@example.com');
    });
});

it('validates the test email recipient', function () {
    $actor = User::factory()->withRole('System Administrator')->create();

    $this->actingAs($actor);

    Livewire::test(SettingsIndex::class)
        ->set('testRecipient', 'not-an-email')
        ->call('sendTestEmail')
        ->assertHasErrors(['testRecipient' => 'email']);
});
