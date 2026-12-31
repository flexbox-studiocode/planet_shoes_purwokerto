<?php

namespace App\Services\Support;

use App\Models\Complaint;
use App\Models\ComplaintAttachment;
use App\Models\ComplaintMessage;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Branch\BranchContext;
use App\Services\Mail\BrevoMailService;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Customer complaint / support ticket workflow.
 *
 * - All state lives in the database (complaints / complaint_messages /
 *   complaint_attachments), never localStorage.
 * - Attachments go to the private "local" disk (storage/app/private), never
 *   the public disk, and are only served through authenticated controllers.
 * - Email notifications run after commit and are wrapped in try/catch so a
 *   failing Brevo call can never break ticket creation or a reply.
 */
class ComplaintService
{
    /** Allowed attachment MIME types mapped to safe extensions (no SVG/HTML/etc). */
    public const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public const MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024;

    public const MAX_ATTACHMENTS = 3;

    private const DISK = 'local'; // storage/app/private — not web-accessible

    public function __construct(private BrevoMailService $mail) {}

    /**
     * Customer creates a ticket. Validates order ownership when an order is
     * referenced, stores attachments privately and notifies support.
     *
     * @param  array{category: string, subject: string, message: string, order_number?: ?string}  $data
     * @param  list<UploadedFile>  $files
     */
    public function create(Customer $customer, array $data, array $files = []): Complaint
    {
        $order = $this->resolveOwnedOrder($customer, $data['order_number'] ?? null);
        $orderItem = null;
        if ($order && ! empty($data['order_item_id'])) {
            $orderItem = OrderItem::query()
                ->where('order_id', $order->id)
                ->find((int) $data['order_item_id']);
            if (! $orderItem) {
                throw new DomainException('Produk yang dipilih tidak ditemukan pada pesanan tersebut.');
            }
        }
        $branchId = $order?->branch_id ?? app(BranchContext::class)->current()?->id;
        $this->assertFilesAllowed($files);

        $storedPaths = [];

        try {
            $complaint = DB::transaction(function () use ($customer, $data, $order, $orderItem, $branchId, $files, &$storedPaths) {
                $complaint = Complaint::create([
                    'branch_id' => $branchId,
                    'ticket_number' => Complaint::generateTicketNumber(),
                    'customer_id' => $customer->id,
                    'order_id' => $order?->id,
                    'order_item_id' => $orderItem?->id,
                    'category' => $data['category'],
                    'subject' => $data['subject'],
                    'message' => $data['message'],
                    'status' => 'open',
                    'priority' => 'normal',
                ]);

                $message = $complaint->messages()->create([
                    'sender_type' => ComplaintMessage::SENDER_CUSTOMER,
                    'sender_id' => $customer->id,
                    'message' => $data['message'],
                    'is_internal_note' => false,
                ]);

                foreach ($files as $file) {
                    $storedPaths[] = $this->storeAttachment($file, $complaint, $message, ComplaintAttachment::UPLOADER_CUSTOMER, $customer->id);
                }

                app(AuditLogService::class)->record(
                    action: 'complaint.created',
                    auditable: $complaint,
                    actor: $customer,
                    branchId: $branchId ? (int) $branchId : null,
                    source: 'web',
                    newValues: ['ticket_number' => $complaint->ticket_number, 'category' => $complaint->category],
                );

                return $complaint->load(['messages.attachments', 'order', 'orderItem', 'customer']);
            });
        } catch (Throwable $exception) {
            // Clean up any files written before the transaction rolled back.
            foreach ($storedPaths as $path) {
                try {
                    Storage::disk(self::DISK)->delete($path);
                } catch (Throwable) {
                    // Best effort cleanup only.
                }
            }

            throw $exception;
        }

        $this->notifyCustomer($complaint, 'complaint-received', $customer->email, $customer->name,
            'Pengaduan Anda telah kami terima — '.$complaint->ticket_number,
            'Terima kasih telah menghubungi Planet Shoes. Pengaduan Anda sudah kami terima dan akan ditindaklanjuti oleh tim layanan pelanggan.',
            $complaint->subject,
            $complaint->message
        );

        return $complaint;
    }

