<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Add the mail settings rows on existing installations without overwriting
     * any SMTP account an administrator has already configured.
     */
    public function up(): void
    {
        $now = now();

        $settings = [
            ['mail.enabled', '0', 'boolean', 'Send notification emails through the SMTP account below.', false],
            ['mail.host', '', 'string', 'SMTP server hostname, for example smtp.mailprovider.com.', false],
            ['mail.port', '587', 'integer', 'SMTP port. Use 465 for SSL or 587 for TLS.', false],
            ['mail.username', '', 'string', 'SMTP account username.', false],
            ['mail.password', '', 'string', 'SMTP account password. Stored encrypted; leave blank to keep the current value.', true],
            ['mail.encryption', 'tls', 'string', 'Connection encryption: tls, ssl, or none.', false],
            ['mail.from_address', 'no-reply@example.com', 'string', 'Sender address used for notification emails.', false],
            ['mail.from_name', config('app.name', 'PIMS'), 'string', 'Sender name used for notification emails.', false],
        ];

        DB::table('system_settings')->insertOrIgnore(array_map(
            fn (array $setting): array => [
                'group' => 'mail',
                'key' => $setting[0],
                'value' => $setting[1],
                'type' => $setting[2],
                'description' => $setting[3],
                'is_encrypted' => $setting[4],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $settings,
        ));
    }

    public function down(): void
    {
        // Keep administrator-configured SMTP values even if this migration is rolled back.
    }
};
