<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComplaintAttachment extends Model
{
    public const UPLOADER_CUSTOMER = 'customer';

    public const UPLOADER_ADMIN = 'admin';

    protected $fillable = [
        'complaint_id',
        'complaint_message_id',
        'uploaded_by_type',
        'uploaded_by_id',
        'original_filename',
        'stored_path',
        'mime_type',
        'size',
    ];

    public function complaint(): BelongsTo
    {
        return $this->belongsTo(Complaint::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ComplaintMessage::class, 'complaint_message_id');
    }
}
