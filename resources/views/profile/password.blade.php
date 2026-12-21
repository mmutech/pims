<x-app-layout>
    <div class="space-y-6">
        <x-page-header title="Change password" description="Update the password you use to sign in to PIMS.">
            <x-slot name="actions">
                <flux:button variant="ghost" icon="arrow-left" :href="route('profile')" wire:navigate>Back to profile</flux:button>
            </x-slot>
        </x-page-header>

        <div class="mx-auto max-w-3xl">
            <flux:card>
                <livewire:profile.update-password-form />
            </flux:card>
        </div>
    </div>
</x-app-layout>
