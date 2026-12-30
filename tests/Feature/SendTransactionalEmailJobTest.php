<?php

namespace Tests\Feature;

use App\Jobs\SendTransactionalEmail;
use App\Services\Mail\BrevoMailService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SendTransactionalEmailJobTest extends TestCase
{
    private function configureBrevo(): void
    {
        config([
            'services.brevo.enabled' => true,
            'services.brevo.api_key' => 'xkeysib-secret-test-key',
            'services.brevo.sender_email' => 'no-reply@planetshoes.id',
            'services.brevo.sender_name' => 'Planet Shoes',
            'services.brevo.api_url' => 'https://api.brevo.com/v3',
            'services.brevo.timeout' => 5,
            'services.brevo.retries' => 1,
        ]);
    }

    public function test_job_is_dispatched_when_queued(): void
    {
        Queue::fake();

        app(BrevoMailService::class)->queue(
            'verify-otp',
            ['name' => 'Rina', 'code' => '123456'],
            'rina@example.test',
            'Kode Verifikasi'
        );

        Queue::assertPushed(SendTransactionalEmail::class, function ($job) {
            return $job->template === 'verify-otp'
                && $job->toEmail === 'rina@example.test';
        });
    }

    public function test_job_is_processed_and_sends_via_brevo(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<job@brevo>'], 201)]);

        $job = new SendTransactionalEmail('verify-otp', ['name' => 'Rina', 'code' => '123456'], 'rina@example.test', 'Kode Verifikasi');
        $job->handle(app(BrevoMailService::class));

        Http::assertSent(function ($request) {
            return $request['to'][0]['email'] === 'rina@example.test'
                && str_contains($request['htmlContent'], '123456')
                && str_contains($request['subject'], 'Kode Verifikasi');
        });
    }

    public function test_job_fails_explicitly_when_provider_rejects_on_sync_queue(): void
    {
        $this->configureBrevo();
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'unauthorized'], 401)]);

        $logged = [];
        Log::listen(function ($event) use (&$logged) {
            $logged[] = $event->message;
        });

        $failedJob = null;
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Queue\Events\JobFailed::class,
            function ($event) use (&$failedJob) {
                $failedJob = $event;
            }
        );

        // Dengan driver sync, kegagalan provider TIDAK boleh diam-diam sukses:
        // job wajib ditandai gagal (JobFailed event) dan dilog.
        app(\Illuminate\Contracts\Bus\Dispatcher::class)
            ->dispatchSync(new SendTransactionalEmail('verify-otp', ['name' => 'Rina', 'code' => '123456'], 'rina@example.test', 'Kode Verifikasi'));

        $this->assertNotNull($failedJob, 'Job harus ditandai gagal saat provider menolak.');
        $this->assertNotEmpty($logged, 'Kegagalan provider harus dilog.');
    }

    public function test_job_fails_when_template_is_missing(): void
    {
        $job = new SendTransactionalEmail('does-not-exist', ['name' => 'Rina'], 'rina@example.test', 'Subjek');
        $job->withFakeQueueInteractions();

        $job->handle(app(BrevoMailService::class));

        $job->assertFailed();
    }

    public function test_job_rejects_invalid_recipient(): void
    {
        $this->configureBrevo();
        Http::fake();

        $job = new SendTransactionalEmail('verify-otp', ['name' => 'Rina', 'code' => '123456'], 'bukan-email', 'Kode Verifikasi');
        $job->withFakeQueueInteractions();

        $job->handle(app(BrevoMailService::class));

        $job->assertFailed();
        Http::assertNothingSent();
    }

    public function test_job_retries_with_backoff_on_database_driver(): void
    {
        config(['queue.default' => 'database']);
        $this->configureBrevo();
        // 429 = rate limit -> provider rejects -> release with backoff.
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'rate limit'], 429)]);

        // Pakai FakeJob dengan connection name database agar jalur retry teruji.
        $job = new SendTransactionalEmail('verify-otp', ['name' => 'Rina', 'code' => '123456'], 'rina@example.test', 'Kode Verifikasi');
        $job->withFakeQueueInteractions();

        $fakeJob = (new \ReflectionClass($job))->getProperty('job')->getValue($job);
        (new \ReflectionClass($fakeJob))->getParentClass()
            ->getProperty('connectionName')
            ->setValue($fakeJob, 'database');

        $job->handle(app(BrevoMailService::class));

        // Percobaan pertama -> backoff 60 detik.
        $job->assertReleased(60);
    }

    public function test_job_timeout_and_retry_configuration_is_sane(): void
    {
        $job = new SendTransactionalEmail('verify-otp', ['name' => 'Rina', 'code' => '123456'], 'rina@example.test', 'Kode Verifikasi');

        $this->assertSame(3, $job->tries);
        $this->assertSame([60, 300, 900], $job->backoff);
        $this->assertGreaterThanOrEqual(30, $job->timeout);
    }

    public function test_sync_queue_driver_processes_job_synchronously(): void
    {
        config(['queue.default' => 'sync']);
        $this->configureBrevo();
        Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<sync@brevo>'], 201)]);

        app(BrevoMailService::class)->queue(
            'verify-otp',
            ['name' => 'Rina', 'code' => '123456'],
            'rina@example.test',
            'Kode Verifikasi'
        );

        // Driver sync: dispatch langsung mengeksekusi handle().
        Http::assertSent(fn ($request) => $request['to'][0]['email'] === 'rina@example.test');
    }

    public function test_database_queue_driver_persists_job_row(): void
    {
        config(['queue.default' => 'database']);
        // Pastikan koneksi queue database tersedia (tabel jobs).
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('jobs'));

        app(BrevoMailService::class)->queue(
            'verify-otp',
            ['name' => 'Rina', 'code' => '123456'],
            'rina@example.test',
            'Kode Verifikasi'
        );

        $this->assertGreaterThanOrEqual(1, DB::table('jobs')->count());

        // Bersihkan baris job yang dibuat test ini.
        DB::table('jobs')->delete();
    }
}
