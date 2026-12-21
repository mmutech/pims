<?php

namespace App\Domain\Notifications;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Forwards in-app notifications to the mobile devices registered for a user.
 *
 * Delivery is best-effort: push failures are logged and never prevent the
 * database or mail notification from being recorded.
 */
final class PushNotificationService
{
    private const CHUNK_SIZE = 100;

    public function send(User $user, Notification $notification): void
    {
        if (! config('push-notifications.enabled')) {
            return;
        }

        if (! Schema::hasTable('user_push_tokens')) {
            return;
        }

        $tokens = $user->pushTokens()
            ->pluck('expo_push_token')
            ->filter(fn (mixed $token): bool => is_string($token) && $token !== '')
            ->all();

        if ($tokens === []) {
            return;
        }

        $message = $this->messageFor($user, $notification);
        if ($message === null) {
            return;
        }

        $headers = [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];

        $accessToken = config('push-notifications.access_token');
        if (is_string($accessToken) && $accessToken !== '') {
            $headers['Authorization'] = 'Bearer '.$accessToken;
        }

        $request = Http::withHeaders($headers)
            ->timeout((int) config('push-notifications.timeout', 10));

        foreach (array_chunk($tokens, self::CHUNK_SIZE) as $chunk) {
            $messages = array_map(
                fn (string $token): array => array_merge(['to' => $token], $message),
                $chunk,
            );

            try {
                $response = $request->post(
                    (string) config('push-notifications.endpoint'),
                    $messages,
                );

                if ($response->failed()) {
                    Log::warning('Expo push request failed.', [
                        'user_id' => $user->id,
                        'status' => $response->status(),
                    ]);
                }
            } catch (Throwable $exception) {
                Log::warning('Expo push request could not be sent.', [
                    'user_id' => $user->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function messageFor(User $user, Notification $notification): ?array
    {
        $payload = [];
        if (method_exists($notification, 'toArray')) {
            $resolved = $notification->toArray($user);
            if (is_array($resolved)) {
                $payload = $resolved;
            }
        }

        $title = $this->stringValue($payload['title'] ?? null)
            ?? (property_exists($notification, 'title')
                ? $this->stringValue($notification->title)
                : null)
            ?? (string) config('app.name', 'PIMS');

        $body = $this->stringValue($payload['message'] ?? null)
            ?? (property_exists($notification, 'message')
                ? $this->stringValue($notification->message)
                : null);

        if ($body === null) {
            return null;
        }

        $data = array_filter([
            'type' => $this->stringValue($payload['type'] ?? null),
            'category' => $this->stringValue($payload['category'] ?? null),
            'target' => $this->mobileTarget($payload),
        ], fn (mixed $value): bool => $value !== null);

        return [
            'title' => $title,
            'body' => $body,
            'sound' => 'default',
            'data' => $data,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function mobileTarget(array $payload): ?string
    {
        $approvalId = $payload['approval_request_id'] ?? null;
        if (is_numeric($approvalId) && (int) $approvalId > 0) {
            return '/approvals/'.(int) $approvalId;
        }

        $url = $payload['url'] ?? null;
        if (! is_string($url)) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path)) {
            return null;
        }

        if (preg_match('#^/?approvals/(\d+)$#', $path, $matches) === 1) {
            return '/approvals/'.$matches[1];
        }

        return null;
    }

    private function stringValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
