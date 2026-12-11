<?php

namespace App\Console\Commands;

use App\Services\Billing\InvoiceService;
use Illuminate\Console\Command;

class GenerateRecurringInvoices extends Command
{
    protected $signature = 'billing:generate-invoices';

    protected $description = 'Generate renewal invoices for services approaching their due date';

    public function handle(InvoiceService $invoices): int
    {
        $count = $invoices->generateRenewalInvoices();
        $this->info("Generated {$count} renewal invoice(s).");

        return self::SUCCESS;
    }
}
