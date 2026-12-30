<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\District;
use App\Models\Order;
use App\Models\Product;
use App\Models\Province;
use App\Models\Regency;
use App\Models\Village;
use App\Services\Inventory\InventoryService;
use Tests\TestCase;

class CustomerAddressTest extends TestCase
{
    private function seedRegions(): array
    {
        $centralJava = Province::create(['code' => '33', 'name' => 'Jawa Tengah']);
        $papua = Province::create(['code' => '94', 'name' => 'Papua']);

        $banyumas = Regency::create(['province_id' => $centralJava->id, 'code' => '3302', 'name' => 'Kabupaten Banyumas']);
        $papuaRegency = Regency::create(['province_id' => $papua->id, 'code' => '9401', 'name' => 'Kabupaten Merauke']);

        $purwokertoTimur = District::create(['regency_id' => $banyumas->id, 'code' => '330226', 'name' => 'Purwokerto Timur']);
        $papuaDistrict = District::create(['regency_id' => $papuaRegency->id, 'code' => '940101', 'name' => 'Merauke']);

        $sokanegara = Village::create(['district_id' => $purwokertoTimur->id, 'code' => '3302261001', 'name' => 'Sokanegara', 'postal_code' => '53115']);
        $papuaVillage = Village::create(['district_id' => $papuaDistrict->id, 'code' => '9401012001', 'name' => 'Kelapa Lima', 'postal_code' => '99611']);

        return compact(
            'centralJava', 'papua', 'banyumas', 'papuaRegency',
            'purwokertoTimur', 'papuaDistrict', 'sokanegara', 'papuaVillage',
        );
    }

