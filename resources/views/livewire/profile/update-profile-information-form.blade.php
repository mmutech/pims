<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

new class extends Component
{
    public string $name = '';
    public string $email = '';
    public bool $showUpdateModal = false;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
        ]);

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();
        $this->showUpdateModal = false;

        $this->dispatch('profile-updated', name: $user->name);
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function sendVerification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }
}; ?>

<section class="space-y-5">
    <header>
        <flux:heading>Profile information</flux:heading>
        <flux:subheading>Update the name and email address shown on your account.</flux:subheading>
    </header>

    <form class="space-y-5">
        <div class="grid gap-5 sm:grid-cols-2">
            <flux:input
                wire:model="name"
                id="name"
                label="Full name"
                type="text"
                icon="user"
                required
                autofocus
                autocomplete="name"
            />

            <flux:input
                wire:model="email"
                id="email"
                label="Email address"
                type="email"
                icon="envelope"
                required
                autocomplete="username"
            />
        </div>

        @if (auth()->user() instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! auth()->user()->hasVerifiedEmail())
            <flux:callout color="amber" icon="exclamation-triangle">
                <flux:callout.heading>Your email address is unverified.</flux:callout.heading>
                <flux:callout.text>
                    Verify your address to receive password resets and important account alerts.
                </flux:callout.text>

                <x-slot name="actions">
                    <flux:button size="sm" variant="ghost" wire:click.prevent="sendVerification">
                        Click here to re-send the verification email.
                    </flux:button>
                </x-slot>
            </flux:callout>

            @if (session('status') === 'verification-link-sent')
                <flux:callout color="green" icon="check-circle">
                    <flux:callout.text>A new verification link has been sent to your email address.</flux:callout.text>
                </flux:callout>
            @endif
        @endif

        <div class="flex flex-wrap items-center justify-end gap-3 border-t border-zinc-100 pt-5 dark:border-white/10">
            <x-action-message on="profile-updated" class="text-sm font-medium text-emerald-600 dark:text-emerald-400">
                <span class="inline-flex items-center gap-1.5">
                    <flux:icon name="check-circle" variant="micro" class="size-4" />
                    Saved.
                </span>
            </x-action-message>

            <flux:button type="button" variant="primary" icon="check" wire:click="$set('showUpdateModal', true)">Save changes</flux:button>
        </div>
    </form>

    <flux:modal wire:model="showUpdateModal" class="md:w-[30rem]">
        <div class="space-y-5">
            <div>
                <flux:heading size="lg">Confirm profile update</flux:heading>
                <flux:subheading>Save the name and email address changes to your account?</flux:subheading>
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="$set('showUpdateModal', false)">Cancel</flux:button>
                <flux:button type="button" variant="primary" icon="check" wire:click="updateProfileInformation">Confirm update</flux:button>
            </div>
        </div>
    </flux:modal>
</section>
