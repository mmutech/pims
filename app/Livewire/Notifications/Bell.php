<?php

namespace App\Livewire\Notifications;

use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Livewire\Component;

class Bell extends Component
{
    #[On('notifications-updated')]
    public function refreshNotifications(): void
    {
        // Re-render so the bell stays in sync with the full inbox.
    }

    public function markRead(string $id): void
    {
        $notification = auth()->user()->notifications()->whereKey($id)->first();

        $notification?->markAsRead();

        $this->dispatch('notifications-updated');
    }

    public function markAllRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        $this->dispatch('notifications-updated');
    }

    public function render()
    {
        $user = auth()->user();

        if ($user === null) {
            return view('livewire.notifications.bell', [
                'notifications' => new Collection,
                'unreadCount' => 0,
            ]);
        }

        return view('livewire.notifications.bell', [
            'notifications' => $user->notifications()->latest()->limit(8)->get(),
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }
}
