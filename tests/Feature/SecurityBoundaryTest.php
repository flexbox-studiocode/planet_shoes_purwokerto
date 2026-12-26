<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SecurityBoundaryTest extends TestCase
{
    public function test_guest_history_belongs_to_one_session(): void
    {
        $id = $this->postJson(route('chatbot.message'), ['message' => 'Synthetic marker'])
            ->assertOk()->json('conversation_id');
        $this->get(route('ai.chat'))->assertOk()->assertViewHas('conversation', fn ($chat) => $chat?->id === $id);
        session()->invalidate();
        $this->get(route('ai.chat'))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertDontSee('Synthetic marker');
    }
}
