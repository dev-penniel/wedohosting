<?php

use App\Models\AuditLog;
use App\Models\User;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Audit log')] class extends Component
{
    public string $search = '';

    public string $action = 'all';

    public ?int $userId = null;

    public function with(): array
    {
        $query = AuditLog::query()->with('user')->latest();

        if ($this->search !== '') {
            $query->where(function ($q) {
                $q->where('description', 'like', '%'.$this->search.'%')
                    ->orWhere('action', 'like', '%'.$this->search.'%')
                    ->orWhere('ip_address', 'like', '%'.$this->search.'%');
            });
        }

        if ($this->action !== 'all') {
            $query->where('action', 'like', $this->action.'%');
        }

        if ($this->userId) {
            $query->where('user_id', $this->userId);
        }

        return [
            'logs' => $query->take(300)->get(),
            'actions' => AuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action'),
            'users' => User::query()->whereIn('role', ['admin', 'staff'])->orderBy('name')->get(),
            'counts' => [
                'today' => AuditLog::whereDate('created_at', today())->count(),
                'week' => AuditLog::where('created_at', '>=', now()->subWeek())->count(),
                'total' => AuditLog::count(),
            ],
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Audit log" subtitle="A chronological record of staff activity across the platform." eyebrow="Platform" />

    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Today" :value="$counts['today']" icon="clock" hint="Events recorded today" />
        <x-stat-card label="Last 7 days" :value="$counts['week']" icon="calendar" hint="Recent activity" />
        <x-stat-card label="All events" :value="$counts['total']" icon="shield" hint="Lifetime" />
    </div>

    <x-panel>
        <div class="flex flex-col gap-3 border-b border-ink-100 p-4 lg:flex-row lg:items-center">
            <label class="relative w-full max-w-sm">
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Search action, description or IP…" class="wedo-input pl-9">
            </label>
            <select wire:model.live="action" class="wedo-select w-full lg:w-56">
                <option value="all">All actions</option>
                @foreach ($actions as $act)
                    <option value="{{ $act }}">{{ $act }}</option>
                @endforeach
            </select>
            <select wire:model.live="userId" class="wedo-select w-full lg:w-56">
                <option value="">All staff</option>
                @foreach ($users as $user)
                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                @endforeach
            </select>
        </div>

        @if ($logs->isEmpty())
            <div class="p-4"><x-empty-state icon="shield" title="No audit events" description="Staff activity will be recorded here as it happens." /></div>
        @else
            <div class="divide-y divide-ink-100">
                @foreach ($logs as $log)
                    <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="wedo-badge border-ink-200 bg-ink-50 font-mono text-[11px] text-ink-600">{{ $log->action }}</span>
                                <p class="text-sm font-medium text-ink-900">{{ $log->description ?: 'No description' }}</p>
                            </div>
                            <p class="mt-1 text-xs text-ink-500">
                                {{ $log->user?->name ?? 'System' }}
                                @if ($log->model_type)· {{ class_basename($log->model_type) }} #{{ $log->model_id }}@endif
                                @if ($log->ip_address)· {{ $log->ip_address }}@endif
                            </p>
                        </div>
                        <span class="shrink-0 text-xs text-ink-400" title="{{ $log->created_at?->toDateTimeString() }}">{{ $log->created_at?->diffForHumans() }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </x-panel>
</div>
