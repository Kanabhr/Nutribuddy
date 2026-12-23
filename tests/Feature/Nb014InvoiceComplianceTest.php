<?php

namespace Tests\Feature;

use App\Exports\Invoices\InvoicesRegisterSheet;
use App\Models\CreditNote;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ecommerce\InvoiceCompanyProfile;
use App\Services\Ecommerce\InvoiceNumberService;
use App\Services\Ecommerce\OrderWorkflowService;
use App\Services\Payments\RefundProcessingService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** NB-014: PAN, continuous invoice numbers, credit notes, and invoice status after a refund. */
class Nb014InvoiceComplianceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Queue::fake();

        $role = Role::create(['name' => 'Billing Admin', 'guard_name' => 'admin']);
        foreach (['manage orders', 'manage administration'] as $permission) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'admin']));
        }
        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true])->assignRole($role);
        Setting::set('store_state', 'Gujarat');
    }

    private function order(array $attributes = []): Order
    {
        $order = Order::factory()->create(array_merge([
            'user_id' => User::factory()->create(['role' => 'customer'])->id,
            'status' => 'pending',
            'payment_status' => 'pending',
            'payment_method' => 'cod',
            'shipping_state' => 'Gujarat',
            'billing_state' => null,
            'subtotal' => 1000,
            'tax_total' => 100,
            'cgst_total' => 50,
            'sgst_total' => 50,
            'shipping_total' => 0,
            'grand_total' => 1100,
        ], $attributes));
        // 2 x 250 at 5% and 1 x 500 at 15%.
        foreach ([[2, 250, 5, 25], [1, 500, 15, 75]] as [$qty, $price, $rate, $tax]) {
            OrderItem::factory()->create([
                'order_id' => $order->id, 'product_name' => 'Gummies', 'sku' => 'SKU-'.$rate, 'quantity' => $qty, 'unit_price' => $price, 'tax_percent' => $rate,
                'tax_amount' => $tax, 'line_total' => $qty * $price, 'item_snapshot' => ['hsn_code' => '210690'],
            ]);
        }

        return $order;
    }

    private function deliveredCodOrder(): Order
    {
        $order = $this->order(['status' => 'delivered', 'payment_status' => 'paid']);
        Payment::create(['order_id' => $order->id, 'provider' => 'cod', 'transaction_type' => 'capture', 'status' => 'paid', 'currency' => 'INR', 'amount' => 1100]);

        return $order->fresh();
    }

    private function returnFor(Order $order, float $amount, array $quantities, array $attributes = []): OrderReturn
    {
        $return = OrderReturn::create(array_merge([
            'order_id' => $order->id, 'return_number' => 'RET-'.$order->id.'-'.uniqid(), 'reason' => 'Others',
            'status' => 'product_received', 'refund_amount' => $amount,
            'refund_payout_snapshot' => ['method' => 'upi', 'upi_id' => 'rohit@upi'],
        ], $attributes));
        foreach ($order->items()->orderBy('id')->get()->values() as $i => $item) {
            if (($quantities[$i] ?? 0) > 0) {
                $return->items()->create(['order_item_id' => $item->id, 'product_name' => $item->product_name, 'sku' => $item->sku, 'quantity' => $quantities[$i], 'unit_price' => $item->unit_price, 'line_total' => $item->line_total]);
            }
        }

        return $return;
    }

    public function test_unpaid_and_cancelled_orders_do_not_use_numbers_so_the_series_has_no_gaps(): void
    {
        $prefix = 'NB/'.(new InvoiceNumberService)->getFinancialYear().'/';
        $first = $this->order(['payment_method' => 'cashfree']);
        $abandoned = $this->order(['payment_method' => 'cashfree']);
        $cod = $this->order();
        $cancelledCod = $this->order();

        $this->assertSame(0, Order::whereNotNull('invoice_number')->count());

        $first->update(['payment_status' => 'paid', 'status' => 'confirmed']);
        $abandoned->update(['payment_status' => 'failed', 'status' => 'cancelled']);
        $cancelledCod->update(['status' => 'confirmed']);
        $cancelledCod->update(['status' => 'cancelled']);
        $cod->update(['status' => 'packed']);
        $this->assertNull($cod->fresh()->invoice_number);
        $cod->update(['status' => 'shipped']);
        $paidAtOnce = $this->order(['payment_method' => 'cashfree', 'payment_status' => 'paid', 'status' => 'confirmed']);

        $this->assertSame($prefix.'0001', $first->fresh()->invoice_number);
        $this->assertSame($prefix.'0002', $cod->fresh()->invoice_number);
        $this->assertSame($prefix.'0003', $paidAtOnce->invoice_number);
        $this->assertNull($abandoned->fresh()->invoice_number);
        $this->assertNull($cancelledCod->fresh()->invoice_number);
        $this->assertNotNull($cod->fresh()->invoice_issued_at);
    }

    public function test_number_never_changes_later_and_a_rolled_back_sale_gives_its_number_back(): void
    {
        $order = $this->order();
        $order->update(['status' => 'shipped']);
        $number = $order->fresh()->invoice_number;
        $order->update(['status' => 'delivered', 'payment_status' => 'paid']);
        $this->assertSame($number, $order->fresh()->invoice_number);

        try {
            DB::transaction(function (): void {
                $this->order(['payment_status' => 'paid']);
                throw new \RuntimeException('stock conflict');
            });
        } catch (\RuntimeException) {
        }

        $next = $this->order(['payment_status' => 'paid']);
        $this->assertSame((int) substr($number, -4) + 1, (int) substr($next->invoice_number, -4));
    }

    public function test_series_continues_after_existing_invoices_and_respects_the_admin_setting(): void
    {
        $prefix = 'NB/'.(new InvoiceNumberService)->getFinancialYear().'/';
        $this->order(['invoice_number' => $prefix.'0022', 'payment_status' => 'paid']);
        $this->assertSame($prefix.'0023', $this->order(['payment_status' => 'paid'])->invoice_number);

        Setting::set('invoice_next_number', '100');
        $this->assertSame($prefix.'0100', $this->order(['payment_status' => 'paid'])->invoice_number);
        $this->assertSame($prefix.'0101', $this->order(['payment_status' => 'paid'])->invoice_number);
    }

    public function test_invoices_print_the_pan_inside_the_gstin_and_settings_reject_a_mismatch(): void
    {
        Setting::set('gst_number', '24AAYFT6361M1Z5');
        Setting::set('pan_number', 'AAFT6361M1');
        $this->assertSame('AAYFT6361M', InvoiceCompanyProfile::resolve()['companyPan']);

        $save = fn (string $pan, string $gstin = '24AAYFT6361M1Z5') => $this->actingAs($this->admin, 'admin')
            ->post(route('admin.ecommerce.settings.invoice.update'), ['company_name' => 'NB', 'store_state' => 'Gujarat', 'gst_number' => $gstin, 'pan_number' => $pan]);

        $save('AAFT6361M1')->assertSessionHasErrors('pan_number');
        $save('AAAAA0000A')->assertSessionHasErrors('pan_number');
        $save('AAYFT6361M', '24AAYFT6361M')->assertSessionHasErrors('gst_number');
        $save('aayft6361m')->assertSessionHasNoErrors();
        $this->assertSame('AAYFT6361M', Setting::get('pan_number'));
    }

    public function test_cod_refund_with_utr_marks_the_order_refunded_and_issues_one_credit_note(): void
    {
        $order = $this->deliveredCodOrder();
        $return = $this->returnFor($order, 1100, [2, 1]);

        $put = fn (string $status) => $this->actingAs($this->admin, 'admin')->put(route('admin.ecommerce.order-returns.update', $return), [
            'status' => $status, 'refund_amount' => 1100, 'refund_arn' => 'UTR123456789',
        ])->assertSessionHasNoErrors();

        $put('refund_processed');
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame('REFUNDED', $order->fresh()->invoice_status_label);

        $put('completed');
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame(1, Payment::where('order_id', $order->id)->where('transaction_type', 'refund')->count());

        $note = CreditNote::sole();
        $this->assertStringStartsWith('CN/', $note->credit_note_number);
        $this->assertSame($order->invoice_number, $note->invoice_number);
        $this->assertSame(['1100.00', '1000.00', '50.00', '50.00', '0.00'], [$note->amount, $note->taxable_value, $note->cgst, $note->sgst, $note->igst]);

        $this->get(route('admin.ecommerce.invoices.index'))->assertOk()->assertSee('REFUNDED')->assertSee($note->credit_note_number);
        $this->get(route('admin.ecommerce.invoices.show', $order))->assertOk()->assertSee($note->credit_note_number);
        $pdf = $this->get(route('admin.ecommerce.credit-notes.download', $note))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_partial_return_credits_only_the_returned_item_at_its_own_rate(): void
    {
        $order = $this->deliveredCodOrder();
        $return = $this->returnFor($order, 262.50, [1, 0]);

        $this->actingAs($this->admin, 'admin')->put(route('admin.ecommerce.order-returns.update', $return), [
            'status' => 'completed', 'refund_amount' => 262.50, 'refund_arn' => 'UTR987654',
        ])->assertSessionHasNoErrors();

        $this->assertSame('PARTIALLY REFUNDED', $order->fresh()->invoice_status_label);
        $note = CreditNote::sole();
        $this->assertSame(['262.50', '250.00', '6.25', '6.25'], [$note->amount, $note->taxable_value, $note->cgst, $note->sgst]);
        $this->assertCount(1, $note->tax_lines);
        $this->assertEquals(5, $note->tax_lines[0]['rate']);
    }

    public function test_gateway_refund_of_a_cancelled_paid_order_gets_an_igst_credit_note_once(): void
    {
        $order = $this->order(['payment_method' => 'cashfree', 'payment_status' => 'paid', 'status' => 'confirmed', 'shipping_state' => 'Maharashtra', 'cgst_total' => 0, 'sgst_total' => 0, 'igst_total' => 100]);
        $order->update(['status' => 'cancelled']);
        $this->assertSame('REFUND PENDING', $order->fresh()->invoice_status_label);

        $refund = Payment::create(['order_id' => $order->id, 'provider' => 'cashfree', 'transaction_type' => 'refund', 'status' => 'processing', 'currency' => 'INR', 'amount' => 1100]);
        $this->assertSame(0, CreditNote::count());

        app(RefundProcessingService::class)->markRefundCompleted($refund, 'webhook', 'Cashfree');
        app(RefundProcessingService::class)->markRefundCompleted($refund, 'webhook', 'Cashfree');
        $refund->fresh()->touch();

        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame('100.00', CreditNote::sole()->igst);
    }

    public function test_shipping_part_of_a_refund_is_split_out_and_totals_always_match(): void
    {
        $order = $this->order(['payment_method' => 'cashfree', 'payment_status' => 'paid', 'status' => 'confirmed', 'shipping_total' => 59, 'tax_total' => 109, 'cgst_total' => 54.5, 'sgst_total' => 54.5, 'grand_total' => 1159]);
        Payment::create(['order_id' => $order->id, 'provider' => 'cashfree', 'transaction_type' => 'refund', 'status' => 'refunded', 'currency' => 'INR', 'amount' => 1159]);

        $note = CreditNote::sole();
        $this->assertSame('109.00', number_format($note->cgst + $note->sgst, 2));
        $this->assertSame('1159.00', number_format($note->taxable_value + $note->cgst + $note->sgst, 2, '.', ''));
        $this->assertEqualsWithDelta(1159, collect($note->tax_lines)->sum(fn ($l) => $l['taxable'] + $l['tax']), 0.02);
        $this->assertEquals(18, $note->tax_lines[2]['rate']);
    }

    public function test_order_form_cannot_put_a_refunded_order_back_to_paid(): void
    {
        $order = $this->order(['status' => 'returned', 'payment_status' => 'refunded', 'invoice_number' => 'NB-X-1']);

        app(OrderWorkflowService::class)->updateStatusByAdmin($order, ['status' => 'returned', 'payment_status' => 'paid'], $this->admin->id);

        $this->assertSame('refunded', $order->fresh()->payment_status);
    }

    public function test_unissued_invoice_is_a_proforma_and_customers_only_see_their_own_documents(): void
    {
        $order = $this->order();
        $customer = $order->user;
        $this->actingAs($customer)->get(route('user.invoices.index'))->assertOk()->assertDontSee($order->order_number);
        $this->actingAs($customer)->get(route('user.orders.invoice-page', $order))->assertOk()->assertSee('PROFORMA INVOICE')->assertDontSee('TAX INVOICE');

        $order->update(['status' => 'shipped']);
        Payment::create(['order_id' => $order->id, 'provider' => 'cod', 'transaction_type' => 'refund', 'status' => 'refunded', 'currency' => 'INR', 'amount' => 100]);
        $note = CreditNote::sole();
        $this->actingAs($customer)->get(route('user.invoices.index'))->assertOk()->assertSee($order->fresh()->invoice_number)->assertSee($note->credit_note_number);
        $this->actingAs($customer)->get(route('user.credit-notes.download', $note))->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get(route('user.credit-notes.download', $note))->assertForbidden();
    }

    public function test_old_cancelled_numbers_are_listed_at_zero_value_instead_of_hidden(): void
    {
        $order = $this->order(['invoice_number' => 'NB/2026-27/0003', 'status' => 'cancelled', 'payment_status' => 'failed']);

        $this->actingAs($this->admin, 'admin')->get(route('admin.ecommerce.invoices.index'))->assertOk()->assertSee('NB/2026-27/0003')->assertSee('CANCELLED');
        $row = (new InvoicesRegisterSheet(collect([$order->load('items')])))->array()[1];
        $this->assertCount(17, $row);
        $this->assertSame(['NB/2026-27/0003', '0.00', '0.00'], [$row[0], $row[2], $row[9]]);
        $this->get(route('admin.ecommerce.invoices.export', ['from_date' => now()->subMonth()->toDateString()]))->assertOk()->assertDownload();
    }

    public function test_audit_reports_first_and_only_fixes_old_records_when_asked(): void
    {
        $order = $this->order(['invoice_number' => 'NB/2026-27/0005', 'status' => 'returned', 'payment_status' => 'paid']);
        $this->order(['invoice_number' => 'NB/2026-27/0007', 'payment_status' => 'paid', 'status' => 'delivered']);
        $this->returnFor($order, 1100, [2, 1], ['status' => 'completed']);
        Queue::fake();

        $this->artisan('invoices:audit')->expectsOutputToContain('1 missing (6)')->expectsOutputToContain('Nothing was changed')->assertSuccessful();
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame(0, CreditNote::count());

        $this->artisan('invoices:audit', ['--fix' => true])->assertSuccessful();
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame(1, CreditNote::count());
        Queue::assertNothingPushed();

        $this->artisan('invoices:audit', ['--fix' => true])->expectsOutputToContain('are correct')->assertSuccessful();
        $this->assertSame(1, CreditNote::count());
    }

    public function test_pdf_logo_is_a_small_copy_so_downloads_do_not_run_out_of_memory(): void
    {
        $uri = InvoiceCompanyProfile::logoBase64();
        $size = getimagesizefromstring(base64_decode(substr((string) $uri, strpos((string) $uri, ',') + 1)));

        $this->assertNotFalse($size);
        $this->assertLessThanOrEqual(660, $size[0]);
        $this->assertLessThanOrEqual(330, $size[1]);
    }
}