    private function customer(string $email = 'customer@example.test'): Customer
    {
        return Customer::create([
            'name' => 'Customer QA',
            'email' => $email,
            'phone' => '08123456789',
            'password' => 'Password123!',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    private function payload(array $regions, array $overrides = []): array
    {
        return array_merge([
            'label' => 'Rumah',
            'recipient_name' => 'Customer QA',
            'recipient_phone' => '08123456789',
            'province_id' => $regions['centralJava']->id,
            'regency_id' => $regions['banyumas']->id,
            'district_id' => $regions['purwokertoTimur']->id,
            'village_id' => $regions['sokanegara']->id,
            'postal_code' => '53115',
            'address' => 'Jalan HR Bunyamin No. 1',
            'is_primary' => false,
        ], $overrides);
    }

    public function test_guests_cannot_access_address_endpoints(): void
    {
        $this->get(route('customer.addresses.index'))->assertRedirect(route('customer.login'));
        $this->postJson(route('customer.addresses.store'), [])->assertUnauthorized();
    }

    public function test_coordinates_are_stored_and_returned_for_address(): void
    {
        $regions = $this->seedRegions();
        $customer = $this->customer('coords@example.test');
        $this->actingAs($customer, 'customer');

        $response = $this->postJson(route('customer.addresses.store'), $this->payload($regions, [
            'latitude' => -7.41679,
            'longitude' => 109.24327,
        ]))->assertCreated()->json();

        $this->assertSame(-7.41679, $response['address']['latitude']);
        $this->assertSame(109.24327, $response['address']['longitude']);
        $this->assertDatabaseHas('customer_addresses', [
            'customer_id' => $customer->id,
            'latitude' => -7.41679,
            'longitude' => 109.24327,
        ]);

        // Coordinates survive a round-trip through update.
        $this->putJson(route('customer.addresses.update', $response['address']['id']), $this->payload($regions, [
            'latitude' => -7.43,
            'longitude' => 109.25,
        ]))->assertOk()->json();

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $response['address']['id'],
            'latitude' => -7.43,
            'longitude' => 109.25,
        ]);

        // Out-of-range coordinates are rejected and never touch the DB.
        $this->postJson(route('customer.addresses.store'), $this->payload($regions, [
            'label' => 'Bad Coords',
            'latitude' => 999,
            'longitude' => 999,
        ]))->assertStatus(422)->assertJsonValidationErrors(['latitude', 'longitude']);
    }

    public function test_address_without_coordinates_is_valid(): void
    {
        $regions = $this->seedRegions();
        $customer = $this->customer('nocoords@example.test');
        $this->actingAs($customer, 'customer');

        $response = $this->postJson(route('customer.addresses.store'), $this->payload($regions))
            ->assertCreated()->json();

        $this->assertNull($response['address']['latitude']);
        $this->assertNull($response['address']['longitude']);
    }

    public function test_customer_can_create_update_delete_and_switch_primary_addresses_with_single_primary_invariant(): void
    {
        $regions = $this->seedRegions();
        $customer = $this->customer();
        $this->actingAs($customer, 'customer');

        $first = $this->postJson(route('customer.addresses.store'), $this->payload($regions, ['label' => 'Rumah']))
            ->assertCreated()
            ->json();
        $this->assertTrue($first['address']['is_primary']);

        $second = $this->postJson(route('customer.addresses.store'), $this->payload($regions, ['label' => 'Kantor']))
            ->assertCreated()
            ->json();
        $this->assertFalse($second['address']['is_primary']);

        $third = $this->postJson(route('customer.addresses.store'), $this->payload($regions, ['label' => 'Utama Baru', 'is_primary' => true]))
            ->assertCreated()
            ->json();
        $this->assertTrue($third['address']['is_primary']);
        $this->assertSame(1, CustomerAddress::where('customer_id', $customer->id)->where('is_primary', true)->count());
        $this->assertFalse(CustomerAddress::findOrFail($first['address']['id'])->is_primary);

        $updated = $this->putJson(route('customer.addresses.update', $third['address']['id']), $this->payload($regions, [
            'label' => 'Utama Diperbarui',
            'postal_code' => '53115',
            'is_primary' => false,
        ]))->assertOk()->json();
        $this->assertSame('Utama Diperbarui', $updated['address']['label']);
        $this->assertTrue(CustomerAddress::findOrFail($third['address']['id'])->is_primary);

        $this->postJson(route('customer.addresses.primary', $second['address']['id']))->assertOk();
        $this->assertTrue(CustomerAddress::findOrFail($second['address']['id'])->is_primary);
        $this->assertSame(1, CustomerAddress::where('customer_id', $customer->id)->where('is_primary', true)->count());

        $this->deleteJson(route('customer.addresses.destroy', $second['address']['id']))->assertOk();
        $this->assertDatabaseMissing('customer_addresses', ['id' => $second['address']['id']]);
        $this->assertSame(1, CustomerAddress::where('customer_id', $customer->id)->where('is_primary', true)->count());

        $list = $this->getJson(route('customer.addresses.index'))->assertOk()->json('data');
        $this->assertCount(2, $list);
        $this->assertSame(1, collect($list)->where('is_primary', true)->count());
        $this->assertSame('Rumah', $list[0]['label']);
    }

    public function test_address_validation_rejects_invalid_postal_code_and_cross_region_hierarchy(): void
    {
        $regions = $this->seedRegions();
        $customer = $this->customer();
        $this->actingAs($customer, 'customer');

        $this->postJson(route('customer.addresses.store'), $this->payload($regions, ['postal_code' => '5311']))
            ->assertStatus(422)
            ->assertJsonValidationErrors('postal_code');

        $this->postJson(route('customer.addresses.store'), $this->payload($regions, [
            'regency_id' => $regions['papuaRegency']->id,
            'district_id' => $regions['papuaDistrict']->id,
            'village_id' => $regions['papuaVillage']->id,
        ]))->assertStatus(422)->assertJsonValidationErrors('regency_id');

        $this->postJson(route('customer.addresses.store'), $this->payload($regions, [
            'district_id' => $regions['papuaDistrict']->id,
            'village_id' => $regions['papuaVillage']->id,
        ]))->assertStatus(422)->assertJsonValidationErrors('district_id');

        $this->postJson(route('customer.addresses.store'), $this->payload($regions, [
            'village_id' => $regions['papuaVillage']->id,
        ]))->assertStatus(422)->assertJsonValidationErrors('village_id');

        $this->assertSame(0, CustomerAddress::count());
    }

    public function test_customers_cannot_read_or_modify_each_others_addresses(): void
    {
        $regions = $this->seedRegions();
        $owner = $this->customer('owner@example.test');
        $other = $this->customer('other@example.test');
        $this->actingAs($owner, 'customer');

        $addressId = $this->postJson(route('customer.addresses.store'), $this->payload($regions))->assertCreated()->json('address.id');

        $this->actingAs($other, 'customer');
        $this->getJson(route('customer.addresses.index'))->assertOk()->assertJsonCount(0, 'data');
        $this->putJson(route('customer.addresses.update', $addressId), $this->payload($regions, ['label' => 'Bajak']))->assertNotFound();
        $this->deleteJson(route('customer.addresses.destroy', $addressId))->assertNotFound();
        $this->postJson(route('customer.addresses.primary', $addressId))->assertNotFound();

        $this->assertDatabaseHas('customer_addresses', ['id' => $addressId, 'label' => 'Rumah']);
    }

    public function test_addresses_persist_across_logout_and_login(): void
    {
        $regions = $this->seedRegions();
        $customer = $this->customer('persist@example.test');

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.addresses.store'), $this->payload($regions, ['label' => 'Alamat Tetap']))
            ->assertCreated();

        $this->post(route('customer.logout'))->assertRedirect(route('home'));
        $this->assertGuest('customer');

        $this->post(route('customer.login.submit'), [
            'email' => $customer->email,
            'password' => 'Password123!',
        ])->assertRedirect(route('customer.profile'));
        $this->assertAuthenticated('customer');

        $list = $this->getJson(route('customer.addresses.index'))->assertOk()->json('data');
        $this->assertCount(1, $list);
        $this->assertSame('Alamat Tetap', $list[0]['label']);
        $this->assertSame('Kabupaten Banyumas', $list[0]['regency']);
        $this->assertSame('Sokanegara', $list[0]['village']);
        $this->assertSame('53115', $list[0]['postal_code']);
    }

    public function test_checkout_lists_saved_addresses_for_logged_in_customer(): void
    {
        $regions = $this->seedRegions();
        $customer = $this->customer('checkout@example.test');

        $category = Category::create(['name' => 'Sepatu Running', 'slug' => 'sepatu-running', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Sepatu Uji',
            'slug' => 'sepatu-uji',
            'status' => 'active',
        ]);
        $variant = $product->variants()->create([
            'sku' => 'UJI-42',
            'size' => '42',
            'color' => 'Hitam',
            'price' => '500000.00',
            'is_active' => true,
        ]);
        app(InventoryService::class)->adjust($variant, 5, InventoryMovementType::InitialStock);

        $cart = Cart::create(['token' => 'cart-token', 'expires_at' => now()->addDay()]);
        CartItem::create(['cart_id' => $cart->id, 'product_variant_id' => $variant->id, 'quantity' => 1]);

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.addresses.store'), $this->payload($regions, ['label' => 'Alamat Checkout', 'is_primary' => true]))
            ->assertCreated();

        $this->withSession(['guest_cart_token' => 'cart-token'])
            ->actingAs($customer, 'customer')
            ->get(route('checkout.show'))
            ->assertOk()
            ->assertSee('Gunakan alamat tersimpan')
            ->assertSee('Alamat Checkout')
            ->assertSee('Jawa Tengah');
    }

    public function test_deleting_address_handles_double_request_not_found_and_preserves_order_snapshot(): void
    {
        $regions = $this->seedRegions();
        $customer = $this->customer('delete-order@example.test');
        $this->actingAs($customer, 'customer');

        $first = $this->postJson(route('customer.addresses.store'), $this->payload($regions, [
            'label' => 'Rumah Utama',
            'address' => 'Jl. Historis No. 10',
        ]))->assertCreated()->json('address');

        $second = $this->postJson(route('customer.addresses.store'), $this->payload($regions, [
            'label' => 'Kantor Cadangan',
            'address' => 'Jl. Cadangan No. 20',
            'is_primary' => false,
        ]))->assertCreated()->json('address');

        $order = Order::create([
            'order_number' => 'PS-PUR-20261230-DEL001',
            'access_token' => bin2hex(random_bytes(24)),
            'customer_id' => $customer->id,
            'recipient_name' => $first['recipient_name'],
            'recipient_phone' => $first['recipient_phone'],
            'recipient_email' => $customer->email,
            'address' => $first['address'],
            'province' => $first['province'],
            'city' => $first['regency'],
            'district' => $first['district'],
            'village' => $first['village'],
            'postal_code' => $first['postal_code'],
            'subtotal' => 500000,
            'shipping_cost' => 0,
            'discount_total' => 0,
            'grand_total' => 500000,
            'order_status' => 'completed',
            'payment_status' => 'paid',
            'placed_at' => now(),
        ]);

        // First delete succeeds and promotes second address to primary
        $this->deleteJson(route('customer.addresses.destroy', $first['id']))
            ->assertOk()
            ->assertJsonPath('message', 'Alamat berhasil dihapus.');

        // Double delete returns 404 cleanly
        $this->deleteJson(route('customer.addresses.destroy', $first['id']))
            ->assertNotFound();

        // Unknown address returns 404
        $this->deleteJson(route('customer.addresses.destroy', 999999))
            ->assertNotFound();

        // Secondary address promoted to primary
        $this->assertTrue(CustomerAddress::findOrFail($second['id'])->is_primary);

        // Historical order snapshot untouched
        $order->refresh();
        $this->assertSame('Jl. Historis No. 10', $order->address);
        $this->assertSame('53115', $order->postal_code);
    }

    public function test_location_metadata_and_paired_coordinate_validation_work_for_gps_and_map_pin(): void
    {
        $regions = $this->seedRegions();
        $customer = $this->customer('gps-meta@example.test');
        $this->actingAs($customer, 'customer');

        // Reject half-filled coordinate pair (latitude without longitude)
        $this->postJson(route('customer.addresses.store'), $this->payload($regions, [
            'latitude' => -7.41679113,
        ]))->assertStatus(422)->assertJsonValidationErrors('longitude');

        // Reject invalid location_source
        $this->postJson(route('customer.addresses.store'), $this->payload($regions, [
            'latitude' => -7.41679113,
            'longitude' => 109.24327861,
            'location_source' => 'spoofed',
        ]))->assertStatus(422)->assertJsonValidationErrors('location_source');

        // Save with GPS metadata
        $created = $this->postJson(route('customer.addresses.store'), $this->payload($regions, [
            'label' => 'Rumah GPS',
            'latitude' => -7.41679113,
            'longitude' => 109.24327861,
            'location_source' => CustomerAddress::SOURCE_GPS,
            'location_accuracy_meters' => 18,
            'location_confirmed' => true,
        ]))->assertCreated()->json('address');

        $this->assertSame(-7.41679113, $created['latitude']);
        $this->assertSame(109.24327861, $created['longitude']);
        $this->assertSame('gps', $created['location_source']);
        $this->assertSame(18, $created['location_accuracy_meters']);
        $this->assertNotNull($created['location_confirmed_at']);

        // Update via map_pin updates source and clears GPS accuracy
        $updated = $this->putJson(route('customer.addresses.update', $created['id']), $this->payload($regions, [
            'label' => 'Rumah Pin Peta',
            'latitude' => -7.4201,
            'longitude' => 109.2452,
            'location_source' => CustomerAddress::SOURCE_MAP_PIN,
            'location_confirmed' => true,
        ]))->assertOk()->json('address');

        $this->assertSame(-7.4201, $updated['latitude']);
        $this->assertSame(109.2452, $updated['longitude']);
        $this->assertSame('map_pin', $updated['location_source']);
        $this->assertNull($updated['location_accuracy_meters']);
        $this->assertNotNull($updated['location_confirmed_at']);
    }
}
