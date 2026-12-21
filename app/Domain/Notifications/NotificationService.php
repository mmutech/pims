<?php

namespace App\Domain\Notifications;

use App\Domain\Administration\Services\MailSettings;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Central delivery point for in-app, email, and mobile push notifications.
 *
 * Database notifications are written synchronously so they are visible in the
 * header bell even when no queue worker is running.
 */
final class NotificationService
{
    public function __construct(
        private readonly MailSettings $mail,
        private readonly PushNotificationService $push,
    ) {}

    /**
     * @return list<string>
     */
    public function channels(): array
    {
        return $this->mail->enabled() ? ['database', 'mail'] : ['database'];
    }

    /**
     * @param  array{
     *     category?: string,
     *     url?: string|null,
     *     icon?: string,
     *     type?: string,
     *     meta?: array<string, mixed>,
     *     dedupeKey?: string|null,
     *     email?: bool
     * }  $options
     */
    public function send(User $user, string $title, string $message, array $options = []): void
    {
        $category = $options['category'] ?? NotificationCategory::SYSTEM;
        $dedupeKey = $options['dedupeKey'] ?? null;

        if ($dedupeKey !== null && $this->alreadySent($user, $dedupeKey)) {
            return;
        }

        $this->deliver($user, new SystemNotification(
            title: $title,
            message: $message,
            category: $category,
            url: $options['url'] ?? null,
            icon: $options['icon'] ?? NotificationCategory::icon($category),
            type: $options['type'] ?? 'system',
            meta: $options['meta'] ?? [],
            dedupeKey: $dedupeKey,
            email: $options['email'] ?? true,
        ));
    }

    /**
     * @param  iterable<User>  $users
     * @param  array<string, mixed>  $options
     */
    public function sendMany(iterable $users, string $title, string $message, array $options = []): void
    {
        foreach ($users as $user) {
            if ($user instanceof User) {
                $this->send($user, $title, $message, $options);
            }
        }
    }

    public function deliver(User $user, Notification $notification): void
    {
        try {
            if ($this->mail->enabled()) {
                $this->mail->apply();
            }

            $user->notify($notification);
            $this->push->send($user, $notification);
        } catch (Throwable $exception) {
            Log::warning('Notification delivery failed.', [
                'user_id' => $user->id,
                'notification' => $notification::class,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    public function alreadySent(User $user, string $dedupeKey): bool
    {
        try {
            if (! Schema::hasTable('notifications')) {
                return false;
            }

            return $user->notifications()
                ->where('data->dedupe_key', $dedupeKey)
                ->exists();
        } catch (Throwable) {
            return false;
        }
    }
}
