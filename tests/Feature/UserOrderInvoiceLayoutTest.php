<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserOrderInvoiceLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_content_stays_inside_its_themed_user_panel_container(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create(['status' => 'processing']);

        $response = $this->actingAs($user)->get(route('user.orders.invoice-page', $order));

        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '/<div class="ud-panel-content panel-order panel-order-invoice">\s*<section class="user-panel-page-hero">.*?<div class="page">\s*<div class="inv-wrap/s',
            $response->getContent(),
        );
    }

    public function test_invoice_shows_configured_seller_details_and_the_real_fallback_logo(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create([
            'order_number' => 123456,
            'status' => 'processing',
            'payment_status' => 'pending',
        ]);

        Setting::set('company_name', 'NutriBuddy Demo Company');
        Setting::set('gst_number', '24AAAAA0000A1Z5');
        Setting::set('pan_number', 'AAAAA0000A');
        Setting::set('cin_number', 'U74999GJ2020PTC123456');

        $response = $this->actingAs($user)->get(route('user.orders.invoice-page', $order));

        $response->assertOk()
            ->assertSee('src="' . asset('img/logo.png') . '"', false)
            ->assertSee('NutriBuddy Demo Company')
            ->assertSee('PROFORMA INVOICE')
            ->assertSee('Not issued yet')
            ->assertSee('GSTIN: 24AAAAA0000A1Z5')
            ->assertSee('PAN: AAAAA0000A')
            ->assertSee('CIN: U74999GJ2020PTC123456');
    }

    public function test_invoice_shows_saved_round_off_adjustment(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create([
            'status' => 'processing',
            'grand_total' => 606,
            'pricing_snapshot' => ['round_off' => 0.3],
        ]);

        $response = $this->actingAs($user)->get(route('user.orders.invoice-page', $order));

        $response->assertOk()
            ->assertSee('Round-off')
            ->assertSee('+')
            ->assertSee('0.30');
    }

    public function test_print_invoice_renders_printable_html_instead_of_downloading_pdf(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $order = Order::factory()->for($owner)->create(['status' => 'processing']);

        $response = $this->actingAs($owner)
            ->get(route('user.orders.invoice-download', $order) . '?print=1');

        $response->assertOk();
        $this->assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        $this->assertStringNotContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $response->assertSee('window.print()', false);

        $this->actingAs($other)
            ->get(route('user.orders.invoice-download', $order) . '?print=1')
            ->assertForbidden();
    }

    public function test_user_invoices_page_paginates_ten_rows_per_page(): void
    {
        $user = User::factory()->create();
        Order::factory()->count(12)->for($user)->create(['status' => 'processing', 'payment_status' => 'paid']);

        $this->actingAs($user)
            ->get(route('user.invoices.index'))
            ->assertOk()
            ->assertSee('Showing 1 to 10 of 12 invoices');

        $this->actingAs($user)
            ->get(route('user.invoices.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Showing 11 to 12 of 12 invoices');
    }
}
