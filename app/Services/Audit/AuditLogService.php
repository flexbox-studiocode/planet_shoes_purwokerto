<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Centralized immutable audit ledger for sensitive state changes across
 * orders, stock, payments, returns, CMS settings, RBAC, and auth events.
 */
class AuditLogService
{
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'remember_token',
        'token',
        'access_token',
        'secret',
        'api_key',
        'webhook_secret',
        'signature',
        'authorization',
        'card',
        'cvv',
        'otp',
    ];

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        string $action,
        ?Model $auditable = null,
        User|Customer|null $actor = null,
        ?int $branchId = null,
        string $source = 'web',
        ?array $oldValues = null,
        ?array $newValues = null,
        ?array $metadata = null,
    ): ?AuditLog {
        try {
            $request = app()->bound('request') && ! app()->runningInConsole() ? request() : null;

            [$actorType, $actorId, $actorName, $actorRole] = $this->describeActor($actor);

            $resolvedBranchId = $branchId
                ?? ($auditable && isset($auditable->branch_id) ? (int) $auditable->branch_id : null)
                ?? ($actor instanceof User && $actor->branch_id ? (int) $actor->branch_id : null);

            return AuditLog::create([
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'actor_name' => $actorName,
                'actor_role' => $actorRole,
                'branch_id' => $resolvedBranchId ?: null,
                'action' => $action,
                'auditable_type' => $auditable ? $auditable::class : null,
                'auditable_id' => $auditable?->getKey(),
                'source' => $source,
                'old_values' => $oldValues !== null ? $this->redact($oldValues) : null,
                'new_values' => $newValues !== null ? $this->redact($newValues) : null,
                'metadata' => $metadata !== null ? $this->redact($metadata) : null,
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Log::warning('Gagal menulis audit log', [
                'action' => $action,
                'error' => class_basename($exception),
            ]);

            return null;
        }
    }

    /**
     * @return array{0: string, 1: ?int, 2: string, 3: ?string}
     */
    private function describeActor(User|Customer|null $actor): array
    {
        if ($actor instanceof User) {
            return ['admin', (int) $actor->id, (string) $actor->name, (string) $actor->role];
        }

        if ($actor instanceof Customer) {
            return ['customer', (int) $actor->id, (string) $actor->name, 'customer'];
        }

        return ['system', null, 'Sistem', null];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function redact(array $values): array
    {
        $result = [];

        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), self::REDACTED_KEYS, true)) {
                $result[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $result[$key] = $this->redact($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
