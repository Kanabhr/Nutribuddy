<?php

namespace Tests\Feature;

use App\Models\DietSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPanelNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_navigation_stays_in_the_sidebar_on_user_panel_pages(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('userdashboard'));

        $response->assertOk();
        preg_match('/<ul class="nav-links">(.*?)<\/ul>/s', $response->getContent(), $matches);

        $this->assertNotEmpty($matches[1] ?? null, 'The desktop navigation list was not rendered.');
        $this->assertStringContainsString('Ingredients', $matches[1]);
        $this->assertStringNotContainsString('Overview', $matches[1]);
        $this->assertStringNotContainsString('Meal Plan', $matches[1]);
        $this->assertStringNotContainsString('Growth Signals', $matches[1]);
        $this->assertStringContainsString('Overview', $response->getContent());
        $this->assertStringNotContainsString('Meal Plan', $response->getContent());
    }

    public function test_dashboard_header_does_not_show_the_quarterly_check_in_button(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('userdashboard'))
            ->assertOk()
            ->assertDontSee('btn-quarterly')
            ->assertSee('Quarterly Check-in');
    }

    public function test_dashboard_hides_the_static_sample_diet_section(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('userdashboard'))
            ->assertOk()
            ->assertDontSee('Good morning, Priya')
            ->assertDontSee('Greeshma — Summer Season Plan')
            ->assertDontSee('Turmeric milk')
            ->assertDontSee("Arjun's Health Score");
    }

    public function test_dashboard_quick_actions_use_icons_and_link_to_their_pages(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('userdashboard'));
        $response->assertOk();

        preg_match_all('/<a href="([^"]+)" class="qa-btn d[3-6]">.*?<\/a>/s', $response->getContent(), $matches);

        $this->assertSame([
            route('product'),
            route('order'),
            route('my-coupons'),
            route('nutrition.index'),
        ], $matches[1]);
        $this->assertSame(4, substr_count(implode('', $matches[0]), 'class="qa-icon"'));
    }

    public function test_health_score_card_offers_assessment_when_the_user_has_not_taken_one(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('userdashboard'))
            ->assertOk()
            ->assertSee('Take Assessment')
            ->assertSee('href="' . route('user.assessment.index') . '"', false);
    }

    public function test_mobile_menu_includes_all_desktop_user_panel_links_above_global_links(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get(route('userdashboard'));
        $response->assertOk();

        $html = $response->getContent();
        $mobileStart = strpos($html, 'id="mobileMenu"');
        $mobileEnd = strpos($html, 'id="cart-popup"');
        $this->assertNotFalse($mobileStart);
        $this->assertNotFalse($mobileEnd);

        $mobileMenuHtml = substr($html, $mobileStart, $mobileEnd - $mobileStart);

        $expectedDesktopRoutes = [
            route('userdashboard'),
            route('wallet'),
            route('order'),
            route('user.orders.returns.index'),
            route('user.invoices.index'),
            route('user.product-subscriptions.index'),
            route('user.reviews.index'),
            route('user.support-tickets'),
            route('child-profile'),
            route('nutrition.index'),
            route('supplement'),
            route('check-in'),
            route('subscription'),
            route('user.assessment.index'),
            route('user.assessment.history'),
            route('personal-info'),
            route('my-coupons'),
            route('frontend.logout'),
        ];

        foreach ($expectedDesktopRoutes as $expectedUrl) {
            $this->assertStringContainsString($expectedUrl, $mobileMenuHtml);
        }

        $this->assertStringNotContainsString(route('growth-signal'), $html);

        $this->assertStringContainsString('ORDERS &amp; PRODUCTS', $mobileMenuHtml);
        $this->assertStringContainsString('Diet Chart Subscription', $mobileMenuHtml);
        $this->assertStringNotContainsString('GLOBAL', $mobileMenuHtml);
        $this->assertStringNotContainsString(route('contact'), $mobileMenuHtml);
        $this->assertStringContainsString('mobile-logout-cta', $mobileMenuHtml);

        $ordersPos = strpos($mobileMenuHtml, 'ORDERS &amp; PRODUCTS');
        $dietPos = strpos($mobileMenuHtml, 'DIET CHART');
        $assessmentPos = strpos($mobileMenuHtml, 'HEALTH ASSESSMENT');
        $accountPos = strpos($mobileMenuHtml, 'ACCOUNT');
        $logoutPos = strpos($mobileMenuHtml, 'mobile-logout-cta');

        $this->assertLessThan($dietPos, $ordersPos);
        $this->assertLessThan($assessmentPos, $dietPos);
        $this->assertLessThan($accountPos, $assessmentPos);
        $this->assertLessThan($logoutPos, $accountPos);
    }

    public function test_storefront_mobile_menu_shows_global_links_and_contact_cta(): void
    {
        $homeHtml = $this->get(route('home'))->assertOk()->getContent();
        $homeStart = strpos($homeHtml, 'id="mobileMenu"');
        $homeEnd = strpos($homeHtml, 'id="cart-popup"');
        $this->assertNotFalse($homeStart);
        $this->assertNotFalse($homeEnd);

        $homeMobileMenuHtml = substr($homeHtml, $homeStart, $homeEnd - $homeStart);
        $this->assertStringContainsString('GLOBAL', $homeMobileMenuHtml);
        $this->assertStringContainsString(route('contact'), $homeMobileMenuHtml);
        $this->assertStringNotContainsString('mobile-logout-cta', $homeMobileMenuHtml);
    }

    public function test_growth_signals_menu_and_page_are_hidden_unless_diet_subscription_is_active(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('userdashboard'))
            ->assertOk()
            ->assertDontSee(route('growth-signal'), false);

        $this->actingAs($user)
            ->get(route('growth-signal'))
            ->assertRedirect(route('subscription'));

        $plan = SubscriptionPlan::firstOrCreate(['slug' => 'plus'], [
            'name' => 'Plus',
            'price' => 299,
            'monthly_price' => 299,
            'is_active' => true,
        ]);

        DietSubscription::create([
            'user_id' => $user->id,
            'subscription_plan_id' => $plan->id,
            'model' => 'Plus (Monthly)',
            'status' => 'active',
            'payment_status' => 'paid',
            'amount_paid' => 299,
            'starts_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);

        $this->actingAs($user)
            ->get(route('userdashboard'))
            ->assertOk()
            ->assertSee(route('growth-signal'), false);

        $this->actingAs($user)
            ->get(route('growth-signal'))
            ->assertOk();
    }

    public function test_diet_chart_and_health_assessment_sidebar_dropdowns_are_open_by_default(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get(route('userdashboard'))
            ->assertOk()
            ->assertSee('<div class="nav-group-links" id="sidebarDietLinks">', false)
            ->assertSee('<div class="nav-group-links" id="sidebarAssessmentLinks">', false)
            ->getContent();

        $this->assertDoesNotMatchRegularExpression('/id="sidebarDietLinks"[^>]*hidden/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="sidebarAssessmentLinks"[^>]*hidden/', $html);
        $this->assertMatchesRegularExpression('/aria-expanded="true"\s+aria-controls="sidebarDietLinks"/', $html);
        $this->assertMatchesRegularExpression('/aria-expanded="true"\s+aria-controls="sidebarAssessmentLinks"/', $html);
    }
}
