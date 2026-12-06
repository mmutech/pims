@use('App\Domain\Notifications\NotificationCategory')

@php
    $toneFor = fn (?string $category): string => match ($category) {
        NotificationCategory::APPROVAL => 'bg-violet-100 text-violet-700 dark:bg-violet-500/15 dark:text-violet-300',
        NotificationCategory::USER => 'bg-sky-100 text-sky-700 dark:bg-sky-500/15 dark:text-sky-300',
        NotificationCategory::INVENTORY => 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300',
        NotificationCategory::DOCUMENT => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300',
        default => 'bg-zinc-100 text-zinc-600 dark:bg-zinc-700/60 dark:text-zinc-300',
    };
@endphp

<div class="space-y-6">
    <x-page-header title="Notifications" description="Approvals, account events, stock alerts, and document updates in one place.">
        <x-slot name="actions">
            @if ($unreadCount > 0)
                <flux:button variant="primary" icon="check-circle" wire:click="markAllRead">
                    Mark all as read
                </flux:button>
            @endif
        </x-slot>
    </x-page-header>

    <x-domain-feedback :message="$feedback" :type="$feedbackType" />

    <flux:card class="p-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                <flux:select wire:model.live="status" aria-label="Filter by read status" class="sm:w-44">
                    <option value="all">All notifications</option>
                    <option value="unread">Unread only</option>
                    <option value="read">Read only</option>
                </flux:select>

                <flux:select wire:model.live="category" aria-label="Filter by category" class="sm:w-56">
                    @foreach ($categories as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </flux:select>
            </div>

            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                {{ $unreadCount }} unread
            </p>
        </div>
    </flux:card>

    <div class="space-y-3">
        @forelse ($notifications as $notification)
            @php
                $data = $notification->data;
                $url = $data['url'] ?? null;
                $isUnread = $notification->read_at === null;
            @endphp

            <article
                wire:key="notification-{{ $notification->id }}"
                @class([
                    'rounded-xl border bg-white p-4 shadow-xs transition dark:bg-zinc-800/60',
                    'border-zinc-200 dark:border-zinc-700' => ! $isUnread,
                    'border-sky-200 ring-1 ring-sky-100 dark:border-sky-500/30 dark:ring-sky-500/10' => $isUnread,
                ])
            >
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
                    <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $toneFor($data['category'] ?? null) }}">
                        <flux:icon :name="$data['icon'] ?? 'bell'" variant="micro" class="size-5" />
                    </span>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                {{ $data['title'] ?? 'Notification' }}
                            </h2>

                            @if ($isUnread)
                                <span class="inline-flex items-center rounded-full bg-sky-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-sky-700 dark:bg-sky-500/15 dark:text-sky-300">
                                    New
                                </span>
                            @endif

                            <flux:badge size="sm" color="zinc">
                                {{ NotificationCategory::label($data['category'] ?? null) }}
                            </flux:badge>
                        </div>

                        <p class="mt-1 text-sm leading-6 text-zinc-600 dark:text-zinc-300">
                            {{ $data['message'] ?? '' }}
                        </p>

                        <p class="mt-1.5 text-xs text-zinc-400 dark:text-zinc-500">
                            {{ $notification->created_at?->format('j M Y, H:i') }}
                            <span aria-hidden="true">·</span>
                            {{ $notification->created_at?->diffForHumans() }}
                        </p>
                    </div>

                    <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                        @if ($url)
                            <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" wire:click="open('{{ $notification->id }}')">
                                Open
                            </flux:button>
                        @endif

                        @if ($isUnread)
                            <flux:button size="sm" variant="ghost" icon="envelope-open" wire:click="markRead('{{ $notification->id }}')">
                                Mark read
                            </flux:button>
                        @else
                            <flux:button size="sm" variant="ghost" icon="envelope" wire:click="markUnread('{{ $notification->id }}')">
                                Mark unread
                            </flux:button>
                        @endif

                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="trash"
                            aria-label="Delete notification"
                            wire:click="delete('{{ $notification->id }}')"
                            data-confirm="Delete this notification?"
                            data-confirm-heading="Delete notification"
                            data-confirm-label="Delete"
                            data-confirm-tone="danger"
                        />
                    </div>
                </div>
            </article>
        @empty
            <flux:card class="py-14 text-center">
                <flux:icon name="bell-slash" variant="micro" class="mx-auto size-8 text-zinc-300 dark:text-zinc-600" />
                <flux:heading class="mt-3">No notifications here</flux:heading>
                <flux:subheading>
                    {{ $status === 'unread' ? 'You have read everything in this view.' : 'Notifications will appear here as work moves through the system.' }}
                </flux:subheading>
            </flux:card>
        @endforelse
    </div>

    @if ($notifications->hasPages())
        <flux:card>
            <flux:pagination :paginator="$notifications" />
        </flux:card>
    @endif
</div>
