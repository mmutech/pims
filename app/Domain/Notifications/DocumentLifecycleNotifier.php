<?php

namespace App\Domain\Notifications;

use App\Models\User;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * Turns notable document status transitions into in-app notifications.
 *
 * The map lives in config/notifications.php so new document types can be added
 * without touching this class. Approval decisions are excluded from the map
 * where the approval notification already informs the requester.
 */
final class DocumentLifecycleNotifier
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(Model $document, mixed $previousStatus = null, mixed $currentStatus = null): void
    {
        $config = config('notifications.lifecycle.'.$document::class);

        if (! is_array($config)) {
            return;
        }

        $status = $this->statusValue($currentStatus ?? $document->getAttribute('status'));
        $previous = $previousStatus ?? $document->getOriginal('status');

        if ($status === null || $status === $this->statusValue($previous)) {
            return;
        }

        if (! in_array($status, $config['statuses'] ?? [], true)) {
            return;
        }

        $owner = $this->owner($document, $config['owner'] ?? []);

        if ($owner === null) {
            return;
        }

        $label = $config['label'] ?? str($document::class)->afterLast('\\')->headline()->lower()->toString();
        $number = $this->number($document, $config['number'] ?? 'document_number');
        $statusLabel = $this->statusLabel($status, ($config['status_labels'] ?? [])[$status] ?? null);
        $title = ucfirst($label).' '.$statusLabel;
        $message = trim(($number !== null ? $number.' ' : '').'was '.strtolower($statusLabel).'.');

        $this->notifications->send($owner, $title, $message, [
            'category' => NotificationCategory::DOCUMENT,
            'type' => 'document_'.$status,
            'icon' => $config['icon'] ?? 'document-text',
            'url' => $this->url($document, $config),
            'dedupeKey' => 'lifecycle:'.$document::class.':'.$document->getKey().':'.$status,
            'meta' => [
                'document_type' => class_basename($document),
                'document_id' => $document->getKey(),
                'document_number' => $number,
                'status' => $status,
            ],
        ]);
    }

    /**
     * @param  list<string>  $fields
     */
    private function owner(Model $document, array $fields): ?User
    {
        foreach ($fields as $field) {
            $id = $document->getAttribute($field);

            if ($id === null) {
                continue;
            }

            $user = User::query()->find($id);

            if ($user !== null) {
                return $user;
            }
        }

        return null;
    }

    private function number(Model $document, string $field): ?string
    {
        $value = $document->getAttribute($field);

        if (filled($value)) {
            return (string) $value;
        }

        return filled($document->getKey()) ? '#'.$document->getKey() : null;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function url(Model $document, array $config): ?string
    {
        $name = $config['route'] ?? null;

        if ($name === null || ! Route::has($name)) {
            return null;
        }

        return ($config['route_parameter'] ?? true)
            ? route($name, $document->getKey())
            : route($name);
    }

    private function statusValue(mixed $status): ?string
    {
        if ($status instanceof BackedEnum) {
            return (string) $status->value;
        }

        return is_string($status) && $status !== '' ? $status : null;
    }

    private function statusLabel(string $status, ?string $label = null): string
    {
        return $label ?? str($status)->replace('_', ' ')->headline()->toString();
    }
}
