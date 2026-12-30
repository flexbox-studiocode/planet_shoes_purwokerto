<?php

namespace App\Console\Commands;

use App\Services\Mail\BrevoMailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Diagnosa konfigurasi email transaksional (read-only, aman).
 *
 * Tidak pernah mencetak API key atau secret. Hanya menyatakan apakah nilai
 * tersedia (masked), nama pengirim, URL API, driver queue, dan mailer.
 *
 * Penggunaan:
 *   php artisan email:diagnose
 *   php artisan email:diagnose --json
 */
class EmailDiagnose extends Command
{
    protected $signature = 'email:diagnose {--json : Output mesin-readable JSON}';

    protected $description = 'Diagnosa konfigurasi email transaksional (read-only, tanpa secret)';

    public function handle(BrevoMailService $mail): int
    {
        $brevo = (array) config('services.brevo');
        $apiKey = (string) ($brevo['api_key'] ?? '');

        $report = [
            'app_env' => (string) config('app.env'),
            'app_debug' => (bool) config('app.debug'),
            'app_url' => (string) config('app.url'),
            'mail_mailer' => (string) config('mail.default'),
            'mail_from_address' => (string) config('mail.from.address'),
            'mail_from_name' => (string) config('mail.from.name'),
            'queue_connection' => (string) config('queue.default'),
            'brevo_enabled' => (bool) ($brevo['enabled'] ?? false),
            'brevo_configured' => $mail->enabled(),
            'brevo_api_key' => $apiKey !== '' ? 'Available (masked)' : 'Missing',
            'brevo_api_url' => (string) ($brevo['api_url'] ?? ''),
            'brevo_sender_email' => (string) ($brevo['sender_email'] ?? ''),
            'brevo_sender_name' => (string) ($brevo['sender_name'] ?? ''),
            'brevo_timeout' => (int) ($brevo['timeout'] ?? 0),
            'brevo_retries' => (int) ($brevo['retries'] ?? 0),
            'transport' => $mail->enabled() ? 'Brevo API' : 'Laravel Mailer (fallback: '.config('mail.default').')',
            'jobs_table' => Schema::hasTable('jobs') ? 'present' : 'missing',
            'failed_jobs_table' => Schema::hasTable('failed_jobs') ? 'present' : 'missing',
            'pending_jobs' => Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0,
            'failed_jobs' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            'config_cached' => app()->configurationIsCached(),
        ];

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info('Diagnosa Email Transaksional Planet Shoes (read-only)');
        $this->line('');

        $rows = [
            ['APP_ENV', $report['app_env']],
            ['APP_DEBUG', $report['app_debug'] ? 'true' : 'false'],
            ['APP_URL', $report['app_url']],
            ['Mail mailer', $report['mail_mailer']],
            ['Mail from', $report['mail_from_address'].' <'.$report['mail_from_name'].'>'],
            ['Email transport', $report['transport']],
            ['Brevo', $report['brevo_configured'] ? 'Configured' : 'Not configured (fallback)'],
            ['Brevo API key', $report['brevo_api_key']],
            ['Brevo API URL', $report['brevo_api_url']],
            ['Sender email', $report['brevo_sender_email']],
            ['Sender name', $report['brevo_sender_name']],
            ['Timeout / Retries', $report['brevo_timeout'].'s / '.$report['brevo_retries']],
            ['Queue connection', $report['queue_connection']],
            ['Jobs table', $report['jobs_table'].' ('.$report['pending_jobs'].' pending)'],
            ['Failed jobs', $report['failed_jobs_table'].' ('.$report['failed_jobs'].' failed)'],
            ['Config cached', $report['config_cached'] ? 'yes' : 'no'],
        ];

        $this->table(['Setting', 'Value'], $rows);

        $this->line('');
        $this->warn('Catatan:');
        $this->line(' - API key TIDAK pernah ditampilkan. Nilai di atas hanya status ketersediaan.');
        $this->line(' - Jika QUEUE_CONNECTION=database, pastikan worker berjalan: php artisan queue:work');
        $this->line(' - Jika QUEUE_CONNECTION=sync, email diproses langsung (tidak perlu worker).');
        $this->line(' - MAIL_MAILER=log TIDAK mengirim email ke Gmail. Gunakan Brevo untuk pengiriman nyata.');
        $this->line(' - Jika config cached, jalankan: php artisan config:clear');

        return self::SUCCESS;
    }
}
