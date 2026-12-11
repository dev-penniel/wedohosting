<?php

namespace App\Services\Mail;

use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EmailService
{
    public function applySmtpSettings(): void
    {
        $host = Setting::get('mail_host');
        if (! $host) {
            return;
        }

        $password = Setting::get('mail_password');
        if ($password) {
            try {
                $password = Crypt::decryptString($password);
            } catch (\Throwable) {
                // Stored value was not encrypted; use as-is.
            }
        }

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.port' => (int) Setting::get('mail_port', 587),
            'mail.mailers.smtp.username' => Setting::get('mail_username'),
            'mail.mailers.smtp.password' => $password,
            'mail.mailers.smtp.encryption' => Setting::get('mail_encryption', 'tls'),
            'mail.from.address' => Setting::get('mail_from_address', config('mail.from.address')),
            'mail.from.name' => Setting::get('mail_from_name', config('app.name')),
        ]);

        if (method_exists(Mail::getFacadeRoot(), 'forgetMailers')) {
            Mail::forgetMailers();
        }
    }

    public function sendTemplate(string $key, string $to, array $data = []): bool
    {
        $template = EmailTemplate::query()->where('key', $key)->where('active', true)->first();

        if (! $template) {
            Log::warning('Email template not found', ['key' => $key]);

            return false;
        }

        return $this->send($template, $to, $data);
    }

    public function send(EmailTemplate $template, string $to, array $data = []): bool
    {
        $rendered = $template->render($data);
        $log = EmailLog::create([
            'to_email' => $to,
            'subject' => $rendered['subject'],
            'template_key' => $template->key,
            'status' => 'queued',
        ]);

        try {
            $this->applySmtpSettings();

            $html = $this->wrap($rendered['body']);

            Mail::html($html, function ($message) use ($to, $rendered) {
                $message->to($to)->subject($rendered['subject']);
            });

            $log->update(['status' => 'sent', 'sent_at' => now()]);

            return true;
        } catch (\Throwable $e) {
            $log->update(['status' => 'failed', 'error' => $e->getMessage()]);
            Log::error('Email send failed', ['template' => $template->key, 'to' => $to, 'error' => $e->getMessage()]);

            return false;
        }
    }

    protected function wrap(string $body): string
    {
        $brand = e(Setting::get('company_name', 'WEDO Hosting'));
        $color = e(Setting::get('brand_color', '#FF6A00'));

        return <<<HTML
        <div style="background:#f6f6f7;padding:32px 16px;font-family:Inter,Arial,sans-serif;color:#111114">
          <div style="max-width:620px;margin:0 auto;background:#fff;border-radius:16px;overflow:hidden;border:1px solid #ececef">
            <div style="background:#0A0A0B;padding:20px 28px;color:#fff;font-weight:700;font-size:18px">
              <span style="color:{$color}">WEDO</span> Hosting
            </div>
            <div style="padding:28px;font-size:14px;line-height:1.7">{$body}</div>
            <div style="padding:18px 28px;border-top:1px solid #ececef;font-size:12px;color:#77777d">
              {$brand} · This is an automated message.
            </div>
          </div>
        </div>
        HTML;
    }
}
