<?php

use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component
{
    public string $password = '';

    public bool $showDeleteModal = false;

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout): void
    {
        $this->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        tap(Auth::user(), $logout(...))->delete();

        $this->redirect('/', navigate: true);
    }
}; ?>

<section class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-rose-100 text-rose-600 ring-1 ring-rose-200/80 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-400/20">
                <flux:icon name="trash" variant="outline" class="size-5" />
            </span>
            <div class="min-w-0">
                <flux:heading>Delete account</flux:heading>
                <flux:subheading>Remove your account from active sign-in access.</flux:subheading>
            </div>
        </div>

        <flux:button variant="danger" icon="trash" wire:click="$set('showDeleteModal', true)">
            Delete account
        </flux:button>
    </div>

    <p class="max-w-2xl text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">
        This account will be soft deleted and removed from active sign-in access. Historical records that reference it will remain available to authorized administrators.
    </p>

    <flux:modal wire:model="showDeleteModal" class="md:w-[30rem]">
        <form wire:submit="deleteUser" class="space-y-5">
            <div>
                <flux:heading size="lg">Are you sure you want to delete your account?</flux:heading>
                <flux:subheading>
                    The account will be soft deleted and removed from active sign-in access. Historical records will be retained. Please enter your password to confirm.
                </flux:subheading>
            </div>

            <flux:input
                wire:model="password"
                id="password"
                label="Password"
                type="password"
                placeholder="Enter your current password"
                viewable
            />

            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showDeleteModal', false)">
                    Cancel
                </flux:button>

                <flux:button type="submit" variant="danger" icon="trash">
                    Delete account
                </flux:button>
            </div>
        </form>
    </flux:modal>
</section>
