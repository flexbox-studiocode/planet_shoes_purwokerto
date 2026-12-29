<?php

namespace App\Services\Member;

use App\Models\Customer;
use App\Models\MembershipApplication;
use App\Models\MembershipHistory;
use App\Models\User;
use App\Services\Notifications\CustomerNotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Manual membership lifecycle: customers apply, the admin verifies and
 * decides. Every state transition happens here so the controller layer can
 * never write membership fields directly.
 */
class MembershipService
{
    /** Default membership duration once approved, in months (3 years). */
    public const DEFAULT_DURATION_MONTHS = 36;

    public const REGISTRATION_FEE = 15000;

    public const PROOF_DISK = 'local';

    public const PROOF_MAX_KB = 10240;

    /**
     * Submit a new membership application for a customer.
     * Creates the application with status pending; does NOT touch the
     * customer's membership fields. Duplicate pending applications are
     * rejected.
     *
     * @param  array{full_name?: ?string, gender?: ?string, birth_date?: ?string, applicant_email?: ?string, applicant_phone?: ?string, identity_number?: ?string, address?: ?string, province?: ?string, regency?: ?string, district?: ?string, postal_code?: ?string, note?: ?string, terms_accepted?: bool}  $data
     */
    public function submitApplication(Customer $customer, array $data, ?UploadedFile $paymentProof = null): MembershipApplication
    {
        if ($customer->membership_status === 'pending') {
            throw new \DomainException('Permohonan membership Anda sedang menunggu persetujuan admin.');
        }

        if ($customer->isMember()) {
            throw new \DomainException('Anda sudah menjadi member aktif.');
        }

        if ($this->latestPendingApplication($customer)) {
            throw new \DomainException('Anda sudah memiliki permohonan yang sedang diproses.');
        }

        $applicationNumber = $this->uniqueApplicationNumber();
        $storedPath = null;
        $proofMeta = [];

        if ($paymentProof) {
            $ext = strtolower($paymentProof->guessExtension() ?: $paymentProof->getClientOriginalExtension() ?: 'jpg');
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                $ext = 'jpg';
            }
            $storedPath = $paymentProof->storeAs(
                'membership-proofs/'.$applicationNumber,
                Str::uuid()->toString().'.'.$ext,
                self::PROOF_DISK
            );
            $proofMeta = [
                'payment_proof_path' => $storedPath,
                'payment_proof_original_name' => Str::limit(basename((string) $paymentProof->getClientOriginalName()), 240, ''),
                'payment_proof_mime' => (string) ($paymentProof->getMimeType() ?: 'image/jpeg'),
                'payment_proof_size' => (int) ($paymentProof->getSize() ?: 0),
            ];
        }

