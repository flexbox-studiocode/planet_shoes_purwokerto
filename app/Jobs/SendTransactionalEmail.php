<?php

namespace App\Jobs;

use App\Services\Mail\BrevoMailService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Renders an email template and hands it to the central Brevo service.
 * Rendered inside the job so the queue payload stays small and the data is
 * read fresh if the job is retried.
 */
class SendTransactionalEmail implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public string $template,
        public array $data,
        public string $toEmail,
        public string $subject,
        public ?string $toName = null,
    ) {}

    public function handle(BrevoMailService $mail): void
    {
        $html = view('emails.'.$this->template, $this->data)->render();

        if (! $mail->send($this->toEmail, $this->subject, $html, $this->toName)) {
            // Retried by the queue; a permanent outage only loses the email,
            // never the business transaction that queued it.
            $this->release(120);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::error('Email transaksional gagal diproses', [
            'template' => $this->template,
            'subject' => $this->subject,
            'error' => class_basename($exception),
        ]);
    }
}
