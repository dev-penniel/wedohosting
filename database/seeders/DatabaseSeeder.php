<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\CreditTransaction;
use App\Models\Currency;
use App\Models\Domain;
use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoiceReminder;
use App\Models\Order;
use App\Models\OrderForm;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\Registrar;
use App\Models\Server;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\Ticket;
use App\Models\TldPrice;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // $admin = $this->makeUser('WEDO Admin', 'billing@wedocollective.co.za', User::ROLE_ADMIN);
        // $staff = $this->makeUser('Ifeoma Nwosu', 'staff@wedo.test', User::ROLE_STAFF);

        // $this->seedSettings();
        $this->seedCurrenciesAndTax();
        // $this->seedGateways();
        // $this->seedEmailTemplates();
        // $this->seedReminders();

        // $server = $this->seedServers();
        // $registrar = $this->seedRegistrars();
        // $products = $this->seedProducts($server);

        // OrderForm::updateOrCreate(
        //     ['slug' => 'default'],
        //     ['name' => 'Default order form', 'description' => 'Standard WEDO hosting checkout', 'active' => true, 'requires_domain' => true]
        // );
        

        // $clients = $this->seedClients();

        // $services = $this->seedServices($clients, $products, $server);
        // $this->seedDomains($clients, $registrar);
        // $this->seedInvoices($clients, $services, $admin);
        // $this->seedOrders($clients, $products);
        // $this->seedTickets($clients, $admin);
        // $this->seedAudit($admin, $staff);

        // CreditTransaction::updateOrCreate(
        //     ['client_id' => $clients['adaeze']->id, 'description' => 'Loyalty credit'],
        //     ['created_by' => $admin->id, 'type' => 'credit', 'amount' => 2500]
        // );
        // $clients['adaeze']->update(['credit_balance' => 2500]);
    }

    protected function makeUser(string $name, string $email, string $role): User
    {
        $user = User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => 'password', 'role' => $role, 'is_active' => true]
        );

        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    protected function seedSettings(): void
    {
        $settings = [
            ['company_name', 'WEDO Hosting', 'general'],
            ['company_email', 'hello@wedo.test', 'general'],
            ['company_phone', '+27 21 000 0000', 'general'],
            ['company_address', "1 Long Street\nCape Town, Western Cape, South Africa", 'general'],
            ['brand_color', '#FF6A00', 'general'],
            ['default_currency', 'ZAR', 'general'],
            ['default_tax_rate', '15', 'billing'],
            ['invoice_prefix', 'INV', 'billing'],
            ['invoice_next_number', '1200', 'billing'],
            ['invoice_due_days', '7', 'billing'],
            ['renewal_invoice_days', '7', 'billing'],
            ['suspension_grace_days', '3', 'billing'],
            ['domain_renewal_reminder_days', '30', 'billing'],
            ['bank_name', 'First National Bank', 'billing'],
            ['bank_account_name', 'WEDO Hosting (Pty) Ltd', 'billing'],
            ['bank_account_number', '62000000000', 'billing'],
            ['bank_instructions', 'Transfer the invoice total to the account above, use your invoice number as the reference, then upload proof of payment from your invoice page.', 'billing'],
            ['mail_host', 'smtp.mailtrap.io', 'mail'],
            ['mail_port', '587', 'mail'],
            ['mail_username', 'wedo-demo', 'mail'],
            ['mail_encryption', 'tls', 'mail'],
            ['mail_from_address', 'billing@wedo.test', 'mail'],
            ['mail_from_name', 'WEDO Hosting', 'mail'],
        ];

        foreach ($settings as [$key, $value, $group]) {
            Setting::set($key, $value, $group);
        }
    }

    protected function seedCurrenciesAndTax(): void
    {
        $currencies = [
            ['ZAR', 'South African Rand', 'R', 1, true],
            ['USD', 'United States Dollar', '$', 1, false],
        ];

        foreach ($currencies as [$code, $name, $symbol, $rate, $default]) {
            Currency::updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'symbol' => $symbol, 'rate' => $rate, 'is_default' => $default, 'active' => true]
            );
        }

        TaxRate::updateOrCreate(
            ['name' => 'VAT'],
            ['rate' => 15, 'country' => 'ZA', 'active' => true]
        );
    }

    protected function seedGateways(): void
    {
        $gateways = [
            [
                'name' => 'Bank Transfer',
                'driver' => 'manual',
                'label' => 'Bank transfer',
                'active' => true,
                'test_mode' => false,
                'sort_order' => 1,
                'instructions' => 'Pay directly into the WEDO bank account and upload your proof of payment.',
                'credentials' => [
                    'bank_name' => 'First National Bank',
                    'account_name' => 'WEDO Hosting (Pty) Ltd',
                    'account_number' => '62000000000',
                ],
            ],
            [
                'name' => 'Paystack',
                'driver' => 'paystack',
                'label' => 'Pay with card (Paystack)',
                'active' => true,
                'test_mode' => true,
                'sort_order' => 2,
                'instructions' => 'Secure card, transfer and USSD payments via Paystack.',
                'credentials' => ['secret_key' => 'sk_test_wedo_demo', 'public_key' => 'pk_test_wedo_demo'],
            ],
            [
                'name' => 'PayPal',
                'driver' => 'paypal',
                'label' => 'PayPal',
                'active' => false,
                'test_mode' => true,
                'sort_order' => 3,
                'instructions' => 'Pay with your PayPal balance or linked card.',
                'credentials' => ['client_id' => 'demo-client-id', 'client_secret' => 'demo-client-secret', 'mode' => 'sandbox'],
            ],
            [
                'name' => 'Stripe',
                'driver' => 'stripe',
                'label' => 'Card (Stripe)',
                'active' => false,
                'test_mode' => true,
                'sort_order' => 4,
                'instructions' => 'International card payments via Stripe.',
                'credentials' => ['secret_key' => 'sk_test_wedo_demo', 'webhook_secret' => 'whsec_wedo_demo'],
            ],
        ];

        foreach ($gateways as $gateway) {
            PaymentGateway::updateOrCreate(['name' => $gateway['name']], $gateway);
        }
    }

    protected function seedEmailTemplates(): void
    {
        $wrap = fn (string $heading, string $body) => <<<HTML
<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;color:#17171b">
    <div style="background:#17171b;padding:24px;text-align:center">
        <span style="display:inline-block;background:#ff6a00;color:#fff;font-weight:800;padding:8px 12px;border-radius:10px">WEDO</span>
    </div>
    <div style="padding:28px 24px;border:1px solid #ececf0;border-top:0">
        <h1 style="font-size:20px;margin:0 0 16px">{$heading}</h1>
        {$body}
        <p style="margin-top:28px;color:#90909e;font-size:12px">WEDO Hosting &middot; hello@wedo.test</p>
    </div>
</div>
HTML;

        $templates = [
            ['welcome', 'Welcome email', 'Welcome to WEDO Hosting', $wrap('Welcome aboard, {{ client_name }}', '<p>Your WEDO account is ready. You can manage services, domains and invoices from your client portal.</p>')],
            ['order_confirmation', 'Order confirmation', 'Order {{ order_number }} confirmed', $wrap('Thanks for your order', '<p>Hi {{ client_name }}, we have received order <strong>{{ order_number }}</strong> for {{ order_total }}. We will email you as soon as it is provisioned.</p>')],
            ['invoice_created', 'Invoice created', 'Invoice {{ invoice_number }} from WEDO Hosting', $wrap('Invoice {{ invoice_number }}', '<p>Hi {{ client_name }}, your invoice <strong>{{ invoice_number }}</strong> for {{ invoice_total }} is due on {{ due_date }}.</p><p>You can pay online or by bank transfer from your portal.</p>')],
            ['invoice_reminder', 'Invoice reminder', 'Reminder: invoice {{ invoice_number }} is due', $wrap('Payment reminder', '<p>Hi {{ client_name }}, this is a friendly reminder that invoice <strong>{{ invoice_number }}</strong> for {{ invoice_total }} is due on {{ due_date }}.</p>')],
            ['payment_received', 'Payment received', 'Payment received for invoice {{ invoice_number }}', $wrap('Payment received', '<p>Hi {{ client_name }}, we have received your payment of {{ payment_amount }} for invoice {{ invoice_number }}. Thank you!</p>')],
            ['service_suspended', 'Service suspended', 'Service {{ service_domain }} suspended', $wrap('Service suspended', '<p>Hi {{ client_name }}, service <strong>{{ service_domain }}</strong> has been suspended due to an unpaid invoice. Settle the balance to restore it immediately.</p>')],
            ['domain_expiry', 'Domain expiry reminder', 'Domain {{ domain_name }} is expiring soon', $wrap('Domain renewal', '<p>Hi {{ client_name }}, your domain <strong>{{ domain_name }}</strong> expires on {{ expiry_date }}. Renew from your portal to avoid downtime.</p>')],
            ['ticket_reply', 'Ticket reply', 'Re: {{ ticket_subject }} [#{{ ticket_number }}]', $wrap('New reply on your ticket', '<p>Hi {{ client_name }}, our team has replied to ticket <strong>#{{ ticket_number }}</strong>:</p><blockquote style="border-left:3px solid #ff6a00;padding-left:12px;color:#4a4a55">{{ reply_message }}</blockquote>')],
        ];

        foreach ($templates as [$key, $name, $subject, $body]) {
            EmailTemplate::updateOrCreate(['key' => $key], ['name' => $name, 'subject' => $subject, 'body' => $body, 'active' => true]);
        }
    }

    protected function seedReminders(): void
    {
        $reminders = [
            ['Upcoming due reminder', 3, 'before', 'invoice_reminder'],
            ['Due today', 0, 'before', 'invoice_reminder'],
            ['Past due follow-up', 3, 'after', 'invoice_reminder'],
            ['Final notice', 7, 'after', 'invoice_reminder'],
        ];

        foreach ($reminders as [$name, $days, $timing, $template]) {
            InvoiceReminder::updateOrCreate(
                ['name' => $name],
                ['days_offset' => $days, 'timing' => $timing, 'template_key' => $template, 'active' => true]
            );
        }
    }

    protected function seedServers(): Server
    {
        $primary = Server::updateOrCreate(
            ['hostname' => 'server1.wedo.test'],
            [
                'name' => 'WEDO Lagos Node 01',
                'port' => 2087,
                'username' => 'root',
                'api_token' => 'demo-whm-api-token',
                'use_ssl' => true,
                'active' => true,
                'max_accounts' => 500,
                'status' => 'online',
                'last_checked_at' => now()->subMinutes(4),
                'nameserver1' => 'ns1.wedo.test',
                'nameserver2' => 'ns2.wedo.test',
                'nameserver3' => 'ns3.wedo.test',
                'nameserver4' => 'ns4.wedo.test',
                'notes' => 'Primary shared hosting cluster in Lagos.',
            ]
        );

        Server::updateOrCreate(
            ['hostname' => 'server2.wedo.test'],
            [
                'name' => 'WEDO London Node',
                'port' => 2087,
                'username' => 'root',
                'api_token' => 'demo-whm-api-token-2',
                'use_ssl' => true,
                'active' => true,
                'max_accounts' => 250,
                'status' => 'offline',
                'last_checked_at' => now()->subHours(3),
                'nameserver1' => 'ns1.wedo.test',
                'nameserver2' => 'ns2.wedo.test',
                'notes' => 'EU node used for premium clients.',
            ]
        );

        return $primary;
    }

    protected function seedRegistrars(): Registrar
    {
        $sandbox = Registrar::updateOrCreate(
            ['name' => 'WEDO Sandbox Registrar'],
            [
                'driver' => 'sandbox',
                'username' => 'wedo-sandbox',
                'api_key' => 'sandbox-key',
                'api_secret' => 'sandbox-secret',
                'sandbox' => true,
                'active' => true,
                'default_margin' => 25,
                'notes' => 'Deterministic test registrar — safe for demos.',
            ]
        );

        Registrar::updateOrCreate(
            ['name' => 'Namecheap'],
            [
                'driver' => 'namecheap',
                'username' => 'wedo-demo',
                'api_key' => 'demo-namecheap-key',
                'api_secret' => 'demo-namecheap-secret',
                'sandbox' => true,
                'active' => false,
                'default_margin' => 20,
                'notes' => 'Add live API credentials before enabling.',
            ]
        );

        Registrar::updateOrCreate(
            ['name' => 'DomainNameAPI'],
            [
                'driver' => 'domainnameapi',
                'username' => '00000000-0000-0000-0000-000000000000',
                'api_key' => 'demo-domainnameapi-test-key',
                'api_secret' => null,
                'sandbox' => true,
                'active' => false,
                'default_margin' => 20,
                'nameservers' => ['ns1.wedo.test', 'ns2.wedo.test'],
                'notes' => 'Replace with your Reseller ID (GUID), test/live API key and real name servers, then enable.',
            ]
        );

        $tlds = [
            ['com', 9500, 10500, 9500, 25],
            ['net', 11000, 11500, 10500, 25],
            ['org', 12500, 13000, 12000, 20],
            ['ng', 8500, 9000, 8500, 30],
            ['io', 38000, 40000, 38000, 18],
            ['dev', 15000, 16000, 15000, 22],
        ];

        foreach ($tlds as [$tld, $register, $renew, $transfer, $margin]) {
            TldPrice::updateOrCreate(
                ['registrar_id' => $sandbox->id, 'tld' => $tld],
                ['register_price' => $register, 'renew_price' => $renew, 'transfer_price' => $transfer, 'margin_percent' => $margin, 'active' => true]
            );
        }

        return $sandbox;
    }

    /**
     * @return array<string, Product>
     */
    protected function seedProducts(Server $server): array
    {
        $definitions = [
            'starter' => [
                'name' => 'WEDO Starter',
                'description' => 'Everything a personal site or blog needs to launch fast.',
                'type' => 'hosting',
                'whm_package' => 'starter',
                'price' => 3500,
                'featured' => false,
                'sort_order' => 1,
                'features' => ['10 GB NVMe storage', '1 website', 'Free SSL certificate', '5 email accounts', 'Weekly backups'],
                'prices' => ['monthly' => 3500, 'annually' => 35000],
            ],
            'business' => [
                'name' => 'WEDO Business',
                'description' => 'Our most popular plan for growing businesses and agencies.',
                'type' => 'hosting',
                'whm_package' => 'business',
                'price' => 8500,
                'featured' => true,
                'sort_order' => 2,
                'features' => ['50 GB NVMe storage', '10 websites', 'Free SSL + CDN', 'Unlimited email accounts', 'Daily backups', 'Staging environment'],
                'prices' => ['monthly' => 8500, 'annually' => 85000],
            ],
            'cloud-pro' => [
                'name' => 'WEDO Cloud Pro',
                'description' => 'High-performance cloud hosting with dedicated resources.',
                'type' => 'hosting',
                'whm_package' => 'cloudpro',
                'price' => 16500,
                'featured' => false,
                'sort_order' => 3,
                'features' => ['150 GB NVMe storage', 'Unlimited websites', 'Dedicated CPU + RAM', 'Free migrations', 'Priority support', 'Daily backups'],
                'prices' => ['monthly' => 16500, 'annually' => 165000],
            ],
            'reseller-100' => [
                'name' => 'WEDO Reseller 100',
                'description' => 'Start your own hosting brand with WHM and cPanel.',
                'type' => 'reseller',
                'whm_package' => 'reseller100',
                'price' => 25000,
                'featured' => false,
                'sort_order' => 4,
                'features' => ['100 cPanel accounts', 'WHM access', 'White-label nameservers', 'Free SSL for clients', 'Priority support'],
                'prices' => ['monthly' => 25000, 'annually' => 250000],
            ],
        ];

        $products = [];

        foreach ($definitions as $key => $definition) {
            $prices = $definition['prices'];
            unset($definition['prices']);

            $product = Product::updateOrCreate(
                ['slug' => $key],
                $definition + ['server_id' => $server->id, 'active' => true]
            );

            foreach ($prices as $cycle => $price) {
                ProductPrice::updateOrCreate(
                    ['product_id' => $product->id, 'cycle' => $cycle],
                    ['price' => $price, 'renewal_price' => $price, 'setup_fee' => 0, 'active' => true]
                );
            }

            $products[$key] = $product;
        }

        return $products;
    }

    /**
     * @return array<string, Client>
     */
    protected function seedClients(): array
    {
        $definitions = [
            'adaeze' => [
                'user' => ['Adaeze Okafor', 'client@wedo.test'],
                'first_name' => 'Adaeze', 'last_name' => 'Okafor', 'company' => 'Adaeze Studio',
                'email' => 'client@wedo.test', 'phone' => '+234 803 111 2233',
                'address1' => '18 Admiralty Way', 'city' => 'Lekki', 'state' => 'Lagos', 'country' => 'NG',
                'months_ago' => 10, 'credit' => 2500,
            ],
            'chinedu' => [
                'first_name' => 'Chinedu', 'last_name' => 'Eze', 'company' => 'BrightPath Logistics',
                'email' => 'chinedu@brightpath.ng', 'phone' => '+234 805 220 4411',
                'address1' => '4 Aba Road', 'city' => 'Port Harcourt', 'state' => 'Rivers', 'country' => 'NG',
                'months_ago' => 9,
            ],
            'fatima' => [
                'first_name' => 'Fatima', 'last_name' => 'Bello', 'company' => 'Zuri Interiors',
                'email' => 'fatima@zuriinteriors.com', 'phone' => '+234 809 553 8899',
                'address1' => '22 Ahmadu Bello Way', 'city' => 'Abuja', 'state' => 'FCT', 'country' => 'NG',
                'months_ago' => 7,
            ],
            'tunde' => [
                'first_name' => 'Tunde', 'last_name' => 'Adeyemi', 'company' => 'Lagos Dev Collective',
                'email' => 'tunde@lagosdev.io', 'phone' => '+234 802 445 9900',
                'address1' => '1 Yaba Tech Hub', 'city' => 'Lagos', 'state' => 'Lagos', 'country' => 'NG',
                'months_ago' => 6,
            ],
            'grace' => [
                'first_name' => 'Grace', 'last_name' => 'Mensah', 'company' => 'Accra Hub',
                'email' => 'grace@accrahub.com', 'phone' => '+233 24 555 1122',
                'address1' => '7 Oxford Street', 'city' => 'Accra', 'state' => 'Greater Accra', 'country' => 'GH',
                'months_ago' => 4,
            ],
            'samuel' => [
                'first_name' => 'Samuel', 'last_name' => 'Okoro', 'company' => 'Northstar Academy',
                'email' => 'samuel@northstar.ng', 'phone' => '+234 806 778 1200',
                'address1' => '9 Kwame Nkrumah Crescent', 'city' => 'Enugu', 'state' => 'Enugu', 'country' => 'NG',
                'months_ago' => 3,
            ],
            'zainab' => [
                'first_name' => 'Zainab', 'last_name' => 'Yusuf', 'company' => 'MarketLane',
                'email' => 'zainab@marketlane.ng', 'phone' => '+234 807 332 7788',
                'address1' => '31 Bompai Road', 'city' => 'Kano', 'state' => 'Kano', 'country' => 'NG',
                'months_ago' => 2,
            ],
            'david' => [
                'first_name' => 'David', 'last_name' => 'Adeleke', 'company' => 'CloudPilot Africa',
                'email' => 'david@cloudpilot.africa', 'phone' => '+234 810 220 3344',
                'address1' => '5 Adebayo Doherty Street', 'city' => 'Lagos', 'state' => 'Lagos', 'country' => 'NG',
                'months_ago' => 1,
            ],
        ];

        $clients = [];

        foreach ($definitions as $key => $data) {
            $user = null;

            if (isset($data['user'])) {
                [$name, $email] = $data['user'];
                $user = $this->makeUser($name, $email, User::ROLE_CLIENT);
            }

            $monthsAgo = $data['months_ago'] ?? 0;
            $credit = $data['credit'] ?? 0;
            unset($data['user'], $data['months_ago'], $data['credit']);

            $client = Client::updateOrCreate(
                ['email' => $data['email']],
                $data + [
                    'user_id' => $user?->id,
                    'currency' => 'ZAR',
                    'credit_balance' => $credit,
                    'status' => 'active',
                ]
            );

            $client->forceFill(['created_at' => now()->subMonthsNoOverflow($monthsAgo)->addDays(4)])->save();
            $clients[$key] = $client;
        }

        return $clients;
    }

    /**
     * @param  array<string, Client>  $clients
     * @param  array<string, Product>  $products
     * @return array<string, Service>
     */
    protected function seedServices(array $clients, array $products, Server $server): array
    {
        $definitions = [
            ['client' => 'adaeze', 'product' => 'business', 'domain' => 'adaezestudio.com', 'username' => 'adaezestudio', 'status' => 'active', 'cycle' => 'monthly', 'amount' => 8500, 'due' => 12],
            ['client' => 'adaeze', 'product' => 'starter', 'domain' => 'adaeze.org', 'username' => 'adaezeorg', 'status' => 'active', 'cycle' => 'annually', 'amount' => 35000, 'due' => 90],
            ['client' => 'chinedu', 'product' => 'cloud-pro', 'domain' => 'brightpathlogistics.com', 'username' => 'brightpath', 'status' => 'active', 'cycle' => 'monthly', 'amount' => 16500, 'due' => 5],
            ['client' => 'fatima', 'product' => 'business', 'domain' => 'zuriinteriors.com', 'username' => 'zuriinteriors', 'status' => 'active', 'cycle' => 'annually', 'amount' => 85000, 'due' => 180],
            ['client' => 'tunde', 'product' => 'cloud-pro', 'domain' => 'lagosdev.io', 'username' => 'lagosdev', 'status' => 'active', 'cycle' => 'monthly', 'amount' => 16500, 'due' => 21],
            ['client' => 'tunde', 'product' => 'starter', 'domain' => 'staging.lagosdev.io', 'username' => 'lagosstaging', 'status' => 'pending', 'cycle' => 'monthly', 'amount' => 3500, 'due' => 1],
            ['client' => 'grace', 'product' => 'business', 'domain' => 'accrahub.com', 'username' => 'accrahub', 'status' => 'active', 'cycle' => 'monthly', 'amount' => 8500, 'due' => 8],
            ['client' => 'samuel', 'product' => 'starter', 'domain' => 'northstaracademy.ng', 'username' => 'northstar', 'status' => 'active', 'cycle' => 'monthly', 'amount' => 3500, 'due' => 16],
            ['client' => 'zainab', 'product' => 'business', 'domain' => 'marketlane.ng', 'username' => 'marketlane', 'status' => 'suspended', 'cycle' => 'monthly', 'amount' => 8500, 'due' => -6],
            ['client' => 'david', 'product' => 'cloud-pro', 'domain' => 'cloudpilot.africa', 'username' => 'cloudpilot', 'status' => 'active', 'cycle' => 'monthly', 'amount' => 16500, 'due' => 27],
            ['client' => 'david', 'product' => 'reseller-100', 'domain' => 'resell.wedo.test', 'username' => 'cloudpilotresell', 'status' => 'active', 'cycle' => 'monthly', 'amount' => 25000, 'due' => 27],
        ];

        $services = [];

        foreach ($definitions as $definition) {
            $client = $clients[$definition['client']];
            $product = $products[$definition['product']];
            $dueOffset = $definition['due'];

            $service = Service::updateOrCreate(
                ['domain' => $definition['domain']],
                [
                    'client_id' => $client->id,
                    'product_id' => $product->id,
                    'server_id' => $server->id,
                    'username' => $definition['username'],
                    'password' => 'demo-password',
                    'status' => $definition['status'],
                    'billing_cycle' => $definition['cycle'],
                    'amount' => $definition['amount'],
                    'setup_fee' => 0,
                    'registration_date' => now()->subMonths(5)->toDateString(),
                    'next_due_date' => now()->addDays($dueOffset)->toDateString(),
                    'whm_account' => $definition['username'],
                    'suspended_at' => $definition['status'] === 'suspended' ? now()->subDays(3) : null,
                ]
            );

            $services[$definition['domain']] = $service;
        }

        return $services;
    }

    /**
     * @param  array<string, Client>  $clients
     */
    protected function seedDomains(array $clients, Registrar $registrar): void
    {
        $domains = [
            ['client' => 'adaeze', 'domain' => 'adaezestudio.com', 'expiry' => 210, 'auto' => true, 'privacy' => true],
            ['client' => 'chinedu', 'domain' => 'brightpathlogistics.com', 'expiry' => 48, 'auto' => true, 'privacy' => false],
            ['client' => 'fatima', 'domain' => 'zuriinteriors.com', 'expiry' => 310, 'auto' => false, 'privacy' => true],
            ['client' => 'tunde', 'domain' => 'lagosdev.io', 'expiry' => 23, 'auto' => true, 'privacy' => false],
            ['client' => 'grace', 'domain' => 'accrahub.com', 'expiry' => 402, 'auto' => true, 'privacy' => true],
            ['client' => 'samuel', 'domain' => 'northstaracademy.ng', 'expiry' => 88, 'auto' => false, 'privacy' => false],
            ['client' => 'zainab', 'domain' => 'marketlane.ng', 'expiry' => -9, 'auto' => false, 'privacy' => false],
            ['client' => 'david', 'domain' => 'cloudpilot.africa', 'expiry' => 150, 'auto' => true, 'privacy' => true],
        ];

        foreach ($domains as $definition) {
            $client = $clients[$definition['client']];
            $tld = str($definition['domain'])->afterLast('.');

            Domain::updateOrCreate(
                ['domain' => $definition['domain']],
                [
                    'client_id' => $client->id,
                    'registrar_id' => $registrar->id,
                    'tld' => $tld,
                    'status' => $definition['expiry'] < 0 ? 'expired' : 'active',
                    'registration_date' => now()->subYears(2)->toDateString(),
                    'expiry_date' => now()->addDays($definition['expiry'])->toDateString(),
                    'auto_renew' => $definition['auto'],
                    'privacy' => $definition['privacy'],
                    'locked' => true,
                    'amount' => 10500,
                ]
            );
        }
    }

    /**
     * @param  array<string, Client>  $clients
     * @param  array<string, Service>  $services
     */
    protected function seedInvoices(array $clients, array $services, User $admin): void
    {
        $clientKeys = array_keys($clients);
        $methods = ['paystack', 'bank_transfer', 'card', 'paystack', 'paypal'];
        $sequence = 1001;

        // Historic paid invoices across the last 12 months for revenue charts.
        foreach (range(11, 0) as $monthsAgo) {
            $client = $clients[$clientKeys[$monthsAgo % count($clientKeys)]];
            $service = $services[array_keys($services)[$monthsAgo % count($services)]];
            $issue = now()->startOfMonth()->subMonthsNoOverflow($monthsAgo)->addDays(2);
            $amount = (float) $service->amount;
            $subtotal = $amount;
            $tax = round($subtotal * 0.15, 2);
            $total = round($subtotal + $tax, 2);
            $number = 'INV-'.$sequence++;

            $invoice = Invoice::updateOrCreate(
                ['number' => $number],
                [
                    'client_id' => $client->id,
                    'status' => 'paid',
                    'issue_date' => $issue->toDateString(),
                    'due_date' => $issue->copy()->addDays(7)->toDateString(),
                    'paid_date' => $issue->copy()->addDay()->toDateString(),
                    'subtotal' => $subtotal,
                    'discount' => 0,
                    'tax_rate' => 15,
                    'tax_total' => $tax,
                    'total' => $total,
                    'amount_paid' => $total,
                    'currency' => 'ZAR',
                    'notes' => 'Hosting renewal',
                ]
            );

            InvoiceItem::updateOrCreate(
                ['invoice_id' => $invoice->id, 'description' => $service->domain.' — '.$issue->format('F Y')],
                ['type' => 'service', 'quantity' => 1, 'unit_price' => $amount, 'total' => $amount]
            );

            Payment::updateOrCreate(
                ['reference' => 'PAY-'.$number],
                [
                    'client_id' => $client->id,
                    'invoice_id' => $invoice->id,
                    'method' => $methods[$monthsAgo % count($methods)],
                    'amount' => $total,
                    'currency' => 'ZAR',
                    'fee' => 0,
                    'status' => 'approved',
                    'paid_at' => $issue->copy()->addDay(),
                    'transaction_id' => 'TX-'.strtoupper(bin2hex(random_bytes(4))),
                    'verified_by' => $admin->id,
                    'verified_at' => $issue->copy()->addDay(),
                ]
            );
        }

        // Two upcoming invoices, one partial payment, two overdue.
        $open = [
            ['client' => 'adaeze', 'number' => 'INV-1101', 'days' => 6, 'status' => 'unpaid', 'paid' => 0, 'amount' => 8500],
            ['client' => 'chinedu', 'number' => 'INV-1102', 'days' => 4, 'status' => 'unpaid', 'paid' => 0, 'amount' => 16500],
            ['client' => 'grace', 'number' => 'INV-1103', 'days' => -2, 'status' => 'partially_paid', 'paid' => 4250, 'amount' => 8500],
            ['client' => 'zainab', 'number' => 'INV-1104', 'days' => -12, 'status' => 'overdue', 'paid' => 0, 'amount' => 8500],
            ['client' => 'tunde', 'number' => 'INV-1105', 'days' => -25, 'status' => 'overdue', 'paid' => 0, 'amount' => 16500],
            ['client' => 'david', 'number' => 'INV-1106', 'days' => 14, 'status' => 'unpaid', 'paid' => 0, 'amount' => 25000],
        ];

        foreach ($open as $definition) {
            $client = $clients[$definition['client']];
            $subtotal = (float) $definition['amount'];
            $tax = round($subtotal * 0.15, 2);
            $total = round($subtotal + $tax, 2);
            $issue = now()->subDays(max(1, 13 - $definition['days']));
            $due = now()->addDays($definition['days']);

            $invoice = Invoice::updateOrCreate(
                ['number' => $definition['number']],
                [
                    'client_id' => $client->id,
                    'status' => $definition['status'],
                    'issue_date' => $issue->toDateString(),
                    'due_date' => $due->toDateString(),
                    'paid_date' => null,
                    'subtotal' => $subtotal,
                    'discount' => 0,
                    'tax_rate' => 15,
                    'tax_total' => $tax,
                    'total' => $total,
                    'amount_paid' => $definition['paid'],
                    'currency' => 'ZAR',
                    'notes' => 'Hosting renewal',
                ]
            );

            InvoiceItem::updateOrCreate(
                ['invoice_id' => $invoice->id, 'description' => 'Hosting renewal — '.$due->format('F Y')],
                ['type' => 'service', 'quantity' => 1, 'unit_price' => $subtotal, 'total' => $subtotal]
            );

            if ($definition['paid'] > 0) {
                Payment::updateOrCreate(
                    ['reference' => 'PAY-'.$definition['number']],
                    [
                        'client_id' => $client->id,
                        'invoice_id' => $invoice->id,
                        'method' => 'bank_transfer',
                        'amount' => $definition['paid'],
                        'currency' => 'ZAR',
                        'fee' => 0,
                        'status' => 'approved',
                        'paid_at' => now()->subDay(),
                        'transaction_id' => 'TX-'.strtoupper(bin2hex(random_bytes(4))),
                        'verified_by' => $admin->id,
                        'verified_at' => now()->subDay(),
                    ]
                );
            }
        }

        // A pending manual transfer awaiting verification.
        $pendingInvoice = Invoice::where('number', 'INV-1101')->first();

        if ($pendingInvoice) {
            Payment::updateOrCreate(
                ['reference' => 'TRF-884120'],
                [
                    'client_id' => $pendingInvoice->client_id,
                    'invoice_id' => $pendingInvoice->id,
                    'method' => 'bank_transfer',
                    'amount' => $pendingInvoice->total,
                    'currency' => 'ZAR',
                    'status' => 'pending',
                    'paid_at' => now()->subHours(6),
                    'notes' => 'Transfer notification received — awaiting proof review.',
                ]
            );
        }
    }

    /**
     * @param  array<string, Client>  $clients
     * @param  array<string, Product>  $products
     */
    protected function seedOrders(array $clients, array $products): void
    {
        $definitions = [
            [
                'number' => 'ORD-2026-1001', 'client' => 'adaeze', 'product' => 'business', 'domain' => 'adaezestudio.com',
                'status' => 'active', 'payment' => 'paid', 'cycle' => 'monthly', 'amount' => 8500, 'days' => 42,
            ],
            [
                'number' => 'ORD-2026-1002', 'client' => 'david', 'product' => 'reseller-100', 'domain' => 'resell.wedo.test',
                'status' => 'processing', 'payment' => 'paid', 'cycle' => 'monthly', 'amount' => 25000, 'days' => 3,
            ],
            [
                'number' => 'ORD-2026-1003', 'client' => 'grace', 'product' => 'business', 'domain' => 'accrahub.com',
                'status' => 'pending', 'payment' => 'unpaid', 'cycle' => 'monthly', 'amount' => 8500, 'days' => 1,
            ],
        ];

        foreach ($definitions as $definition) {
            $client = $clients[$definition['client']];
            $product = $products[$definition['product']];
            $subtotal = (float) $definition['amount'];
            $tax = round($subtotal * 0.15, 2);

            $order = Order::updateOrCreate(
                ['number' => $definition['number']],
                [
                    'client_id' => $client->id,
                    'order_form_id' => OrderForm::query()->where('slug', 'default')->value('id'),
                    'status' => $definition['status'],
                    'payment_status' => $definition['payment'],
                    'subtotal' => $subtotal,
                    'tax' => $tax,
                    'total' => round($subtotal + $tax, 2),
                    'currency' => 'ZAR',
                    'placed_at' => now()->subDays($definition['days']),
                    'completed_at' => $definition['status'] === 'active' ? now()->subDays($definition['days'] - 1) : null,
                ]
            );

            OrderItem::updateOrCreate(
                ['order_id' => $order->id, 'description' => $product->name],
                [
                    'product_id' => $product->id,
                    'type' => 'hosting',
                    'domain' => $definition['domain'],
                    'billing_cycle' => $definition['cycle'],
                    'quantity' => 1,
                    'unit_price' => $subtotal,
                    'total' => $subtotal,
                ]
            );
        }
    }

    /**
     * @param  array<string, Client>  $clients
     */
    protected function seedTickets(array $clients, User $admin): void
    {
        $tickets = [
            [
                'client' => 'adaeze', 'number' => 'TKT-2041', 'subject' => 'SSL certificate not renewing automatically',
                'department' => 'technical', 'priority' => 'high', 'status' => 'open', 'hours' => 5,
                'replies' => [
                    ['Adaeze Okafor', 'The SSL on adaezestudio.com expires in two days but AutoSSL has not renewed it. Can you check?', false],
                ],
            ],
            [
                'client' => 'chinedu', 'number' => 'TKT-2042', 'subject' => 'Upgrade to Cloud Pro plan',
                'department' => 'sales', 'priority' => 'normal', 'status' => 'answered', 'hours' => 26,
                'replies' => [
                    ['Chinedu Eze', 'We are outgrowing our current plan. What does the upgrade process look like?', false],
                    ['Ifeoma Nwosu', 'Hi Chinedu, we can upgrade you in place with no downtime. The difference will be prorated on your next invoice. Would you like us to proceed?', true],
                ],
            ],
            [
                'client' => 'grace', 'number' => 'TKT-2043', 'subject' => 'Invoice INV-1103 payment confirmation',
                'department' => 'billing', 'priority' => 'normal', 'status' => 'pending', 'hours' => 50,
                'replies' => [
                    ['Grace Mensah', 'I paid the first half of INV-1103 by transfer yesterday. Please confirm it is reflected.', false],
                ],
            ],
            [
                'client' => 'samuel', 'number' => 'TKT-2044', 'subject' => 'How do I add a second email account?',
                'department' => 'general', 'priority' => 'low', 'status' => 'closed', 'hours' => 120,
                'replies' => [
                    ['Samuel Okoro', 'Please point me to the steps for adding another mailbox on northstaracademy.ng.', false],
                    ['Ifeoma Nwosu', 'Log into cPanel, open Email Accounts and click Create. You can also ask us and we will set it up for you.', true],
                ],
            ],
        ];

        foreach ($tickets as $definition) {
            $client = $clients[$definition['client']];

            $ticket = Ticket::updateOrCreate(
                ['number' => $definition['number']],
                [
                    'client_id' => $client->id,
                    'subject' => $definition['subject'],
                    'department' => $definition['department'],
                    'priority' => $definition['priority'],
                    'status' => $definition['status'],
                    'last_reply_at' => now()->subHours($definition['hours']),
                ]
            );

            $ticket->forceFill(['created_at' => now()->subHours($definition['hours'] + 2)])->save();

            foreach ($definition['replies'] as [$author, $message, $isStaff]) {
                $ticket->replies()->firstOrCreate(
                    ['author_name' => $author, 'message' => $message],
                    [
                        'user_id' => $isStaff ? $admin->id : null,
                        'is_staff' => $isStaff,
                    ]
                );
            }
        }
    }

    protected function seedAudit(User $admin, User $staff): void
    {
        $events = [
            [$admin, 'settings.general', 'General settings updated', 2],
            [$staff, 'invoice.created', 'Invoice INV-1106 created for CloudPilot Africa', 6],
            [$admin, 'server.updated', 'WEDO Lagos Node 01 credentials rotated', 20],
            [$staff, 'payment.approved', 'Approved payment PAY-INV-1010', 30],
            [$admin, 'registrar.saved', 'Sandbox registrar margins updated', 54],
            [$staff, 'ticket.replied', 'Replied to ticket TKT-2042', 26],
            [$admin, 'client.created', 'Client CloudPilot Africa created', 720],
            [$admin, 'service.suspended', 'MarketLane service suspended for non-payment', 148],
        ];

        foreach ($events as [$user, $action, $description, $hoursAgo]) {
            $log = AuditLog::firstOrCreate(
                ['action' => $action, 'description' => $description],
                [
                    'user_id' => $user->id,
                    'model_type' => null,
                    'model_id' => null,
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'WEDO seeder',
                ]
            );

            $log->forceFill(['created_at' => now()->subHours($hoursAgo)])->save();
        }
    }
}
