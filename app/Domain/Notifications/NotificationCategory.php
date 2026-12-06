<?php

namespace App\Domain\Notifications;

final class NotificationCategory
{
    public const APPROVAL = 'approval';

    public const USER = 'user';

    public const INVENTORY = 'inventory';

    public const DOCUMENT = 'document';

    public const SYSTEM = 'system';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::APPROVAL => 'Approvals',
            self::USER => 'Account & security',
            self::INVENTORY => 'Inventory',
            self::DOCUMENT => 'Documents',
            self::SYSTEM => 'System',
        ];
    }

    public static function label(?string $category): string
    {
        return self::labels()[$category ?? self::SYSTEM] ?? 'System';
    }

    public static function color(?string $category): string
    {
        return match ($category) {
            self::APPROVAL => 'violet',
            self::USER => 'sky',
            self::INVENTORY => 'amber',
            self::DOCUMENT => 'emerald',
            default => 'zinc',
        };
    }

    public static function icon(?string $category): string
    {
        return match ($category) {
            self::APPROVAL => 'inbox',
            self::USER => 'shield-check',
            self::INVENTORY => 'cube',
            self::DOCUMENT => 'document-text',
            default => 'bell',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return ['' => 'All categories', ...self::labels()];
    }
}
