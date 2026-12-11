<?php

use App\Models\Ticket;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Support')] class extends Component
{
    public string $search = '';

    public string $status = 'all';

    public string $department = 'all';

    public function with(): array
    {
        $query = Ticket::query()->with('client')->latest('last_reply_at')->latest();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('subject', 'like', '%'.$this->search.'%')
                    ->orWhere('number', 'like', '%'.$this->search.'%')
                    ->orWhereHas('client', fn ($c) => $c->where('email', 'like', '%'.$this->search.'%')
                        ->orWhere('first_name', 'like', '%'.$this->search.'%')
                        ->orWhere('last_name', 'like', '%'.$this->search.'%'));
            });
        }

        if ($this->status !== 'all') {
            $query->where('status', $this->status);
        }

        if ($this->department !== 'all') {
            $query->where('department', $this->department);
        }

        return [
            'tickets' => $query->take(200)->get(),
            'counts' => [
                'open' => Ticket::whereIn('status', ['open', 'pending', 'answered'])->count(),
                'unanswered' => Ticket::where('status', 'open')->count(),
                'closed' => Ticket::where('status', 'closed')->count(),
                'all' => Ticket::count(),
            ],
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Support" subtitle="Respond to customer tickets across all departments." eyebrow="Operations" />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Open tickets" :value="$counts['open']" icon="lifebuoy" hint="Awaiting resolution" />
        <x-stat-card label="Unanswered" :value="$counts['unanswered']" icon="clock" hint="Need a reply" />
        <x-stat-card label="Closed" :value="$counts['closed']" icon="check" hint="Resolved" />
        <x-stat-card label="All tickets" :value="$counts['all']" icon="ticket" hint="Lifetime" />
    </div>

    <x-panel>
        <div class="flex flex-col gap-3 border-b border-ink-100 p-4 lg:flex-row lg:items-center">
            <label class="relative w-full max-w-sm">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search ticket, subject or client…" class="wedo-input pl-9">
            </label>
            <select wire:model.live="status" class="wedo-select w-full lg:w-40">
                <option value="all">All statuses</option>
                <option value="open">Open</option>
                <option value="pending">Pending</option>
                <option value="answered">Answered</option>
                <option value="closed">Closed</option>
            </select>
            <select wire:model.live="department" class="wedo-select w-full lg:w-44">
                <option value="all">All departments</option>
                <option value="general">General</option>
                <option value="billing">Billing</option>
                <option value="technical">Technical</option>
                <option value="sales">Sales</option>
            </select>
        </div>

        @if ($tickets->isEmpty())
            <div class="p-4"><x-empty-state icon="lifebuoy" title="No tickets found" description="Customer support requests will appear here." /></div>
        @else
            <div class="divide-y divide-ink-100">
                @foreach ($tickets as $ticket)
                    <a href="{{ route('admin.support.show', $ticket->id) }}" class="flex flex-col gap-2 px-5 py-4 hover:bg-wedo-50/30 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p class="truncate text-sm font-semibold text-ink-900">{{ $ticket->subject }}</p>
                                <x-badge :color="$ticket->statusColor()">{{ ucfirst($ticket->status) }}</x-badge>
                                @if ($ticket->priority === 'urgent' || $ticket->priority === 'high')
                                    <x-badge color="red">{{ ucfirst($ticket->priority) }}</x-badge>
                                @endif
                            </div>
                            <p class="mt-0.5 text-xs text-ink-500">
                                {{ $ticket->number }} · {{ $ticket->client?->displayName() }} · {{ ucfirst($ticket->department) }}
                                · Updated {{ $ticket->last_reply_at?->diffForHumans() ?? $ticket->created_at->diffForHumans() }}
                            </p>
                        </div>
                        <x-icon name="chevron-right" class="size-4 shrink-0 text-ink-400" />
                    </a>
                @endforeach
            </div>
        @endif
    </x-panel>
</div>
