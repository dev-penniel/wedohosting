<?php

use App\Http\Controllers\PaymentController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public storefront
|--------------------------------------------------------------------------
*/
Route::livewire('/', 'pages::store.home')->name('home');

Route::get('/dashboard', function () {
    $user = request()->user();

    return redirect()->route($user?->canManage() ? 'admin.dashboard' : 'portal.dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');
Route::livewire('/hosting', 'pages::store.hosting')->name('store.hosting');
Route::livewire('/domains', 'pages::store.domains')->name('store.domains');
Route::livewire('/domains/register/{domain}', 'pages::store.domain-checkout')
    ->where('domain', '[A-Za-z0-9._-]+')
    ->name('store.domain-checkout');
Route::livewire('/contact', 'pages::store.contact')->name('store.contact');
Route::livewire('/order/{slug}', 'pages::store.checkout')->name('store.checkout');

/*
|--------------------------------------------------------------------------
| Payment returns & gateway webhooks
|--------------------------------------------------------------------------
*/
Route::get('/payments/return/{gateway}', [PaymentController::class, 'handleReturn'])->name('payments.return');
Route::get('/payments/cancel', [PaymentController::class, 'handleCancel'])->name('payments.cancel');
Route::post('/webhooks/{gateway}', [WebhookController::class, 'handle'])->name('webhooks.handle');

/*
|--------------------------------------------------------------------------
| Customer portal
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'client'])->prefix('portal')->name('portal.')->group(function () {
    Route::livewire('/', 'pages::portal.dashboard')->name('dashboard');
    Route::livewire('/services', 'pages::portal.services')->name('services.index');
    Route::livewire('/services/{id}', 'pages::portal.service')->name('services.show');
    Route::livewire('/domains', 'pages::portal.domains')->name('domains.index');
    Route::livewire('/invoices', 'pages::portal.invoices')->name('invoices.index');
    Route::livewire('/invoices/{id}', 'pages::portal.invoice')->name('invoices.show');
    Route::livewire('/payments', 'pages::portal.payments')->name('payments.index');
    Route::livewire('/support', 'pages::portal.support')->name('support.index');
    Route::livewire('/support/{id}', 'pages::portal.ticket')->name('support.show');
    Route::livewire('/profile', 'pages::portal.profile')->name('profile');
});

/*
|--------------------------------------------------------------------------
| Administration
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'verified', 'staff'])->prefix('admin')->name('admin.')->group(function () {
    Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');

    Route::livewire('/clients', 'pages::admin.clients')->name('clients.index');
    Route::livewire('/clients/{id}', 'pages::admin.client')->name('clients.show');

    Route::livewire('/services', 'pages::admin.services')->name('services.index');
    Route::livewire('/services/{id}', 'pages::admin.service')->name('services.show');

    Route::livewire('/products', 'pages::admin.products')->name('products.index');
    Route::livewire('/domains', 'pages::admin.domains')->name('domains.index');
    Route::livewire('/registrars', 'pages::admin.registrars')->name('registrars.index');

    Route::livewire('/orders', 'pages::admin.orders')->name('orders.index');
    Route::livewire('/orders/{id}', 'pages::admin.order')->name('orders.show');

    Route::livewire('/invoices', 'pages::admin.invoices')->name('invoices.index');
    Route::livewire('/invoices/{id}', 'pages::admin.invoice')->name('invoices.show');

    Route::get('/payments/{payment}/proof', [PaymentController::class, 'proof'])->name('payments.proof');
    Route::livewire('/payments', 'pages::admin.payments')->name('payments.index');
    Route::livewire('/servers', 'pages::admin.servers')->name('servers.index');
    Route::livewire('/support', 'pages::admin.support')->name('support.index');
    Route::livewire('/support/{id}', 'pages::admin.ticket')->name('support.show');

    Route::livewire('/reports', 'pages::admin.reports')->name('reports');
    Route::livewire('/settings', 'pages::admin.settings')->name('settings');
    Route::livewire('/audit-log', 'pages::admin.audit')->name('audit.index');
});

require __DIR__.'/settings.php';
