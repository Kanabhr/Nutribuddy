<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CustomerAddress;
use App\Models\Nutrition\Child;
use App\Models\Nutrition\ChildAssessment;
use App\Models\Nutrition\ChildCheckIn;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPanelTablesPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_my_orders_endpoint_and_page_support_pagination_status_search_and_counts(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 8) as $i) {
            Order::factory()->for($user)->create([
                'order_number' => sprintf('ORD-PEND-%02d', $i),
                'status' => 'pending',
            ]);
        }
        foreach (range(1, 4) as $i) {
            Order::factory()->for($user)->create([
                'order_number' => sprintf('ORD-DELIV-%02d', $i),
                'status' => 'delivered',
            ]);
        }

        $this->actingAs($user)
            ->get(route('order'))
            ->assertOk()
            ->assertSee('id="ordersPaginationBtns"', false)
            ->assertSee('renderPagination', false);

        $pageTwo = $this->actingAs($user)
            ->getJson(route('user.orders.index', ['page' => 2]))
            ->assertOk();

        $pageTwo->assertJsonPath('current_page', 2)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('total', 12)
            ->assertJsonPath('counts.total', 12)
            ->assertJsonPath('counts.pending', 8)
            ->assertJsonPath('counts.delivered', 4)
            ->assertJsonCount(2, 'data');

        $deliveredOnly = $this->actingAs($user)
            ->getJson(route('user.orders.index', ['status' => 'delivered']))
            ->assertOk();

        $deliveredOnly->assertJsonPath('total', 4)
            ->assertJsonPath('counts.total', 12)
            ->assertJsonCount(4, 'data');

        $searched = $this->actingAs($user)
            ->getJson(route('user.orders.index', ['search' => 'ORD-PEND-03']))
            ->assertOk();

        $searched->assertJsonPath('total', 1)
            ->assertJsonCount(1, 'data');
    }

    public function test_support_tickets_page_paginates_ten_rows_per_page(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 12) as $i) {
            SupportTicket::create([
                'ticket_number' => sprintf('TKT-PAG-%02d', $i),
                'user_id' => $user->id,
                'subject' => "Ticket subject {$i}",
                'message' => "Help needed {$i}",
                'status' => 'open',
                'priority' => 'medium',
            ]);
        }

        $this->actingAs($user)
            ->get(route('user.support-tickets'))
            ->assertOk()
            ->assertSee('Showing 1 to 10 of 12 tickets')
            ->assertSee('nb-panel-pagination');

        $this->actingAs($user)
            ->get(route('user.support-tickets', ['page' => 2]))
            ->assertOk()
            ->assertSee('Showing 11 to 12 of 12 tickets');
    }

    public function test_quarterly_checkin_history_paginates_ten_rows_per_page_and_keeps_latest_prefill(): void
    {
        $user = User::factory()->create();
        $child = Child::create([
            'user_id' => $user->id,
            'name' => 'PagCheckKid',
            'dob' => now()->subYears(6)->toDateString(),
            'sex' => 'boy',
        ]);
        $assessment = ChildAssessment::create([
            'child_id' => $child->id,
            'model_level' => 'plus',
            'initial_weight_kg' => 18,
            'initial_height_cm' => 110,
            'current_weight_kg' => 22,
            'current_height_cm' => 118,
        ]);

        foreach (range(1, 12) as $i) {
            ChildCheckIn::create([
                'child_id' => $child->id,
                'child_assessment_id' => $assessment->id,
                'weight_kg' => 18 + $i,
                'height_cm' => 110 + $i,
                'illness_count' => $i === 12 ? 3 : 0,
                'focus_level' => 'same',
                'energy_level' => 'same',
                'life_events' => ['nothing'],
                'food_changes' => "Check-in note {$i}",
            ]);
        }

        $this->actingAs($user)
            ->get(route('check-in', ['child_id' => $child->id]))
            ->assertOk()
            ->assertSee('Showing 1 to 10 of 12 check-ins')
            ->assertSee('nb-panel-pagination');

        $this->actingAs($user)
            ->get(route('check-in', ['child_id' => $child->id, 'page' => 2]))
            ->assertOk()
            ->assertSee('Showing 11 to 12 of 12 check-ins')
            ->assertSee('Check-in note 1');
    }

    public function test_product_subscription_show_cycles_table_paginates_ten_rows_per_page(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Cycle Test Chew',
            'is_active' => true,
            'base_price' => 500,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Chews',
            'sku' => 'CYC-30',
            'price' => 500,
            'is_active' => true,
            'is_default' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 12,
            'cashfree_plan_id' => 'CF_CYC_TEST',
            'cashfree_plan_synced_at' => now(),
            'month_1_price' => 500,
            'recurring_price' => 450,
            'is_active' => true,
        ]);
        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'full_name' => $user->name,
            'phone' => '9876543210',
            'address_line_1' => '101 Main St',
            'city' => 'Surat',
            'state' => 'Gujarat',
            'postal_code' => '395001',
            'country' => 'India',
        ]);
        $sub = ProductSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'address_id' => $address->id,
            'cf_sub_reference' => 'PSUB_CYC_PAG_1',
            'cashfree_subscription_id' => 'CF_CYC_PAG_1',
            'cashfree_plan_id' => 'CF_CYC_TEST',
            'status' => 'ACTIVE',
            'cycles_completed' => 12,
            'max_cycles' => 12,
            'month_1_price' => 500,
            'recurring_price' => 450,
        ]);

        foreach (range(1, 12) as $cycle) {
            Order::factory()->for($user)->create([
                'order_number' => sprintf('ORD-CYC-%02d', $cycle),
                'product_subscription_id' => $sub->id,
                'subscription_cycle' => $cycle,
                'payment_status' => 'paid',
            ]);
        }

        $this->actingAs($user)
            ->get(route('user.product-subscriptions.index'))
            ->assertOk()
            ->assertSee('Manage monthly AutoPay deliveries, pause or resume plans, and download GST invoices.')
            ->assertSee('Total Plans')
            ->assertDontSee('Manage your NutriBuddy account from here.');

        $this->actingAs($user)
            ->get(route('user.product-subscriptions.show', $sub))
            ->assertOk()
            ->assertSee('Track AutoPay renewals, delivery cycles, and GST invoices.')
            ->assertSee('Showing 1 to 10 of 12 cycles')
            ->assertSee('nb-panel-pagination');

        $this->actingAs($user)
            ->get(route('user.product-subscriptions.show', [$sub, 'page' => 2]))
            ->assertOk()
            ->assertSee('Showing 11 to 12 of 12 cycles');
    }

    public function test_personal_info_page_renders_address_grid_with_padding(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('personal-info'))
            ->assertOk()
            ->assertSee('nb-address-grid', false)
            ->assertSee('padding: 22px !important;', false);
    }

    public function test_dashboard_overview_shows_up_to_two_recent_product_subscriptions_and_view_all_link(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create(['is_active' => true]);
        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'full_name' => $user->name,
            'phone' => '9876543210',
            'address_line_1' => '101 Main St',
            'city' => 'Surat',
            'state' => 'Gujarat',
            'postal_code' => '395001',
            'country' => 'India',
        ]);

        $subs = [];
        foreach (['First Kit', 'Second Kit', 'Third Kit'] as $idx => $name) {
            $product = Product::factory()->create([
                'category_id' => $category->id,
                'name' => $name,
                'is_active' => true,
                'base_price' => 500 + $idx * 100,
            ]);
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'name' => 'Pack ' . ($idx + 1),
                'sku' => 'SUB-' . ($idx + 1),
                'price' => 500 + $idx * 100,
                'is_active' => true,
                'is_default' => true,
            ]);
            $plan = ProductSubscriptionPlan::create([
                'product_id' => $product->id,
                'duration_months' => 3,
                'cashfree_plan_id' => 'CF_DASH_' . ($idx + 1),
                'cashfree_plan_synced_at' => now(),
                'month_1_price' => 500,
                'recurring_price' => 450,
                'is_active' => true,
            ]);
            $subs[] = ProductSubscription::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'address_id' => $address->id,
                'cf_sub_reference' => 'PSUB_DASH_' . ($idx + 1),
                'cashfree_subscription_id' => 'CF_DASH_SUB_' . ($idx + 1),
                'cashfree_plan_id' => 'CF_DASH_' . ($idx + 1),
                'status' => 'ACTIVE',
                'cycles_completed' => 1,
                'max_cycles' => 3,
                'month_1_price' => 500,
                'recurring_price' => 450,
            ]);
        }

        $html = $this->actingAs($user)
            ->get(route('userdashboard'))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, preg_match('/<section class="ud-overview-sub-card"[^>]*>.*?<\/section>/s', $html, $subSection));
        $cardHtml = $subSection[0];

        $this->assertStringContainsString('3 Active', $cardHtml);
        $this->assertStringContainsString('Third Kit', $cardHtml);
        $this->assertStringContainsString('Second Kit', $cardHtml);
        $this->assertStringNotContainsString('First Kit', $cardHtml);
        $this->assertStringContainsString('View all 3 subscriptions', $cardHtml);
        $this->assertStringContainsString(route('user.product-subscriptions.show', $subs[2]), $cardHtml);
        $this->assertStringContainsString(route('user.product-subscriptions.show', $subs[1]), $cardHtml);
    }
}
