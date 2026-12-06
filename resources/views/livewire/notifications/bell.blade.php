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

<div class="relative" wire:poll.30s>
    <flux:dropdown position="bottom" align="end">
        <button
            type="button"
            class="relative flex size-9 items-center justify-center rounded-lg text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500 dark:text-zinc-400 dark:hover:bg-white/5 dark:hover:text-zinc-100"
            aria-label="Notifications{{ $unreadCount > 0 ? ' ('.$unreadCount.' unread)' : '' }}"
        >
            <flux:icon name="bell" variant="micro" class="size-5" />
            @if ($unreadCount > 0)
                <span class="absolute -top-0.5 -end-0.5 flex min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-semibold leading-4 text-white ring-2 ring-white dark:ring-zinc-900">
                    {{ $unreadCount > 9 ? '9+' : $unreadCount }}
                </span>
            @endif
        </button>

        <flux:menu class="w-[22rem] max-w-[calc(100vw-2rem)] p-0 sm:w-96">
            <div class="flex items-center justify-between gap-2 border-b border-zinc-200/80 px-3 py-2.5 dark:border-zinc-700/80">
                <div>
                    <p class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Notifications</p>
                    <p class="text-[11px] text-zinc-500 dark:text-zinc-400">
                        {{ $unreadCount > 0 ? $unreadCount.' unread' : 'You are all caught up' }}
                    </p>
                </div>
                @if ($unreadCount > 0)
                    <flux:button size="xs" variant="ghost" wire:click="markAllRead">Mark all read</flux:button>
                @endif
            </div>

            <div class="max-h-[22rem] overflow-y-auto">
                @forelse ($notifications as $notification)
                    @php
                        $data = $notification->data;
                        $url = $data['url'] ?? route('notifications.index');
                    @endphp
                    <a
                        href="{{ $url }}"
                        wire:navigate
                        wire:click="markRead('{{ $notification->id }}')"
                        @class([
                            'flex gap-3 border-b border-zinc-100 px-3 py-3 transition last:border-0 hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-white/5',
                            'bg-sky-50/60 dark:bg-sky-500/5' => $notification->read_at === null,
                        ])
                    >
                        <span class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-lg {{ $toneFor($data['category'] ?? null) }}">
                            <flux:icon :name="$data['icon'] ?? 'bell'" variant="micro" class="size-4" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-start gap-2">
                                <span class="line-clamp-1 flex-1 text-sm font-semibold text-zinc-900 dark:text-zinc-100">
                                    {{ $data['title'] ?? 'Notification' }}
                                </span>
                                @if ($notification->read_at === null)
                                    <span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-sky-500" aria-label="Unread"></span>
                                @endif
                            </span>
                            <span class="mt-0.5 line-clamp-2 text-xs leading-5 text-zinc-500 dark:text-zinc-400">
                                {{ $data['message'] ?? '' }}
                            </span>
                            <span class="mt-1 block text-[11px] text-zinc-400 dark:text-zinc-500">
                                {{ $notification->created_at?->diffForHumans() }}
                            </span>
                        </span>
                    </a>
                @empty
                    <div class="px-4 py-10 text-center">
                        <flux:icon name="bell-slash" variant="micro" class="mx-auto size-7 text-zinc-300 dark:text-zinc-600" />
                        <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">No notifications yet.</p>
                    </div>
                @endforelse
            </div>

            <div class="border-t border-zinc-200/80 p-2 dark:border-zinc-700/80">
                <flux:button variant="ghost" size="sm" class="w-full" icon="inbox" :href="route('notifications.index')" wire:navigate>
                    View notification centre
                </flux:button>
            </div>
        </flux:menu>
    </flux:dropdown>
</div>
