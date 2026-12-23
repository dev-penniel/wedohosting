<?php

use App\Models\Currency;
use App\Models\EmailTemplate;
use App\Models\InvoiceReminder;
use App\Models\PaymentGateway;
use App\Models\Setting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Mail\EmailService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Settings')] class extends Component
{
    public string $tab = 'general';

    public string $companyName = '';

    public string $companyEmail = '';

    public string $companyPhone = '';

    public string $companyAddress = '';

    public string $brandColor = '#FF6A00';

    public string $defaultCurrency = 'ZAR';

    public string $defaultTaxRate = '0';

    public string $invoicePrefix = 'INV';

    public string $invoiceNextNumber = '1';

    public string $invoiceDueDays = '7';

    public string $renewalInvoiceDays = '7';

    public string $suspensionGraceDays = '3';

    public string $domainRenewalReminderDays = '30';

    public string $bankName = '';

    public string $bankAccountName = '';

    public string $bankAccountNumber = '';

    public string $bankInstructions = '';

    public string $mailHost = '';

    public string $mailPort = '587';

    public string $mailUsername = '';

    public string $mailPassword = '';

    public string $mailEncryption = 'tls';

    public string $mailFromAddress = '';

    public string $mailFromName = '';

    public bool $gatewayModal = false;

    public ?int $gatewayId = null;

    public string $gatewayName = '';

    public string $gatewayDriver = 'paypal';

    public string $gatewayLabel = '';

    public bool $gatewayActive = true;

    public bool $gatewayTestMode = true;

    public string $gatewayInstructions = '';

    public array $gatewayCredentials = [];

    public bool $reminderModal = false;

    public ?int $reminderId = null;

    public string $reminderName = '';

    public string $reminderTiming = 'before';

    public string $reminderDays = '3';

    public string $reminderTemplate = 'invoice_reminder';

    public bool $reminderActive = true;

    public bool $templateModal = false;

    public ?int $templateId = null;

    public string $templateSubject = '';

    public string $templateBody = '';

    public bool $templateActive = true;

    public bool $staffModal = false;

    public string $staffName = '';

    public string $staffEmail = '';

    public string $staffPassword = '';

    public string $staffRole = 'staff';

    public function mount(): void
    {
        $this->companyName = (string) Setting::get('company_name', 'WEDO Hosting');
        $this->companyEmail = (string) Setting::get('company_email', '');
        $this->companyPhone = (string) Setting::get('company_phone', '');
        $this->companyAddress = (string) Setting::get('company_address', '');
        $this->brandColor = (string) Setting::get('brand_color', '#FF6A00');
        $this->defaultCurrency = wedo_default_currency();
        $this->defaultTaxRate = (string) Setting::get('default_tax_rate', '0');
        $this->invoicePrefix = (string) Setting::get('invoice_prefix', 'INV');
        $this->invoiceNextNumber = (string) Setting::get('invoice_next_number', '1');
        $this->invoiceDueDays = (string) Setting::get('invoice_due_days', '7');
        $this->renewalInvoiceDays = (string) Setting::get('renewal_invoice_days', '7');
        $this->suspensionGraceDays = (string) Setting::get('suspension_grace_days', '3');
        $this->domainRenewalReminderDays = (string) Setting::get('domain_renewal_reminder_days', '30');
        $this->bankName = (string) Setting::get('bank_name', '');
        $this->bankAccountName = (string) Setting::get('bank_account_name', '');
        $this->bankAccountNumber = (string) Setting::get('bank_account_number', '');
        $this->bankInstructions = (string) Setting::get('bank_instructions', '');
        $this->mailHost = (string) Setting::get('mail_host', '');
        $this->mailPort = (string) Setting::get('mail_port', '587');
        $this->mailUsername = (string) Setting::get('mail_username', '');
        $this->mailEncryption = (string) Setting::get('mail_encryption', 'tls');
        $this->mailFromAddress = (string) Setting::get('mail_from_address', '');
        $this->mailFromName = (string) Setting::get('mail_from_name', '');
    }

    public function saveGeneral(): void
    {
        $this->defaultCurrency = strtoupper(trim($this->defaultCurrency));

        $this->validate([
            'companyName' => 'required|string|max:120',
            'companyEmail' => 'nullable|email|max:190',
            'defaultCurrency' => ['required', 'string', 'size:3', 'alpha', Rule::in(['ZAR', 'USD'])],
            'defaultTaxRate' => 'required|numeric|min:0|max:100',
            'brandColor' => 'required|string|max:20',
        ]);

        Setting::set('company_name', $this->companyName, 'general');
        Setting::set('company_email', $this->companyEmail, 'general');
        Setting::set('company_phone', $this->companyPhone, 'general');
        Setting::set('company_address', $this->companyAddress, 'general');
        Setting::set('brand_color', $this->brandColor, 'general');
        Setting::set('default_currency', $this->defaultCurrency, 'general');
        Setting::set('default_tax_rate', $this->defaultTaxRate, 'billing');

        Currency::query()->where('code', '<>', $this->defaultCurrency)->update(['is_default' => false]);

        $currency = Currency::query()->where('code', $this->defaultCurrency)->first();
        $symbols = wedo_currency_symbols();

        if ($currency) {
            $currency->update(['is_default' => true, 'active' => true]);
        } else {
            Currency::create([
                'code' => $this->defaultCurrency,
                'name' => $this->defaultCurrency,
                'symbol' => $symbols[$this->defaultCurrency] ?? $this->defaultCurrency,
                'rate' => 1,
                'is_default' => true,
                'active' => true,
            ]);
        }

        AuditLogger::record('settings.general', null, 'General settings updated');
        session()->flash('success', 'General settings saved.');
    }

    public function saveBilling(): void
    {
        $this->validate([
            'invoicePrefix' => 'required|string|max:10',
            'invoiceNextNumber' => 'required|integer|min:1',
            'invoiceDueDays' => 'required|integer|min:0|max:180',
            'renewalInvoiceDays' => 'required|integer|min:0|max:90',
            'suspensionGraceDays' => 'required|integer|min:0|max:90',
            'domainRenewalReminderDays' => 'required|integer|min:0|max:120',
        ]);

        Setting::set('invoice_prefix', $this->invoicePrefix, 'billing');
        Setting::set('invoice_next_number', $this->invoiceNextNumber, 'billing');
        Setting::set('invoice_due_days', $this->invoiceDueDays, 'billing');
        Setting::set('renewal_invoice_days', $this->renewalInvoiceDays, 'billing');
        Setting::set('suspension_grace_days', $this->suspensionGraceDays, 'billing');
        Setting::set('domain_renewal_reminder_days', $this->domainRenewalReminderDays, 'billing');

        AuditLogger::record('settings.billing', null, 'Billing settings updated');
        session()->flash('success', 'Billing settings saved.');
    }

    public function saveBank(): void
    {
        Setting::set('bank_name', $this->bankName, 'billing');
        Setting::set('bank_account_name', $this->bankAccountName, 'billing');
        Setting::set('bank_account_number', $this->bankAccountNumber, 'billing');
        Setting::set('bank_instructions', $this->bankInstructions, 'billing');

        AuditLogger::record('settings.bank', null, 'Bank details updated');
        session()->flash('success', 'Bank transfer details saved.');
    }

    public function saveMail(): void
    {
        $this->validate([
            'mailHost' => 'nullable|string|max:190',
            'mailPort' => 'required|integer|min:1|max:65535',
            'mailFromAddress' => 'nullable|email|max:190',
            'mailEncryption' => 'required|in:tls,ssl,none',
        ]);

        Setting::set('mail_host', $this->mailHost, 'mail');
        Setting::set('mail_port', $this->mailPort, 'mail');
        Setting::set('mail_username', $this->mailUsername, 'mail');
        Setting::set('mail_encryption', $this->mailEncryption, 'mail');
        Setting::set('mail_from_address', $this->mailFromAddress, 'mail');
        Setting::set('mail_from_name', $this->mailFromName, 'mail');

        if ($this->mailPassword !== '') {
            Setting::set('mail_password', Crypt::encryptString($this->mailPassword), 'mail');
            $this->mailPassword = '';
        }

        AuditLogger::record('settings.mail', null, 'SMTP settings updated');
        session()->flash('success', 'Mail settings saved.');
    }

    public function testMail(EmailService $email): void
    {
        try {
            $email->applySmtpSettings();
            Mail::raw('This is a test email from your WEDO Hosting platform.', function ($message) {
                $message->to(auth()->user()->email)->subject('WEDO Hosting — test email');
            });
            session()->flash('success', 'Test email sent to '.auth()->user()->email.'.');
        } catch (\Throwable $e) {
            session()->flash('error', 'Test failed: '.$e->getMessage());
        }
    }

    public function credentialFields(): array
    {
        return match ($this->gatewayDriver) {
            'paypal' => ['client_id' => 'Client ID', 'client_secret' => 'Client secret', 'mode' => 'Mode (sandbox/live)'],
            'paystack' => ['secret_key' => 'Secret key', 'public_key' => 'Public key'],
            'stripe' => ['secret_key' => 'Secret key', 'webhook_secret' => 'Webhook signing secret'],
            'manual' => ['bank_name' => 'Bank name', 'account_name' => 'Account name', 'account_number' => 'Account number'],
            default => [],
        };
    }

    public function openGateway(?int $id = null): void
    {
        $this->resetValidation();

        if ($id) {
            $gateway = PaymentGateway::findOrFail($id);
            $this->gatewayId = $gateway->id;
            $this->gatewayName = $gateway->name;
            $this->gatewayDriver = $gateway->driver;
            $this->gatewayLabel = (string) $gateway->label;
            $this->gatewayActive = (bool) $gateway->active;
            $this->gatewayTestMode = (bool) $gateway->test_mode;
            $this->gatewayInstructions = (string) $gateway->instructions;
            $this->gatewayCredentials = $gateway->credentials ?? [];
        } else {
            $this->gatewayId = null;
            $this->gatewayName = 'PayPal';
            $this->gatewayDriver = 'paypal';
            $this->gatewayLabel = '';
            $this->gatewayActive = true;
            $this->gatewayTestMode = true;
            $this->gatewayInstructions = '';
            $this->gatewayCredentials = ['mode' => 'sandbox'];
        }

        $this->gatewayModal = true;
    }

    public function saveGateway(): void
    {
        $this->validate([
            'gatewayName' => 'required|string|max:120',
            'gatewayDriver' => 'required|in:paypal,paystack,stripe,manual',
            'gatewayLabel' => 'nullable|string|max:120',
        ]);

        $existing = $this->gatewayId ? PaymentGateway::find($this->gatewayId)?->credentials ?? [] : [];
        $credentials = $existing;

        foreach (array_keys($this->credentialFields()) as $key) {
            $value = $this->gatewayCredentials[$key] ?? '';
            if ($value !== '' && $value !== null) {
                $credentials[$key] = $value;
            }
        }

        $data = [
            'name' => $this->gatewayName,
            'driver' => $this->gatewayDriver,
            'label' => $this->gatewayLabel ?: null,
            'credentials' => $credentials,
            'active' => $this->gatewayActive,
            'test_mode' => $this->gatewayTestMode,
            'instructions' => $this->gatewayInstructions ?: null,
        ];

        if ($this->gatewayId) {
            PaymentGateway::findOrFail($this->gatewayId)->update($data);
        } else {
            PaymentGateway::create($data);
        }

        AuditLogger::record('settings.gateway', null, 'Payment gateway saved: '.$this->gatewayName);
        $this->gatewayModal = false;
        session()->flash('success', 'Payment gateway saved.');
    }

    public function toggleGateway(int $id): void
    {
        $gateway = PaymentGateway::findOrFail($id);
        $gateway->update(['active' => ! $gateway->active]);
    }

    public function deleteGateway(int $id): void
    {
        $gateway = PaymentGateway::withCount('payments')->findOrFail($id);

        if ($gateway->payments_count > 0) {
            session()->flash('error', 'This gateway has payments and cannot be deleted. Disable it instead.');

            return;
        }

        $gateway->delete();
        session()->flash('success', 'Gateway deleted.');
    }

    public function openReminder(?int $id = null): void
    {
        $this->resetValidation();

        if ($id) {
            $reminder = InvoiceReminder::findOrFail($id);
            $this->reminderId = $reminder->id;
            $this->reminderName = $reminder->name;
            $this->reminderTiming = $reminder->timing;
            $this->reminderDays = (string) $reminder->days_offset;
            $this->reminderTemplate = $reminder->template_key;
            $this->reminderActive = (bool) $reminder->active;
        } else {
            $this->reminderId = null;
            $this->reminderName = '';
            $this->reminderTiming = 'before';
            $this->reminderDays = '3';
            $this->reminderTemplate = 'invoice_reminder';
            $this->reminderActive = true;
        }

        $this->reminderModal = true;
    }

    public function saveReminder(): void
    {
        $this->validate([
            'reminderName' => 'required|string|max:120',
            'reminderTiming' => 'required|in:before,after',
            'reminderDays' => 'required|integer|min:0|max:120',
            'reminderTemplate' => 'required|string|exists:email_templates,key',
        ]);

        $data = [
            'name' => $this->reminderName,
            'timing' => $this->reminderTiming,
            'days_offset' => (int) $this->reminderDays,
            'template_key' => $this->reminderTemplate,
            'active' => $this->reminderActive,
        ];

        if ($this->reminderId) {
            InvoiceReminder::findOrFail($this->reminderId)->update($data);
        } else {
            InvoiceReminder::create($data);
        }

        $this->reminderModal = false;
        session()->flash('success', 'Reminder saved.');
    }

    public function deleteReminder(int $id): void
    {
        InvoiceReminder::findOrFail($id)->delete();
        session()->flash('success', 'Reminder deleted.');
    }

    public function openTemplate(int $id): void
    {
        $template = EmailTemplate::findOrFail($id);
        $this->templateId = $template->id;
        $this->templateSubject = $template->subject;
        $this->templateBody = $template->body;
        $this->templateActive = (bool) $template->active;
        $this->templateModal = true;
    }

    public function saveTemplate(): void
    {
        $this->validate([
            'templateSubject' => 'required|string|max:190',
            'templateBody' => 'required|string',
        ]);

        $template = EmailTemplate::findOrFail($this->templateId);
        $template->update([
            'subject' => $this->templateSubject,
            'body' => $this->templateBody,
            'active' => $this->templateActive,
        ]);

        AuditLogger::record('settings.template', $template, 'Email template updated');
        $this->templateModal = false;
        session()->flash('success', 'Email template saved.');
    }

    public function updateRole(int $userId, string $role): void
    {
        $user = User::findOrFail($userId);

        if ($user->id === auth()->id()) {
            session()->flash('error', 'You cannot change your own role.');

            return;
        }

        $user->update(['role' => $role]);
        AuditLogger::record('user.role_changed', $user, 'Role set to '.$role);
        session()->flash('success', 'User role updated.');
    }

    public function toggleUser(int $userId): void
    {
        $user = User::findOrFail($userId);

        if ($user->id === auth()->id()) {
            session()->flash('error', 'You cannot deactivate your own account.');

            return;
        }

        $user->update(['is_active' => ! $user->is_active]);
        session()->flash('success', 'User status updated.');
    }

    public function openStaff(): void
    {
        $this->resetValidation();
        $this->reset(['staffName', 'staffEmail', 'staffPassword']);
        $this->staffRole = 'staff';
        $this->staffModal = true;
    }

    public function saveStaff(): void
    {
        $this->validate([
            'staffName' => 'required|string|max:120',
            'staffEmail' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'staffPassword' => 'required|string|min:8',
            'staffRole' => 'required|in:admin,staff',
        ]);

        $user = User::create([
            'name' => $this->staffName,
            'email' => $this->staffEmail,
            'password' => Hash::make($this->staffPassword),
            'role' => $this->staffRole,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        AuditLogger::record('user.created', $user, 'Staff account created');
        $this->staffModal = false;
        session()->flash('success', 'Staff account created.');
    }

    public function with(): array
    {
        return [
            'gateways' => PaymentGateway::query()->orderBy('sort_order')->get(),
            'reminders' => InvoiceReminder::query()->orderBy('timing')->orderBy('days_offset')->get(),
            'templates' => EmailTemplate::query()->orderBy('name')->get(),
            'users' => User::query()->whereIn('role', ['admin', 'staff'])->orderBy('name')->get(),
            'currencies' => Currency::query()->where('active', true)->orderByDesc('is_default')->orderBy('code')->get(),
        ];
    }
}; ?>

<div class="space-y-6">
    <x-page-header title="Settings" subtitle="Business, billing, payment, mail and access configuration." eyebrow="Platform" />

    @if (session('success')) <x-alert type="success">{{ session('success') }}</x-alert> @endif
    @if (session('error')) <x-alert type="error">{{ session('error') }}</x-alert> @endif

    <div class="flex flex-wrap gap-2">
        @foreach (['general' => 'General', 'billing' => 'Billing', 'bank' => 'Bank transfer', 'gateways' => 'Gateways', 'mail' => 'Email / SMTP', 'reminders' => 'Reminders', 'templates' => 'Templates', 'staff' => 'Staff & roles'] as $key => $label)
            <button wire:click="$set('tab', '{{ $key }}')"
                    class="wedo-btn wedo-btn-sm {{ $tab === $key ? 'bg-ink-900 text-white' : 'border border-ink-200 bg-white text-ink-600 hover:bg-ink-50' }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($tab === 'general')
        <x-panel title="Business information" subtitle="Shown on invoices, emails and the storefront">
            <form wire:submit="saveGeneral" class="grid gap-4 p-5 sm:grid-cols-2">
                <div>
                    <label class="wedo-label">Company name</label>
                    <input wire:model="companyName" type="text" class="wedo-input">
                    @error('companyName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="wedo-label">Support email</label>
                    <input wire:model="companyEmail" type="email" class="wedo-input">
                    @error('companyEmail') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="wedo-label">Phone</label>
                    <input wire:model="companyPhone" type="text" class="wedo-input">
                </div>
                <div>
                    <label class="wedo-label">Brand colour</label>
                    <div class="flex items-center gap-2">
                        <input wire:model="brandColor" type="color" class="h-10 w-14 cursor-pointer rounded-lg border border-ink-200 bg-white p-1">
                        <input wire:model="brandColor" type="text" class="wedo-input">
                    </div>
                </div>
                <div class="sm:col-span-2">
                    <label class="wedo-label">Business address</label>
                    <textarea wire:model="companyAddress" rows="2" class="wedo-input"></textarea>
                </div>
                <div>
                    <label class="wedo-label">Default currency</label>
                    <select wire:model="defaultCurrency" class="wedo-select">
                        @forelse ($currencies as $currency)
                            <option value="{{ $currency->code }}">{{ $currency->code }} — {{ $currency->name }}</option>
                        @empty
                            @foreach (['ZAR', 'USD'] as $code)
                                <option value="{{ $code }}">{{ $code }}</option>
                            @endforeach
                        @endforelse
                    </select>
                </div>
                <div>
                    <label class="wedo-label">Default tax rate (%)</label>
                    <input wire:model="defaultTaxRate" type="number" step="0.01" min="0" class="wedo-input">
                    @error('defaultTaxRate') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="wedo-btn-primary">Save general settings</button>
                </div>
            </form>
        </x-panel>
    @endif

    @if ($tab === 'billing')
        <x-panel title="Invoicing & automation" subtitle="Numbering, due dates and automated billing windows">
            <form wire:submit="saveBilling" class="grid gap-4 p-5 sm:grid-cols-2">
                <div>
                    <label class="wedo-label">Invoice prefix</label>
                    <input wire:model="invoicePrefix" type="text" class="wedo-input">
                    @error('invoicePrefix') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="wedo-label">Next invoice number</label>
                    <input wire:model="invoiceNextNumber" type="number" class="wedo-input">
                    @error('invoiceNextNumber') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="wedo-label">Invoice due (days)</label>
                    <input wire:model="invoiceDueDays" type="number" class="wedo-input">
                </div>
                <div>
                    <label class="wedo-label">Renewal invoice lead (days)</label>
                    <input wire:model="renewalInvoiceDays" type="number" class="wedo-input">
                </div>
                <div>
                    <label class="wedo-label">Suspension grace (days)</label>
                    <input wire:model="suspensionGraceDays" type="number" class="wedo-input">
                </div>
                <div>
                    <label class="wedo-label">Domain renewal reminder (days)</label>
                    <input wire:model="domainRenewalReminderDays" type="number" class="wedo-input">
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="wedo-btn-primary">Save billing settings</button>
                </div>
            </form>
        </x-panel>
    @endif

    @if ($tab === 'bank')
        <x-panel title="Manual bank transfer" subtitle="Displayed to clients on unpaid invoices">
            <form wire:submit="saveBank" class="grid gap-4 p-5 sm:grid-cols-2">
                <div>
                    <label class="wedo-label">Bank name</label>
                    <input wire:model="bankName" type="text" class="wedo-input">
                </div>
                <div>
                    <label class="wedo-label">Account name</label>
                    <input wire:model="bankAccountName" type="text" class="wedo-input">
                </div>
                <div>
                    <label class="wedo-label">Account number</label>
                    <input wire:model="bankAccountNumber" type="text" class="wedo-input">
                </div>
                <div class="sm:col-span-2">
                    <label class="wedo-label">Payment instructions</label>
                    <textarea wire:model="bankInstructions" rows="3" class="wedo-input" placeholder="Use your invoice number as the transfer reference, then upload proof of payment."></textarea>
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="wedo-btn-primary">Save bank details</button>
                </div>
            </form>
        </x-panel>
    @endif

    @if ($tab === 'gateways')
        <x-panel title="Payment gateways" subtitle="Card, wallet and manual payment providers">
            <x-slot:actions>
                <button wire:click="openGateway" class="wedo-btn-primary wedo-btn-sm"><x-icon name="plus" class="size-4" /> Add gateway</button>
            </x-slot:actions>
            <div class="divide-y divide-ink-100">
                @forelse ($gateways as $gateway)
                    <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <div class="flex items-center gap-2">
                                <p class="text-sm font-semibold text-ink-900">{{ $gateway->label ?: $gateway->name }}</p>
                                <x-badge :color="$gateway->active ? 'green' : 'zinc'">{{ $gateway->active ? 'Active' : 'Off' }}</x-badge>
                                <x-badge color="blue">{{ ucfirst($gateway->driver) }}</x-badge>
                                @if ($gateway->test_mode)<x-badge color="amber">Test</x-badge>@endif
                            </div>
                            <p class="mt-0.5 text-xs text-ink-500">{{ $gateway->instructions ?: 'No instructions set.' }}</p>
                        </div>
                        <div class="flex gap-1">
                            <button wire:click="toggleGateway({{ $gateway->id }})" class="wedo-btn-secondary wedo-btn-sm">{{ $gateway->active ? 'Disable' : 'Enable' }}</button>
                            <button wire:click="openGateway({{ $gateway->id }})" class="wedo-btn-dark wedo-btn-sm">Configure</button>
                            <button wire:click="deleteGateway({{ $gateway->id }})" wire:confirm="Delete this gateway?" class="rounded-lg p-1.5 text-ink-400 hover:bg-red-50 hover:text-red-600"><x-icon name="trash" class="size-4" /></button>
                        </div>
                    </div>
                @empty
                    <div class="p-5"><x-empty-state icon="credit-card" title="No gateways configured" description="Add PayPal, Paystack, Stripe or a manual method." /></div>
                @endforelse
            </div>
        </x-panel>
    @endif

    @if ($tab === 'mail')
        <x-panel title="Email delivery" subtitle="SMTP credentials for invoices, reminders and support notifications">
            <form wire:submit="saveMail" class="grid gap-4 p-5 sm:grid-cols-2">
                <div>
                    <label class="wedo-label">SMTP host</label>
                    <input wire:model="mailHost" type="text" class="wedo-input" placeholder="smtp.mailgun.org">
                </div>
                <div>
                    <label class="wedo-label">Port</label>
                    <input wire:model="mailPort" type="number" class="wedo-input">
                </div>
                <div>
                    <label class="wedo-label">Username</label>
                    <input wire:model="mailUsername" type="text" class="wedo-input">
                </div>
                <div>
                    <label class="wedo-label">Password</label>
                    <input wire:model="mailPassword" type="password" class="wedo-input" autocomplete="new-password" placeholder="Leave blank to keep current">
                </div>
                <div>
                    <label class="wedo-label">Encryption</label>
                    <select wire:model="mailEncryption" class="wedo-select">
                        <option value="tls">TLS</option>
                        <option value="ssl">SSL</option>
                        <option value="none">None</option>
                    </select>
                </div>
                <div>
                    <label class="wedo-label">From address</label>
                    <input wire:model="mailFromAddress" type="email" class="wedo-input">
                </div>
                <div>
                    <label class="wedo-label">From name</label>
                    <input wire:model="mailFromName" type="text" class="wedo-input">
                </div>
                <div class="sm:col-span-2 flex flex-wrap gap-2">
                    <button type="submit" class="wedo-btn-primary">Save mail settings</button>
                    <button type="button" wire:click="testMail" class="wedo-btn-secondary">Send test email</button>
                </div>
            </form>
        </x-panel>
    @endif

    @if ($tab === 'reminders')
        <x-panel title="Invoice reminders" subtitle="Automated reminder schedule relative to the due date">
            <x-slot:actions>
                <button wire:click="openReminder" class="wedo-btn-primary wedo-btn-sm"><x-icon name="plus" class="size-4" /> Add reminder</button>
            </x-slot:actions>
            <div class="divide-y divide-ink-100">
                @forelse ($reminders as $reminder)
                    <div class="flex items-center justify-between px-5 py-4">
                        <div>
                            <p class="text-sm font-semibold text-ink-900">{{ $reminder->name }}</p>
                            <p class="text-xs text-ink-500">{{ ucfirst($reminder->timing) }} due date by {{ $reminder->days_offset }} day(s) · {{ $reminder->template_key }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <x-badge :color="$reminder->active ? 'green' : 'zinc'">{{ $reminder->active ? 'Active' : 'Off' }}</x-badge>
                            <button wire:click="openReminder({{ $reminder->id }})" class="wedo-btn-secondary wedo-btn-sm">Edit</button>
                            <button wire:click="deleteReminder({{ $reminder->id }})" wire:confirm="Delete this reminder?" class="rounded-lg p-1.5 text-ink-400 hover:bg-red-50 hover:text-red-600"><x-icon name="trash" class="size-4" /></button>
                        </div>
                    </div>
                @empty
                    <div class="p-5"><x-empty-state icon="bell" title="No reminders" description="Add a reminder to chase unpaid invoices automatically." /></div>
                @endforelse
            </div>
        </x-panel>
    @endif

    @if ($tab === 'templates')
        <x-panel title="Email templates" subtitle="Customise the messages sent to clients">
            <div class="divide-y divide-ink-100">
                @foreach ($templates as $template)
                    <div class="flex items-center justify-between px-5 py-4">
                        <div>
                            <p class="text-sm font-semibold text-ink-900">{{ $template->name }}</p>
                            <p class="text-xs text-ink-500">{{ $template->key }} · {{ $template->subject }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <x-badge :color="$template->active ? 'green' : 'zinc'">{{ $template->active ? 'On' : 'Off' }}</x-badge>
                            <button wire:click="openTemplate({{ $template->id }})" class="wedo-btn-secondary wedo-btn-sm">Edit</button>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-panel>
    @endif

    @if ($tab === 'staff')
        <x-panel title="Staff & roles" subtitle="Administrators can manage everything; staff manage day-to-day operations">
            <x-slot:actions>
                <button wire:click="openStaff" class="wedo-btn-primary wedo-btn-sm"><x-icon name="plus" class="size-4" /> Add staff</button>
            </x-slot:actions>
            <div class="divide-y divide-ink-100">
                @foreach ($users as $user)
                    <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-ink-900">{{ $user->name }} @if ($user->id === auth()->id()) <span class="text-xs text-ink-400">(you)</span> @endif</p>
                            <p class="text-xs text-ink-500">{{ $user->email }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <select wire:change="updateRole({{ $user->id }}, $event.target.value)" class="wedo-select w-32 py-1.5 text-xs" @disabled($user->id === auth()->id())>
                                <option value="admin" @selected($user->role === 'admin')>Admin</option>
                                <option value="staff" @selected($user->role === 'staff')>Staff</option>
                            </select>
                            <x-badge :color="$user->is_active ? 'green' : 'red'">{{ $user->is_active ? 'Active' : 'Disabled' }}</x-badge>
                            @if ($user->id !== auth()->id())
                                <button wire:click="toggleUser({{ $user->id }})" class="wedo-btn-ghost wedo-btn-sm">{{ $user->is_active ? 'Disable' : 'Enable' }}</button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="border-t border-ink-100 px-5 py-3 text-xs text-ink-500">
                Clients are managed from the <a href="{{ route('admin.clients.index') }}" class="wedo-link">clients area</a>.
            </div>
        </x-panel>
    @endif

    @if ($gatewayModal)
        <x-modal :title="$gatewayId ? 'Configure gateway' : 'Add payment gateway'" :open="true" width="max-w-2xl">
            <form wire:submit="saveGateway" class="space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="wedo-label">Name</label>
                        <input wire:model="gatewayName" type="text" class="wedo-input" placeholder="Paystack">
                        @error('gatewayName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Driver</label>
                        <select wire:model.live="gatewayDriver" class="wedo-select">
                            <option value="paypal">PayPal</option>
                            <option value="paystack">Paystack</option>
                            <option value="stripe">Stripe</option>
                            <option value="manual">Manual</option>
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Checkout label</label>
                        <input wire:model="gatewayLabel" type="text" class="wedo-input" placeholder="Pay with card">
                    </div>
                    <div class="flex items-end gap-5 pb-1">
                        <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                            <input type="checkbox" wire:model="gatewayActive" class="size-4 rounded border-ink-300 text-wedo-500"> Active
                        </label>
                        <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                            <input type="checkbox" wire:model="gatewayTestMode" class="size-4 rounded border-ink-300 text-wedo-500"> Test mode
                        </label>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="wedo-label">Checkout instructions</label>
                        <textarea wire:model="gatewayInstructions" rows="2" class="wedo-input"></textarea>
                    </div>
                </div>

                @if (count($this->credentialFields()))
                    <div class="rounded-xl border border-ink-200 p-4">
                        <p class="text-sm font-semibold text-ink-900">Credentials</p>
                        <p class="mt-0.5 text-xs text-ink-500">Stored encrypted at rest. Leave blank to keep existing values.</p>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            @foreach ($this->credentialFields() as $key => $label)
                                <div>
                                    <label class="wedo-label">{{ $label }}</label>
                                    <input wire:model="gatewayCredentials.{{ $key }}" type="{{ str_contains($key, 'secret') || str_contains($key, 'key') ? 'password' : 'text' }}" class="wedo-input" autocomplete="new-password">
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="flex justify-end gap-2 border-t border-ink-100 pt-4">
                    <button type="button" wire:click="$set('gatewayModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary">Save gateway</button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($reminderModal)
        <x-modal :title="$reminderId ? 'Edit reminder' : 'Add reminder'" :open="true">
            <form wire:submit="saveReminder" class="space-y-4">
                <div>
                    <label class="wedo-label">Name</label>
                    <input wire:model="reminderName" type="text" class="wedo-input" placeholder="Payment reminder">
                    @error('reminderName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="wedo-label">Timing</label>
                        <select wire:model="reminderTiming" class="wedo-select">
                            <option value="before">Before due date</option>
                            <option value="after">After due date</option>
                        </select>
                    </div>
                    <div>
                        <label class="wedo-label">Days</label>
                        <input wire:model="reminderDays" type="number" min="0" class="wedo-input">
                    </div>
                </div>
                <div>
                    <label class="wedo-label">Template</label>
                    <select wire:model="reminderTemplate" class="wedo-select">
                        @foreach ($templates as $template)
                            <option value="{{ $template->key }}">{{ $template->name }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                    <input type="checkbox" wire:model="reminderActive" class="size-4 rounded border-ink-300 text-wedo-500"> Active
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('reminderModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary">Save reminder</button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($templateModal)
        <x-modal title="Edit email template" :open="true" width="max-w-3xl">
            <form wire:submit="saveTemplate" class="space-y-4">
                <div>
                    <label class="wedo-label">Subject</label>
                    <input wire:model="templateSubject" type="text" class="wedo-input">
                    @error('templateSubject') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="wedo-label">Body (HTML or plain text)</label>
                    <textarea wire:model="templateBody" rows="14" class="wedo-input font-mono text-xs"></textarea>
                    @error('templateBody') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    <p class="mt-1 text-xs text-ink-400">Use placeholders like <code>@{{ client_name }}</code>, <code>@{{ invoice_number }}</code> and <code>@{{ invoice_total }}</code>.</p>
                </div>
                <label class="flex items-center gap-2 text-sm font-medium text-ink-800">
                    <input type="checkbox" wire:model="templateActive" class="size-4 rounded border-ink-300 text-wedo-500"> Active
                </label>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('templateModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary">Save template</button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($staffModal)
        <x-modal title="Add staff account" :open="true">
            <form wire:submit="saveStaff" class="space-y-4">
                <div>
                    <label class="wedo-label">Full name</label>
                    <input wire:model="staffName" type="text" class="wedo-input">
                    @error('staffName') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="wedo-label">Email</label>
                    <input wire:model="staffEmail" type="email" class="wedo-input">
                    @error('staffEmail') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="wedo-label">Password</label>
                        <input wire:model="staffPassword" type="password" class="wedo-input" autocomplete="new-password">
                        @error('staffPassword') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wedo-label">Role</label>
                        <select wire:model="staffRole" class="wedo-select">
                            <option value="staff">Staff</option>
                            <option value="admin">Administrator</option>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('staffModal', false)" class="wedo-btn-secondary">Cancel</button>
                    <button type="submit" class="wedo-btn-primary">Create account</button>
                </div>
            </form>
        </x-modal>
    @endif
</div>
