<?php

namespace Tests\Feature;

use App\Exports\Invoices\InvoicesRegisterSheet;
use App\Models\Category;
use App\Models\CustomerAddress;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Checkout\CheckoutSummaryService;
use App\Services\Ecommerce\InvoiceNumberService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InvoiceSettingsAndGstTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearSettingCache();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::findOrCreate('view orders', 'admin');
        Permission::findOrCreate('manage orders', 'admin');
        Permission::findOrCreate('view administration', 'admin');
        Permission::findOrCreate('manage administration', 'admin');

        $role = Role::findOrCreate('Invoice Manager', 'admin');
        $role->givePermissionTo(['view orders', 'manage orders', 'view administration', 'manage administration']);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->admin->assignRole($role);
    }

    protected function tearDown(): void
    {
        $this->clearSettingCache();
        parent::tearDown();
    }

    private function clearSettingCache(): void
    {
        $prop = new ReflectionProperty(Setting::class, 'cachedValues');
        $prop->setAccessible(true);
        $prop->setValue(null, []);
    }

    public function test_invoice_numbers_are_always_capped_to_max_15_characters(): void
    {
        $service = new InvoiceNumberService;

        $defaultInv = $service->generateNextInvoiceNumber();
        $this->assertLessThanOrEqual(15, strlen($defaultInv));

        // High sequence number still stays <= 15 characters
        Setting::set('invoice_next_number', 123456, 'general');
        $highSeqInv = $service->generateNextInvoiceNumber();
        $this->assertLessThanOrEqual(15, strlen($highSeqInv));

        // Custom long prefix still stays <= 15 characters
        Setting::set('invoice_prefix', 'NUTRI-FY26-', 'general');
        Setting::set('invoice_next_number', 42, 'general');
        $customInv = $service->generateNextInvoiceNumber();
        $this->assertLessThanOrEqual(15, strlen($customInv));
        $this->assertStringStartsWith('NUTRI-FY26-', $customInv);

        // Long fallback order numbers clamp cleanly to <= 15 characters
        $fallback = InvoiceNumberService::formatForDisplay(null, 'ORD2026120299998888');
        $this->assertSame(15, strlen($fallback));
        $this->assertStringStartsWith('INV-', $fallback);

        // Diet subscription invoice number is <= 15 characters
        $dietNo = InvoiceNumberService::formatDietSubscriptionNumber(999999999);
        $this->assertLessThanOrEqual(15, strlen($dietNo));
    }

    public function test_checkout_saves_customer_gstin_and_rejects_invalid_format(): void
    {
        Setting::set('cod_enabled', '1');
        Setting::set('cod_otp_enabled', '0');

        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 500,
            'shipping_price' => 0,
            'is_active' => true,
        ]);
        Inventory::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => null,
            'track_stock' => true,
            'stock_qty' => 20,
            'reserved_qty' => 0,
        ]);
        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'full_name' => 'Ritik Patel',
            'phone' => '9876543210',
            'address_line_1' => '12 MG Road',
            'city' => 'Ahmedabad',
            'state' => 'Gujarat',
            'postal_code' => '380001',
            'country' => 'India',
            'is_default_shipping' => true,
        ]);

        $this->actingAs($user)
            ->postJson(route('user.cart.store'), ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk();

        $this->actingAs($user)
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('id="customerGstinInput"', false)
            ->assertSee('name="customer_gstin"', false);

        $summary = app(CheckoutSummaryService::class)->forUser($user, ['payment_method' => 'cod']);

        // Invalid GSTIN is rejected
        $this->actingAs($user)
            ->postJson(route('user.checkout.place-order'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
                'customer_gstin' => 'INVALIDGST',
                'checkout_token' => $summary['checkout_token'],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('customer_gstin');

        // Valid GSTIN is normalized to uppercase, stored, and invoice number <= 15 chars
        $this->actingAs($user)
            ->postJson(route('user.checkout.place-order'), [
                'address_id' => $address->id,
                'payment_method' => 'cod',
                'customer_gstin' => '24abcde1234f1z5',
                'checkout_token' => $summary['checkout_token'],
            ])
            ->assertOk();

        $order = Order::query()->firstOrFail();
        $this->assertSame('24ABCDE1234F1Z5', $order->customer_gstin);
        $this->assertLessThanOrEqual(15, strlen((string) $order->invoice_number));
    }

    public function test_admin_can_configure_company_gst_and_invoice_number_in_settings_and_administration(): void
    {
        // Sidebar shows Invoice & Company link under Administration without duplicating Contact or General SEO fields
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.settings.invoice'))
            ->assertOk()
            ->assertSee('Company &amp; Invoice Settings', false)
            ->assertSee('name="company_name"', false)
            ->assertSee('name="store_state"', false)
            ->assertSee('name="gst_number"', false)
            ->assertSee('name="invoice_prefix"', false)
            ->assertSee('name="invoice_next_number"', false)
            ->assertDontSee('name="company_phone"', false)
            ->assertDontSee('name="company_email"', false)
            ->assertDontSee('name="company_address"', false)
            ->assertDontSee('name="website_url"', false)
            ->assertSee(route('admin.ecommerce.settings.invoice'));

        // General Settings must NOT duplicate GST, invoice numbering, company, or contact fields
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.settings.general'))
            ->assertOk()
            ->assertSee('name="site_name"', false)
            ->assertSee('name="website_url"', false)
            ->assertDontSee('name="gst_number"', false)
            ->assertDontSee('name="invoice_prefix"', false)
            ->assertDontSee('name="invoice_next_number"', false)
            ->assertDontSee('name="company_name"', false)
            ->assertDontSee('name="store_state"', false)
            ->assertDontSee('name="contact_phone"', false)
            ->assertDontSee('name="contact_email"', false)
            ->assertDontSee('name="address"', false);

        // Save Company & Invoice settings via Administration
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.ecommerce.settings.invoice.update'), [
                'company_name' => 'NutriBuddy Healthcare Pvt. Ltd.',
                'store_state' => 'Gujarat',
                'gst_number' => '24aabcn1234a1z9',
                'pan_number' => 'aabcn1234a',
                'cin_number' => 'u74999gj2021ptc000111',
                'invoice_prefix' => 'NB26/',
                'invoice_next_number' => 501,
            ])
            ->assertSessionHas('success');

        $this->assertSame('NutriBuddy Healthcare Pvt. Ltd.', Setting::get('company_name'));
        $this->assertSame('24AABCN1234A1Z9', Setting::get('gst_number'));
        $this->assertSame('NB26/', Setting::get('invoice_prefix'));
        $this->assertSame('501', (string) Setting::get('invoice_next_number'));

        $generated = (new InvoiceNumberService)->generateNextInvoiceNumber();
        $this->assertSame('NB26/0501', $generated);
        $this->assertLessThanOrEqual(15, strlen($generated));
    }

    public function test_both_website_and_customer_gstin_and_svg_icons_render_on_invoices_and_pdf(): void
    {
        Setting::set('company_name', 'NutriBuddy Healthcare Pvt. Ltd.', 'general');
        Setting::set('company_address', '101 Wellness Square, Ahmedabad, Gujarat', 'general');
        Setting::set('company_phone', '+91 9988776655', 'general');
        Setting::set('company_email', 'accounts@nutribuddy.in', 'general');
        Setting::set('gst_number', '24AABCN1234A1Z9', 'general');
        Setting::set('store_state', 'Gujarat', 'general');

        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create([
            'order_number' => 'ORD2026120299990001',
            'invoice_number' => 'NB/2026-27/0009',
            'customer_name' => 'Aarav Mehta',
            'customer_gstin' => '27ABCDE1234F1Z5',
            'shipping_state' => 'Maharashtra',
            'status' => 'processing',
        ]);
        OrderItem::factory()->create([
            'order_id' => $order->id,
            'sku' => 'SKU-GROWTH-01',
            'product_name' => 'Growth Mix',
            'quantity' => 1,
            'unit_price' => 500,
            'line_total' => 590,
            'tax_percent' => 18,
            'tax_amount' => 90,
        ]);

        // Admin invoice page shows both GST numbers, <=15 char invoice no, inline SVGs, and no raw phone/mail/globe emojis
        $adminShow = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.invoices.show', $order))
            ->assertOk()
            ->assertSee('NB/2026-27/0009')
            ->assertDontSee('#INV-ORD2026120299990001')
            ->assertSee('GSTIN: 24AABCN1234A1Z9')
            ->assertSee('Customer GSTIN:')
            ->assertSee('27ABCDE1234F1Z5')
            ->assertSee('Download PDF')
            ->assertSee('<svg', false);
        $this->assertStringNotContainsString('📞', $adminShow->getContent());
        $this->assertStringNotContainsString('✉️', $adminShow->getContent());
        $this->assertStringNotContainsString('🌐', $adminShow->getContent());

        // User invoice page shows both GST numbers and SVGs
        $userShow = $this->actingAs($user)
            ->get(route('user.orders.invoice-page', $order))
            ->assertOk()
            ->assertSee('NB/2026-27/0009')
            ->assertSee('GSTIN: 24AABCN1234A1Z9')
            ->assertSee('27ABCDE1234F1Z5')
            ->assertSee('<svg', false);
        $this->assertStringNotContainsString('📞 +91 9988776655', $userShow->getContent());

        // PDF view renders base64 SVG icons instead of broken emojis and shows both GSTINs
        $pdfHtml = view('pdf.invoices.order', [
            'order' => $order->fresh(['items.product', 'items.productVariant', 'payments']),
            'invoiceNumber' => $order->display_invoice_number,
        ])->render();
        $this->assertStringContainsString('data:image/svg+xml;base64,', $pdfHtml);
        $this->assertStringNotContainsString('📞', $pdfHtml);
        $this->assertStringNotContainsString('✉️', $pdfHtml);
        $this->assertStringNotContainsString('🌐', $pdfHtml);
        $this->assertStringContainsString('GSTIN: 24AABCN1234A1Z9', $pdfHtml);
        $this->assertStringContainsString('27ABCDE1234F1Z5', $pdfHtml);

        // Actual PDF download endpoint returns valid PDF binary
        $pdfDownload = $this->actingAs($user)
            ->get(route('user.orders.invoice-download', $order))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfDownload->getContent());

        // Excel register sheet includes Customer GSTIN
        $sheet = new InvoicesRegisterSheet(collect([$order->fresh(['items.product', 'items.productVariant'])]));
        $rows = $sheet->array();
        $this->assertSame('NB/2026-27/0009', $rows[1][0]);
        $this->assertSame('27ABCDE1234F1Z5', $rows[1][15]);
    }
}
