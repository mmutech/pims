<x-app-layout>
    @php
        $user = auth()->user();

        $initials = str($user->name)
            ->explode(' ')
            ->filter()
            ->map(fn ($part) => str($part)->substr(0, 1))
            ->take(2)
            ->implode('');

        $roleNames = $user->getRoleNames();
        $warehouseScope = $user->hasGlobalAccess()
            ? 'All warehouses'
            : (count($user->activeWarehouseIds()) ?: 0).' assigned';

        $details = [
            ['label' => 'Employee number', 'value' => $user->employee_number, 'icon' => 'identification'],
            ['label' => 'Job title', 'value' => $user->job_title, 'icon' => 'briefcase'],
            ['label' => 'Department', 'value' => $user->department?->name, 'icon' => 'building-office'],
            ['label' => 'Cost centre', 'value' => $user->costCenter?->name, 'icon' => 'calculator'],
            ['label' => 'Phone', 'value' => $user->phone, 'icon' => 'phone'],
            ['label' => 'Member since', 'value' => $user->created_at?->format('d M Y'), 'icon' => 'calendar-days'],
            ['label' => 'Last login', 'value' => $user->last_login_at?->diffForHumans() ?? 'Never', 'icon' => 'clock'],
        ];
    @endphp

    <div class="space-y-6">
        <x-page-header title="My profile" description="Manage your personal information and account security.">
            <x-slot name="actions">
                <flux:button variant="ghost" icon="arrow-left" :href="route('dashboard')" wire:navigate>Back to dashboard</flux:button>
            </x-slot>
        </x-page-header>

        <section class="overflow-hidden rounded-2xl border border-zinc-200/80 bg-white shadow-xs dark:border-white/10 dark:bg-zinc-900">
            <div class="flex flex-col gap-5 p-5 sm:p-6 md:flex-row md:items-center md:justify-between">
                <div class="flex min-w-0 items-center gap-4">
                    <span class="grid size-16 shrink-0 place-items-center rounded-2xl bg-navy-900 text-xl font-semibold tracking-wide text-white shadow-sm ring-4 ring-navy-50 dark:ring-navy-400/10">
                        {{ $initials }}
                    </span>

                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="truncate text-xl font-semibold tracking-tight text-zinc-950 dark:text-white">{{ $user->name }}</h1>
                            <span @class([
                                'inline-flex items-center gap-1.5 rounded-full px-2 py-1 text-[11px] font-semibold ring-1',
                                'bg-emerald-50 text-emerald-700 ring-emerald-200/80 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-300/20' => $user->isActive(),
                                'bg-amber-50 text-amber-700 ring-amber-200/80 dark:bg-amber-400/10 dark:text-amber-300 dark:ring-amber-300/20' => ! $user->isActive(),
                            ])>
                                <span @class([
                                    'size-1.5 rounded-full',
                                    'bg-emerald-500' => $user->isActive(),
                                    'bg-amber-500' => ! $user->isActive(),
                                ])></span>
                                {{ $user->status?->label() ?? 'Unknown' }}
                            </span>
                        </div>
                        <p class="mt-1 truncate text-sm text-zinc-500 dark:text-zinc-300">{{ $user->job_title ?? 'Team member' }}</p>
                        <p class="mt-0.5 truncate text-sm font-medium text-zinc-700 dark:text-zinc-200">{{ $user->email }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2 md:justify-end">
                    @forelse ($roleNames as $role)
                        <span class="inline-flex items-center rounded-lg bg-navy-50 px-3 py-2 text-xs font-semibold text-navy-700 ring-1 ring-navy-100 dark:bg-navy-400/10 dark:text-navy-200 dark:ring-navy-300/15">{{ $role }}</span>
                    @empty
                        <span class="inline-flex items-center rounded-lg bg-zinc-50 px-3 py-2 text-xs font-semibold text-zinc-500 ring-1 ring-zinc-200 dark:bg-white/5 dark:text-zinc-300 dark:ring-white/10">No role assigned</span>
                    @endforelse
                </div>
            </div>

            <div class="grid border-t border-zinc-100 sm:grid-cols-3 dark:border-white/10">
                <div class="flex items-center gap-3 px-5 py-4 sm:border-e sm:border-zinc-100 dark:sm:border-white/10">
                    <span class="grid size-9 place-items-center rounded-lg bg-navy-50 text-navy-700 dark:bg-navy-400/10 dark:text-navy-200">
                        <flux:icon name="building-storefront" variant="micro" class="size-4" />
                    </span>
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-400">Warehouse access</p>
                        <p class="mt-0.5 text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ $warehouseScope }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-3 border-t border-zinc-100 px-5 py-4 sm:border-t-0 sm:border-e dark:border-white/10">
                    <span class="grid size-9 place-items-center rounded-lg bg-navy-50 text-navy-700 dark:bg-navy-400/10 dark:text-navy-200">
                        <flux:icon name="user-group" variant="micro" class="size-4" />
                    </span>
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-400">Account roles</p>
                        <p class="mt-0.5 text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ $roleNames->count() }} {{ Str::plural('role', $roleNames->count()) }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-3 border-t border-zinc-100 px-5 py-4 sm:border-t-0 dark:border-white/10">
                    <span @class([
                        'grid size-9 place-items-center rounded-lg',
                        'bg-emerald-50 text-emerald-600 dark:bg-emerald-400/10 dark:text-emerald-300' => $user->hasVerifiedEmail(),
                        'bg-amber-50 text-amber-600 dark:bg-amber-400/10 dark:text-amber-300' => ! $user->hasVerifiedEmail(),
                    ])>
                        <flux:icon :name="$user->hasVerifiedEmail() ? 'check' : 'exclamation-triangle'" variant="micro" class="size-4" />
                    </span>
                    <div>
                        <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-400">Email verification</p>
                        <p class="mt-0.5 text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ $user->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</p>
                    </div>
                </div>
            </div>
        </section>

        <div class="grid items-start gap-6 lg:grid-cols-12">
            <div class="space-y-6 lg:col-span-8">
                <flux:card>
                    <livewire:profile.update-profile-information-form />
                </flux:card>

                <flux:card>
                    <livewire:profile.update-password-form />
                </flux:card>
            </div>

            <aside class="space-y-6 lg:col-span-4">
                <flux:card>
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <flux:heading>Account details</flux:heading>
                            <flux:subheading>Your record in the organization directory.</flux:subheading>
                        </div>
                        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-navy-50 text-navy-700 ring-1 ring-navy-100 dark:bg-navy-400/10 dark:text-navy-200 dark:ring-navy-300/15">
                            <flux:icon name="identification" variant="outline" class="size-4" />
                        </span>
                    </div>

                    <dl class="mt-4 divide-y divide-zinc-100 text-sm dark:divide-white/10">
                        @foreach ($details as $detail)
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="flex min-w-0 items-center gap-2 text-zinc-500 dark:text-zinc-300">
                                    <flux:icon :name="$detail['icon']" variant="micro" class="size-4 shrink-0 text-zinc-400 dark:text-zinc-400" />
                                    <span class="truncate">{{ $detail['label'] }}</span>
                                </dt>
                                <dd class="max-w-[55%] truncate text-right font-medium text-zinc-800 dark:text-zinc-100">{{ $detail['value'] ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    <p class="mt-4 text-xs leading-relaxed text-zinc-500 dark:text-zinc-300">
                        Employee details are maintained by an administrator. Contact them if something needs correcting.
                    </p>
                </flux:card>

                <flux:card>
                    <flux:heading>Security check</flux:heading>
                    <flux:subheading>Keep access to your account protected.</flux:subheading>

                    <ul class="mt-4 space-y-3 text-sm">
                        <li class="flex items-start gap-3">
                            <span @class([
                                'mt-0.5 grid size-7 shrink-0 place-items-center rounded-full ring-1',
                                'bg-emerald-50 text-emerald-600 ring-emerald-100 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-300/20' => $user->hasVerifiedEmail(),
                                'bg-amber-50 text-amber-600 ring-amber-100 dark:bg-amber-400/10 dark:text-amber-300 dark:ring-amber-300/20' => ! $user->hasVerifiedEmail(),
                            ])>
                                <flux:icon :name="$user->hasVerifiedEmail() ? 'check' : 'exclamation-triangle'" variant="micro" class="size-3.5" />
                            </span>
                            <div class="min-w-0">
                                <p class="font-medium text-zinc-800 dark:text-zinc-100">{{ $user->hasVerifiedEmail() ? 'Email verified' : 'Email not verified' }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-300">{{ $user->hasVerifiedEmail() ? 'Password resets and alerts reach your inbox.' : 'Confirm your email to receive security alerts.' }}</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <span @class([
                                'mt-0.5 grid size-7 shrink-0 place-items-center rounded-full ring-1',
                                'bg-emerald-50 text-emerald-600 ring-emerald-100 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-300/20' => $user->isActive(),
                                'bg-amber-50 text-amber-600 ring-amber-100 dark:bg-amber-400/10 dark:text-amber-300 dark:ring-amber-300/20' => ! $user->isActive(),
                            ])>
                                <flux:icon :name="$user->isActive() ? 'check' : 'exclamation-triangle'" variant="micro" class="size-3.5" />
                            </span>
                            <div class="min-w-0">
                                <p class="font-medium text-zinc-800 dark:text-zinc-100">{{ $user->isActive() ? 'Active account' : 'Account not active' }}</p>
                                <p class="text-xs text-zinc-500 dark:text-zinc-300">{{ $user->isActive() ? 'Your account is enabled and can sign in.' : 'Your account is restricted from signing in.' }}</p>
                            </div>
                        </li>
                    </ul>

                    <div class="mt-4 rounded-lg bg-zinc-50 p-3 text-xs leading-relaxed text-zinc-600 ring-1 ring-zinc-200/70 dark:bg-white/5 dark:text-zinc-300 dark:ring-white/10">
                        Use a unique password that you do not reuse on other services, and update it if you suspect it has been shared.
                    </div>
                </flux:card>
            </aside>
        </div>

        <flux:card class="border-rose-200/80 bg-rose-50/40 dark:border-rose-500/20 dark:bg-rose-500/5">
            <livewire:profile.delete-user-form />
        </flux:card>
    </div>
</x-app-layout>
