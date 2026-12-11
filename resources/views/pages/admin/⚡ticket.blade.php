<?php

use App\Jobs\SendTemplateEmailJob;
use App\Models\Ticket;
use App\Services\AuditLogger;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Ticket')] class extends Component
{
    public int $ticketId;

    public string $reply = '';

    public string $status = 'open';

    public string $priority = 'normal';

    public string $department = 'general';

    public function mount(int $id): void
    {
        $ticket = Ticket::findOrFail($id);
        $this->ticketId = $ticket->id;
        $this->status = $ticket->status;
        $this->priority = $ticket->priority;
        $this->department = $ticket->department;
    }

    public function ticket(): Ticket
    {
        return Ticket::with(['client', 'replies' => fn ($q) => $q->orderBy('created_at')])->findOrFail($this->ticketId);
    }

    public function sendReply(): void
    {
        $this->validate(['reply' => 'required|string|min:2|max:5000']);

        $ticket = $this->ticket();

        $ticket->replies()->create([
            'user_id' => auth()->id(),
            'author_name' => auth()->user()->name,
            'message' => $this->reply,
            'is_staff' => true,
        ]);

        $ticket->update(['status' => 'answered', 'last_reply_at' => now()]);
        $this->status = 'answered';
        $this->reply = '';

        if ($ticket->client?->email) {
            SendTemplateEmailJob::dispatch('ticket_reply', $ticket->client->email, [
                'client_name' => $ticket->client->fullName(),
                'ticket_number' => $ticket->number,
                'ticket_subject' => $ticket->subject,
                'reply_message' => $this->reply,
            ]);
        }

        AuditLogger::record('ticket.replied', $ticket, 'Staff replied to ticket');
    }

    public function updateTicket(): void
    {
        $this->validate([
            'status' => 'required|in:open,pending,answered,closed',
            'priority' => 'required|in:low,normal,high,urgent',
            'department' => 'required|in:general,billing,technical,sales',
        ]);

        $ticket = $this->ticket();
        $ticket->update([
            'status' => $this->status,
            'priority' => $this->priority,
            'department' => $this->department,
        ]);

        AuditLogger::record('ticket.updated', $ticket, 'Ticket meta updated');
        session()->flash('success', 'Ticket updated.');
    }

    public function close(): void
    {
        $this->ticket()->update(['status' => 'closed']);
        $this->status = 'closed';
        session()->flash('success', 'Ticket closed.');
    }

    public function with(): array
    {
        $ticket = $this->ticket();

        return [
            'ticket' => $ticket,
            'client' => $ticket->client,
            'services' => $ticket->client?->services()->with('product')->take(5)->get() ?? collect(),
        ];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center gap-2 text-sm text-ink-500">
        <a href="{{ route('admin.support.index') }}" class="hover:text-ink-900">Support</a>
        <x-icon name="chevron-right" class="size-3.5" />
        <span class="font-medium text-ink-900">{{ $ticket->number }}</span>
    </div>

    <x-page-header :title="$ticket->subject" :subtitle="'Ticket '.$ticket->number.' · '.$ticket->client?->displayName()">
        <x-slot:actions>
            <x-badge :color="$ticket->statusColor()">{{ ucfirst($ticket->status) }}</x-badge>
            @if ($ticket->status !== 'closed')
                <button wire:click="close" class="wedo-btn-secondary">Close ticket</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-panel>
                <div class="divide-y divide-ink-100">
                    @forelse ($ticket->replies as $message)
                        <div class="flex gap-4 px-5 py-5">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $message->is_staff ? 'bg-ink-900 text-white' : 'bg-wedo-100 text-wedo-700' }}">
                                {{ strtoupper(substr($message->author_name, 0, 1)) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="text-sm font-semibold text-ink-900">{{ $message->author_name }}</p>
                                    @if ($message->is_staff)<x-badge color="orange">Staff</x-badge>@endif
                                    <span class="text-xs text-ink-400">{{ $message->created_at->format('M j, Y g:ia') }}</span>
                                </div>
                                <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-ink-600">{{ $message->message }}</p>
                            </div>
                        </div>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-ink-400">No replies on this ticket yet.</p>
                    @endforelse
                </div>

                <form wire:submit="sendReply" class="border-t border-ink-100 p-5">
                    <label class="wedo-label">Reply as staff</label>
                    <textarea wire:model="reply" rows="4" class="wedo-input" placeholder="Type your response…"></textarea>
                    @error('reply') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    <div class="mt-3 flex justify-end">
                        <button type="submit" class="wedo-btn-primary" wire:loading.attr="disabled">Send reply</button>
                    </div>
                </form>
            </x-panel>
        </div>

        <div class="space-y-6">
            <x-panel title="Ticket settings">
                <form wire:submit="updateTicket" class="space-y-3 p-5">
                    <div>
                        <label class="wedo-label">Status</label>
                        <select wire:model="status" class="wedo-select">
                            <option value="open">Open</option>
                            <option value="pending">Pending</option>
                            <option value="answered">Answered</option>
                            <option value="closed">Closed</option>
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
                    <div>
                        <label class="wedo-label">Department</label>
                        <select wire:model="department" class="wedo-select">
                            <option value="general">General</option>
                            <option value="billing">Billing</option>
                            <option value="technical">Technical</option>
                            <option value="sales">Sales</option>
                        </select>
                    </div>
                    <button type="submit" class="wedo-btn-dark w-full justify-center">Save ticket</button>
                </form>
            </x-panel>

            <x-panel title="Client">
                <div class="space-y-2 p-5 text-sm">
                    <p class="font-semibold text-ink-900">{{ $client?->displayName() }}</p>
                    <p class="text-ink-500">{{ $client?->email }}</p>
                    <p class="text-ink-500">{{ $client?->phone ?: 'No phone' }}</p>
                    @if ($client)
                        <a href="{{ route('admin.clients.show', $client->id) }}" class="wedo-btn-secondary mt-2 w-full justify-center">View client</a>
                    @endif
                </div>
            </x-panel>

            <x-panel title="Client services">
                @if ($services->isEmpty())
                    <p class="px-5 py-6 text-center text-sm text-ink-400">No active services.</p>
                @else
                    <div class="divide-y divide-ink-100">
                        @foreach ($services as $service)
                            <div class="px-5 py-3">
                                <p class="text-sm font-medium text-ink-900">{{ $service->domain }}</p>
                                <p class="text-xs text-ink-500">{{ $service->product?->name ?? 'Hosting' }} · {{ $service->statusLabel() }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-panel>
        </div>
    </div>
</div>