        try {
            return DB::transaction(function () use ($customer, $data, $applicationNumber, $proofMeta) {
                $application = MembershipApplication::create([
                    'customer_id' => $customer->id,
                    'application_number' => $applicationNumber,
                    'applicant_name' => $data['full_name'] ?? $customer->name,
                    'applicant_email' => $data['applicant_email'] ?? $customer->email,
                    'applicant_phone' => $data['applicant_phone'] ?? $customer->phone,
                    'full_name' => $data['full_name'] ?? $customer->name,
                    'gender' => $data['gender'] ?? null,
                    'birth_date' => $data['birth_date'] ?? null,
                    'identity_number' => $data['identity_number'] ?? null,
                    'address' => $data['address'] ?? null,
                    'province' => $data['province'] ?? null,
                    'regency' => $data['regency'] ?? null,
                    'district' => $data['district'] ?? null,
                    'postal_code' => $data['postal_code'] ?? null,
                    'registration_fee' => self::REGISTRATION_FEE,
                    'note' => $data['note'] ?? null,
                    'terms_accepted' => (bool) ($data['terms_accepted'] ?? false),
                    'terms_version' => config('policies.version'),
                    'status' => MembershipApplication::STATUS_PENDING,
                    'submitted_at' => now(),
                ] + $proofMeta);

                $customer->update(['membership_status' => 'pending']);

                MembershipHistory::create([
                    'customer_id' => $customer->id,
                    'membership_application_id' => $application->id,
                    'action' => 'applied',
                    'from_status' => null,
                    'to_status' => 'pending',
                    'note' => 'Permohonan membership diajukan (biaya Rp 15.000, berlaku 3 tahun).',
                ]);

                return $application;
            });
        } catch (\Throwable $e) {
            if ($storedPath && Storage::disk(self::PROOF_DISK)->exists($storedPath)) {
                Storage::disk(self::PROOF_DISK)->delete($storedPath);
            }
            throw $e;
        }
    }

    /**
     * Approve an application: flip the customer to active, set validity
     * window from the given period, record the decision and the audit trail.
     * Idempotent per application: an application can only be decided once.
     */
    public function approveApplication(MembershipApplication $application, ?User $actor, ?string $note = null): void
    {
        DB::transaction(function () use ($application, $actor, $note) {
            $locked = MembershipApplication::query()->lockForUpdate()->findOrFail($application->id);

            if ($locked->status !== MembershipApplication::STATUS_PENDING) {
                throw new \DomainException('Permohonan ini sudah diproses.');
            }

            $customer = Customer::query()->lockForUpdate()->findOrFail($locked->customer_id);

            $startsAt = now();
            $endsAt = $startsAt->copy()->addMonths(self::DEFAULT_DURATION_MONTHS);

            $locked->update([
                'status' => MembershipApplication::STATUS_APPROVED,
                'decided_at' => now(),
                'reviewed_by' => $actor?->id,
                'admin_note' => $note ?: $locked->admin_note,
                'membership_starts_at' => $startsAt,
                'membership_ends_at' => $endsAt,
            ]);

            $customer->update([
                'membership_status' => 'active',
                'membership_starts_at' => $startsAt,
                'membership_ends_at' => $endsAt,
            ]);

            MembershipHistory::create([
                'customer_id' => $customer->id,
                'membership_application_id' => $locked->id,
                'actor_id' => $actor?->id,
                'action' => 'approved',
                'from_status' => 'pending',
                'to_status' => 'active',
                'new_starts_at' => $startsAt,
                'new_ends_at' => $endsAt,
                'note' => $note ?: 'Permohonan disetujui.',
            ]);
        });

        $customer = Customer::query()->find($application->customer_id);
        if ($customer) {
            try {
                app(CustomerNotificationService::class)->notifyMembershipApproved($customer, $customer->membership_ends_at);
            } catch (\Throwable) {
                // Notification failure never blocks approval.
            }
        }
    }

    /**
     * Reject an application. A reason is mandatory and is kept both on the
     * application and in the history so the customer can see it.
     */
    public function rejectApplication(MembershipApplication $application, ?User $actor, string $reason, ?string $note = null): void
    {
        DB::transaction(function () use ($application, $actor, $reason, $note) {
            $locked = MembershipApplication::query()->lockForUpdate()->findOrFail($application->id);

            if ($locked->status !== MembershipApplication::STATUS_PENDING) {
                throw new \DomainException('Permohonan ini sudah diproses.');
            }

            $customer = Customer::query()->lockForUpdate()->findOrFail($locked->customer_id);

            $locked->update([
                'status' => MembershipApplication::STATUS_REJECTED,
                'decided_at' => now(),
                'reviewed_by' => $actor?->id,
                'rejection_reason' => $reason,
                'admin_note' => $note ?: $locked->admin_note,
            ]);

            // Customer may reapply later, so clear the pending state.
            $customer->update(['membership_status' => 'rejected']);

            MembershipHistory::create([
                'customer_id' => $customer->id,
                'membership_application_id' => $locked->id,
                'actor_id' => $actor?->id,
                'action' => 'rejected',
                'from_status' => 'pending',
                'to_status' => 'rejected',
                'note' => $reason,
            ]);
        });

        $customer = Customer::query()->find($application->customer_id);
        if ($customer) {
            try {
                app(CustomerNotificationService::class)->notifyMembershipRejected($customer, $reason);
            } catch (\Throwable) {
                // Notification failure never blocks rejection.
            }
        }
    }

    /** Suspend an active membership (admin only). */
    public function suspend(Customer $customer, ?User $actor, string $reason): void
    {
        DB::transaction(function () use ($customer, $actor, $reason) {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($locked->membership_status !== 'active') {
                throw new \DomainException('Membership pelanggan ini tidak aktif.');
            }

            $locked->update(['membership_status' => 'suspended']);

            MembershipHistory::create([
                'customer_id' => $locked->id,
                'actor_id' => $actor?->id,
                'action' => 'suspended',
                'from_status' => 'active',
                'to_status' => 'suspended',
                'note' => $reason,
            ]);
        });
    }

    /** Reactivate a suspended membership, restoring the previous validity window. */
    public function reactivate(Customer $customer, ?User $actor, ?string $note = null): void
    {
        DB::transaction(function () use ($customer, $actor, $note) {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if (! in_array($locked->membership_status, ['suspended', 'expired'], true)) {
                throw new \DomainException('Membership pelanggan ini tidak dalam status suspended atau expired.');
            }

            $locked->update(['membership_status' => 'active']);

            MembershipHistory::create([
                'customer_id' => $locked->id,
                'actor_id' => $actor?->id,
                'action' => 'reactivated',
                'from_status' => $customer->membership_status,
                'to_status' => 'active',
                'new_starts_at' => $locked->membership_starts_at,
                'new_ends_at' => $locked->membership_ends_at,
                'note' => $note ?: 'Membership diaktifkan kembali.',
            ]);
        });
    }

    /**
     * Extend the membership validity. Records both the previous and the new
     * window so history is never lost.
     *
     * @param  int|null  $months  Null keeps the current end date, only moving the start.
     */
    public function extend(Customer $customer, ?User $actor, ?int $months, ?string $note = null): void
    {
        DB::transaction(function () use ($customer, $actor, $months, $note) {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if (! in_array($locked->membership_status, ['active', 'suspended', 'expired'], true)) {
                throw new \DomainException('Pelanggan ini belum menjadi member.');
            }

            $previousStart = $locked->membership_starts_at;
            $previousEnd = $locked->membership_ends_at;

            $base = $previousEnd && $previousEnd->isFuture() ? $previousEnd->copy() : now();
            $newEnd = $months !== null ? $base->addMonths($months) : $previousEnd;

            $locked->update([
                'membership_status' => 'active',
                'membership_ends_at' => $newEnd,
            ]);

            MembershipHistory::create([
                'customer_id' => $locked->id,
                'actor_id' => $actor?->id,
                'action' => 'extended',
                'from_status' => $customer->membership_status,
                'to_status' => 'active',
                'previous_starts_at' => $previousStart,
                'previous_ends_at' => $previousEnd,
                'new_starts_at' => $locked->membership_starts_at,
                'new_ends_at' => $newEnd,
                'note' => $note ?: 'Masa berlaku membership diperpanjang.',
            ]);
        });
    }

    /** Flip memberships whose end date has passed to "expired" (no admin action needed). */
    public static function expireDue(): int
    {
        return Customer::query()
            ->where('membership_status', 'active')
            ->whereNotNull('membership_ends_at')
            ->where('membership_ends_at', '<', now())
            ->update(['membership_status' => 'expired']);
    }

    public function latestPendingApplication(Customer $customer): ?MembershipApplication
    {
        return MembershipApplication::query()
            ->where('customer_id', $customer->id)
            ->where('status', MembershipApplication::STATUS_PENDING)
            ->latest('submitted_at')
            ->first();
    }

    public function latestApplication(Customer $customer): ?MembershipApplication
    {
        return MembershipApplication::query()
            ->where('customer_id', $customer->id)
            ->latest('submitted_at')
            ->first();
    }

    private function uniqueApplicationNumber(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $number = 'MBR-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
            if (! MembershipApplication::query()->where('application_number', $number)->exists()) {
                return $number;
            }
        }

        throw new \RuntimeException('Gagal membuat nomor permohonan unik.');
    }
}
