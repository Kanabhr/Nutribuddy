<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\InventoryBatchService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ReturnWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_quantity_based_return_and_over_return_is_blocked(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'delivered',
            'fulfillment_status' => 'fulfilled',
            'payment_method' => 'cod',
            'payment_status' => 'paid',
        ]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_name' => 'Nutri Gummies',
            'sku' => 'NG-001',
            'quantity' => 3,
            'unit_price' => 100,
            'line_total' => 300,
        ]);

        $this->actingAs($user);

        $this->postJson(route('user.orders.returns.store', $order), [
            'reason' => 'Product taste is not suitable for my child.',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 2],
            ],
        ])->assertCreated();

        $this->assertDatabaseCount('order_returns', 1);
        $this->assertDatabaseHas('order_return_items', [
            'order_item_id' => $item->id,
            'quantity' => 2,
        ]);

        $this->postJson(route('user.orders.returns.store', $order), [
            'reason' => 'Trying to return more than remaining quantity.',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 2],
            ],
        ])->assertStatus(422);

        $this->assertDatabaseCount('order_returns', 1);
    }

    public function test_user_can_return_remaining_quantity_in_second_request(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'delivered',
            'fulfillment_status' => 'fulfilled',
            'payment_method' => 'cod',
            'payment_status' => 'paid',
        ]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_name' => 'Nutri Gummies',
            'sku' => 'NG-001',
            'quantity' => 3,
            'unit_price' => 100,
            'line_total' => 300,
        ]);

        $this->actingAs($user);

        $this->postJson(route('user.orders.returns.store', $order), [
            'reason' => 'First partial return request.',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 2],
            ],
        ])->assertCreated();

        $this->postJson(route('user.orders.returns.store', $order), [
            'reason' => 'Returning remaining quantity now.',
            'items' => [
                ['order_item_id' => $item->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        $this->assertDatabaseCount('order_returns', 2);
        $this->assertDatabaseHas('order_return_items', [
            'order_item_id' => $item->id,
            'quantity' => 1,
        ]);
    }

    public function test_return_cannot_include_an_item_from_another_order(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'delivered',
        ]);
        $otherOrder = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'delivered',
        ]);
        $otherItem = OrderItem::factory()->create([
            'order_id' => $otherOrder->id,
            'product_name' => 'Other order item',
            'sku' => 'OTHER-001',
            'quantity' => 1,
            'line_total' => 100,
        ]);

        $this->actingAs($user)
            ->postJson(route('user.orders.returns.store', $order), [
                'reason' => 'Returning wrong order item.',
                'items' => [['order_item_id' => $otherItem->id, 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Invalid item selected.')
            ->assertJsonPath('errors.items.0', 'Invalid item selected.');

        $this->assertDatabaseCount('order_returns', 0);
        $this->assertDatabaseCount('order_return_items', 0);
    }

    public function test_admin_returns_index_and_show_render_when_order_user_is_null(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'view orders', 'guard_name' => 'admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->givePermissionTo($permission);

        $order = Order::factory()->create([
            'user_id' => null,
            'customer_name' => 'Adarsh Vishwakarma',
            'customer_email' => 'adarsh@example.com',
            'status' => 'delivered',
            'grand_total' => 500,
        ]);

        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'user_id' => null,
            'return_number' => 'RET-TEST-001',
            'status' => 'pending',
            'reason' => 'Defective product',
            'refund_amount' => 500,
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.index'))
            ->assertOk()
            ->assertSee('RET-TEST-001')
            ->assertSee('Adarsh Vishwakarma');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.show', $orderReturn))
            ->assertOk()
            ->assertSee('RET-TEST-001')
            ->assertSee('Adarsh Vishwakarma');
    }

    public function test_admin_can_update_return_through_pickup_transit_and_received_statuses(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Mail::fake();

        $viewPerm = Permission::firstOrCreate(['name' => 'view orders', 'guard_name' => 'admin']);
        $managePerm = Permission::firstOrCreate(['name' => 'manage orders', 'guard_name' => 'admin']);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->givePermissionTo([$viewPerm, $managePerm]);

        $customer = User::factory()->create(['role' => 'customer']);
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'status' => 'delivered',
            'fulfillment_status' => 'fulfilled',
            'grand_total' => 500,
        ]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_name' => 'Kid Multivitamin',
            'sku' => 'KM-01',
            'quantity' => 1,
            'unit_price' => 500,
            'line_total' => 500,
        ]);

        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-FLOW-01',
            'status' => 'pending',
            'reason' => 'Damaged box',
            'refund_amount' => 500,
        ]);
        OrderReturnItem::create([
            'order_return_id' => $orderReturn->id,
            'order_item_id' => $item->id,
            'product_name' => 'Kid Multivitamin',
            'sku' => 'KM-01',
            'quantity' => 1,
            'unit_price' => 500,
            'line_total' => 500,
        ]);

        // Index & detail pages list all new return status options.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.index'))
            ->assertOk()
            ->assertSee('Pickup Scheduled')
            ->assertSee('Pickup Done')
            ->assertSee('In Transit')
            ->assertSee('Product Received');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.show', $orderReturn))
            ->assertOk()
            ->assertSee('Pickup Scheduled')
            ->assertSee('Pickup Done')
            ->assertSee('In Transit')
            ->assertSee('Product Received');

        foreach (['pickup_scheduled', 'pickup_done', 'in_transit', 'product_received'] as $status) {
            $this->actingAs($admin, 'admin')
                ->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
                    'status' => $status,
                    'refund_amount' => 500,
                    'admin_note' => "Moved to {$status}",
                ])
                ->assertRedirect(route('admin.ecommerce.order-returns.index'));

            $this->assertSame($status, $orderReturn->fresh()->status);

            // Duplicate return request remains blocked across all active logistics statuses.
            $this->actingAs($customer)
                ->postJson(route('user.orders.returns.store', $order), [
                    'reason' => 'Duplicate attempt',
                    'items' => [['order_item_id' => $item->id, 'quantity' => 1]],
                ])
                ->assertStatus(422);
        }

        // Customer portal table lists the return and detail page renders updated return progress cleanly.
        $this->actingAs($customer)
            ->get(route('user.orders.returns.index'))
            ->assertOk()
            ->assertSee('PRODUCT RECEIVED')
            ->assertSee(route('user.orders.returns.show', $orderReturn), false);

        $this->actingAs($customer)
            ->get(route('user.orders.returns.show', $orderReturn))
            ->assertOk()
            ->assertSee('PRODUCT RECEIVED')
            ->assertSee('Pickup Scheduled')
            ->assertSee('Pickup Done');
    }

    public function test_admin_return_pages_display_product_batch_details_and_filter_by_batch(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Mail::fake();

        $viewPerm = Permission::firstOrCreate(['name' => 'view orders', 'guard_name' => 'admin']);
        $managePerm = Permission::firstOrCreate(['name' => 'manage orders', 'guard_name' => 'admin']);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->givePermissionTo([$viewPerm, $managePerm]);

        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Brain Booster Gummies',
            'is_active' => true,
            'is_combo' => false,
            'base_price' => 499,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Gummies',
            'sku' => 'BBG-30-RET',
            'price' => 499,
            'is_active' => true,
            'is_default' => true,
        ]);
        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'track_stock' => true,
            'is_batch_tracked' => true,
            'stock_qty' => 0,
            'reserved_qty' => 0,
            'unallocated_batch_qty' => 0,
            'low_stock_threshold' => 2,
            'is_in_stock' => false,
        ]);

        $batchService = app(InventoryBatchService::class);
        $mfgDate = now()->subMonths(2)->startOfDay();
        $expiryDate = now()->addMonths(10)->startOfDay();
        $batch = $batchService->createBatch([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'NB-RET-BATCH-99',
            'mfg_date' => $mfgDate->toDateString(),
            'expiry_date' => $expiryDate->toDateString(),
            'manufacturer_name' => 'BioLabs India',
            'qty_received' => 10,
        ], $admin->id);

        $customer = User::factory()->create(['role' => 'customer']);
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'status' => 'confirmed',
            'fulfillment_status' => 'unfulfilled',
            'grand_total' => 998,
        ]);
        $orderItem = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Brain Booster Gummies',
            'sku' => 'BBG-30-RET',
            'quantity' => 2,
            'unit_price' => 499,
            'line_total' => 998,
        ]);

        $batchService->allocateOrderBatches($order, [
            $orderItem->id => [$batchService->componentKey($product->id, $variant->id) => [$batch->id => 2]],
        ], $admin->id);
        $order->update(['status' => 'delivered', 'fulfillment_status' => 'fulfilled']);

        $otherOrder = Order::factory()->create([
            'user_id' => $customer->id,
            'customer_name' => 'Other Buyer',
            'customer_email' => 'other@example.com',
            'status' => 'delivered',
            'fulfillment_status' => 'fulfilled',
            'grand_total' => 499,
        ]);
        $otherItem = OrderItem::factory()->create([
            'order_id' => $otherOrder->id,
            'product_name' => 'Plain Shaker',
            'sku' => 'SHK-01',
            'quantity' => 1,
            'unit_price' => 499,
            'line_total' => 499,
        ]);

        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-BATCH-01',
            'status' => 'pending',
            'reason' => 'Damaged seal',
            'refund_amount' => 499,
        ]);
        OrderReturnItem::create([
            'order_return_id' => $orderReturn->id,
            'order_item_id' => $orderItem->id,
            'product_name' => 'Brain Booster Gummies',
            'sku' => 'BBG-30-RET',
            'quantity' => 1,
            'unit_price' => 499,
            'line_total' => 499,
        ]);

        $otherReturn = OrderReturn::create([
            'order_id' => $otherOrder->id,
            'return_number' => 'RET-NOBATCH-02',
            'status' => 'pending',
            'reason' => 'Changed mind',
            'refund_amount' => 499,
        ]);
        OrderReturnItem::create([
            'order_return_id' => $otherReturn->id,
            'order_item_id' => $otherItem->id,
            'product_name' => 'Plain Shaker',
            'sku' => 'SHK-01',
            'quantity' => 1,
            'unit_price' => 499,
            'line_total' => 499,
        ]);

        $batchShowUrl = route('admin.ecommerce.inventory.batches.show', $batch->id);

        // Index displays batch lot & links to batch master, and filters accurately by batch_no.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.index', ['search' => 'NB-RET-BATCH-99']))
            ->assertOk()
            ->assertSee('RET-BATCH-01')
            ->assertSee('NB-RET-BATCH-99')
            ->assertSee($batchShowUrl, false)
            ->assertDontSee('RET-NOBATCH-02');

        // Detail page displays complete batch provenance metadata & restock eligibility.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.show', $orderReturn))
            ->assertOk()
            ->assertSee('Returned Items &amp; Batch Provenance', false)
            ->assertSee('Dispatched Warehouse Batch Details')
            ->assertSee('NB-RET-BATCH-99')
            ->assertSee('BioLabs India')
            ->assertSee($mfgDate->format('d M Y'))
            ->assertSee($expiryDate->format('d M Y'))
            ->assertSee('Valid')
            ->assertSee('Eligible for Restock')
            ->assertSee($batchShowUrl, false);

        // Even after completing and restocking (which marks allocation released_at), batch provenance remains visible.
        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
                'status' => 'completed',
                'refund_amount' => 499,
                'restock_to_batch' => '1',
                'admin_note' => 'Verified sealed bottle',
            ])
            ->assertRedirect(route('admin.ecommerce.order-returns.index'));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.order-returns.show', $orderReturn))
            ->assertOk()
            ->assertSee('NB-RET-BATCH-99')
            ->assertSee('Restocked');
    }
}
