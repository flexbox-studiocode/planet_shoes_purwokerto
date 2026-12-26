<?php

namespace Tests;

use App\Models\District;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use App\Services\Chatbot\ChatbotDns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Keep provider tests independent of system DNS, including Http::fake().
        $this->app->instance(ChatbotDns::class, new class extends ChatbotDns
        {
            public function addresses(string $host): array
            {
                return ['93.184.216.34'];
            }
        });
    }

    /**
     * Seed the region hierarchy used by checkout tests as region NAME payloads
     * (the checkout form submits names, not ids). Mirrors the fake but
     * self-consistent chain: Jawa Tengah → Purwokerto/Cilacap → …
     */
    protected function seedCheckoutRegions(): void
    {
        $centralJava = Province::create(['code' => '33', 'name' => 'Jawa Tengah']);

        $purwokerto = Regency::create(['province_id' => $centralJava->id, 'code' => '3301', 'name' => 'Purwokerto']);
        $cilacap = Regency::create(['province_id' => $centralJava->id, 'code' => '3302', 'name' => 'Cilacap']);

        $baturraden = District::create(['regency_id' => $purwokerto->id, 'code' => '330101', 'name' => 'Baturraden']);
        $purwokertoTimur = District::create(['regency_id' => $purwokerto->id, 'code' => '330102', 'name' => 'Purwokerto Timur']);
        $cilacapSelatan = District::create(['regency_id' => $cilacap->id, 'code' => '330201', 'name' => 'Cilacap Selatan']);

        Village::create(['district_id' => $baturraden->id, 'code' => '3301011001', 'name' => 'Purwokerto Kulon', 'postal_code' => '53113']);
        Village::create(['district_id' => $purwokertoTimur->id, 'code' => '3301021001', 'name' => 'Purwokerto', 'postal_code' => '53111']);
        Village::create(['district_id' => $cilacapSelatan->id, 'code' => '3302011001', 'name' => 'Cilacap', 'postal_code' => '53221']);
    }
}
