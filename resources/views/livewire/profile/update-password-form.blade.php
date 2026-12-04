<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Component;

new class extends Component
{
    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Update the password for the currently authenticated user.
     */
    public function updatePassword(): void
    {
        try {
            $validated = $this->validate([
                'current_password' => ['required', 'string', 'current_password'],
                'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        Auth::user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        $this->reset('current_password', 'password', 'password_confirmation');

        $this->dispatch('password-updated');
    }
}; ?>

<section class="space-y-5">
    <header class="flex items-start gap-3">
        <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-navy-50 text-navy-700 ring-1 ring-navy-100 dark:bg-navy-400/10 dark:text-navy-200 dark:ring-navy-300/15">
            <flux:icon name="shield-check" variant="outline" class="size-5" />
        </span>
        <div class="min-w-0">
            <flux:heading>Update password</flux:heading>
            <flux:subheading>Choose a strong password that you do not use on other services.</flux:subheading>
        </div>
    </header>

    <form wire:submit="updatePassword" class="space-y-5">
        <flux:input
            wire:model="current_password"
            id="update_password_current_password"
            label="Current password"
            type="password"
            icon="lock-closed"
            autocomplete="current-password"
            viewable
        />

        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input
                wire:model="password"
                id="update_password_password"
                label="New password"
                type="password"
                icon="key"
                autocomplete="new-password"
                viewable
            />

            <flux:input
                wire:model="password_confirmation"
                id="update_password_password_confirmation"
                label="Confirm new password"
                type="password"
                icon="key"
                autocomplete="new-password"
                viewable
            />
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-zinc-100 pt-5 dark:border-white/10">
            <x-action-message on="password-updated" class="text-sm font-medium text-emerald-600 dark:text-emerald-400">
                <span class="inline-flex items-center gap-1.5">
                    <flux:icon name="check-circle" variant="micro" class="size-4" />
                    Saved.
                </span>
            </x-action-message>

            <flux:button type="submit" variant="primary" icon="key">Update password</flux:button>
        </div>
    </form>
</section>
