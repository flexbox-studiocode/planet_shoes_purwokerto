<?php

namespace App\Services\Account;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\CustomerDeletionRequest;
use App\Services\Mail\BrevoMailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Customer-initiated account deletion.
 *
 * Policy:
 *  - Financial records (orders, payments, proofs, invoices, status history)
 *    are NEVER deleted.
 *  - Personal profile data on the customer row is anonymised, the row is
 *    soft-deleted, and all sessions/tokens are revoked immediately.
 *  - A CustomerDeletionRequest audit row records the retention window
 *    (config account.retention_days, default 90). A scheduled command
 *    permanently purges the anonymised row after that window.
 */
class CustomerAccountDeletionService
{
    public const CONFIRM_ROUTE = 'customer.account.destroy.confirm';

    /**
     * @throws \DomainException when the account cannot be deleted safely
     */
    public function delete(Customer $customer, string $password): CustomerDeletionRequest
    {
        if (! Hash::check($password, $customer->password)) {
            throw new \DomainException('Kata sandi tidak sesuai.');
        }

        if (! $customer->is_active) {
            throw new \DomainException('Akun ini sudah tidak aktif.');
        }

        $ordersRetained = $customer->orders()->count();
        $retentionDays = (int) config('account.retention_days', 90);
        $originalName = $customer->name;
        $originalEmail = $customer->email;

        $deletion = DB::transaction(function () use ($customer, $ordersRetained, $retentionDays, $originalName, $originalEmail) {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            $deletion = CustomerDeletionRequest::create([
                'customer_id' => $locked->id,
                'original_email_hash' => hash('sha256', mb_strtolower($originalEmail)),
                'original_name' => mb_substr($originalName, 0, 100),
                'orders_retained_count' => $ordersRetained,
                'retention_until' => now()->addDays($retentionDays),
            ]);

            // Anonymise personal identifiers while keeping the row for FK integrity
            // (orders.customer_id points here). The email is replaced with a unique
            // tombstone so the original address can be reused for a new registration.
            $locked->forceFill([
                'name' => 'Akun dihapus',
                'email' => 'deleted-'.$locked->id.'-'.Str::lower(Str::random(12)).'@deleted.invalid',
                'phone' => null,
                'password' => Hash::make(Str::random(64)),
                'remember_token' => Str::random(60),
                'is_active' => false,
                'membership_status' => null,
                'membership_starts_at' => null,
                'membership_ends_at' => null,
                'membership_points' => 0,
            ])->save();

            // Personal delivery addresses are removed; orders keep their own
            // immutable address snapshot for accounting/shipping records.
            $locked->addresses()->delete();

            // Revoke OTPs and password reset tokens.
            $locked->emailVerification()->delete();
            DB::table('customer_password_reset_tokens')->where('email', $originalEmail)->delete();

            $locked->delete(); // soft delete

            return $deletion;
        });

        // Post-commit email notification. A broken email provider must never
        // roll back (or fail) the deletion that already happened.
        try {
            app(BrevoMailService::class)->queue(
                'account-deleted',
                [
                    'name' => $originalName,
                    'email' => $originalEmail,
                    'deletedAt' => now()->locale('id')->translatedFormat('j F Y H:i'),
                ],
                $originalEmail,
                'Pemberitahuan Penghapusan Akun Planet Shoes',
                $originalName,
            );
        } catch (\Throwable $exception) {
            Log::warning('Gagal mengantri email penghapusan akun', [
                'customer_id' => $customer->id,
                'error' => class_basename($exception),
            ]);
        }

        return $deletion;
    }

    /**
     * Permanent purge of anonymised accounts past their retention window.
     * Personal data is already gone at this point; this only removes the
     * tombstone row so the audit trail (customer_deletion_requests) remains.
     */
    public function purgeExpired(): int
    {
        $due = CustomerDeletionRequest::query()
            ->whereNull('purged_at')
            ->where('retention_until', '<=', now())
            ->get();

        $count = 0;
        foreach ($due as $request) {
            $customer = Customer::withTrashed()->find($request->customer_id);

            if ($customer) {
                // Never force-delete a customer that still has active orders
                // outside a terminal state — they may still need the link.
                $activeOrders = $customer->orders()->whereNotIn('order_status', [
                    OrderStatus::Completed->value, OrderStatus::Cancelled->value,
                ])->count();

                if ($activeOrders > 0) {
                    $request->update(['retention_until' => now()->addDays(30)]);

                    continue;
                }

                DB::table('orders')->where('customer_id', $customer->id)->update(['customer_id' => null]);
                $customer->forceDelete();
            }

            $request->update(['purged_at' => now()]);
            $count++;
        }

        return $count;
    }
}
