<?php

namespace App\Domain\Notifications;

use App\Domain\Notifications\Concerns\UsesConfiguredChannels;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A generic in-app/email notification carrying its own display metadata.
 */
class SystemNotification extends Notification
{
    use UsesConfiguredChannels;

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $title,
        public string $message,
        public string $category = NotificationCategory::SYSTEM,
        public ?string $url = null,
        public string $icon = 'bell',
        public string $type = 'system',
        public array $meta = [],
        public ?string $dedupeKey = null,
        public bool $email = true,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $this->email) {
            return ['database'];
        }

        return array_merge(['database'], $this->mailChannelEnabled() ? ['mail'] : []);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return array_filter([
            'type' => $this->type,
            'title' => $this->title,
            'message' => $this->message,
            'category' => $this->category,
            'url' => $this->url,
            'icon' => $this->icon,
            'dedupe_key' => $this->dedupeKey,
            ...$this->meta,
        ], fn (mixed $value): bool => $value !== null);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title)
            ->line($this->message);

        if ($this->url !== null) {
            $mail->action('View details', $this->url);
        }

        return $mail;
    }
}
