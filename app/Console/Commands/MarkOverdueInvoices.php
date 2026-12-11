<?php

namespace App\Console\Commands;

use App\Services\Billing\InvoiceService;
use Illuminate\Console\Command;

class MarkOverdueInvoices extends Command
{
    protected $signature = 'billing:mark-overdue';

    protected $description = 'Mark unpaid invoices past their due date as overdue';

    public function handle(InvoiceService $invoices): int
    {
        $count = $invoices->markOverdue();
        $this->info("Marked {$count} invoice(s) overdue.");

        return self::SUCCESS;
    }
}
