<?php

use App\Models\Ticket;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Support ticket')] class extends Component
{
    public int $ticketId;

    public string $reply = '';

    public function mount(int $id): void
    {
        $ticket = auth()->user()->client->tickets()->findOrFail($id);
        $this->ticketId = $ticket->id;
    }

    public function sendReply(): void
    {
        $this->validate(['reply' => 'required|string|min:2|max:5000']);

        $ticket = $this->ticket();

        $ticket->replies()->create([
            'user_id' => auth()->id(),
            'author_name' => auth()->user()->name,
            'message' => $this->reply,
            'is_staff' => false,
        ]);

        $ticket->update(['status' => 'open', 'last_reply_at' => now()]);
        $this->reply = '';
    }

    public function closeTicket(): void
    {
        $this->ticket()->update(['status' => 'closed']);
        session()->flash('success', 'Ticket closed. You can reopen it by replying.');
    }

    public function ticket(): Ticket
    {
        return auth()->user()->client->tickets()->with(['replies' => fn ($q) => $q->orderBy('created_at')])->findOrFail($this->ticketId);
    }

    public function with(): array
    {
        return ['ticket' => $this->ticket()];
    }
}; ?>

<div class="space-y-6">
    <div class="flex items-center gap-2 text-sm text-ink-500">
        <a href="{{ route('portal.support.index') }}" class="hover:text-ink-900">Support</a>
        <x-icon name="chevron-right" class="size-3.5" />
        <span class="font-medium text-ink-900">{{ $ticket->number }}</span>
    </div>

    <x-page-header :title="$ticket->subject" :subtitle="'Ticket '.$ticket->number.' · '.ucfirst($ticket->department).' · '.ucfirst($ticket->priority).' priority'">
        <x-slot:actions>
            <x-badge :color="$ticket->statusColor()">{{ ucfirst($ticket->status) }}</x-badge>
            @if ($ticket->status !== 'closed')
                <button wire:click="closeTicket" wire:confirm="Close this ticket?" class="wedo-btn-secondary">Close ticket</button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif

    <x-panel>
        <div class="divide-y divide-ink-100">
            @foreach ($ticket->replies as $message)
                <div class="flex gap-4 px-5 py-5">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $message->is_staff ? 'bg-ink-900 text-white' : 'bg-wedo-100 text-wedo-700' }}">
                        {{ strtoupper(substr($message->author_name, 0, 1)) }}
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                            <p class="text-sm font-semibold text-ink-900">{{ $message->author_name }}</p>
                            @if ($message->is_staff)<x-badge color="orange">Staff</x-badge>@endif
                            <span class="text-xs text-ink-400">{{ $message->created_at->format('M j, Y g:ia') }}</span>
                        </div>
                        <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-ink-600">{{ $message->message }}</p>
                    </div>
                </div>
            @endforeach
        </div>

        <form wire:submit="sendReply" class="border-t border-ink-100 p-5">
            <label class="wedo-label">Reply</label>
            <textarea wire:model="reply" rows="4" class="wedo-input" placeholder="Write your reply…"></textarea>
            @error('reply') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            <div class="mt-3 flex justify-end">
                <button type="submit" class="wedo-btn-primary" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="sendReply">Send reply</span>
                    <span wire:loading wire:target="sendReply">Sending…</span>
                </button>
            </div>
        </form>
    </x-panel>
</div>
