<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatbotConversation extends Model
{
    /** Hard cap on the history window sent to the AI provider. */
    public const MAX_CONTEXT_MESSAGES = 20;

    protected $fillable = ['customer_id', 'session_id', 'title', 'provider', 'last_activity_at', 'message_count'];

    protected function casts(): array
    {
        return [
            'last_activity_at' => 'datetime',
            'message_count' => 'integer',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatbotMessage::class, 'conversation_id')->orderBy('id');
    }

    public function recentMessages(): HasMany
    {
        return $this->messages()->latest('id')->limit(self::MAX_CONTEXT_MESSAGES);
    }

    public function visitorDisplayName(): string
    {
        return $this->customer?->name ?: 'Pengunjung Tamu';
    }
}
