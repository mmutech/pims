<?php

namespace App\Domain\Administration\Services;

use App\Mail\TestMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Applies the administrator-configured SMTP account at runtime.
 *
 * The settings screen stores mail.* rows in system_settings. Values are read
 * on demand so a change takes effect on the next request without a redeploy.
 */
final class MailSettings
{
    public function __construct(private readonly SystemSettingService $settings) {}

    public function enabled(): bool
    {
        return $this->boolean('mail.enabled')
            && filled($this->get('mail.host'))
            && filled($this->get('mail.from_address'));
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return [
            'enabled' => $this->boolean('mail.enabled'),
            'host' => $this->get('mail.host'),
            'port' => (int) ($this->get('mail.port') ?: 587),
            'username' => $this->get('mail.username'),
            'encryption' => $this->get('mail.encryption') ?: 'tls',
            'from_address' => $this->get('mail.from_address'),
            'from_name' => $this->get('mail.from_name'),
        ];
    }

    /**
     * Push the stored SMTP account into the mail manager configuration.
     */
    public function apply(): void
    {
        $host = $this->get('mail.host');

        if (blank($host)) {
            return;
        }

        $encryption = strtolower((string) ($this->get('mail.encryption') ?: 'tls'));
        $port = (int) ($this->get('mail.port') ?: ($encryption === 'ssl' ? 465 : 587));
        $fromAddress = $this->get('mail.from_address') ?: config('mail.from.address');
        $fromName = $this->get('mail.from_name') ?: config('mail.from.name');

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.port' => $port,
            'mail.mailers.smtp.username' => $this->get('mail.username') ?: null,
            'mail.mailers.smtp.password' => $this->get('mail.password') ?: null,
            // Laravel 12 uses the Symfony scheme; port 465 implies implicit TLS.
            'mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'mail.from.address' => $fromAddress,
            'mail.from.name' => $fromName,
        ]);
    }

    public function sendTest(string $recipient): void
    {
        $host = $this->get('mail.host');
        $from = $this->get('mail.from_address') ?: config('mail.from.address');

        if (blank($host) || blank($from)) {
            throw new RuntimeException('Configure and save the SMTP host and from address before sending a test email.');
        }

        $this->apply();

        Mail::to($recipient)->send(new TestMail(config('app.name')));
    }

    private function boolean(string $key): bool
    {
        return filter_var($this->get($key, '0'), FILTER_VALIDATE_BOOLEAN);
    }

    private function get(string $key, mixed $default = null): mixed
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return $default;
            }

            return $this->settings->get($key, $default);
        } catch (Throwable) {
            return $default;
        }
    }
}
