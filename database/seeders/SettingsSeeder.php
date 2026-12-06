<?php

namespace Database\Seeders;

use App\Domain\Administration\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            [
                'group' => 'general',
                'key' => 'company.name',
                'value' => 'Demo Electricity Distribution Company',
                'type' => 'string',
                'description' => 'Legal company name used on documents and reports.',
            ],
            [
                'group' => 'general',
                'key' => 'company.code',
                'value' => 'DISCO',
                'type' => 'string',
                'description' => 'Short company code used in generated document numbers.',
            ],
            [
                'group' => 'inventory',
                'key' => 'inventory.allow_negative_stock',
                'value' => '0',
                'type' => 'boolean',
                'description' => 'Negative stock is never permitted in Phase 1.',
            ],
            [
                'group' => 'inventory',
                'key' => 'inventory.default_valuation_method',
                'value' => 'weighted_average',
                'type' => 'string',
                'description' => 'Default valuation method for newly created items.',
            ],
            [
                'group' => 'inventory',
                'key' => 'inventory.low_stock_notification',
                'value' => '1',
                'type' => 'boolean',
                'description' => 'Notify warehouse managers when stock falls below reorder level.',
            ],
            [
                'group' => 'security',
                'key' => 'security.prevent_self_approval',
                'value' => '1',
                'type' => 'boolean',
                'description' => 'Prevent a user from approving a record they created.',
            ],
            [
                'group' => 'security',
                'key' => 'security.session_timeout_minutes',
                'value' => '30',
                'type' => 'integer',
                'description' => 'Idle session timeout in minutes.',
            ],
            [
                'group' => 'documents',
                'key' => 'documents.reset_yearly',
                'value' => '1',
                'type' => 'boolean',
                'description' => 'Document sequences reset each calendar year.',
            ],
            [
                'group' => 'mail',
                'key' => 'mail.enabled',
                'value' => '0',
                'type' => 'boolean',
                'description' => 'Send notification emails through the SMTP account below.',
            ],
            [
                'group' => 'mail',
                'key' => 'mail.host',
                'value' => '',
                'type' => 'string',
                'description' => 'SMTP server hostname, for example smtp.mailprovider.com.',
            ],
            [
                'group' => 'mail',
                'key' => 'mail.port',
                'value' => '587',
                'type' => 'integer',
                'description' => 'SMTP port. Use 465 for SSL or 587 for TLS.',
            ],
            [
                'group' => 'mail',
                'key' => 'mail.username',
                'value' => '',
                'type' => 'string',
                'description' => 'SMTP account username.',
            ],
            [
                'group' => 'mail',
                'key' => 'mail.password',
                'value' => '',
                'type' => 'string',
                'is_encrypted' => true,
                'description' => 'SMTP account password. Stored encrypted; leave blank to keep the current value.',
            ],
            [
                'group' => 'mail',
                'key' => 'mail.encryption',
                'value' => 'tls',
                'type' => 'string',
                'description' => 'Connection encryption: tls, ssl, or none.',
            ],
            [
                'group' => 'mail',
                'key' => 'mail.from_address',
                'value' => 'no-reply@example.com',
                'type' => 'string',
                'description' => 'Sender address used for notification emails.',
            ],
            [
                'group' => 'mail',
                'key' => 'mail.from_name',
                'value' => config('app.name', 'PIMS'),
                'type' => 'string',
                'description' => 'Sender name used for notification emails.',
            ],
        ];

        foreach ($settings as $setting) {
            $encrypted = (bool) ($setting['is_encrypted'] ?? false);
            unset($setting['is_encrypted']);

            SystemSetting::updateOrCreate(
                ['key' => $setting['key']],
                [...$setting, 'is_encrypted' => $encrypted],
            );
        }
    }
}
