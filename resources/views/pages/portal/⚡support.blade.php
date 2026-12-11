<?php

use App\Models\Ticket;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Support')] class extends Component
{
    public string $subject = '';

    public string $department = 'general';

    public string $priority = 'normal';

    public string $message = '';

    public bool $showForm = false;

    public function submit(): void
    {
        $this->validate([
            'subject' => 'required|string|max:160',
            'department' => 'required|in:general,billing,technical,sales',
            'priority' => 'required|in:low,normal,high,urgent',
            'message' => 'required|string|min:10|max:5000',
        ]);

        $ticket = Ticket::create([
            'client_id' => auth()->user()->client->id,
            'number' => 'TKT-'.strtoupper(substr(uniqid(), -6)),
            'subject' => $this->subject,
            'department' => $this->department,
            'priority' => $this->priority,
            'status' => 'open',
            'last_reply_at' => now(),
        ]);

        $ticket->replies()->create([
            'user_id' => auth()->id(),
            'author_name' => auth()->user()->name,
            'message' => $this->message,
            'is_staff' => false,
        ]);

        $this->reset(['subject', 'department', 'priority', 'message', 'showForm']);
        session()->flash('success', 'Your support ticket has been created.');
        $this->redirect(route('portal.support.show', $ticket->id));
    }

    public function with(): array
    {
        return [
            'tickets' => auth()->user()->client->tickets()->latest('last_reply_at')->get(),
            'open' => auth()->user()->client->tickets()->whereIn('status', ['open', 'pending', 'answered'])->count(),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Support centre" subtitle="Get help from the WEDO team — we're online around the clock." eyebrow="Client area">
        <x-slot:actions>
            <button wire:click="$toggle('showForm')" class="wedo-btn-primary"><x-icon name="plus" class="size-4" /> New ticket</button>
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif

    @if ($showForm)
        <x-panel title="Open a support ticket">
            <form wire:submit="submit" class="space-y-4 p-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Subject</label>
                        <input wire:model="subject" type="text" class="wedo-input" placeholder="Brief summary of the issue">
                        @error('subject') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Department</label>
                        <select wire:model="department" class="wedo-select">
                            <option value="general">General</option>
                            <option value="billing">Billing</option>
                            <option value="technical">Technical</option>
                            <option value="sales">Sales</option>
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Priority</label>
                        <select wire:model="priority" class="wedo-select">
                            <option value="low">Low</option>
                            <option value="normal">Normal</option>
                            <option value="high">High</option>
                            <option value="urgent">Urgent</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="wedo-label">Message</label>
                    <textarea wire:model="message" rows="5" class="wedo-input" placeholder="Include as much detail as possible…"></textarea>
                    @error('message') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="wedo-btn-primary" wire:loading.attr="disabled">Create ticket</button>
                    <button type="button" wire:click="$set('showForm', false)" class="wedo-btn-secondary">Cancel</button>
                </div>
            </form>
        </x-panel>
    @endif

    @if ($tickets->isEmpty())
        <x-empty-state icon="lifebuoy" title="No support tickets" description="When you need help, open a ticket and we'll respond as soon as possible.">
            <x-slot:action><button wire:click="$set('showForm', true)" class="wedo-btn-primary wedo-btn-sm">Open a ticket</button></x-slot:action>
        </x-empty-state>
    @else
        <x-panel :title="'Tickets'" :subtitle="$open.' open'">
            <div class="divide-y divide-ink-100">
                @foreach ($tickets as $ticket)
                    <a href="{{ route('portal.support.show', $ticket->id) }}" class="flex items-center justify-between gap-4 px-5 py-4 hover:bg-wedo-50/30">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p class="truncate text-sm font-semibold text-ink-900">{{ $ticket->subject }}</p>
                                <x-badge :color="$ticket->statusColor()">{{ ucfirst($ticket->status) }}</x-badge>
                            </div>
                            <p class="mt-0.5 text-xs text-ink-500">{{ $ticket->number }} · {{ ucfirst($ticket->department) }} · Updated {{ $ticket->last_reply_at?->diffForHumans() ?? $ticket->created_at->diffForHumans() }}</p>
                        </div>
                        <x-icon name="chevron-right" class="size-4 shrink-0 text-ink-400" />
                    </a>
                @endforeach
            </div>
        </x-panel>
    @endif
</div>
