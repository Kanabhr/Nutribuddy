<?php

namespace Tests\Feature;

use App\Events\OrderPaid;
use App\Jobs\ProcessGatewayRefundJob;
use App\Mail\ReturnStatusUpdatedMail;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnHistory;
use App\Models\OrderReturnItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\RefundApiLog;
use App\Models\User;
use App\Services\Loyalty\CoinLedgerService;
use App\Services\Payments\RefundProcessingService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RefundProcessingAndApiLogsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);

        config([
            'services.cashfree.app_id' => 'test-app-id',
            'services.cashfree.secret_key' => 'test-secret-key',
            'services.cashfree.env' => 'sandbox',
            'services.cashfree.api_version' => '2026-01-01',
            'services.razorpay.key_id' => 'rzp_test_key',
            'services.razorpay.key_secret' => 'rzp_test_secret',
            'services.razorpay.webhook_secret' => 'rzp_webhook_secret',
            'services.aisensy.enabled' => false,
        ]);
    }

    private function createOrderAdmin(): User
    {
        $viewPerm = Permission::firstOrCreate(['name' => 'view orders', 'guard_name' => 'admin']);
        $managePerm = Permission::firstOrCreate(['name' => 'manage orders', 'guard_name' => 'admin']);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'name' => 'Finance Admin']);
        $admin->givePermissionTo([$viewPerm, $managePerm]);

        return $admin;
    }

    public function test_return_refund_includes_full_received_amount_without_gst_or_shipping_deduction(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        // Net taxable 847.46 + GST 152.54 + Shipping 50.00 = Rs 1050.00 received via Razorpay
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'delivered',
            'fulfillment_status' => 'fulfilled',
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'subtotal' => 847.46,
            'tax_total' => 152.54,
            'gst_total' => 152.54,
            'shipping_total' => 50.00,
            'grand_total' => 1050.00,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'provider' => 'razorpay',
            'transaction_type' => 'capture',
            'status' => 'success',
            'amount' => 1050.00,
            'gateway_order_id' => 'order_rzp_1050',
            'gateway_payment_id' => 'pay_rzp_1050',
        ]);

        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_name' => 'Immunity Pack',
            'sku' => 'IMM-2PK',
            'quantity' => 2,
            'unit_price' => 423.73,
            'tax_percent' => 18,
            'tax_amount' => 152.54,
            'gst_amount' => 152.54,
            'line_total' => 847.46, // Ex-GST net taxable
        ]);

        $this->actingAs($customer);

        // Partial return of 1 of 2 items -> 50% of Rs 1050.00 = Rs 525.00 (no GST deducted).
        $this->postJson(route('user.orders.returns.store', $order), [
            'reason' => 'Damaged outer box',
            'items' => [['order_item_id' => $item->id, 'quantity' => 1]],
        ])->assertCreated();

        $firstReturn = OrderReturn::query()->firstOrFail();
        $this->assertEquals(525.00, (float) $firstReturn->refund_amount);

        // Return remaining 1 item -> exact remaining received amount = Rs 525.00 (total = Rs 1050.00).
        $this->postJson(route('user.orders.returns.store', $order), [
            'reason' => 'Second pack also damaged',
            'items' => [['order_item_id' => $item->id, 'quantity' => 1]],
        ])->assertCreated();

        $secondReturn = OrderReturn::query()->latest('id')->firstOrFail();
        $this->assertEquals(525.00, (float) $secondReturn->refund_amount);
        $this->assertEquals(1050.00, (float) OrderReturn::query()->sum('refund_amount'));

        // Timeline logged initial customer submission cleanly.
        $this->assertDatabaseHas('order_return_histories', [
            'order_return_id' => $firstReturn->id,
            'to_status' => 'pending',
            'event_type' => 'requested',
            'actor_type' => 'customer',
            'actor_id' => $customer->id,
        ]);
    }

    public function test_admin_return_statuses_labels_and_timeline_remarks_track_actors(): void
    {
        Mail::fake();
        Queue::fake([ProcessGatewayRefundJob::class]);

        $admin = $this->createOrderAdmin();
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Riya Customer']);
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'delivered',
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'grand_total' => 500.00,
        ]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_name' => 'Test Pack',
            'sku' => 'TP-01',
            'quantity' => 1,
            'unit_price' => 423.73,
            'tax_amount' => 76.27,
            'line_total' => 423.73,
        ]);

        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-TL-001',
            'refund_payout_snapshot' => ['method' => 'upi', 'upi_id' => 'riya@okaxis'],
            'status' => 'pending',
            'reason' => 'Wrong flavor',
            'refund_amount' => 500.00,
        ]);
        OrderReturnItem::create([
            'order_return_id' => $orderReturn->id,
            'order_item_id' => $item->id,
            'product_name' => 'Test Pack',
            'sku' => 'TP-01',
            'quantity' => 1,
            'unit_price' => 423.73,
            'line_total' => 500.00,
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.index'))
            ->assertOk()
            ->assertSee('Refund Processed')
            ->assertSee('Refund Completed')
            ->assertDontSee('Refund Processed (Completed)');

        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
                'status' => 'approved',
                'refund_amount' => 500.00,
                'admin_note' => 'Approved by supervisor after photo review',
            ])
            ->assertRedirect(route('admin.ecommerce.order-returns.index'));

        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
                'status' => 'refund_processed',
                'refund_amount' => 500.00,
                'admin_note' => 'COD payout queued to customer UPI',
                'refund_arn' => 'UTR412345678901',
            ])
            ->assertRedirect(route('admin.ecommerce.order-returns.index'));

        $this->assertSame('refund_processed', $orderReturn->fresh()->status);
        $this->assertSame('manual_cod', $orderReturn->fresh()->gateway_refund_status);
        Queue::assertNothingPushed();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.show', $orderReturn))
            ->assertOk()
            ->assertSee('Finance Admin')
            ->assertSee('Approved by supervisor after photo review')
            ->assertSee('COD payout queued to customer UPI')
            ->assertSee('Refund Processed');

        $this->assertSame(3, OrderReturnHistory::query()->where('order_return_id', $orderReturn->id)->count());
    }

    public function test_return_refund_reverses_unlocked_earned_coins_redeemed_coins_and_coupon_benefits(): void
    {
        Mail::fake();
        Queue::fake([ProcessGatewayRefundJob::class]);

        $admin = $this->createOrderAdmin();
        $customer = User::factory()->create(['role' => 'customer', 'coins_balance' => 100]);

        $coupon = Coupon::create([
            'code' => 'BENEFIT20',
            'discount_type' => 'fixed',
            'discount_value' => 100,
            'used_count' => 1,
            'is_active' => true,
        ]);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'coupon_id' => $coupon->id,
            'coupon_code' => $coupon->code,
            'status' => 'delivered',
            'fulfillment_status' => 'fulfilled',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'subtotal' => 847.46,
            'tax_total' => 152.54,
            'discount_total' => 100.00,
            'coins_redeemed' => 40,
            'coin_discount' => 4.00,
            'grand_total' => 1000.00,
            'pricing_snapshot' => ['coins_earned' => 50],
        ]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_name' => 'Gummies',
            'sku' => 'G-1',
            'quantity' => 1,
            'unit_price' => 847.46,
            'tax_amount' => 152.54,
            'line_total' => 847.46,
        ]);
        CouponUsage::create([
            'coupon_id' => $coupon->id,
            'user_id' => $customer->id,
            'order_id' => $order->id,
        ]);

        // Earned 50 coins already UNLOCKED into customer wallet before return (balance: 100 + 50 = 150)
        event(new OrderPaid($order));
        OrderStatusHistory::create(['order_id' => $order->id, 'from_status' => 'shipped', 'to_status' => 'delivered']);
        OrderStatusHistory::query()->where('order_id', $order->id)->update(['created_at' => now()->subDays(10)]);
        app(CoinLedgerService::class)->unlockDueCoins(now());
        $this->assertSame(150, (int) $customer->fresh()->coins_balance);

        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-COIN-99',
            'status' => 'pending',
            'reason' => 'Defect',
            'refund_amount' => 1000.00,
        ]);
        OrderReturnItem::create([
            'order_return_id' => $orderReturn->id,
            'order_item_id' => $item->id,
            'product_name' => 'Gummies',
            'sku' => 'G-1',
            'quantity' => 1,
            'unit_price' => 847.46,
            'line_total' => 1000.00,
        ]);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
                'status' => 'refund_processed',
                'refund_amount' => 1000.00,
                'admin_note' => 'Full refund & clawback',
            ])
            ->assertRedirect(route('admin.ecommerce.order-returns.index'));

        // Balance starts at 150, claws back 50 earned -> 100, refunds 40 redeemed -> 140!
        $this->assertSame(140, (int) $customer->fresh()->coins_balance);
        $this->assertDatabaseHas('coin_transactions', [
            'order_id' => $order->id,
            'type' => 'spent',
            'reason' => 'return_clawback',
            'amount' => 50,
        ]);
        $this->assertDatabaseHas('coin_transactions', [
            'order_id' => $order->id,
            'type' => 'refunded',
            'amount' => 40,
        ]);

        // Coupon usage released on full return.
        $this->assertSame(0, (int) $coupon->fresh()->used_count);
        $this->assertDatabaseMissing('coupon_usages', ['order_id' => $order->id]);
    }

    public function test_marking_cashfree_return_refund_processed_runs_async_api_logs_and_webhook_completes_it(): void
    {
        Mail::fake();
        Queue::fake([ProcessGatewayRefundJob::class]);

        $admin = $this->createOrderAdmin();
        $customer = User::factory()->create(['role' => 'customer', 'email' => 'cf@example.com']);
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'customer_email' => 'cf@example.com',
            'order_number' => 'CHK-CF-500',
            'status' => 'delivered',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'grand_total' => 799.00,
        ]);
        Payment::create([
            'order_id' => $order->id,
            'provider' => 'cashfree',
            'transaction_type' => 'capture',
            'status' => 'success',
            'amount' => 799.00,
            'gateway_order_id' => 'CHK-CF-500',
            'gateway_payment_id' => '99887766',
        ]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_name' => 'Omega Pack',
            'sku' => 'OMG-1',
            'quantity' => 1,
            'unit_price' => 677.12,
            'tax_amount' => 121.88,
            'line_total' => 677.12,
        ]);
        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-CF-500',
            'status' => 'product_received',
            'reason' => 'Seal broken',
            'refund_amount' => 799.00,
        ]);
        OrderReturnItem::create([
            'order_return_id' => $orderReturn->id,
            'order_item_id' => $item->id,
            'product_name' => 'Omega Pack',
            'sku' => 'OMG-1',
            'quantity' => 1,
            'unit_price' => 677.12,
            'line_total' => 799.00,
        ]);

        // Step 1: Mark Refund Processed -> dispatches async job immediately
        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
                'status' => 'refund_processed',
                'refund_amount' => 799.00,
                'admin_note' => 'Verified item, issuing Cashfree refund',
            ])
            ->assertRedirect(route('admin.ecommerce.order-returns.index'));

        Queue::assertPushed(ProcessGatewayRefundJob::class, 1);
        $refundPayment = Payment::query()->where('order_return_id', $orderReturn->id)->where('transaction_type', 'refund')->firstOrFail();

        // Step 2: Run queued job against mocked 2026 Cashfree Refund API
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/CHK-CF-500/refunds' => Http::response([
                'cf_refund_id' => 88112233,
                'refund_id' => $refundPayment->merchant_refund_id,
                'order_id' => 'CHK-CF-500',
                'refund_amount' => 799.00,
                'refund_currency' => 'INR',
                'refund_status' => 'PENDING',
            ], 200),
        ]);

        app(RefundProcessingService::class)->executeGatewayRefund($refundPayment->id, $admin->id);

        Http::assertSent(fn ($req) => $req->url() === 'https://sandbox.cashfree.com/pg/orders/CHK-CF-500/refunds'
            && $req['refund_amount'] === 799.0
            && strlen((string) $req['refund_id']) <= 40
            && ctype_alnum((string) $req['refund_id'])
            && $req->header('x-api-version')[0] === '2026-01-01');

        $this->assertSame('processing', $refundPayment->fresh()->status);
        $this->assertSame('88112233', $orderReturn->fresh()->gateway_refund_id);
        $this->assertDatabaseHas('refund_api_logs', [
            'order_return_id' => $orderReturn->id,
            'provider' => 'cashfree',
            'direction' => 'outbound_api',
            'status' => 'pending',
            'http_status' => 200,
        ]);

        // Step 3: Cashfree REFUND_STATUS_WEBHOOK arrives -> automatically transitions return to `completed` (Refund Completed)
        $webhookPayload = [
            'type' => 'REFUND_STATUS_WEBHOOK',
            'event_time' => now()->toIso8601String(),
            'data' => [
                'refund' => [
                    'cf_refund_id' => 88112233,
                    'refund_id' => $refundPayment->merchant_refund_id,
                    'order_id' => 'CHK-CF-500',
                    'refund_amount' => 799.00,
                    'refund_currency' => 'INR',
                    'refund_status' => 'SUCCESS',
                    'refund_arn' => 'ARN99887766',
                    'status_description' => 'Refund processed successfully',
                ],
            ],
        ];
        $rawBody = json_encode($webhookPayload);
        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.$rawBody, 'test-secret-key', true));

        $this->withHeaders([
            'x-webhook-timestamp' => $timestamp,
            'x-webhook-signature' => $signature,
            'Content-Type' => 'application/json',
        ])->postJson(route('cashfree.webhook'), $webhookPayload)->assertOk();

        $this->assertSame('completed', $orderReturn->fresh()->status);
        $this->assertSame('completed', $orderReturn->fresh()->gateway_refund_status);
        $this->assertSame('ARN99887766', $orderReturn->fresh()->refund_arn);
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame('refunded', $refundPayment->fresh()->status);

        $this->assertDatabaseHas('order_return_histories', [
            'order_return_id' => $orderReturn->id,
            'from_status' => 'refund_processed',
            'to_status' => 'completed',
            'event_type' => 'refund_completed',
            'actor_type' => 'webhook',
            'actor_name' => 'Cashfree Webhook',
        ]);

        Mail::assertQueued(ReturnStatusUpdatedMail::class, fn ($m) => $m->orderReturn->id === $orderReturn->id);
    }

    public function test_razorpay_refund_error_logging_admin_retry_and_webhook_completion(): void
    {
        Mail::fake();
        Queue::fake([ProcessGatewayRefundJob::class]);

        $admin = $this->createOrderAdmin();
        $customer = User::factory()->create(['role' => 'customer', 'email' => 'rzp@example.com']);
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'customer_email' => 'rzp@example.com',
            'order_number' => 'CHK-RZP-900',
            'status' => 'cancelled',
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'grand_total' => 1299.00,
        ]);
        Payment::create([
            'order_id' => $order->id,
            'provider' => 'razorpay',
            'transaction_type' => 'capture',
            'status' => 'success',
            'amount' => 1299.00,
            'gateway_order_id' => 'order_RZP900',
            'gateway_payment_id' => 'pay_RZP900',
        ]);

        // Direct Order "Mark Refund Processed (Async)" endpoint
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.orders.refund', $order), [
                'refund_amount' => 1299.00,
                'admin_note' => 'Customer cancelled before dispatch',
            ])
            ->assertRedirect();

        Queue::assertPushed(ProcessGatewayRefundJob::class, 1);
        $refundPayment = Payment::query()->where('order_id', $order->id)->where('transaction_type', 'refund')->firstOrFail();

        // First attempt returns Razorpay 400 error (insufficient_funds); retry returns pending refund
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_RZP900/refund' => Http::sequence()
                ->push([
                    'error' => [
                        'code' => 'BAD_REQUEST_ERROR',
                        'description' => 'Your account does not have enough balance to carry out the refund operation.',
                        'reason' => 'insufficient_funds',
                    ],
                ], 400)
                ->push([
                    'id' => 'rfnd_RZP900XYZ',
                    'entity' => 'refund',
                    'amount' => 129900,
                    'currency' => 'INR',
                    'payment_id' => 'pay_RZP900',
                    'status' => 'pending',
                ], 200),
        ]);

        app(RefundProcessingService::class)->executeGatewayRefund($refundPayment->id, $admin->id);

        $this->assertSame('failed', $refundPayment->fresh()->status);
        $this->assertDatabaseHas('refund_api_logs', [
            'payment_id' => $refundPayment->id,
            'provider' => 'razorpay',
            'status' => 'failed',
            'http_status' => 400,
            'error_code' => 'BAD_REQUEST_ERROR',
        ]);

        // Admin Refund API Logs page lists error and Retry queues a fresh attempt
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.refund-logs.index', ['unresolved' => 1]))
            ->assertOk()
            ->assertSee('CHK-RZP-900')
            ->assertSee('BAD_REQUEST_ERROR');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.refund-logs.retry', $refundPayment))
            ->assertRedirect();

        Queue::assertPushed(ProcessGatewayRefundJob::class, 2);

        // Retry executes against 2nd queued response in sequence -> succeeds in pending state
        app(RefundProcessingService::class)->executeGatewayRefund($refundPayment->id, $admin->id);
        $this->assertSame('processing', $refundPayment->fresh()->status);
        $this->assertSame('rfnd_RZP900XYZ', $refundPayment->fresh()->gateway_refund_id);

        // Razorpay `refund.processed` webhook arrives -> auto-marks Refunded & resolves error logs!
        $rzpPayload = [
            'entity' => 'event',
            'event' => 'refund.processed',
            'payload' => [
                'refund' => [
                    'entity' => [
                        'id' => 'rfnd_RZP900XYZ',
                        'entity' => 'refund',
                        'amount' => 129900,
                        'currency' => 'INR',
                        'payment_id' => 'pay_RZP900',
                        'receipt' => $refundPayment->fresh()->merchant_refund_id,
                        'acquirer_data' => ['arn' => '748392019283'],
                        'status' => 'processed',
                    ],
                ],
            ],
        ];
        $rzpRaw = json_encode($rzpPayload);
        $rzpSig = hash_hmac('sha256', $rzpRaw, 'rzp_webhook_secret');

        $this->withHeaders([
            'x-razorpay-signature' => $rzpSig,
            'Content-Type' => 'application/json',
        ])->postJson(route('razorpay.webhook'), $rzpPayload)->assertOk();

        $this->assertSame('refunded', $refundPayment->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame(
            0,
            RefundApiLog::query()->where('payment_id', $refundPayment->id)->whereNull('resolved_at')->count()
        );
    }

    public function test_admin_can_sync_initiated_return_refund_directly_and_views_use_legible_neutral_badges(): void
    {
        $admin = $this->createOrderAdmin();
        $customer = User::factory()->create(['role' => 'customer']);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'delivered',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'grand_total' => 750.00,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'provider' => 'cashfree',
            'transaction_type' => 'capture',
            'status' => 'success',
            'amount' => 750.00,
            'gateway_order_id' => $order->order_number,
            'gateway_payment_id' => 'cf_pay_sync_750',
        ]);

        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-SYNC-750',
            'status' => 'refund_processed',
            'reason' => 'Wrong flavor',
            'refund_amount' => 750.00,
            'gateway_refund_status' => 'queued',
            'merchant_refund_id' => 'RF750SYNCTEST',
        ]);

        OrderReturnHistory::create([
            'order_return_id' => $orderReturn->id,
            'from_status' => 'refund_processed',
            'to_status' => 'refund_processed',
            'event_type' => 'benefits_reversed',
            'actor_type' => 'system',
            'actor_name' => 'Super Admin',
            'remark' => 'Reversed wallet benefits.',
        ]);

        $refundPayment = Payment::create([
            'order_id' => $order->id,
            'order_return_id' => $orderReturn->id,
            'provider' => 'cashfree',
            'transaction_type' => 'refund',
            'status' => 'initiated',
            'amount' => 750.00,
            'gateway_order_id' => $order->order_number,
            'gateway_payment_id' => 'cf_pay_sync_750',
            'merchant_refund_id' => 'RF750SYNCTEST',
        ]);

        // Returns list and detail views must render high-contrast neutral badges (never undefined secondary-50/secondary-600)
        // and include the Sync Refund button when return is in refund_processed.
        $syncUrl = route('admin.ecommerce.order-returns.sync-refund', $orderReturn);

        $indexHtml = $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.index'))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString($syncUrl, $indexHtml);
        $this->assertStringNotContainsString('text-secondary-600', $indexHtml);

        $showHtml = $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.show', $orderReturn))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString($syncUrl, $showHtml);
        $this->assertStringContainsString('SYSTEM: Super Admin', $showHtml);
        $this->assertStringContainsString('bg-neutral-100 text-neutral-700', $showHtml);
        $this->assertStringNotContainsString('bg-secondary-50', $showHtml);
        $this->assertStringNotContainsString('text-secondary-600', $showHtml);

        // First Sync executes the queued `initiated` refund synchronously against Cashfree
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/'.$order->order_number.'/refunds' => Http::response([
                'cf_refund_id' => '99112233',
                'refund_id' => 'RF750SYNCTEST',
                'refund_status' => 'PENDING',
                'refund_amount' => 750.00,
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/'.$order->order_number.'/refunds/RF750SYNCTEST' => Http::response([
                'cf_refund_id' => '99112233',
                'refund_id' => 'RF750SYNCTEST',
                'refund_status' => 'SUCCESS',
                'refund_arn' => 'ARN7509988',
            ], 200),
        ]);

        $this->actingAs($admin, 'admin')
            ->post($syncUrl)
            ->assertRedirect();

        $this->assertSame('processing', $refundPayment->fresh()->status);
        $this->assertSame('processing', $orderReturn->fresh()->gateway_refund_status);

        // Second Sync polls Cashfree GET refund endpoint and auto-completes both Payment and OrderReturn
        $this->actingAs($admin, 'admin')
            ->post($syncUrl)
            ->assertRedirect();

        $this->assertSame('refunded', $refundPayment->fresh()->status);
        $this->assertSame('completed', $orderReturn->fresh()->status);
        $this->assertSame('completed', $orderReturn->fresh()->gateway_refund_status);
        $this->assertSame('ARN7509988', $orderReturn->fresh()->refund_arn);
    }
}
