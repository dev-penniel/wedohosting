<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\Mail\EmailService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::store')] #[Title('Contact us')] class extends Component
{
    public string $name = '';

    public string $email = '';

    public string $subject = '';

    public string $message = '';

    public bool $sent = false;

    public function submit(EmailService $emailService): void
    {
        $this->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190',
            'subject' => 'required|string|max:160',
            'message' => 'required|string|min:10|max:4000',
        ]);

        $admin = User::query()->where('role', User::ROLE_ADMIN)->first();

        if ($admin) {
            $template = \App\Models\EmailTemplate::query()->where('key', 'contact_message')->first();
            if ($template) {
                $emailService->send($template, $admin->email, [
                    'name' => $this->name,
                    'email' => $this->email,
                    'subject' => $this->subject,
                    'message' => $this->message,
                ]);
            }
        }

        $this->sent = true;
        $this->reset(['subject', 'message']);
    }

    public function with(): array
    {
        return [
            'company' => Setting::get('company_name', 'WEDO Hosting'),
            'email' => Setting::get('company_email', 'support@wedo.test'),
            'phone' => Setting::get('company_phone', '+234 800 000 0000'),
            'address' => Setting::get('company_address', 'Lagos, Nigeria'),
        ];
    }
}; ?>

<div>
    <section class="border-b border-ink-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-12 sm:px-6">
            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-wedo-600">Contact</p>
            <h1 class="mt-2 text-4xl font-extrabold tracking-tight text-ink-900">We're here to help</h1>
            <p class="mt-2 max-w-xl text-sm text-ink-500">Questions about hosting, domains or billing? Send us a message and we'll get back within one business day.</p>
        </div>
    </section>

    <section class="mx-auto grid max-w-7xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-3">
        <div class="space-y-4">
            <div class="wedo-card p-5">
                <x-icon name="mail" class="size-5 text-wedo-500" />
                <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-ink-400">Email</p>
                <p class="mt-1 text-sm font-semibold text-ink-900">{{ $email }}</p>
            </div>
            <div class="wedo-card p-5">
                <x-icon name="lifebuoy" class="size-5 text-wedo-500" />
                <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-ink-400">Phone</p>
                <p class="mt-1 text-sm font-semibold text-ink-900">{{ $phone }}</p>
            </div>
            <div class="wedo-card p-5">
                <x-icon name="globe" class="size-5 text-wedo-500" />
                <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-ink-400">Office</p>
                <p class="mt-1 text-sm font-semibold text-ink-900">{{ $address }}</p>
            </div>
        </div>

        <div class="wedo-card p-6 lg:col-span-2">
            @if ($sent)
                <div class="flex flex-col items-center justify-center py-12 text-center">
                    <span class="flex size-14 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                        <x-icon name="check" class="size-7" />
                    </span>
                    <h2 class="mt-4 text-lg font-bold text-ink-900">Message sent</h2>
                    <p class="mt-1 text-sm text-ink-500">Thanks {{ $name }}, we've received your message and will reply shortly.</p>
                    <button wire:click="$set('sent', false)" class="wedo-btn-secondary mt-5">Send another message</button>
                </div>
            @else
                <form wire:submit="submit" class="space-y-5">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label class="wedo-label">Your name</label>
                            <input wire:model="name" type="text" class="wedo-input" placeholder="Ada Lovelace">
                            @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="wedo-label">Email address</label>
                            <input wire:model="email" type="email" class="wedo-input" placeholder="you@company.com">
                            @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div>
                        <label class="wedo-label">Subject</label>
                        <input wire:model="subject" type="text" class="wedo-input" placeholder="How can we help?">
                        @error('subject') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Message</label>
                        <textarea wire:model="message" rows="6" class="wedo-input" placeholder="Tell us a little about what you need…"></textarea>
                        @error('message') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="wedo-btn-primary" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="submit">Send message</span>
                        <span wire:loading wire:target="submit">Sending…</span>
                    </button>
                </form>
            @endif
        </div>
    </section>
</div>