    /**
     * Customer adds a public reply to their own ticket.
     */
    public function customerReply(Customer $customer, Complaint $complaint, string $message, array $files = []): ComplaintMessage
    {
        $this->assertOwned($customer, $complaint);

        if (! $complaint->customerCanReply()) {
            throw new DomainException('Tiket ini sudah ditutup. Silakan buat pengaduan baru.');
        }

        $this->assertFilesAllowed($files);

        $storedPaths = [];

        try {
            $reply = DB::transaction(function () use ($customer, $complaint, $message, $files, &$storedPaths) {
                $reply = $complaint->messages()->create([
                    'sender_type' => ComplaintMessage::SENDER_CUSTOMER,
                    'sender_id' => $customer->id,
                    'message' => $message,
                    'is_internal_note' => false,
                ]);

                foreach ($files as $file) {
                    $storedPaths[] = $this->storeAttachment($file, $complaint, $reply, ComplaintAttachment::UPLOADER_CUSTOMER, $customer->id);
                }

                // Reopen a waiting ticket; keep resolved/closed terminal.
                if ($complaint->status === 'waiting_customer') {
                    $complaint->update(['status' => 'in_progress']);
                }

                return $reply->load('attachments');
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                try {
                    Storage::disk(self::DISK)->delete($path);
                } catch (Throwable) {
                }
            }

            throw $exception;
        }

        return $reply;
    }

    /**
     * Admin adds a reply or an internal note, optional attachments, and status
     * transitions (resolve/close/reopen). Internal notes are never shown to
     * the customer and never trigger a customer email.
     *
     * @param  array{message: string, is_internal_note?: bool, status?: ?string}  $data
     */
    public function adminReply(User $admin, Complaint $complaint, array $data, array $files = []): ComplaintMessage
    {
        $this->assertFilesAllowed($files);

        $isInternal = (bool) ($data['is_internal_note'] ?? false);
        $newStatus = $data['status'] ?? null;

        $storedPaths = [];

        try {
            $reply = DB::transaction(function () use ($admin, $complaint, $data, $files, $isInternal, $newStatus, &$storedPaths) {
                $reply = $complaint->messages()->create([
                    'sender_type' => ComplaintMessage::SENDER_ADMIN,
                    'sender_id' => $admin->id,
                    'message' => $data['message'],
                    'is_internal_note' => $isInternal,
                ]);

                foreach ($files as $file) {
                    $storedPaths[] = $this->storeAttachment($file, $complaint, $reply, ComplaintAttachment::UPLOADER_ADMIN, $admin->id);
                }

                $updates = [];
                if ($newStatus && array_key_exists($newStatus, Complaint::STATUSES)) {
                    $updates['status'] = $newStatus;
                    $updates['closed_at'] = in_array($newStatus, ['resolved', 'closed'], true) ? now() : null;
                } elseif (! $isInternal) {
                    // Public admin reply acknowledges the ticket.
                    if (in_array($complaint->status, ['open', 'in_progress'], true)) {
                        $updates['status'] = 'waiting_customer';
                    }
                }

                if ($updates !== []) {
                    $complaint->update($updates);
                }

                return $reply->load('attachments');
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                try {
                    Storage::disk(self::DISK)->delete($path);
                } catch (Throwable) {
                }
            }

            throw $exception;
        }

        $complaint->refresh();

        if (! $isInternal) {
            $intro = $newStatus === 'resolved'
                ? 'Pengaduan Anda telah kami tandai selesai. Berikut pesan terakhir dari tim layanan pelanggan.'
                : 'Tim layanan pelanggan Planet Shoes membalas pengaduan Anda.';

            $this->notifyCustomer($complaint, 'complaint-reply', $complaint->customer->email, $complaint->customer->name,
                'Balasan pengaduan '.$complaint->ticket_number,
                $intro,
                $complaint->subject,
                $data['message']
            );
        }

        return $reply;
    }

    public function updateComplaint(Complaint $complaint, array $attributes): Complaint
    {
        $allowed = ['status', 'priority', 'assigned_to', 'whatsapp_consultation_notes'];

        $changes = array_intersect_key($attributes, array_flip($allowed));

        if (array_key_exists('whatsapp_consultation_notes', $changes)) {
            $note = trim((string) ($changes['whatsapp_consultation_notes'] ?? ''));
            $changes['whatsapp_consultation_notes'] = $note !== '' ? $note : null;
            if ($note !== '') {
                $changes['last_whatsapp_contact_at'] = now();
            }
        }

        if (isset($changes['status'])) {
            if (! array_key_exists($changes['status'], Complaint::STATUSES)) {
                unset($changes['status']);
            } else {
                $changes['closed_at'] = in_array($changes['status'], ['resolved', 'closed'], true) ? now() : null;
            }
        }

        if (isset($changes['priority']) && ! array_key_exists($changes['priority'], Complaint::PRIORITIES)) {
            unset($changes['priority']);
        }

        if (isset($changes['assigned_to']) && $changes['assigned_to'] !== null) {
            $validAssignee = User::query()->find($changes['assigned_to']);
            if (! $validAssignee || ! $validAssignee->canManage('manage-support')) {
                unset($changes['assigned_to']);
            }
        }

        if ($changes !== []) {
            $complaint->update($changes);
        }

        return $complaint->refresh();
    }

    /**
     * Resolve an order number to an Order the customer actually owns.
     * Throws when the number doesn't belong to the caller — never leaks
     * another customer's order.
     */
    public function resolveOwnedOrder(Customer $customer, ?string $orderNumber): ?Order
    {
        if (blank($orderNumber)) {
            return null;
        }

        $order = Order::query()
            ->where('order_number', trim($orderNumber))
            ->where('customer_id', $customer->id)
            ->first();

        if (! $order) {
            throw new DomainException('Nomor pesanan tidak ditemukan di akun Anda.');
        }

        return $order;
    }

    private function assertOwned(Customer $customer, Complaint $complaint): void
    {
        if ($complaint->customer_id !== $customer->id) {
            throw new DomainException('Anda tidak memiliki akses ke tiket ini.');
        }
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    private function assertFilesAllowed(array $files): void
    {
        if (count($files) > self::MAX_ATTACHMENTS) {
            throw new DomainException('Maksimal '.self::MAX_ATTACHMENTS.' lampiran per pengaduan.');
        }

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                throw new DomainException('Lampiran tidak valid.');
            }

            if ($file->getSize() > self::MAX_ATTACHMENT_BYTES) {
                throw new DomainException('Ukuran lampiran maksimal 5 MB.');
            }

            // Trust the real detected MIME, not the client-supplied one.
            $mime = (string) $file->getMimeType();
            if (! array_key_exists($mime, self::ALLOWED_MIMES)) {
                throw new DomainException('Tipe lampiran tidak diizinkan. Gunakan JPG, PNG, WEBP, atau PDF.');
            }
        }
    }

    private function storeAttachment(
        UploadedFile $file,
        Complaint $complaint,
        ComplaintMessage $message,
        string $uploaderType,
        int $uploaderId,
    ): string {
        $mime = (string) $file->getMimeType();
        $extension = self::ALLOWED_MIMES[$mime] ?? 'bin';
        $filename = Str::uuid()->toString().'.'.$extension;
        $directory = 'complaints/'.$complaint->id.'/'.$message->id;

        $stored = $file->storeAs($directory, $filename, self::DISK);

        if ($stored === false) {
            throw new DomainException('Gagal menyimpan lampiran.');
        }

        $original = Str::limit(preg_replace('/[^\pL\pN._-]+/u', '_', $file->getClientOriginalName() ?: 'lampiran'), 200, '');

        ComplaintAttachment::create([
            'complaint_id' => $complaint->id,
            'complaint_message_id' => $message->id,
            'uploaded_by_type' => $uploaderType,
            'uploaded_by_id' => $uploaderId,
            'original_filename' => $original,
            'stored_path' => $stored,
            'mime_type' => $mime,
            'size' => (int) $file->getSize(),
        ]);

        return $stored;
    }

    /**
     * Send a complaint notification through the shared Brevo mail service.
     * Failures are logged and swallowed: email must never block a ticket.
     */
    private function notifyCustomer(
        Complaint $complaint,
        string $template,
        string $toEmail,
        string $toName,
        string $subject,
        string $intro,
        string $ticketSubject,
        string $body,
    ): void {
        if (blank($toEmail)) {
            return;
        }

        try {
            $this->mail->queue(
                'complaint-update',
                [
                    'name' => $toName,
                    'heading' => $ticketSubject,
                    'intro' => $intro,
                    'ticketNumber' => $complaint->ticket_number,
                    'statusLabel' => $complaint->statusLabel(),
                    'subject' => $ticketSubject,
                    'body' => Str::limit($body, 500),
                    'accountUrl' => route('customer.profile').'#pengaduan',
                ],
                $toEmail,
                $subject,
                $toName,
            );
        } catch (Throwable $exception) {
            Log::warning('Email pengaduan gagal dijadwalkan', [
                'complaint_id' => $complaint->id,
                'template' => $template,
                'error' => class_basename($exception),
            ]);
        }
    }
}
