<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-white">
    <head>
        @include('partials.head')
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js" defer></script>
    </head>
    <body class="min-h-screen bg-ink-50 text-ink-900 antialiased" x-data="{ mobileNav: false }">
        <header class="sticky top-0 z-40 border-b border-ink-200/70 bg-white/90 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-7xl items-center gap-4 px-4 sm:px-6">
                <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-wedo-500 text-base font-black text-white shadow-lg shadow-wedo-500/20">W</span>
                    <div class="leading-tight">
                        <p class="text-[15px] font-bold tracking-tight text-ink-900">WEDO</p>
                        <p class="text-[10px] font-medium uppercase tracking-[0.16em] text-ink-400">Hosting</p>
                    </div>
                </a>

                <nav class="ml-6 hidden items-center gap-1 md:flex">
                    <a href="{{ route('home') }}" class="rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('home') ? 'bg-ink-100 text-ink-900' : 'text-ink-600 hover:bg-ink-50' }}">Store</a>
                    <a href="{{ route('store.hosting') }}" class="rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('store.hosting') ? 'bg-ink-100 text-ink-900' : 'text-ink-600 hover:bg-ink-50' }}">Hosting</a>
                    <a href="{{ route('store.domains') }}" class="rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('store.domains') ? 'bg-ink-100 text-ink-900' : 'text-ink-600 hover:bg-ink-50' }}">Domains</a>
                    <a href="{{ route('store.contact') }}" class="rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('store.contact') ? 'bg-ink-100 text-ink-900' : 'text-ink-600 hover:bg-ink-50' }}">Contact</a>
                </nav>

                <div class="ml-auto flex items-center gap-2">
                    @auth
                        <a href="{{ auth()->user()->canManage() ? route('admin.dashboard') : route('portal.dashboard') }}" class="wedo-btn-primary wedo-btn-sm">
                            {{ auth()->user()->canManage() ? 'Admin dashboard' : 'Client area' }}
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="wedo-btn-ghost wedo-btn-sm">Log in</a>
                        <a href="{{ route('register') }}" class="wedo-btn-primary wedo-btn-sm">Get started</a>
                    @endauth
                    <button @click="mobileNav = !mobileNav" class="rounded-lg p-2 text-ink-500 hover:bg-ink-100 md:hidden">
                        <x-icon name="menu" class="size-5" />
                    </button>
                </div>
            </div>

            <div x-show="mobileNav" x-cloak class="border-t border-ink-200 bg-white px-4 py-3 md:hidden">
                <div class="flex flex-col gap-1">
                    <a href="{{ route('home') }}" class="rounded-lg px-3 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50">Store</a>
                    <a href="{{ route('store.hosting') }}" class="rounded-lg px-3 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50">Hosting</a>
                    <a href="{{ route('store.domains') }}" class="rounded-lg px-3 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50">Domains</a>
                    <a href="{{ route('store.contact') }}" class="rounded-lg px-3 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50">Contact</a>
                </div>
            </div>
        </header>

        <main class="min-h-[60vh]">{{ $slot }}</main>

        <footer class="mt-16 border-t border-ink-200 bg-ink-950 text-white">
            <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:px-6 md:grid-cols-4">
                <div class="md:col-span-2">
                    <div class="flex items-center gap-2.5">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-wedo-500 font-black">W</span>
                        <p class="text-lg font-bold">WEDO Hosting</p>
                    </div>
                    <p class="mt-4 max-w-md text-sm leading-relaxed text-ink-400">
                        Fast, secure and reliable hosting built for African businesses. Domains, cPanel hosting,
                        billing and support — all in one place.
                    </p>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-ink-500">Company</p>
                    <div class="mt-3 space-y-2 text-sm text-ink-300">
                        <a href="{{ route('store.hosting') }}" class="block hover:text-white">Hosting plans</a>
                        <a href="{{ route('store.domains') }}" class="block hover:text-white">Domain search</a>
                        <a href="{{ route('store.contact') }}" class="block hover:text-white">Contact</a>
                    </div>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.16em] text-ink-500">Account</p>
                    <div class="mt-3 space-y-2 text-sm text-ink-300">
                        <a href="{{ route('login') }}" class="block hover:text-white">Client login</a>
                        <a href="{{ route('register') }}" class="block hover:text-white">Create account</a>
                        <a href="{{ route('portal.invoices.index') }}" class="block hover:text-white">Pay an invoice</a>
                    </div>
                </div>
            </div>
            <div class="border-t border-white/10 px-4 py-5 text-center text-xs text-ink-500">
                © {{ date('Y') }} WEDO Hosting. All rights reserved.
            </div>
        </footer>

        @fluxScripts
    </body>
</html>
