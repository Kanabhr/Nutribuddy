<?php

namespace Tests\Feature;
use App\Models\Setting;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('india_states_cities_data_v2');
    }

    public function test_checkout_renders_states_without_embedding_the_city_catalog(): void
    {
        $this->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('Andaman And Nicobar Islands')
            ->assertSee('stateField')
            ->assertDontSee('citiesByState')
            ->assertDontSee('allCities');
    }

    public function test_checkout_city_endpoint_returns_cities_for_a_valid_state(): void
    {
              $this->getJson(route('checkout.cities', ['stateCode' => '35']))
            ->assertOk()
            ->assertJsonPath('cities.0', 'Nicobars');

        $this->getJson(route('checkout.cities', ['stateCode' => 'unknown']))
            ->assertNotFound()
            ->assertExactJson(['cities' => []]);
    }

       public function test_user_can_place_cod_order_and_token_prevents_duplicate_orders(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Setting::set('cod_otp_enabled', '0');

        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 500,
            'shipping_price' => 50,
            'is_active' => true,
        ]);
        Inventory::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => null,
            'track_stock' => true,
            'stock_qty' => 10,
            'reserved_qty' => 0,
        ]);

        CustomerAddress::create([
            'user_id' => $user->id,
            'label' => 'Home',
            'full_name' => $user->name,
            'phone' => '9999999999',
            'email' => $user->email,
            'address_line_1' => 'Street 1',
            'address_line_2' => null,
            'landmark' => null,
            'city' => 'Noida',
            'state' => 'UP',
            'postal_code' => '201301',
            'country' => 'India',
            'is_default_shipping' => true,
            'is_default_billing' => true,
        ]);

        Coupon::create([
            'code' => 'SAVE20',
            'discount_type' => 'percentage',
            'discount_value' => 20,
            'is_active' => true,
            'used_count' => 0,
        ]);

        $this->actingAs($user);

        $this->postJson(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $summary = $this->postJson(route('user.checkout.summary'), [
            'coupon_code' => 'SAVE20',
        ])->assertOk()->json();

        $checkoutToken = $summary['checkout_token'];
        $addressId = $user->customerAddresses()->first()->id;

        $placePayload = [
            'address_id' => $addressId,
            'coupon_code' => 'SAVE20',
            'payment_method' => 'cod',
            'checkout_token' => $checkoutToken,
        ];

        $this->postJson(route('user.checkout.place-order'), $placePayload)
            ->assertOk()
            ->assertJsonPath('order.payment_method', 'cod');

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(9, (int) $product->inventory()->first()->stock_qty);
        $this->assertSame(0, (int) $user->fresh()->coins_balance);
        $this->assertDatabaseMissing('coin_transactions', [
            'order_id' => Order::query()->value('id'),
            'type' => 'earned',
        ]);

        $this->postJson(route('user.checkout.place-order'), $placePayload)
            ->assertOk()
            ->assertJsonPath('message', 'Order already placed for this checkout request.');

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(9, (int) $product->inventory()->first()->stock_qty);
    }

    public function test_checkout_fails_when_stock_is_insufficient(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18B']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'is_active' => true,
        ]);
        Inventory::factory()->create([
            'product_id' => $product->id,
            'stock_qty' => 1,
            'reserved_qty' => 0,
            'track_stock' => true,
        ]);
        CustomerAddress::create([
            'user_id' => $user->id,
            'label' => 'Home',
            'full_name' => $user->name,
            'phone' => '9999999998',
            'email' => $user->email,
            'address_line_1' => 'Street 1',
            'city' => 'Noida',
            'state' => 'UP',
            'postal_code' => '201301',
            'country' => 'India',
        ]);

        $this->actingAs($user);
        $this->postJson(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertStatus(422);
    }

    public function test_checkout_phone_email_and_cod_otp_inputs_render_expected_attributes(): void
    {
        $response = $this->get(route('checkout.index'))->assertOk();
        $html = $response->getContent();

        $this->assertMatchesRegularExpression(
            '/<input\b[^>]*type="tel"[^>]*id="addressPhone"[^>]*inputmode="numeric"[^>]*pattern="\[0-9\]\{10\}"[^>]*maxlength="10"[^>]*data-nb-digits="10"/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<input\b[^>]*type="email"[^>]*id="customerEmailInput"[^>]*name="customer_email"/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<input\b[^>]*type="text"[^>]*id="codOtpInput"[^>]*class="cod-otp-input"[^>]*inputmode="numeric"[^>]*autocomplete="one-time-code"[^>]*pattern="\\\\d\{6\}"[^>]*maxlength="6"/',
            $html
        );
    }

    public function test_checkout_place_order_uses_submitted_customer_email_and_validates_format(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Setting::set('cod_otp_enabled', '0');

        $user = User::factory()->create(['email' => null]);
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18E']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 500,
            'shipping_price' => 50,
            'is_active' => true,
        ]);
        Inventory::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => null,
            'track_stock' => true,
            'stock_qty' => 10,
            'reserved_qty' => 0,
        ]);

        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'label' => 'Home',
            'full_name' => $user->name,
            'phone' => '919999999999',
            'email' => null,
            'address_line_1' => 'Street 1',
            'city' => 'Noida',
            'state' => 'UP',
            'postal_code' => '201301',
            'country' => 'India',
            'is_default_shipping' => true,
            'is_default_billing' => true,
        ]);

        $this->actingAs($user);
        $this->postJson(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertOk();

        $token = $this->postJson(route('user.checkout.summary'), [
            'payment_method' => 'cod',
        ])->assertOk()->json('checkout_token');

        $this->postJson(route('user.checkout.place-order'), [
            'address_id' => $address->id,
            'customer_email' => 'not-an-email',
            'payment_method' => 'cod',
            'checkout_token' => $token,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['customer_email']);

        $this->postJson(route('user.checkout.place-order'), [
            'address_id' => $address->id,
            'customer_email' => 'orders@example.com',
            'payment_method' => 'cod',
            'checkout_token' => $token,
        ])->assertOk();

        $this->assertDatabaseHas('orders', [
            'user_id' => $user->id,
            'customer_email' => 'orders@example.com',
        ]);
    }

    public function test_checkout_address_store_validates_10_digit_phone_prepends_91_and_validates_numeric_pincode(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $user = User::factory()->create();
        $this->actingAs($user);

        $basePayload = [
            'label' => 'Home',
            'full_name' => 'Priya Sharma',
            'address_line_1' => '42 Sunshine Residency',
            'city' => 'Lucknow',
            'state' => 'Uttar Pradesh',
            'postal_code' => '226001',
            'country' => 'India',
        ];

        foreach (['987654321', '9198765432101', '9198765432ab', '+91987654321', 'abcdefghij'] as $invalidPhone) {
            $this->postJson(route('user.addresses.store'), array_merge($basePayload, [
                'phone' => $invalidPhone,
                'checkout_phone' => true,
            ]))
                ->assertStatus(422)
                ->assertJsonValidationErrors(['phone']);
        }

        foreach (['20130', '20130a', 'abcdef', '2013012'] as $invalidPincode) {
            $this->postJson(route('user.addresses.store'), array_merge($basePayload, [
                'phone' => '9876543210',
                'postal_code' => $invalidPincode,
            ]))
                ->assertStatus(422)
                ->assertJsonValidationErrors(['postal_code']);
        }

        // Entering 10 digits on UI/API automatically normalizes and stores with `91` prefix.
        $this->postJson(route('user.addresses.store'), array_merge($basePayload, [
            'phone' => '9876543210',
            'checkout_phone' => true,
        ]))
            ->assertCreated()
            ->assertJsonPath('data.phone', '919876543210');

        $this->postJson(route('user.addresses.store'), array_merge($basePayload, [
            'address_line_1' => '43 Account Address',
            'phone' => '919876543210',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.phone', '919876543210');
    }

    public function test_state_city_catalog_contains_all_36_states_and_uts_with_latest_districts_and_major_cities(): void
    {
        $service = app(\App\Services\Checkout\StateCityService::class);
        $states = $service->checkoutStates();

        $this->assertCount(36, $states);

        $expectedSamples = [
            '4' => ['Chandigarh'],
            '7' => ['Delhi', 'New Delhi', 'Old Delhi', 'Outer North'],
            '9' => ['Noida', 'Greater Noida', 'Lucknow', 'Ayodhya'],
            '19' => ['Kolkata', 'Sundarbans', 'Siliguri', 'Durgapur'],
            '21' => ['Bhubaneswar', 'Cuttack', 'Rourkela'],
            '27' => ['Mumbai', 'Mumbai City', 'Navi Mumbai', 'Pimpri-Chinchwad', 'Ahilyanagar'],
            '28' => ['Madanapalle', 'Markapuram', 'Polavaram', 'Vijayawada'],
            '34' => ['Karaikal', 'Mahe', 'Puducherry', 'Yanam'],
            '35' => ['Nicobars', 'Port Blair', 'Sri Vijaya Puram'],
            '37' => ['Changthang', 'Drass', 'Kargil', 'Leh', 'Nubra', 'Sham', 'Zanskar'],
        ];

        foreach ($expectedSamples as $code => $requiredEntries) {
            $cities = $service->checkoutCitiesForState($code);
            $this->assertIsArray($cities);
            foreach ($requiredEntries as $entry) {
                $this->assertContains($entry, $cities, "Missing '{$entry}' in state code {$code}");
            }
        }
    }

    public function test_checkout_phone_and_pincode_inputs_enforce_10_digits_with_auto_91_and_numeric_only(): void
    {
        $html = $this->get(route('checkout.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="addressPhone" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" data-nb-digits="10"', $html);
        $this->assertStringContainsString('id="shipAddressPhone" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" data-nb-digits="10"', $html);
        $this->assertStringContainsString('data-nb-digits="6" placeholder="6-digit pincode" id="newPincode"', $html);
        $this->assertStringContainsString('data-nb-digits="6" placeholder="6-digit pincode" id="shipNewPincode"', $html);
        $this->assertStringContainsString('>+91<', $html);
        $this->assertStringNotContainsString('maxlength="12"', $html);
        $this->assertStringNotContainsString('91XXXXXXXXXX', $html);
    }
}
