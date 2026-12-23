<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Category;
use App\Models\CustomerAddress;
use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\ManufacturingBatch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemBatchAllocation;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\Product;
use App\Models\ProductComboItem;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Services\InventoryBatchService;
use App\Services\Shipping\ShipmentService;
use App\Support\StorefrontCache;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class InventoryBatchAndComboTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdminWithPermissions(array $permissions): User
    {
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $role = Role::findOrCreate('Inventory Role '.uniqid(), 'admin');
        foreach ($permissions as $perm) {
            Permission::findOrCreate($perm, 'admin');
            $role->givePermissionTo($perm);
        }

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }

    /** @return array{0: Product, 1: ProductVariant, 2: Inventory} */
    private function createProductWithVariant(string $name, int $initialQty = 0): array
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => $name,
            'is_active' => true,
            'is_combo' => false,
            'base_price' => 499,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Gummies',
            'sku' => strtoupper(str_replace(' ', '-', $name)).'-'.uniqid(),
            'price' => 499,
            'is_active' => true,
            'is_default' => true,
        ]);

        $inventory = Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'track_stock' => true,
            'is_batch_tracked' => false,
            'stock_qty' => $initialQty,
            'reserved_qty' => 0,
            'unallocated_batch_qty' => 0,
            'low_stock_threshold' => 5,
            'is_in_stock' => $initialQty > 0,
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => null,
            'track_stock' => true,
            'is_batch_tracked' => false,
            'stock_qty' => $initialQty,
            'reserved_qty' => 0,
            'unallocated_batch_qty' => 0,
            'low_stock_threshold' => 5,
            'is_in_stock' => $initialQty > 0,
        ]);

        return [$product, $variant, $inventory];
    }

    public function test_admin_batch_validation_rbac_expiry_control_and_quarantine(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $unprivilegedAdmin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $inventoryAdmin = $this->makeAdminWithPermissions(['view products', 'manage products']);

        [$product, $variant, $inventory] = $this->createProductWithVariant('Brain Booster');

        // Unauthorized admin cannot access or create batches.
        $this->actingAs($unprivilegedAdmin, 'admin')->get(route('admin.ecommerce.inventory.index'))->assertForbidden();
        $this->actingAs($unprivilegedAdmin, 'admin')->post(route('admin.ecommerce.inventory.batches.store'), [])->assertForbidden();

        // Mandatory fields validation (Batch No., Mfg Date, Expiry Date, Manufacturer Name, Qty cannot be omitted).
        $this->actingAs($inventoryAdmin, 'admin')
            ->post(route('admin.ecommerce.inventory.batches.store'), [
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
            ])
            ->assertSessionHasErrors(['batch_no', 'mfg_date', 'expiry_date', 'manufacturer_name', 'qty_received']);

        // Add valid unexpired batch (15 units).
        $this->actingAs($inventoryAdmin, 'admin')
            ->post(route('admin.ecommerce.inventory.batches.store'), [
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'batch_no' => 'nb-valid-01',
                'mfg_date' => now()->subMonth()->toDateString(),
                'expiry_date' => now()->addMonths(12)->toDateString(),
                'manufacturer_name' => 'NutriLabs India',
                'qty_received' => 15,
            ])
            ->assertRedirect();

        $validBatch = InventoryBatch::where('batch_no', 'NB-VALID-01')->firstOrFail();
        $this->assertTrue((bool) $inventory->fresh()->is_batch_tracked);
        $this->assertSame(15, (int) $inventory->fresh()->stock_qty);

        // Insert an expired batch directly (e.g. yesterday expiry) and verify expiry exclusion syncs stock cleanly.
        InventoryBatch::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'NB-EXP-99',
            'mfg_date' => now()->subYear()->toDateString(),
            'expiry_date' => now()->subDay()->toDateString(),
            'manufacturer_name' => 'NutriLabs India',
            'qty_received' => 40,
            'qty_available' => 40,
            'qty_allocated' => 0,
            'is_active' => true,
        ]);

        $this->artisan('inventory:expire-batches')->assertExitCode(0);
        // Expired batch (40 units) MUST NOT be counted in sellable stock.
        $this->assertSame(15, (int) $inventory->fresh()->stock_qty);

        // Quarantining the valid batch removes it from sellable stock immediately.
        $this->actingAs($inventoryAdmin, 'admin')
            ->patch(route('admin.ecommerce.inventory.batches.toggle', $validBatch))
            ->assertRedirect();
        $this->assertFalse((bool) $validBatch->fresh()->is_active);
        $this->assertSame(0, (int) $inventory->fresh()->stock_qty);

        // Reactivating restores stock to 15.
        $this->actingAs($inventoryAdmin, 'admin')
            ->patch(route('admin.ecommerce.inventory.batches.toggle', $validBatch))
            ->assertRedirect();
        $this->assertSame(15, (int) $inventory->fresh()->stock_qty);
    }

    public function test_manual_split_batch_allocation_order_gate_recall_traceability_and_cancellation(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $orderAdmin = $this->makeAdminWithPermissions(['view products', 'manage products', 'view orders', 'manage orders']);
        $customer = User::factory()->create(['is_active' => true]);
        [$product, $variant, $inventory] = $this->createProductWithVariant('Immunity Drops');

        $batchService = app(InventoryBatchService::class);
        $batchA = $batchService->createBatch([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'BATCH-A1',
            'mfg_date' => now()->subMonths(2)->toDateString(),
            'expiry_date' => now()->addMonths(6)->toDateString(),
            'manufacturer_name' => 'Alpha Pharma',
            'qty_received' => 3,
        ], $orderAdmin->id);

        $batchB = $batchService->createBatch([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'BATCH-B2',
            'mfg_date' => now()->subMonth()->toDateString(),
            'expiry_date' => now()->addMonths(10)->toDateString(),
            'manufacturer_name' => 'Beta Formulations',
            'qty_received' => 7,
        ], $orderAdmin->id);

        $expiredBatch = InventoryBatch::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'BATCH-EXPIRED',
            'mfg_date' => now()->subYear()->toDateString(),
            'expiry_date' => now()->toDateString(),
            'manufacturer_name' => 'Old Lab',
            'qty_received' => 50,
            'qty_available' => 50,
            'qty_allocated' => 0,
            'is_active' => true,
        ]);

        $batchService->recalculateSellableStock($product->id, $variant->id);
        $this->assertSame(10, (int) $inventory->fresh()->stock_qty);

        // Customer places order for 5 units -> sellable drops 10 -> 5 immediately; batch shelves untouched until admin allocates.
        $order = Order::create([
            'order_number' => 'ORD-BATCH-1001',
            'invoice_number' => 'INV-BATCH-1001',
            'checkout_token' => 'tok_batch_1',
            'user_id' => $customer->id,
            'status' => 'processing',
            'fulfillment_status' => 'unfulfilled',
            'payment_status' => 'paid',
            'payment_method' => 'cashfree',
            'currency' => 'INR',
            'customer_name' => 'Trace Customer',
            'customer_phone' => '9876543210',
            'shipping_name' => 'Trace Customer',
            'shipping_phone' => '9876543210',
            'shipping_address_line_1' => '12 Main St',
            'shipping_city' => 'Surat',
            'shipping_state' => 'Gujarat',
            'shipping_postal_code' => '395007',
            'shipping_country' => 'India',
            'subtotal' => 2495,
            'grand_total' => 2495,
            'placed_at' => now(),
        ]);

        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'sku' => $variant->sku,
            'quantity' => 5,
            'unit_price' => 499,
            'line_total' => 2495,
        ]);

        $this->assertSame(5, (int) $inventory->fresh()->stock_qty);
        $this->assertSame(5, (int) $inventory->fresh()->unallocated_batch_qty);
        $this->assertSame(3, (int) $batchA->fresh()->qty_available);
        $this->assertSame(7, (int) $batchB->fresh()->qty_available);

        // Gate check: cannot move to packed or push to Shiprocket without batch allocation.
        $this->actingAs($orderAdmin, 'admin')
            ->patch(route('admin.ecommerce.orders.update-status', $order), ['status' => 'packed'])
            ->assertSessionHasErrors('status');

        try {
            app(ShipmentService::class)->push($order->fresh());
            $this->fail('Expected RuntimeException when pushing to Shiprocket without batch allocation.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Select inventory batches', $e->getMessage());
        }

        // Expired batch allocation MUST fail validation.
        $compKey = $batchService->componentKey($product->id, $variant->id);
        $this->actingAs($orderAdmin, 'admin')
            ->put(route('admin.ecommerce.orders.batches.allocate', $order), [
                'allocations' => [
                    $orderItem->id => [
                        $compKey => [
                            $expiredBatch->id => 5,
                        ],
                    ],
                ],
            ])
            ->assertSessionHasErrors("allocations.{$orderItem->id}.{$compKey}");

        // Manual split allocation: 3 from Batch A + 2 from Batch B.
        $this->actingAs($orderAdmin, 'admin')
            ->put(route('admin.ecommerce.orders.batches.allocate', $order), [
                'allocations' => [
                    $orderItem->id => [
                        $compKey => [
                            $batchA->id => 3,
                            $batchB->id => 2,
                        ],
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, (int) $batchA->fresh()->qty_available);
        $this->assertSame(3, (int) $batchA->fresh()->qty_allocated);
        $this->assertSame(5, (int) $batchB->fresh()->qty_available);
        $this->assertSame(2, (int) $batchB->fresh()->qty_allocated);
        // Zero double deduction: sellable stock remains exact at 5!
        $this->assertSame(0, (int) $inventory->fresh()->unallocated_batch_qty);
        $this->assertSame(5, (int) $inventory->fresh()->stock_qty);

        // Order can now be moved to packed!
        $this->actingAs($orderAdmin, 'admin')
            ->patch(route('admin.ecommerce.orders.update-status', $order), ['status' => 'packed'])
            ->assertRedirect()
            ->assertSessionHas('success');

        // Recall Traceability view lists Order & Customer for Batch A, and blocks deletion of used batch.
        $this->actingAs($orderAdmin, 'admin')
            ->get(route('admin.ecommerce.inventory.batches.show', $batchA))
            ->assertOk()
            ->assertSee('ORD-BATCH-1001')
            ->assertSee('Trace Customer')
            ->assertSee('Alpha Pharma');

        $this->actingAs($orderAdmin, 'admin')
            ->delete(route('admin.ecommerce.inventory.batches.destroy', $batchA))
            ->assertSessionHasErrors('batch');

        // Cancelling order restores split batch allocations back to Batch A & Batch B.
        $order->update(['status' => 'cancelled']);
        $this->assertSame(3, (int) $batchA->fresh()->qty_available);
        $this->assertSame(0, (int) $batchA->fresh()->qty_allocated);
        $this->assertSame(7, (int) $batchB->fresh()->qty_available);
        $this->assertSame(0, (int) $batchB->fresh()->qty_allocated);
        $this->assertSame(10, (int) $inventory->fresh()->stock_qty);
        $this->assertSame(2, OrderItemBatchAllocation::where('order_id', $order->id)->whereNotNull('released_at')->count());
    }

    public function test_return_restocking_only_happens_on_explicit_admin_opt_in_for_unexpired_batches(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $admin = $this->makeAdminWithPermissions(['view products', 'manage products', 'view orders', 'manage orders']);
        $customer = User::factory()->create(['is_active' => true]);
        [$product, $variant] = $this->createProductWithVariant('Vitamin Gummies');

        $batchService = app(InventoryBatchService::class);
        $batch = $batchService->createBatch([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'RET-BATCH-01',
            'mfg_date' => now()->subMonth()->toDateString(),
            'expiry_date' => now()->addMonths(8)->toDateString(),
            'manufacturer_name' => 'HealthCorp',
            'qty_received' => 10,
        ], $admin->id);

        $order = Order::create([
            'order_number' => 'ORD-RET-1',
            'invoice_number' => 'INV-RET-1',
            'checkout_token' => 'tok_ret_1',
            'user_id' => $customer->id,
            'status' => 'processing',
            'fulfillment_status' => 'unfulfilled',
            'payment_status' => 'paid',
            'payment_method' => 'cashfree',
            'currency' => 'INR',
            'customer_name' => 'Return User',
            'customer_phone' => '9876543211',
            'shipping_name' => 'Return User',
            'shipping_phone' => '9876543211',
            'shipping_address_line_1' => '15 Link Road',
            'shipping_city' => 'Mumbai',
            'shipping_state' => 'Maharashtra',
            'shipping_postal_code' => '400050',
            'shipping_country' => 'India',
            'subtotal' => 998,
            'grand_total' => 998,
            'placed_at' => now(),
        ]);

        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'sku' => $variant->sku,
            'quantity' => 2,
            'unit_price' => 499,
            'line_total' => 998,
        ]);

        $batchService->allocateOrderBatches($order, [
            $orderItem->id => [$batchService->componentKey($product->id, $variant->id) => [$batch->id => 2]],
        ], $admin->id);
        $order->update(['status' => 'delivered']);

        $this->assertSame(8, (int) $batch->fresh()->qty_available);

        // Return 1 without opt-in -> batch stays 8 (unsealed/unsafe ingestible not restocked automatically).
        $return1 = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-1001',
            'reason' => 'Damaged seal',
            'status' => 'pending',
            'refund_amount' => 499,
        ]);
        OrderReturnItem::create([
            'order_return_id' => $return1->id,
            'order_item_id' => $orderItem->id,
            'product_name' => $product->name,
            'sku' => $variant->sku,
            'quantity' => 1,
            'unit_price' => 499,
            'line_total' => 499,
        ]);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $return1), [
                'status' => 'completed',
                'refund_amount' => 499,
                'restock_to_batch' => 0,
            ])
            ->assertRedirect();
        $this->assertSame(8, (int) $batch->fresh()->qty_available);

        // Return 2 WITH explicit opt-in -> restocks 1 unit back to RET-BATCH-01 (8 -> 9).
        $return2 = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-1002',
            'reason' => 'Sealed unopened bottle',
            'status' => 'pending',
            'refund_amount' => 499,
        ]);
        OrderReturnItem::create([
            'order_return_id' => $return2->id,
            'order_item_id' => $orderItem->id,
            'product_name' => $product->name,
            'sku' => $variant->sku,
            'quantity' => 1,
            'unit_price' => 499,
            'line_total' => 499,
        ]);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $return2), [
                'status' => 'completed',
                'refund_amount' => 499,
                'restock_to_batch' => 1,
            ])
            ->assertRedirect();

        $this->assertSame(9, (int) $batch->fresh()->qty_available);
        $this->assertTrue((bool) $return2->fresh()->restock_to_batch);
    }

    public function test_combo_product_with_zero_wrapper_stock_validates_cross_cart_demand_deducts_children_and_allocates_batches(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Setting::set('cod_otp_enabled', '0');
        $admin = $this->makeAdminWithPermissions(['view products', 'manage products', 'view orders', 'manage orders']);
        $customer = User::factory()->create(['is_active' => true]);
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Home',
            'full_name' => $customer->name,
            'phone' => '9876543210',
            'email' => $customer->email,
            'address_line_1' => '100 CG Road',
            'city' => 'Ahmedabad',
            'state' => 'Gujarat',
            'postal_code' => '380009',
            'country' => 'India',
            'is_default_shipping' => true,
            'is_default_billing' => true,
        ]);

        [$childProd1, $childVar1, $childInv1] = $this->createProductWithVariant('Brain Booster');
        [$childProd2, $childVar2, $childInv2] = $this->createProductWithVariant('Tasty Kadha');

        $batchService = app(InventoryBatchService::class);
        $b1 = $batchService->createBatch([
            'product_id' => $childProd1->id,
            'product_variant_id' => $childVar1->id,
            'batch_no' => 'BB-01',
            'mfg_date' => now()->subMonth()->toDateString(),
            'expiry_date' => now()->addMonths(12)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 10,
        ], $admin->id);

        $b2 = $batchService->createBatch([
            'product_id' => $childProd2->id,
            'product_variant_id' => $childVar2->id,
            'batch_no' => 'TK-01',
            'mfg_date' => now()->subMonth()->toDateString(),
            'expiry_date' => now()->addMonths(12)->toDateString(),
            'manufacturer_name' => 'AyurLabs',
            'qty_received' => 6,
        ], $admin->id);

        // Combo wrapper intentionally has stock_qty = 0; real availability is MIN(10/1, 6/2) = 3 packs.
        $comboCategory = Category::factory()->create(['is_active' => true]);
        $combo = Product::factory()->create([
            'category_id' => $comboCategory->id,
            'name' => 'Daily Wellness Combo',
            'is_active' => true,
            'is_combo' => true,
            'base_price' => 899,
        ]);
        $comboVariant = ProductVariant::create([
            'product_id' => $combo->id,
            'name' => 'Default Pack',
            'sku' => 'COMBO-DWC-1',
            'price' => 899,
            'is_active' => true,
            'is_default' => true,
        ]);
        Inventory::create([
            'product_id' => $combo->id,
            'product_variant_id' => $comboVariant->id,
            'track_stock' => true,
            'stock_qty' => 0,
            'is_in_stock' => false,
        ]);

        ProductComboItem::create([
            'combo_product_id' => $combo->id,
            'child_variant_id' => $childVar1->id,
            'quantity' => 1,
        ]);
        ProductComboItem::create([
            'combo_product_id' => $combo->id,
            'child_variant_id' => $childVar2->id,
            'quantity' => 2,
        ]);

        // Cross-cart aggregation: add 2x Tasty Kadha individually (4 remaining), then try adding 3x Combo (needs 6x Tasty Kadha -> 2+6=8 > 6) -> blocked 422!
        $this->actingAs($customer)->postJson(route('user.cart.store'), [
            'product_id' => $childProd2->id,
            'product_variant_id' => $childVar2->id,
            'quantity' => 2,
        ])->assertOk();

        $this->actingAs($customer)->postJson(route('user.cart.store'), [
            'product_id' => $combo->id,
            'product_variant_id' => $comboVariant->id,
            'quantity' => 3,
        ])->assertStatus(422);

        // Adding 1x Combo (needs 2x Tasty Kadha -> 2+2=4 <= 6) succeeds even though combo wrapper has stock_qty=0!
        $this->actingAs($customer)->postJson(route('user.cart.store'), [
            'product_id' => $combo->id,
            'product_variant_id' => $comboVariant->id,
            'quantity' => 1,
        ])->assertOk();

        $summary = $this->actingAs($customer)->postJson(route('user.checkout.summary'), [])->assertOk()->json();

        // Checkout creates Order & deducts child inventories properly (Child 1: 10->9, Child 2: 6 - (2+2) = 2).
        $this->actingAs($customer)->postJson(route('user.checkout.place-order'), [
            'address_id' => $address->id,
            'payment_method' => 'cod',
            'checkout_token' => $summary['checkout_token'],
        ])->assertOk();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(9, (int) $childInv1->fresh()->stock_qty);
        $this->assertSame(2, (int) $childInv2->fresh()->stock_qty);

        // Admin Order Show expands combo item into individual child components & enforces per-component batch allocation.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.orders.show', $order))
            ->assertOk()
            ->assertSee('Combo Item: Daily Wellness Combo')
            ->assertSee('BB-01')
            ->assertSee('TK-01');

        $directKadhaItem = $order->items()->where('product_id', $childProd2->id)->firstOrFail();
        $comboOrderItem = $order->items()->where('product_id', $combo->id)->firstOrFail();

        $k1 = $batchService->componentKey($childProd1->id, $childVar1->id);
        $k2 = $batchService->componentKey($childProd2->id, $childVar2->id);

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.ecommerce.orders.update-status', $order), ['status' => 'confirmed'])
            ->assertRedirect();
        $this->actingAs($admin, 'admin')
            ->patch(route('admin.ecommerce.orders.update-status', $order), ['status' => 'processing'])
            ->assertRedirect();

        // Allocating ONLY direct item leaves combo children incomplete -> packed blocked.
        $this->actingAs($orderAdmin = $admin, 'admin')
            ->put(route('admin.ecommerce.orders.batches.allocate', $order), [
                'allocations' => [
                    $directKadhaItem->id => [$k2 => [$b2->id => 2]],
                ],
            ])
            ->assertRedirect();

        $this->actingAs($orderAdmin, 'admin')
            ->patch(route('admin.ecommerce.orders.update-status', $order), ['status' => 'packed'])
            ->assertSessionHasErrors('status');

        // Allocate remaining combo children (1x BB-01 + 2x TK-01).
        $this->actingAs($orderAdmin, 'admin')
            ->put(route('admin.ecommerce.orders.batches.allocate', $order), [
                'allocations' => [
                    $comboOrderItem->id => [
                        $k1 => [$b1->id => 1],
                        $k2 => [$b2->id => 2],
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(9, (int) $b1->fresh()->qty_available);
        $this->assertSame(2, (int) $b2->fresh()->qty_available);
        $this->assertSame(9, (int) $childInv1->fresh()->stock_qty);
        $this->assertSame(2, (int) $childInv2->fresh()->stock_qty);

        // Packed succeeds now!
        $this->actingAs($orderAdmin, 'admin')
            ->patch(route('admin.ecommerce.orders.update-status', $order), ['status' => 'packed'])
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public function test_multi_product_manufacturing_batch_master_append_quarantine_and_readonly_catalog_stock(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $admin = $this->makeAdminWithPermissions(['view products', 'manage products', 'view orders', 'manage orders']);

        // 1. Creating products/variants ignores manual stock_qty; stock stays 0 & batch-tracked until batches are inwarded.
        $this->actingAs($admin, 'admin')->post(route('admin.ecommerce.products.store'), [
            'name' => 'Multi Batch Vitamin',
            'base_price' => 499,
            'product_type' => 'simple',
            'stock_qty' => 999,
            'is_active' => 1,
        ])->assertRedirect(route('admin.ecommerce.products.index'));

        $prodA = Product::where('name', 'Multi Batch Vitamin')->firstOrFail();
        $varA = $prodA->variants()->firstOrFail();
        $this->assertSame(0, (int) $varA->inventory->stock_qty);
        $this->assertTrue((bool) $varA->inventory->is_batch_tracked);

        [$prodB, $varB, $invB] = $this->createProductWithVariant('Probiotic Gummies');
        [$prodC, $varC, $invC] = $this->createProductWithVariant('Sleep Melatonin');

        // 2. Create ONE Manufacturing Batch producing MULTIPLE products (varA + varB, with different expiry override on varB).
        $defaultExpiry = now()->addMonths(12)->toDateString();
        $overrideExpiry = now()->addMonths(8)->toDateString();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.inventory.masters.store'), [
                'batch_no' => 'nb-lot-dec-01',
                'manufacturer_name' => 'NutriLabs India',
                'mfg_date' => now()->subDays(5)->toDateString(),
                'default_expiry_date' => $defaultExpiry,
                'items' => [
                    [
                        'product_id' => $prodA->id,
                        'product_variant_id' => $varA->id,
                        'qty_received' => 25,
                        'expiry_date' => $defaultExpiry,
                    ],
                    [
                        'product_id' => $prodB->id,
                        'product_variant_id' => $varB->id,
                        'qty_received' => 40,
                        'expiry_date' => $overrideExpiry,
                    ],
                ],
            ])
            ->assertRedirect();

        $master = ManufacturingBatch::where('batch_no', 'NB-LOT-DEC-01')->firstOrFail();
        $this->assertSame(2, $master->items()->count());
        $this->assertSame(25, (int) $varA->inventory->fresh()->stock_qty);
        $this->assertSame(40, (int) $invB->fresh()->stock_qty);

        // 3. Append a 3rd product into the existing batch reusing its header details.
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.inventory.masters.store'), [
                'existing_batch_id' => $master->id,
                'items' => [
                    [
                        'product_id' => $prodC->id,
                        'product_variant_id' => $varC->id,
                        'qty_received' => 15,
                        'expiry_date' => $defaultExpiry,
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertSame(3, $master->items()->count());
        $this->assertSame(15, (int) $invC->fresh()->stock_qty);

        // 4. Add a second batch for varA (10 units) -> combined stock on variant = 25 + 10 = 35!
        app(InventoryBatchService::class)->createBatch([
            'product_id' => $prodA->id,
            'product_variant_id' => $varA->id,
            'batch_no' => 'NB-LOT-DEC-02',
            'mfg_date' => now()->subDays(2)->toDateString(),
            'expiry_date' => now()->addMonths(14)->toDateString(),
            'manufacturer_name' => 'NutriLabs India',
            'qty_received' => 10,
        ], $admin->id);

        $this->assertSame(35, (int) $varA->inventory->fresh()->stock_qty);

        // 5. Updating product/variant/manual inventory endpoints NEVER wipes or fakes batch stock.
        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.products.update', $prodA), [
                'name' => 'Multi Batch Vitamin Updated',
                'base_price' => 499,
                'product_type' => 'simple',
                'stock_qty' => 999,
            ])
            ->assertRedirect();

        $this->assertSame(35, (int) $varA->inventory->fresh()->stock_qty);

        // Edit page renders read-only combined batch stock (35) and does not submit manual stock_qty.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.products.edit', $prodA))
            ->assertOk()
            ->assertSee('Combined Available Batch Stock (Read-Only)')
            ->assertSee('35');

        // 6. Quarantining the Master Batch immediately blocks ALL 3 SKUs from NB-LOT-DEC-01
        //    (varA drops 35 -> 10 leaving only NB-LOT-DEC-02; varB -> 0; varC -> 0).
        $this->actingAs($admin, 'admin')
            ->patch(route('admin.ecommerce.inventory.masters.toggle', $master))
            ->assertRedirect();

        $this->assertFalse((bool) $master->fresh()->is_active);
        $this->assertSame(10, (int) $varA->inventory->fresh()->stock_qty);
        $this->assertSame(0, (int) $invB->fresh()->stock_qty);
        $this->assertSame(0, (int) $invC->fresh()->stock_qty);

        // Reactivating Master Batch restores all 3 SKUs cleanly.
        $this->actingAs($admin, 'admin')
            ->patch(route('admin.ecommerce.inventory.masters.toggle', $master))
            ->assertRedirect();

        $this->assertSame(35, (int) $varA->inventory->fresh()->stock_qty);
        $this->assertSame(40, (int) $invB->fresh()->stock_qty);
        $this->assertSame(15, (int) $invC->fresh()->stock_qty);

        // Master Recall view renders all 3 SKUs.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.inventory.masters.show', $master))
            ->assertOk()
            ->assertSee('NB-LOT-DEC-01')
            ->assertSee('Multi Batch Vitamin Updated')
            ->assertSee('Probiotic Gummies')
            ->assertSee('Sleep Melatonin');
    }

    public function test_simple_and_variable_products_sync_parent_aggregate_invalidate_home_cache_and_exclude_expired_batches_on_storefront(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $admin = $this->makeAdminWithPermissions(['view products', 'manage products', 'view inventory', 'manage inventory']);
        $customer = User::factory()->create(['role' => 'customer']);
        $category = Category::factory()->create(['is_active' => true]);

        // 1. Create a simple product via Admin endpoint (creates parent Inventory(null) + simple default variant Inventory(V)).
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.products.store'), [
                'name' => 'Unified Simple Gummies',
                'product_type' => 'simple',
                'category_id' => $category->id,
                'base_price' => 499,
                'track_stock' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.ecommerce.products.index'));

        $product = Product::where('name', 'Unified Simple Gummies')->firstOrFail();
        $variant = $product->variants()->firstOrFail();

        // Warm storefront homepage cache BEFORE adding any batch (cached with 0 stock).
        Cache::put(StorefrontCache::HOME_PAGE_DATA, ['stale' => true], now()->addMinutes(5));

        // 2. Add two unexpired active batches (20 + 15) and one already-expired batch (50, must be excluded!).
        $batchService = app(InventoryBatchService::class);
        $batchService->createBatch([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'NB-UNI-01',
            'mfg_date' => now()->subDays(20)->toDateString(),
            'expiry_date' => now()->addMonths(6)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 20,
        ], $admin->id);

        $batchService->createBatch([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'NB-UNI-02',
            'mfg_date' => now()->subDays(10)->toDateString(),
            'expiry_date' => now()->addMonths(9)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 15,
        ], $admin->id);

        $batchService->createBatch([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'NB-UNI-EXP',
            'mfg_date' => now()->subMonths(12)->toDateString(),
            'expiry_date' => now()->subDays(2)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 50,
        ], $admin->id);

        // Cache MUST be invalidated automatically on batch mutations.
        $this->assertFalse(Cache::has(StorefrontCache::HOME_PAGE_DATA));

        // BOTH variant row and parent aggregate row (product_variant_id = null) MUST sync to 35!
        $product->refresh();
        $this->assertSame(35, (int) $variant->inventory->fresh()->stock_qty);
        $this->assertSame(35, (int) $product->inventory->fresh()->stock_qty);
        $this->assertTrue((bool) $product->inventory->fresh()->is_in_stock);
        $this->assertSame(35, $product->fresh()->liveSellableStock());

        // Admin products index & edit MUST show Stock: 35 (not 0).
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.products.index'))
            ->assertOk()
            ->assertSee('Stock: 35');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.products.edit', $product))
            ->assertOk()
            ->assertSee('value="35"', false);

        // Storefront PDP renders simpleAvailable=true & simpleStock=35 and allows Add to Cart even without variant_id.
        $this->get(route('product.show', $product->slug))
            ->assertOk()
            ->assertSee('"simpleAvailable":true', false)
            ->assertSee('"simpleStock":35', false)
            ->assertDontSee('disabled>Out of Stock');

        // Storefront index & home reflect available status cleanly.
        $this->get(route('product'))
            ->assertOk()
            ->assertSee('Unified Simple Gummies');

        $this->actingAs($customer)
            ->postJson(route('user.cart.store'), [
                'product_id' => $product->id,
                'quantity' => 5,
            ])
            ->assertOk();

        // Quarantining both unexpired batches leaves ONLY expired batch -> stock drops immediately to 0 everywhere!
        InventoryBatch::whereIn('batch_no', ['NB-UNI-01', 'NB-UNI-02'])
            ->get()
            ->each(fn (InventoryBatch $b) => $batchService->toggleBatchStatus($b, false));

        $this->assertSame(0, (int) $product->inventory->fresh()->stock_qty);
        $this->assertSame(0, $product->fresh()->liveSellableStock());
        $this->assertFalse($product->fresh()->isAvailableForPurchase());
    }

    public function test_combo_pack_availability_uses_child_component_batches_without_self_stock_blocking(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $admin = $this->makeAdminWithPermissions(['view products', 'manage products', 'view inventory', 'manage inventory']);
        $customer = User::factory()->create(['role' => 'customer']);
        $category = Category::factory()->create(['is_active' => true]);

        [$childProdA, $childVarA] = $this->createProductWithVariant('Combo Child Alpha', 0);
        [$childProdB, $childVarB] = $this->createProductWithVariant('Combo Child Beta', 0);

        $batchService = app(InventoryBatchService::class);
        $batchService->createBatch([
            'product_id' => $childProdA->id,
            'product_variant_id' => $childVarA->id,
            'batch_no' => 'CMB-A-01',
            'mfg_date' => now()->subDays(10)->toDateString(),
            'expiry_date' => now()->addMonths(8)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 10,
        ], $admin->id);
        $batchService->createBatch([
            'product_id' => $childProdB->id,
            'product_variant_id' => $childVarB->id,
            'batch_no' => 'CMB-B-01',
            'mfg_date' => now()->subDays(10)->toDateString(),
            'expiry_date' => now()->addMonths(8)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 9,
        ], $admin->id);

        // Create combo pack via Admin endpoint (has 0 self-batches, 2x Child A + 1x Child B -> max 5 combos).
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.combos.store'), [
                'name' => 'Super Wellness Duo Pack',
                'product_type' => 'simple',
                'category_id' => $category->id,
                'base_price' => 899,
                'is_active' => 1,
                'combo_items' => [
                    ['child_variant_id' => $childVarA->id, 'quantity' => 2],
                    ['child_variant_id' => $childVarB->id, 'quantity' => 1],
                ],
            ])
            ->assertRedirect(route('admin.ecommerce.combos.index'));

        $combo = Product::where('name', 'Super Wellness Duo Pack')->firstOrFail();

        $this->assertFalse((bool) $combo->inventory->track_stock);
        $this->assertSame(5, $combo->liveSellableStock());
        $this->assertTrue($combo->isAvailableForPurchase());

        // Storefront PDP & combo card must be purchasable (not blocked by dummy self-inventory = 0).
        $this->get(route('product.show', $combo->slug))
            ->assertOk()
            ->assertSee('"initialAvailable":true', false)
            ->assertSee('"maxCartQty":5', false)
            ->assertDontSee('id="pdpAddToCartBtn" disabled', false)
            ->assertDontSee('id="pdpBuyNowBtn" disabled', false);

        // Customer can add up to 5 combos, and adding 6th is rejected cleanly.
        $this->actingAs($customer)
            ->postJson(route('user.cart.store'), [
                'product_id' => $combo->id,
                'quantity' => 5,
            ])
            ->assertOk();

        $this->actingAs($customer)
            ->postJson(route('user.cart.store'), [
                'product_id' => $combo->id,
                'quantity' => 1,
            ])
            ->assertStatus(422);

        InventoryBatch::query()
            ->whereIn('batch_no', ['CMB-A-01', 'CMB-B-01'])
            ->get()
            ->each(fn (InventoryBatch $batch) => $batchService->toggleBatchStatus($batch, false));

        $this->get(route('product.show', $combo->slug))
            ->assertOk()
            ->assertSee('"initialAvailable":false', false)
            ->assertSee('id="pdpAddToCartBtn" disabled', false)
            ->assertSee('id="pdpBuyNowBtn" disabled', false);

        $this->actingAs($customer)
            ->postJson(route('user.cart.store'), ['product_id' => $combo->id, 'quantity' => 1])
            ->assertStatus(422);
    }

    public function test_combo_without_component_rows_is_unavailable_on_product_page_and_cart(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $customer = User::factory()->create(['role' => 'customer']);
        $category = Category::factory()->create(['is_active' => true]);
        $combo = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Exam Ready',
            'slug' => 'exam-ready',
            'is_active' => true,
            'is_combo' => true,
            'is_variant_enabled' => false,
        ]);

        $this->get(route('product.show', $combo->slug))
            ->assertOk()
            ->assertSee('"initialAvailable":false', false)
            ->assertSee('id="pdpAddToCartBtn" disabled', false)
            ->assertSee('id="pdpBuyNowBtn" disabled', false)
            ->assertSee('data-pdp-sticky-action="cart" disabled', false)
            ->assertSee('data-pdp-sticky-action="buy" disabled', false);

        $this->actingAs($customer)
            ->postJson(route('user.cart.store'), [
                'product_id' => $combo->id,
                'quantity' => 1,
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', "Combo '{$combo->name}' is currently out of stock.");
    }

    public function test_combo_page_and_cart_respect_component_quantity_boundary_and_inactive_component(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $customer = User::factory()->create(['role' => 'customer']);
        [, $childVariant, $childInventory] = $this->createProductWithVariant('Exam Ready Component', 1);
        $category = Category::factory()->create(['is_active' => true]);
        $combo = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Exam Ready Quantity Boundary',
            'is_active' => true,
            'is_combo' => true,
            'is_variant_enabled' => false,
        ]);
        ProductComboItem::create([
            'combo_product_id' => $combo->id,
            'child_variant_id' => $childVariant->id,
            'quantity' => 2,
        ]);

        $this->get(route('product.show', $combo->slug))
            ->assertOk()
            ->assertSee('"initialAvailable":false', false)
            ->assertSee('"maxCartQty":0', false)
            ->assertSee('id="pdpAddToCartBtn" disabled', false)
            ->assertSee('id="pdpBuyNowBtn" disabled', false);

        $this->actingAs($customer)
            ->postJson(route('user.cart.store'), ['product_id' => $combo->id, 'quantity' => 1])
            ->assertStatus(422);

        $childInventory->update(['stock_qty' => 2, 'is_in_stock' => true]);
        $this->get(route('product.show', $combo->slug))
            ->assertOk()
            ->assertSee('"initialAvailable":true', false)
            ->assertSee('"maxCartQty":1', false)
            ->assertDontSee('id="pdpAddToCartBtn" disabled', false)
            ->assertDontSee('id="pdpBuyNowBtn" disabled', false);

        $this->postJson(route('user.cart.store'), ['product_id' => $combo->id, 'quantity' => 1])->assertOk();
        $this->postJson(route('user.cart.store'), ['product_id' => $combo->id, 'quantity' => 1])->assertStatus(422);

        $childVariant->update(['is_active' => false]);
        $this->get(route('product.show', $combo->slug))
            ->assertOk()
            ->assertSee('"initialAvailable":false', false)
            ->assertSee('id="pdpAddToCartBtn" disabled', false)
            ->assertSee('id="pdpBuyNowBtn" disabled', false);
        $this->postJson(route('user.cart.store'), ['product_id' => $combo->id, 'quantity' => 1])->assertStatus(422);

        $childVariant->update(['is_active' => true]);
        $childVariant->product()->update(['is_active' => false]);
        $this->get(route('product.show', $combo->slug))
            ->assertOk()
            ->assertSee('"initialAvailable":false', false)
            ->assertSee('id="pdpAddToCartBtn" disabled', false)
            ->assertSee('id="pdpBuyNowBtn" disabled', false);
        $this->postJson(route('user.cart.store'), ['product_id' => $combo->id, 'quantity' => 1])->assertStatus(422);
    }

    public function test_combo_variant_cannot_enable_purchase_when_components_are_out_of_stock(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        [$childProduct, $childVariant] = $this->createProductWithVariant('Exam Ready Variant Component', 0);
        $category = Category::factory()->create(['is_active' => true]);
        $combo = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Exam Ready Variant Combo',
            'is_active' => true,
            'is_combo' => true,
            'is_variant_enabled' => true,
            'variant_types' => ['Pack' => ['One Pack']],
        ]);
        $comboVariant = ProductVariant::create([
            'product_id' => $combo->id,
            'name' => 'One Pack',
            'sku' => 'EXAM-READY-VARIANT-COMBO-ONE',
            'attributes' => ['Pack' => 'One Pack'],
            'price' => 999,
            'is_default' => true,
            'is_active' => true,
        ]);
        ProductComboItem::create([
            'combo_product_id' => $combo->id,
            'child_variant_id' => $childVariant->id,
            'quantity' => 1,
        ]);

        $this->get(route('product.show', $combo->slug))
            ->assertOk()
            ->assertSee('"initialAvailable":false', false)
            ->assertSee('"available":false', false)
            ->assertSee('id="pdpAddToCartBtn" disabled', false)
            ->assertSee('id="pdpBuyNowBtn" disabled', false);

        $this->actingAs(User::factory()->create(['role' => 'customer']))
            ->postJson(route('user.cart.store'), [
                'product_id' => $combo->id,
                'product_variant_id' => $comboVariant->id,
                'quantity' => 1,
            ])
            ->assertStatus(422);

        $childVariant->inventory()->update(['stock_qty' => 1, 'is_in_stock' => true]);
        $this->get(route('product.show', $combo->slug))
            ->assertOk()
            ->assertSee('"initialAvailable":true', false)
            ->assertSee('"available":true', false)
            ->assertDontSee('id="pdpAddToCartBtn" disabled', false)
            ->assertDontSee('id="pdpBuyNowBtn" disabled', false);

        $this->assertTrue($childProduct->fresh()->is_active);
    }

    public function test_untracked_combo_components_keep_existing_unlimited_stock_behavior(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $customer = User::factory()->create(['role' => 'customer']);
        $category = Category::factory()->create(['is_active' => true]);
        $childProduct = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Untracked Combo Component',
            'is_active' => true,
        ]);
        $childVariant = ProductVariant::create([
            'product_id' => $childProduct->id,
            'name' => 'One Unit',
            'sku' => 'UNTRACKED-COMPONENT-ONE',
            'price' => 499,
            'is_default' => true,
            'is_active' => true,
        ]);
        $combo = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Untracked Components Combo',
            'is_active' => true,
            'is_combo' => true,
            'is_variant_enabled' => false,
        ]);
        ProductComboItem::create([
            'combo_product_id' => $combo->id,
            'child_variant_id' => $childVariant->id,
            'quantity' => 2,
        ]);

        $this->get(route('product.show', $combo->slug))
            ->assertOk()
            ->assertSee('"initialAvailable":true', false)
            ->assertDontSee('id="pdpAddToCartBtn" disabled', false)
            ->assertDontSee('id="pdpBuyNowBtn" disabled', false);

        $this->actingAs($customer)
            ->postJson(route('user.cart.store'), ['product_id' => $combo->id, 'quantity' => 1])
            ->assertOk();
    }
}
