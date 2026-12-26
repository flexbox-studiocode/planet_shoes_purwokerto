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

    public function test_profile_email_change_requires_new_verification(): void
    {
        Queue::fake();
        $customer = Customer::create([
            'name' => 'QA', 'email' => 'qa@example.test', 'password' => 'TestOnly123!',
            'email_verified_at' => now(), 'is_active' => true,
        ]);
        $this->actingAs($customer, 'customer')->put(route('customer.profile.update'), [
            'name' => 'QA', 'email' => 'new@example.test',
        ])->assertSessionHasErrors('email');
        $this->assertSame('qa@example.test', $customer->refresh()->email);
        $this->actingAs($customer, 'customer')->put(route('customer.profile.update'), [
            'name' => 'QA', 'email' => 'new@example.test', 'current_password' => 'TestOnly123!',
        ])->assertRedirect(route('customer.verify.show'));
        $this->assertSame('new@example.test', $customer->refresh()->email);
        $this->assertFalse($customer->hasVerifiedEmail());
        $this->get(route('customer.profile'))->assertRedirect(route('customer.verify.show'));
    }

    public function test_verified_customer_cannot_use_registration_correction(): void
    {
        Queue::fake();
        $customer = Customer::create([
            'name' => 'QA', 'email' => 'qa@example.test', 'password' => 'TestOnly123!',
            'email_verified_at' => now(), 'is_active' => true,
        ]);
        $this->actingAs($customer, 'customer')->post(route('customer.verify.email'), [
            'email' => 'new@example.test',
        ])->assertForbidden();
        $this->assertSame('qa@example.test', $customer->refresh()->email);
    }
}
