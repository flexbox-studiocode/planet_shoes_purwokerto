<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Services\Shipping\BiteshipShipmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BranchShippingIntegrationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Branch::firstOrCreate(
            ['slug' => Branch::PURWOKERTO],
            [
                'code' => 'PUR',
                'name' => 'Planet Shoes Purwokerto',
                'phone' => '0811110001',
                'address' => 'Glempang, Purwokerto Lor, Kec. Purwokerto Timur, Kabupaten Banyumas, Jawa Tengah 53114',
                'latitude' => -7.41679113,
                'longitude' => 109.24327861,
                'instant_delivery_enabled' => true,
                'instant_delivery_radius_km' => 15,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        Branch::firstOrCreate(
            ['slug' => Branch::PURBALINGGA],
            [
                'code' => 'PBG',
                'name' => 'Planet Shoes Purbalingga',
                'phone' => '0822220002',
                'address' => 'Jl. Jend. Sudirman No.162, Purbalingga Wetan, Kec. Purbalingga, Kabupaten Purbalingga, Jawa Tengah 53317',
                'latitude' => -7.39029414,
                'longitude' => 109.36350112,
                'instant_delivery_enabled' => false,
                'is_active' => true,
                'sort_order' => 2,
            ]
        );
    }

    private function superAdmin(): User
    {
        return User::create([
            'name' => 'Super Admin QA',
            'email' => 'super-shipping-int@qa.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'branch_id' => null,
            'is_active' => true,
        ]);
    }

    private function branchAdmin(Branch $branch, string $email): User
    {
        return User::create([
            'name' => 'Branch Admin '.$branch->slug,
            'email' => $email,
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
    }

    public function test_integrations_page_renders_separate_forms_for_purwokerto_and_purbalingga(): void
    {
        $pur = Branch::query()->where('slug', Branch::PURWOKERTO)->firstOrFail();
        $pbg = Branch::query()->where('slug', Branch::PURBALINGGA)->firstOrFail();

        config([
            'shipping.provider' => 'biteship',
            'shipping.biteship.api_key' => 'test-biteship-key',
        ]);

        $this->actingAs($this->superAdmin())
            ->get(route('admin.settings.integrations'))
            ->assertOk()
            ->assertSee('1. Cabang Purwokerto (PUR)')
            ->assertSee('2. Cabang Purbalingga (PBG)')
            ->assertSee(route('admin.settings.integrations.shipping.update', $pur), false)
            ->assertSee(route('admin.settings.integrations.shipping.update', $pbg), false)
            ->assertSee('Simpan Pengiriman Purwokerto')
            ->assertSee('Simpan Pengiriman Purbalingga')
            ->assertSee('Khusus Purwokerto')
            ->assertSee((string) $pur->postalCode())
            ->assertSee((string) $pbg->postalCode());
    }

    public function test_branch_admins_cannot_update_branch_shipping_settings(): void
    {
        $pur = Branch::query()->where('slug', Branch::PURWOKERTO)->firstOrFail();
        $pbg = Branch::query()->where('slug', Branch::PURBALINGGA)->firstOrFail();

        foreach ([$this->branchAdmin($pur, 'pur-ship@qa.test'), $this->branchAdmin($pbg, 'pbg-ship@qa.test')] as $admin) {
            $this->actingAs($admin)
                ->get(route('admin.settings.integrations'))
                ->assertForbidden();

            $this->actingAs($admin)
                ->put(route('admin.settings.integrations.shipping.update', $pur), [
                    'name' => 'Hack',
                ])
                ->assertForbidden();
        }
    }

    public function test_super_admin_updates_each_branch_independently_and_keeps_instant_purwokerto_only(): void
    {
        $superAdmin = $this->superAdmin();
        $pur = Branch::query()->where('slug', Branch::PURWOKERTO)->firstOrFail();
        $pbg = Branch::query()->where('slug', Branch::PURBALINGGA)->firstOrFail();
        $originalPbgAddress = $pbg->address;
        $originalPurVersion = (int) ($pur->instant_config_version ?: 1);

        $this->actingAs($superAdmin)
            ->put(route('admin.settings.integrations.shipping.update', $pur), [
                'name' => 'Planet Shoes Purwokerto Utama',
                'phone' => '081234567890',
                'address' => 'Jl. Jenderal Soedirman No. 10, Purwokerto, Jawa Tengah 53114',
                'latitude' => -7.4168,
                'longitude' => 109.2430,
                'instant_delivery_enabled' => '1',
                'instant_delivery_radius_km' => '12',
            ])
            ->assertRedirect(route('admin.settings.integrations'))
            ->assertSessionHas('success');

        $pur->refresh();
        $pbg->refresh();
        $this->assertSame('Planet Shoes Purwokerto Utama', $pur->name);
        $this->assertSame('081234567890', $pur->phone);
        $this->assertSame(12, $pur->instant_delivery_radius_km);
        $this->assertTrue($pur->instant_delivery_enabled);
        $this->assertSame($originalPurVersion + 1, (int) $pur->instant_config_version);
        $this->assertSame($originalPbgAddress, $pbg->address);

        // Update Purbalingga and try to force instant_delivery_enabled = 1 (must stay false).
        $this->actingAs($superAdmin)
            ->put(route('admin.settings.integrations.shipping.update', $pbg), [
                'name' => 'Planet Shoes Purbalingga',
                'phone' => '089876543210',
                'address' => 'Jl. MT Haryono No. 22, Purbalingga, Jawa Tengah 53317',
                'latitude' => -7.3881,
                'longitude' => 109.3635,
                'instant_delivery_enabled' => '1',
                'instant_delivery_radius_km' => '10',
            ])
            ->assertRedirect(route('admin.settings.integrations'))
            ->assertSessionHas('success');

        $pbg->refresh();
        $this->assertSame('089876543210', $pbg->phone);
        $this->assertSame('53317', $pbg->postalCode());
        $this->assertFalse((bool) $pbg->instant_delivery_enabled);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settings.integrations.shipping.updated',
            'branch_id' => $pur->id,
            'source' => 'admin_integrations',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'settings.integrations.shipping.updated',
            'branch_id' => $pbg->id,
            'source' => 'admin_integrations',
        ]);
    }

    public function test_validation_error_uses_branch_specific_error_bag(): void
    {
        $pbg = Branch::query()->where('slug', Branch::PURBALINGGA)->firstOrFail();

        $this->actingAs($this->superAdmin())
            ->from(route('admin.settings.integrations'))
            ->put(route('admin.settings.integrations.shipping.update', $pbg), [
                'name' => 'Planet Shoes Purbalingga',
                'latitude' => -7.3881,
                'longitude' => '',
            ])
            ->assertRedirect(route('admin.settings.integrations'))
            ->assertSessionHasErrorsIn('shipping_purbalingga', ['longitude']);
    }

    public function test_biteship_shipment_uses_updated_origin_and_organization_per_order_branch(): void
    {
        $pur = Branch::query()->where('slug', Branch::PURWOKERTO)->firstOrFail();
        $pbg = Branch::query()->where('slug', Branch::PURBALINGGA)->firstOrFail();

        $pur->update([
            'name' => 'Planet Shoes Purwokerto',
            'phone' => '081111111111',
            'address' => 'Jl. Purwokerto No. 1, Jawa Tengah 53114',
            'latitude' => -7.4168,
            'longitude' => 109.2430,
        ]);
        $pbg->update([
            'name' => 'Planet Shoes Purbalingga',
            'phone' => '082222222222',
            'address' => 'Jl. Purbalingga No. 2, Jawa Tengah 53317',
            'latitude' => -7.3881,
            'longitude' => 109.3635,
        ]);

        $captured = [];
        Http::fake(function ($request) use (&$captured) {
            $captured[] = $request->data();

            return Http::response([
                'success' => true,
                'id' => 'bs-'.count($captured),
                'courier' => ['waybill_id' => 'WB-'.count($captured)],
            ], 200);
        });

        config([
            'shipping.provider' => 'biteship',
            'shipping.biteship.api_key' => 'test-key',
            'shipping.biteship.base_url' => 'https://api.biteship.com',
            'shipping.biteship.shipper_organization' => 'Legacy Global Name',
        ]);

        $service = app(BiteshipShipmentService::class);
        foreach ([[$pur, 'PUR-SHIP-1', 'a'], [$pbg, 'PBG-SHIP-1', 'b']] as [$branch, $num, $tok]) {
            $order = Order::create([
                'branch_id' => $branch->id,
                'order_number' => $num,
                'access_token' => str_repeat($tok, 64),
                'recipient_name' => 'Pelanggan QA',
                'recipient_phone' => '081200000000',
                'address' => 'Jl. Tujuan 99',
                'province' => 'Jawa Tengah',
                'city' => 'Banyumas',
                'district' => 'Purwokerto',
                'postal_code' => '53111',
                'subtotal' => 250000,
                'shipping_cost' => 15000,
                'grand_total' => 265000,
                'shipping_service' => 'JNE - REG',
                'shipping_rate_snapshot' => [
                    'provider' => 'biteship',
                    'courier_code' => 'jne',
                    'courier_service_code' => 'reg',
                ],
                'order_status' => OrderStatus::Processing,
                'payment_status' => PaymentStatus::Paid,
                'placed_at' => now(),
                'paid_at' => now(),
            ]);

            $service->ensureShipmentForOrder($order);
        }

        $this->assertCount(2, $captured);
        $this->assertSame('Planet Shoes Purwokerto', $captured[0]['shipper_organization']);
        $this->assertSame('081111111111', $captured[0]['origin_contact_phone']);
        $this->assertSame('53114', (string) $captured[0]['origin_postal_code']);

        $this->assertSame('Planet Shoes Purbalingga', $captured[1]['shipper_organization']);
        $this->assertSame('082222222222', $captured[1]['origin_contact_phone']);
        $this->assertSame('53317', (string) $captured[1]['origin_postal_code']);
    }
}
