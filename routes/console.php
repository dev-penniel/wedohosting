<?php

use App\Console\Commands\GenerateRecurringInvoices;
use App\Console\Commands\MarkOverdueInvoices;
use App\Console\Commands\SendDomainRenewalReminders;
use App\Console\Commands\SendInvoiceReminders;
use App\Console\Commands\SyncServers;
use App\Console\Commands\SuspendOverdueServices;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(GenerateRecurringInvoices::class)->dailyAt('02:00');
Schedule::command(MarkOverdueInvoices::class)->dailyAt('02:30');
Schedule::command(SendInvoiceReminders::class)->dailyAt('08:00');
Schedule::command(SuspendOverdueServices::class)->dailyAt('03:00');
Schedule::command(SendDomainRenewalReminders::class)->dailyAt('08:30');
Schedule::command(SyncServers::class)->hourly();
