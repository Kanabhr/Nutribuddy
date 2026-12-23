<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** NB-012: a COD refund needs payout details and a payment reference before it can be processed or completed. */
class Nb012CodRefundPayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Queue::fake();

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->givePermissionTo(Permission::findOrCreate('manage orders', 'admin'));
        $this->actingAs($admin, 'admin');
        $this->customer = User::factory()->create(['role' => 'customer']);
    }

    private function makeReturn(string $paymentMethod = 'cod', string $status = 'product_received'): OrderReturn
    {
        $order = Order::factory()->create([
            'user_id' => $this->customer->id, 'status' => 'delivered', 'payment_method' => $paymentMethod,
            'payment_status' => 'paid', 'grand_total' => 289,
        ]);
        $item = OrderItem::factory()->create(['order_id' => $order->id, 'product_name' => 'P', 'sku' => 'S', 'quantity' => 1, 'unit_price' => 289, 'line_total' => 289]);
        $return = OrderReturn::create(['order_id' => $order->id, 'return_number' => 'RET-NB012', 'reason' => 'Damaged', 'status' => $status, 'refund_amount' => 289]);
        OrderReturnItem::create(['order_return_id' => $return->id, 'order_item_id' => $item->id, 'product_name' => 'P', 'sku' => 'S', 'quantity' => 1, 'unit_price' => 289, 'line_total' => 289]);

        return $return;
    }

    private function save(OrderReturn $return, string $status, array $extra = []): TestResponse
    {
        return $this->put(route('admin.ecommerce.order-returns.update', $return), ['status' => $status, 'refund_amount' => 289] + $extra);
    }

    private function addUpi(): void
    {
        $this->customer->forceFill(['refund_payout_method' => 'upi', 'refund_upi_id' => 'parent@okaxis'])->save();
    }

    public static function refundStatuses(): array
    {
        return [['refund_processed'], ['completed']];
    }

    #[DataProvider('refundStatuses')]
    public function test_blocked_without_payout_details_even_with_a_reference(string $status): void
    {
        $return = $this->makeReturn();

        $this->save($return, $status, ['refund_arn' => 'UTR412345678901'])->assertSessionHasErrors('status');

        $this->assertSame('product_received', $return->fresh()->status);
        $this->assertNull($return->fresh()->refund_arn);
        $this->assertDatabaseMissing('payments', ['order_return_id' => $return->id]);
        $this->assertDatabaseCount('order_return_histories', 0);
        Mail::assertNothingQueued();
    }

    #[DataProvider('refundStatuses')]
    public function test_blocked_without_a_valid_reference(string $status): void
    {
        $this->addUpi();
        $return = $this->makeReturn();

        $this->save($return, $status)->assertSessionHasErrors('refund_arn');
        $this->save($return, $status, ['refund_arn' => 'n/a'])->assertSessionHasErrors('refund_arn');
        $this->assertSame('product_received', $return->fresh()->status);
    }

    public function test_processed_then_completed_records_destination_and_reference(): void
    {
        $this->addUpi();
        $return = $this->makeReturn();

        $this->save($return, 'refund_processed', ['refund_arn' => ' 4123 4567 8901 '])->assertSessionHasNoErrors();

        $return->refresh();
        $this->assertSame('refund_processed', $return->status);
        $this->assertSame('412345678901', $return->refund_arn);
        $this->assertSame('parent@okaxis', $return->refund_payout_snapshot['upi_id']);
        $this->assertDatabaseHas('order_return_histories', ['order_return_id' => $return->id, 'event_type' => 'refund_transferred']);
        $this->assertDatabaseMissing('order_return_histories', ['event_type' => 'refund_queued']);
        $this->get(route('admin.ecommerce.order-returns.show', $return))->assertOk()->assertSee('412345678901');

        // The saved reference carries over; it does not have to be typed again.
        $this->save($return, 'completed')->assertSessionHasNoErrors();
        $this->assertSame('completed', $return->fresh()->status);
        $this->assertStringContainsString('412345678901', (string) $return->refundPayments()->value('notes'));
    }

    public function test_return_already_processed_without_proof_cannot_be_completed_but_notes_still_save(): void
    {
        $return = $this->makeReturn(status: 'refund_processed');

        $this->save($return, 'completed')->assertSessionHasErrors(['status', 'refund_arn']);
        $this->save($return, 'refund_processed', ['admin_note' => 'Asked customer for UPI'])->assertSessionHasNoErrors();
        $this->assertSame('Asked customer for UPI', $return->fresh()->admin_note);
    }

    public function test_other_statuses_and_gateway_orders_are_not_affected(): void
    {
        $return = $this->makeReturn(status: 'pending');
        $this->save($return, 'approved')->assertSessionHasNoErrors();

        $gateway = $this->makeReturnFor('cashfree');
        $this->save($gateway, 'refund_processed', ['refund_arn' => 'TYPED123456'])->assertSessionHasNoErrors();
        $this->assertSame('refund_processed', $gateway->fresh()->status);
        $this->assertNull($gateway->fresh()->refund_arn);
    }

    private function makeReturnFor(string $method): OrderReturn
    {
        OrderReturn::query()->update(['return_number' => 'RET-OLD']);

        return $this->makeReturn($method);
    }

    public function test_admin_page_explains_why_the_refund_is_blocked(): void
    {
        $return = $this->makeReturn();
        $url = route('admin.ecommerce.order-returns.show', $return);

        $this->get($url)->assertOk()->assertSee('name="refund_arn"', false)->assertSee('Refund is blocked');
        $this->from($url)->followingRedirects()
            ->put(route('admin.ecommerce.order-returns.update', $return), ['status' => 'completed', 'refund_amount' => 289])
            ->assertSee('Ask them to add these in My Account')
            ->assertSee('Enter the UTR / payment reference');
    }

    public function test_seeded_non_super_roles_do_not_get_the_sales_dashboard(): void
    {
        $this->seed(RolePermissionSeeder::class);

        foreach (['Editor', 'Nutritionist'] as $name) {
            $permissions = Role::findByName($name, 'admin')->permissions->pluck('name')->all();
            $this->assertSame([], array_intersect(['view dashboard', 'manage dashboard', 'view analytics'], $permissions), $name);
        }
        $this->assertTrue(Role::findByName('Super Admin', 'admin')->hasPermissionTo('view dashboard'));
    }
}
