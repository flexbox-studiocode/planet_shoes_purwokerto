<?php

namespace App\Services\Audit;

use App\Models\SystemActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

class SystemActivityLogService
{
    public function record(
        string $severity,
        string $component,
        string $event,
        string $message,
        string $result = 'success',
        ?string $executionId = null,
        ?Model $related = null,
        ?int $durationMs = null,
        ?array $context = null,
    ): ?SystemActivityLog {
        try {
            $safeContext = $context ? app(AuditLogService::class)->redact($context) : null;

            return SystemActivityLog::create([
                'occurred_at' => now(),
                'severity' => in_array($severity, ['debug', 'info', 'notice', 'warning', 'error', 'critical'], true) ? $severity : 'info',
                'component' => mb_substr($component, 0, 64),
                'event' => mb_substr($event, 0, 120),
                'message' => mb_substr($message, 0, 5000),
                'execution_id' => $executionId ? mb_substr($executionId, 0, 80) : null,
                'related_type' => $related ? $related::class : null,
                'related_id' => $related?->getKey(),
                'duration_ms' => $durationMs,
                'result' => mb_substr($result, 0, 32),
                'context' => $safeContext,
            ]);
        } catch (Throwable $exception) {
            Log::error('Gagal menyimpan system activity log', [
                'event' => $event,
                'exception_class' => $exception::class,
            ]);

            return null;
        }
    }
}
