<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserReturnsIconsTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_returns_page_uses_svg_icons(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('user.orders.returns.index'));

        $response->assertOk()
            ->assertSee('No return requests yet')
            ->assertSee('class="return-page-icon"', false);
        $this->assertSame(2, substr_count($response->getContent(), 'class="return-page-icon"'));
    }

    public function test_return_progress_uses_svg_icons_for_statuses_and_sections(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create();
        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-TEST-001',
            'reason' => 'Damaged item',
            'status' => 'pending',
            'refund_amount' => 250,
        ]);

        $this->actingAs($user)
            ->get(route('user.orders.returns.index'))
            ->assertOk()
            ->assertSee('RET-TEST-001')
            ->assertSee(route('user.orders.returns.show', $orderReturn), false);

        $response = $this->actingAs($user)->get(route('user.orders.returns.show', $orderReturn));

        $response->assertOk()
            ->assertSee('Return Progress')
            ->assertSee('Pickup Scheduled')
            ->assertSee('Pickup Done')
            ->assertSee('In Transit')
            ->assertSee('Product Received')
            ->assertSee('Refund Processed')
            ->assertSee('Refund Completed')
            ->assertSee('class="return-page-icon"', false)
            ->assertDontSee('updateReturnStatus')
            ->assertDontSee('returnStatusSelect-');
        $this->assertSame(11, substr_count($response->getContent(), 'class="return-page-icon"'));
    }

    public function test_returns_index_paginates_ten_rows_per_page_and_renders_table(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create([
            'order_number' => 'ORD-RET-PAG-1',
        ]);

        foreach (range(1, 12) as $i) {
            OrderReturn::create([
                'order_id' => $order->id,
                'return_number' => sprintf('RET-PAG-%02d', $i),
                'reason' => "Return reason {$i}",
                'status' => $i % 2 === 0 ? 'completed' : 'pending',
                'refund_amount' => 150 + $i,
            ]);
        }

        $pageOne = $this->actingAs($user)->get(route('user.orders.returns.index'));
        $pageOne->assertOk()
            ->assertSee('Showing 1 to 10 of 12 returns')
            ->assertSee('orders-table');

        $pageTwo = $this->actingAs($user)->get(route('user.orders.returns.index', ['page' => 2]));
        $pageTwo->assertOk()
            ->assertSee('Showing 11 to 12 of 12 returns');
    }

    public function test_user_cannot_view_another_users_return_detail_page(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $order = Order::factory()->for($owner)->create();
        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-PRIV-001',
            'reason' => 'Wrong item',
            'status' => 'pending',
            'refund_amount' => 300,
        ]);

        $this->actingAs($otherUser)
            ->get(route('user.orders.returns.show', $orderReturn))
            ->assertForbidden();
    }
}
