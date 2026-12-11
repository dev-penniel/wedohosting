<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-ink-50">
    <head>
        @include('partials.head')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js" defer></script>
    </head>
    <body class="min-h-screen bg-ink-50 text-ink-900 antialiased" x-data="{ mobileNav: false, userMenu: false }">
        @php
            $user = auth()->user();
            $isStaff = $user?->canManage() ?? false;

            $adminNav = [
                ['label' => 'Overview', 'items' => [
                    ['label' => 'Dashboard', 'route' => 'admin.dashboard', 'pattern' => 'admin.dashboard', 'icon' => 'home'],
                    ['label' => 'Reports', 'route' => 'admin.reports', 'pattern' => 'admin.reports', 'icon' => 'chart'],
                ]],
                ['label' => 'Operations', 'items' => [
                    ['label' => 'Clients', 'route' => 'admin.clients.index', 'pattern' => 'admin.clients.*', 'icon' => 'users'],
                    ['label' => 'Services', 'route' => 'admin.services.index', 'pattern' => 'admin.services.*', 'icon' => 'box'],
                    ['label' => 'Domains', 'route' => 'admin.domains.index', 'pattern' => 'admin.domains.*', 'icon' => 'globe'],
                    ['label' => 'Orders', 'route' => 'admin.orders.index', 'pattern' => 'admin.orders.*', 'icon' => 'cart'],
                    ['label' => 'Support', 'route' => 'admin.support.index', 'pattern' => 'admin.support.*', 'icon' => 'lifebuoy'],
                ]],
                ['label' => 'Billing', 'items' => [
                    ['label' => 'Invoices', 'route' => 'admin.invoices.index', 'pattern' => 'admin.invoices.*', 'icon' => 'invoice'],
                    ['label' => 'Payments', 'route' => 'admin.payments.index', 'pattern' => 'admin.payments.*', 'icon' => 'credit-card'],
                ]],
                ['label' => 'Platform', 'items' => [
                    ['label' => 'Products', 'route' => 'admin.products.index', 'pattern' => 'admin.products.*', 'icon' => 'database'],
                    ['label' => 'Servers', 'route' => 'admin.servers.index', 'pattern' => 'admin.servers.*', 'icon' => 'server'],
                    ['label' => 'Registrars', 'route' => 'admin.registrars.index', 'pattern' => 'admin.registrars.*', 'icon' => 'globe'],
                    ['label' => 'Settings', 'route' => 'admin.settings', 'pattern' => 'admin.settings*', 'icon' => 'cog'],
                    ['label' => 'Audit log', 'route' => 'admin.audit.index', 'pattern' => 'admin.audit.*', 'icon' => 'shield'],
                ]],
            ];

            $clientNav = [
                ['label' => 'Workspace', 'items' => [
                    ['label' => 'Dashboard', 'route' => 'portal.dashboard', 'pattern' => 'portal.dashboard', 'icon' => 'home'],
                    ['label' => 'My Services', 'route' => 'portal.services.index', 'pattern' => 'portal.services.*', 'icon' => 'box'],
                    ['label' => 'My Domains', 'route' => 'portal.domains.index', 'pattern' => 'portal.domains.*', 'icon' => 'globe'],
                ]],
                ['label' => 'Billing', 'items' => [
                    ['label' => 'Invoices', 'route' => 'portal.invoices.index', 'pattern' => 'portal.invoices.*', 'icon' => 'invoice'],
                    ['label' => 'Payments', 'route' => 'portal.payments.index', 'pattern' => 'portal.payments.*', 'icon' => 'credit-card'],
                ]],
                ['label' => 'Account', 'items' => [
                    ['label' => 'Support', 'route' => 'portal.support.index', 'pattern' => 'portal.support.*', 'icon' => 'lifebuoy'],
                    ['label' => 'Profile', 'route' => 'portal.profile', 'pattern' => 'portal.profile', 'icon' => 'users'],
                ]],
            ];

            $nav = $isStaff ? $adminNav : $clientNav;

            $notifications = $isStaff
                ? \App\Models\Invoice::query()->whereIn('status', ['unpaid', 'overdue'])->count()
                : ($user?->client?->invoices()->whereIn('status', ['unpaid', 'overdue'])->count() ?? 0);
        @endphp

        <!-- Desktop sidebar -->
        <aside class="fixed inset-y-0 left-0 z-40 hidden w-[264px] flex-col bg-ink-950 text-white lg:flex">
            <div class="flex h-16 items-center gap-2.5 border-b border-white/10 px-5">
                <span class="flex size-9 items-center justify-center rounded-xl bg-wedo-500 text-base font-black text-white shadow-lg shadow-wedo-500/20">W</span>
                <div class="leading-tight">
                    <p class="text-[15px] font-bold tracking-tight">WEDO</p>
                    <p class="text-[10px] font-medium uppercase tracking-[0.16em] text-ink-400">Hosting &amp; Billing</p>
                </div>
            </div>

            <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-5">
                @foreach ($nav as $group)
                    <div>
                        <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-ink-500">{{ $group['label'] }}</p>
                        <div class="space-y-0.5">
                            @foreach ($group['items'] as $item)
                                <a href="{{ route($item['route']) }}" wire:navigate
                                   class="wedo-nav-item {{ request()->routeIs($item['pattern']) ? 'wedo-nav-item-active' : '' }}">
                                    <x-icon :name="$item['icon']" class="size-[18px] shrink-0" />
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <div class="border-t border-white/10 p-3">
                <div class="flex items-center gap-3 rounded-xl px-2 py-2">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white/10 text-xs font-bold text-white">{{ $user?->initials() }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold text-white">{{ $user?->name }}</p>
                        <p class="truncate text-[11px] text-ink-400">{{ $user?->roleLabel() }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg p-1.5 text-ink-400 transition hover:bg-white/10 hover:text-white" title="Log out">
                            <x-icon name="logout" class="size-4" />
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <!-- Mobile sidebar -->
        <div x-show="mobileNav" x-cloak class="fixed inset-0 z-50 lg:hidden">
            <div class="fixed inset-0 bg-ink-950/60 backdrop-blur-sm" @click="mobileNav = false" x-transition.opacity></div>
            <aside class="relative flex h-full w-[280px] flex-col bg-ink-950 text-white"
                   x-show="mobileNav"
                   x-transition:enter="transition ease-out duration-200"
                   x-transition:enter-start="-translate-x-full"
                   x-transition:enter-end="translate-x-0">
                <div class="flex h-16 items-center justify-between border-b border-white/10 px-5">
                    <div class="flex items-center gap-2.5">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-wedo-500 font-black">W</span>
                        <div class="leading-tight">
                            <p class="text-sm font-bold">WEDO</p>
                            <p class="text-[10px] uppercase tracking-[0.16em] text-ink-400">Hosting &amp; Billing</p>
                        </div>
                    </div>
                    <button @click="mobileNav = false" class="rounded-lg p-1.5 text-ink-400 hover:bg-white/10">
                        <x-icon name="x" class="size-5" />
                    </button>
                </div>
                <nav class="flex-1 space-y-6 overflow-y-auto px-3 py-5">
                    @foreach ($nav as $group)
                        <div>
                            <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-ink-500">{{ $group['label'] }}</p>
                            <div class="space-y-0.5">
                                @foreach ($group['items'] as $item)
                                    <a href="{{ route($item['route']) }}" wire:navigate
                                       class="wedo-nav-item {{ request()->routeIs($item['pattern']) ? 'wedo-nav-item-active' : '' }}">
                                        <x-icon :name="$item['icon']" class="size-[18px]" />
                                        <span>{{ $item['label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </nav>
            </aside>
        </div>

        <div class="flex min-h-screen flex-col lg:pl-[264px]">
            <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-ink-200/70 bg-white/90 px-4 backdrop-blur sm:px-6">
                <button @click="mobileNav = true" class="rounded-lg p-2 text-ink-500 hover:bg-ink-100 lg:hidden">
                    <x-icon name="menu" class="size-5" />
                </button>

                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold text-ink-900">{{ $isStaff ? 'Administration' : 'Client Portal' }}</p>
                    <p class="truncate text-[11px] text-ink-400">{{ \App\Models\Setting::get('company_name', 'WEDO Hosting') }}</p>
                </div>

                @if ($isStaff)
                    <label class="relative hidden md:block">
                        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-ink-400" />
                        <input type="search" placeholder="Search clients, invoices…" class="w-64 rounded-xl border border-ink-200 bg-ink-50 py-2 pl-9 pr-3 text-sm outline-none transition focus:border-wedo-500 focus:bg-white focus:ring-4 focus:ring-wedo-500/10">
                    </label>
                @endif

                <a href="{{ $isStaff ? route('admin.invoices.index') : route('portal.invoices.index') }}"
                   class="relative rounded-xl p-2 text-ink-500 transition hover:bg-ink-100 hover:text-ink-900">
                    <x-icon name="bell" class="size-5" />
                    @if ($notifications > 0)
                        <span class="absolute right-1 top-1 flex size-4 items-center justify-center rounded-full bg-wedo-500 text-[9px] font-bold text-white">{{ $notifications > 9 ? '9+' : $notifications }}</span>
                    @endif
                </a>

                <div class="relative" @click.outside="userMenu = false">
                    <button @click="userMenu = !userMenu" class="flex items-center gap-2 rounded-xl border border-ink-200 bg-white py-1.5 pl-1.5 pr-2.5 transition hover:border-ink-300">
                        <span class="flex size-7 items-center justify-center rounded-lg bg-ink-900 text-[11px] font-bold text-white">{{ $user?->initials() }}</span>
                        <span class="hidden text-xs font-semibold text-ink-700 sm:block">{{ $user?->name }}</span>
                        <x-icon name="chevron-down" class="size-3.5 text-ink-400" />
                    </button>
                    <div x-show="userMenu" x-cloak x-transition class="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-ink-200 bg-white shadow-xl">
                        <div class="border-b border-ink-100 px-4 py-3">
                            <p class="truncate text-sm font-semibold text-ink-900">{{ $user?->name }}</p>
                            <p class="truncate text-xs text-ink-500">{{ $user?->email }}</p>
                        </div>
                        <div class="p-1.5">
                            @if ($isStaff)
                                <a href="{{ route('admin.settings') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-ink-700 hover:bg-ink-50">
                                    <x-icon name="cog" class="size-4" /> Settings
                                </a>
                            @else
                                <a href="{{ route('portal.profile') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-ink-700 hover:bg-ink-50">
                                    <x-icon name="users" class="size-4" /> Account profile
                                </a>
                            @endif
                            <a href="{{ route('home') }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm text-ink-700 hover:bg-ink-50">
                                <x-icon name="external" class="size-4" /> View store
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-red-600 hover:bg-red-50">
                                    <x-icon name="logout" class="size-4" /> Log out
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-[1400px] flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                {{ $slot }}
            </main>
        </div>

        @persist('toast')
            <div class="pointer-events-none fixed bottom-4 right-4 z-[60] flex w-full max-w-sm flex-col gap-2" aria-live="polite">
                @if (session('success'))
                    <x-alert type="success" class="pointer-events-auto shadow-lg">{{ session('success') }}</x-alert>
                @endif
                @if (session('error'))
                    <x-alert type="error" class="pointer-events-auto shadow-lg">{{ session('error') }}</x-alert>
                @endif
                @if ($errors->any() && ! request()->isMethod('post'))
                    <x-alert type="error" class="pointer-events-auto shadow-lg">{{ $errors->first() }}</x-alert>
                @endif
            </div>
        @endpersist

        @fluxScripts
    </body>
</html>
