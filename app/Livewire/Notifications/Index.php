<?php

namespace App\Livewire\Notifications;

use App\Domain\Notifications\NotificationCategory;
use App\Livewire\Concerns\HandlesDomainActions;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Notifications')]
class Index extends Component
{
    use HandlesDomainActions, WithPagination;

    public string $status = 'all';

    public string $category = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'category'], true)) {
            $this->resetPage();
        }
    }

    #[On('notifications-updated')]
    public function refreshNotifications(): void
    {
        // Re-render so the inbox and the header bell stay in sync.
    }

    public function markRead(string $id): void
    {
        $this->notification($id)?->markAsRead();

        $this->dispatch('notifications-updated');
    }

    public function markUnread(string $id): void
    {
        $this->notification($id)?->update(['read_at' => null]);

        $this->dispatch('notifications-updated');
    }

    public function markAllRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        $this->dispatch('notifications-updated');

        $this->success('All notifications marked as read.');
    }

    public function delete(string $id): void
    {
        $notification = $this->notification($id);

        if ($notification === null) {
            return;
        }

        $notification->delete();

        $this->dispatch('notifications-updated');

        $this->success('Notification deleted.');
    }

    public function open(string $id): mixed
    {
        $notification = $this->notification($id);

        if ($notification === null) {
            return null;
        }

        $notification->markAsRead();

        $this->dispatch('notifications-updated');

        $url = data_get($notification->data, 'url');

        return filled($url) ? redirect()->to($url) : null;
    }

    public function render()
    {
        $user = auth()->user();

        $query = $user->notifications()->latest();

        if ($this->status === 'unread') {
            $query->whereNull('read_at');
        } elseif ($this->status === 'read') {
            $query->whereNotNull('read_at');
        }

        if ($this->category !== '') {
            $query->where('data->category', $this->category);
        }

        return view('livewire.notifications.index', [
            'notifications' => $query->paginate(15),
            'unreadCount' => $user->unreadNotifications()->count(),
            'categories' => NotificationCategory::options(),
        ]);
    }

    private function notification(string $id): mixed
    {
        return auth()->user()->notifications()->whereKey($id)->first();
    }
}
