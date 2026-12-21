<?php

use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Account profile')] class extends Component
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $company = '';

    public string $address1 = '';

    public string $city = '';

    public string $state = '';

    public string $postcode = '';

    public string $country = 'ZA';

    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public function mount(): void
    {
        $user = auth()->user();
        $client = $user->client;

        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone = (string) ($client?->phone ?? $user->phone);
        $this->company = (string) ($client?->company ?? '');
        $this->address1 = (string) ($client?->address1 ?? '');
        $this->city = (string) ($client?->city ?? '');
        $this->state = (string) ($client?->state ?? '');
        $this->postcode = (string) ($client?->postcode ?? '');
        $this->country = $client?->country ?? 'ZA';
    }

    public function updateProfile(): void
    {
        $user = auth()->user();

        $this->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => 'nullable|string|max:40',
            'company' => 'nullable|string|max:120',
        ]);

        $user->update([
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone ?: null,
        ]);

        $user->client?->update([
            'first_name' => str($this->name)->before(' ')->toString(),
            'last_name' => str($this->name)->after(' ')->toString(),
            'email' => $this->email,
            'phone' => $this->phone ?: null,
            'company' => $this->company ?: null,
            'address1' => $this->address1 ?: null,
            'city' => $this->city ?: null,
            'state' => $this->state ?: null,
            'postcode' => $this->postcode ?: null,
            'country' => $this->country,
        ]);

        session()->flash('success', 'Profile updated successfully.');
    }

    public function updatePassword(): void
    {
        $this->validate([
            'currentPassword' => 'required|string',
            'newPassword' => ['required', 'string', Password::min(8), 'same:newPasswordConfirmation'],
        ], [
            'newPassword.same' => 'The new password confirmation does not match.',
        ]);

        if (! Hash::check($this->currentPassword, auth()->user()->password)) {
            $this->addError('currentPassword', 'Your current password is incorrect.');

            return;
        }

        auth()->user()->update(['password' => Hash::make($this->newPassword)]);
        $this->reset(['currentPassword', 'newPassword', 'newPasswordConfirmation']);
        session()->flash('success', 'Password changed successfully.');
    }

    public function with(): array
    {
        return ['client' => auth()->user()->client];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Account profile" subtitle="Manage your personal details, contact information and password." eyebrow="Account" />

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-panel title="Personal details">
                <form wire:submit="updateProfile" class="grid gap-4 p-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Full name</label>
                        <input wire:model="name" type="text" class="wedo-input">
                        @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Email address</label>
                        <input wire:model="email" type="email" class="wedo-input">
                        @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Phone</label>
                        <input wire:model="phone" type="text" class="wedo-input">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Company</label>
                        <input wire:model="company" type="text" class="wedo-input">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Address</label>
                        <input wire:model="address1" type="text" class="wedo-input">
                    </div>
                    <div>
                        <label class="wedo-label">City</label>
                        <input wire:model="city" type="text" class="wedo-input">
                    </div>
                    <div>
                        <label class="wedo-label">State / region</label>
                        <input wire:model="state" type="text" class="wedo-input">
                    </div>
                    <div>
                        <label class="wedo-label">Postal code</label>
                        <input wire:model="postcode" type="text" class="wedo-input">
                    </div>
                    <div>
                        <label class="wedo-label">Country</label>
                        <select wire:model="country" class="wedo-select">
                            @foreach (['ZA' => 'South Africa', 'NG' => 'Nigeria', 'GH' => 'Ghana', 'KE' => 'Kenya', 'GB' => 'United Kingdom', 'US' => 'United States', 'CA' => 'Canada'] as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <button type="submit" class="wedo-btn-primary" wire:loading.attr="disabled">Save changes</button>
                    </div>
                </form>
            </x-panel>
        </div>

        <div class="space-y-6">
            <x-panel title="Account details">
                <div class="space-y-3 p-5 text-sm">
                    <div class="flex justify-between"><span class="text-ink-500">Client ID</span><span class="font-medium">{{ $client?->reference ?? '—' }}</span></div>
                    <div class="flex justify-between"><span class="text-ink-500">Status</span><x-badge color="green">{{ ucfirst($client?->status ?? 'active') }}</x-badge></div>
                    <div class="flex justify-between"><span class="text-ink-500">Credit balance</span><span class="font-medium"><x-money :amount="$client?->credit_balance ?? 0" :currency="$client?->currency" /></span></div>
                    <div class="flex justify-between"><span class="text-ink-500">Member since</span><span class="font-medium">{{ $client?->created_at?->format('M Y') ?? '—' }}</span></div>
                </div>
            </x-panel>

            <x-panel title="Change password">
                <form wire:submit="updatePassword" class="space-y-4 p-5">
                    <div>
                        <label class="wedo-label">Current password</label>
                        <input wire:model="currentPassword" type="password" class="wedo-input" autocomplete="current-password">
                        @error('currentPassword') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">New password</label>
                        <input wire:model="newPassword" type="password" class="wedo-input" autocomplete="new-password">
                        @error('newPassword') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Confirm new password</label>
                        <input wire:model="newPasswordConfirmation" type="password" class="wedo-input" autocomplete="new-password">
                    </div>
                    <button type="submit" class="wedo-btn-dark w-full justify-center">Update password</button>
                </form>
            </x-panel>
        </div>
    </div>
</div>
