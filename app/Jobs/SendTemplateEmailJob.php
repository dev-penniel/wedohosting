<?php

namespace App\Jobs;

use App\Services\Mail\EmailService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendTemplateEmailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public string $key, public string $to, public array $data = []) {}

    public function handle(EmailService $email): void
    {
        $email->sendTemplate($this->key, $this->to, $this->data);
    }
}
