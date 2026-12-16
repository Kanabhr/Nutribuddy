<?php

namespace Tests\Feature;

use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerAddressWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_setting_a_default_address_clears_the_previous_default_for_both_types(): void
    {
        $user = User::factory()->create();
        $previous = $this->makeAddress($user, 'Old address', true);
        $selected = $this->makeAddress($user, 'New address', false);

        $this->actingAs($user)
            ->patchJson(route('user.addresses.set-default', $selected))
            ->assertOk()
            ->assertExactJson(['message' => 'Default address updated.']);

        $previous->refresh();
        $selected->refresh();
        $this->assertFalse($previous->is_default_shipping);
        $this->assertFalse($previous->is_default_billing);
        $this->assertTrue($selected->is_default_shipping);
        $this->assertTrue($selected->is_default_billing);
    }

    public function test_address_create_and_edit_pages_render_searchable_state_and_city_dropdowns(): void
    {
        $user = User::factory()->create();
        $address = $this->makeAddress($user, '22 Residency Rd', true);

        $this->actingAs($user)
            ->get(route('user.addresses.create'))
            ->assertOk()
            ->assertSee('id="addrStateSearch"', false)
            ->assertSee('id="addrCitySearch"', false)
            ->assertSee('Search city / district...', false);

        $this->actingAs($user)
            ->get(route('user.addresses.edit', $address))
            ->assertOk()
            ->assertSee('id="addrStateSearch"', false)
            ->assertSee('id="addrCitySearch"', false)
            ->assertSee('Maharashtra')
            ->assertSee('Pune');
    }

    public function test_address_store_and_update_enforce_valid_state_and_district_and_canonicalize_casing(): void
    {
        $user = User::factory()->create();
        $address = $this->makeAddress($user, '22 Residency Rd', true);

        $this->actingAs($user)
            ->postJson(route('user.addresses.store'), [
                'full_name' => 'Adarsh Test',
                'phone' => '9876543210',
                'address_line_1' => '12 Main Rd',
                'postal_code' => '473331',
                'state' => 'InvalidStateName',
                'city' => 'Ashoknagar',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['state']);

        $this->actingAs($user)
            ->postJson(route('user.addresses.store'), [
                'full_name' => 'Adarsh Test',
                'phone' => '9876543210',
                'address_line_1' => '12 Main Rd',
                'postal_code' => '473331',
                'state' => 'Madhya Pradesh',
                'city' => 'FakeWrongCity123',
                'enforce_catalog_city' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['city']);

        $this->actingAs($user)
            ->patchJson(route('user.addresses.update', $address), [
                'label' => 'Home',
                'full_name' => 'Adarsh Updated',
                'phone' => '9876543210',
                'address_line_1' => '22 Residency Rd',
                'postal_code' => '473331',
                'state' => 'madhya pradesh',
                'city' => 'ashoknagar',
                'enforce_catalog_city' => 1,
            ])
            ->assertOk();

        $address->refresh();
        $this->assertSame('Madhya Pradesh', $address->state);
        $this->assertSame('Ashoknagar', $address->city);
    }

    private function makeAddress(User $user, string $line, bool $default): CustomerAddress
    {
        return CustomerAddress::create([
            'user_id' => $user->id,
            'full_name' => 'Test Customer',
            'phone' => '9876543210',
            'address_line_1' => $line,
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'postal_code' => '411001',
            'is_default_shipping' => $default,
            'is_default_billing' => $default,
        ]);
    }
}
