<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Models\Setting;
use App\Services\Mail\EmailService;
use Illuminate\Console\Command;

class SendInvoiceReminders extends Command
{
    protected $signature = 'billing:send-reminders';

    protected $description = 'Send scheduled invoice reminders before and after due dates';

    public function handle(EmailService $email): int
    {
        $sent = 0;

        foreach (InvoiceReminder::query()->where('active', true)->get() as $reminder) {
            $target = $reminder->timing === 'before'
                ? now()->addDays($reminder->days_offset)
                : now()->subDays($reminder->days_offset);

            $invoices = Invoice::query()
                ->with('client')
                ->whereIn('status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PARTIALLY_PAID, Invoice::STATUS_OVERDUE])
                ->whereDate('due_date', $target->toDateString())
                ->get();

            foreach ($invoices as $invoice) {
                $already = AuditLog::query()
                    ->where('action', 'reminder.sent')
                    ->where('model_type', $invoice->getMorphClass())
                    ->where('model_id', $invoice->id)
                    ->whereJsonContains('properties->reminder_id', $reminder->id)
                    ->exists();

                if ($already) {
                    continue;
                }

                $email->sendTemplate($reminder->template_key, $invoice->client->email, [
                    'client_name' => $invoice->client->fullName(),
                    'invoice_number' => $invoice->number,
                    'invoice_total' => wedo_money((float) $invoice->total, $invoice->currency),
                    'amount_due' => wedo_money($invoice->balance(), $invoice->currency),
                    'due_date' => $invoice->due_date?->format('M j, Y'),
                    'company_name' => Setting::get('company_name', 'WEDO Hosting'),
                ]);

                AuditLog::create([
                    'action' => 'reminder.sent',
                    'model_type' => $invoice->getMorphClass(),
                    'model_id' => $invoice->id,
                    'description' => 'Reminder: '.$reminder->name,
                    'properties' => ['reminder_id' => $reminder->id],
                ]);

                $sent++;
            }
        }

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
