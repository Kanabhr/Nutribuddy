<?php

namespace Tests\Feature;

use App\Models\DietSubscription;
use App\Models\Nutrition\Child;
use App\Models\Nutrition\ChildAssessment;
use App\Models\Nutrition\DietPlan;
use App\Models\Nutrition\QuestionnaireAnswer;
use App\Models\Nutrition\QuestionnaireQuestion;
use App\Models\NutritionLead;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Nutrition\DietChartGeneratorService;
use App\Services\Nutrition\NutritionLeadReviewService;
use App\Services\Nutrition\PostPaymentChartService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MonthlyRolloverAndCheckInLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function createPlusPlan(): SubscriptionPlan
    {
        return SubscriptionPlan::firstOrCreate(['slug' => 'plus'], [
            'name'            => 'Plus',
            'price'           => 299,
            'monthly_price'   => 299,
            'quarterly_price' => 799,
            'annual_price'    => 2999,
            'is_active'       => true,
        ]);
    }

    private function makeChildWithPlusAssessment(User $user): array
    {
        $child = Child::create([
            'user_id' => $user->id,
            'name'    => 'Aarav',
            'sex'     => 'boy',
        ]);

        $assessment = ChildAssessment::create([
            'child_id'          => $child->id,
            'model_level'       => 'plus',
            'current_weight_kg' => 18,
            'current_height_cm' => 106,
            'diet_type'         => 'vegetarian',
            'meal_pattern'      => '3 meals',
        ]);

        $q18 = QuestionnaireQuestion::create([
            'model'       => '2 Plus',
            'section'     => 'Preferences',
            'question'    => 'Disliked foods',
            'answer_type' => 'Text',
            'sort_order'  => 18,
            'is_optional' => true,
        ]);

        QuestionnaireAnswer::create([
            'child_assessment_id' => $assessment->id,
            'question_id'         => $q18->id,
            'answer_value'        => 'karela, brinjal',
        ]);

        return [$child, $assessment, $q18];
    }

    public function test_renewal_webhook_extends_diet_subscription_expiry_and_triggers_next_month_chart(): void
    {
        Mail::fake();
        config([
            'services.cashfree.webhook_secret' => 'test_secret_key',
            'services.cashfree.secret_key'     => 'test_secret_key',
        ]);

        $user = User::factory()->create();
        $plan = $this->createPlusPlan();
        [$child, $assessment] = $this->makeChildWithPlusAssessment($user);

        $oldExpiry = now()->addDay();
        $subscription = Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $plan->id,
            'child_id'                 => $child->id,
            'cashfree_subscription_id' => 'sub_renew_monthly_1',
            'status'                   => 'ACTIVE',
            'current_period_start'     => now()->subDays(29),
            'current_period_end'       => $oldExpiry,
        ]);

        $dietSub = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $plan->id,
            'model'                => 'Plus (Monthly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'razorpay_order_id'    => 'sub_renew_monthly_1',
            'amount_paid'          => 299,
            'starts_at'            => now()->subDays(29),
            'expires_at'           => $oldExpiry,
        ]);

        NutritionLead::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'diet_subscription_id' => $dietSub->id,
            'status'               => 'completed',
            'completed_at'         => now()->subDays(28),
        ]);

        // Month 1 approved plan ending today.
        DietPlan::create([
            'child_assessment_id' => $assessment->id,
            'version'             => 1,
            'status'              => 'active',
            'review_status'       => 'approved',
            'plan_data'           => [
                'schedule' => [
                    'start_date' => now()->subDays(30)->toDateString(),
                    'days'       => 30,
                ],
            ],
        ]);

        $capturedStartDate = null;
        $generator = \Mockery::mock(DietChartGeneratorService::class);
        $generator->shouldReceive('generateDietChart')
            ->once()
            ->withArgs(function ($argAssessment, $answers) use ($assessment, &$capturedStartDate) {
                $capturedStartDate = $answers['_start_date'] ?? null;

                return $argAssessment->is($assessment) && ($answers['_start_date'] ?? null) !== null;
            })
            ->andReturnUsing(function ($argAssessment) {
                $plan2 = DietPlan::create([
                    'child_assessment_id' => $argAssessment->id,
                    'version'             => 2,
                    'status'              => 'pending_review',
                    'review_status'       => 'pending_review',
                    'plan_data'           => [
                        'schedule' => [
                            'start_date' => now()->toDateString(),
                            'days'       => now()->daysInMonth,
                        ],
                    ],
                ]);

                return ['success' => true, 'diet_plan_id' => $plan2->id];
            });
        $this->app->instance(DietChartGeneratorService::class, $generator);

        $payload = [
            'type' => 'SUBSCRIPTION_PAYMENT_SUCCESS',
            'data' => [
                'subscription_details' => [
                    'subscription_id'     => 'sub_renew_monthly_1',
                    'subscription_status' => 'ACTIVE',
                ],
                'payment_details' => [
                    'cf_payment_id'  => 'cf_pay_month2',
                    'payment_amount' => 299.00,
                    'payment_status' => 'SUCCESS',
                ],
            ],
        ];
        $rawBody = json_encode($payload);
        $timestamp = (string) (time() * 1000);
        $signature = base64_encode(hash_hmac('sha256', $timestamp . $rawBody, 'test_secret_key', true));

        $this->call(
            'POST',
            route('cashfree.subscription.webhook'),
            [],
            [],
            [],
            [
                'HTTP_x-webhook-signature' => $signature,
                'HTTP_x-webhook-timestamp' => $timestamp,
                'CONTENT_TYPE'             => 'application/json',
            ],
            $rawBody
        )->assertOk()->assertJson(['status' => 'ok']);

        $dietSub->refresh();
        $subscription->refresh();

        // Expiry extended by ~30 days from $oldExpiry (so now + ~31 days).
        $this->assertTrue($dietSub->expires_at->greaterThan(now()->addDays(25)));
        $this->assertEquals($dietSub->expires_at->toDateString(), $subscription->current_period_end->toDateString());
        $this->assertSame(now()->toDateString(), $capturedStartDate);

        // Month 2 chart generated & lead reopened for nutritionist review.
        $this->assertSame(2, DietPlan::where('child_assessment_id', $assessment->id)->count());
        $this->assertDatabaseHas('nutrition_leads', [
            'diet_subscription_id' => $dietSub->id,
            'status'               => 'awaiting_review',
        ]);
    }

    public function test_quarterly_plan_rolls_over_month_by_month_via_artisan_command_without_duplicating_pending_plans(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlusPlan();
        [$child, $assessment] = $this->makeChildWithPlusAssessment($user);

        $dietSub = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $plan->id,
            'model'                => 'Plus (Quarterly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'amount_paid'          => 799,
            'starts_at'            => now()->subDays(31),
            'expires_at'           => now()->addDays(59),
        ]);

        NutritionLead::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'diet_subscription_id' => $dietSub->id,
            'status'               => 'completed',
            'completed_at'         => now()->subDays(30),
        ]);

        // Month 1 ended yesterday.
        DietPlan::create([
            'child_assessment_id' => $assessment->id,
            'version'             => 1,
            'status'              => 'active',
            'review_status'       => 'approved',
            'plan_data'           => [
                'schedule' => [
                    'start_date' => now()->subDays(31)->toDateString(),
                    'days'       => 30,
                ],
            ],
        ]);

        $generator = \Mockery::mock(DietChartGeneratorService::class);
        $generator->shouldReceive('generateDietChart')
            ->once()
            ->andReturnUsing(function ($argAssessment) {
                $plan2 = DietPlan::create([
                    'child_assessment_id' => $argAssessment->id,
                    'version'             => 2,
                    'status'              => 'pending_review',
                    'review_status'       => 'pending_review',
                    'plan_data'           => [
                        'schedule' => [
                            'start_date' => now()->toDateString(),
                            'days'       => 30,
                        ],
                    ],
                ]);

                return ['success' => true, 'diet_plan_id' => $plan2->id];
            });
        $this->app->instance(DietChartGeneratorService::class, $generator);

        // First command run generates Month 2.
        $this->artisan('diet:generate-monthly-charts')->assertSuccessful();
        $this->assertSame(2, DietPlan::where('child_assessment_id', $assessment->id)->count());

        // Second command run must NOT create a duplicate while Month 2 is pending_review.
        $this->artisan('diet:generate-monthly-charts')->assertSuccessful();
        $this->assertSame(2, DietPlan::where('child_assessment_id', $assessment->id)->count());
    }

    public function test_quarterly_checkin_copies_answers_triggers_updated_chart_and_exposes_notes_to_admin(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlusPlan();
        [$child, $assessment, $q18] = $this->makeChildWithPlusAssessment($user);

        $dietSub = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $plan->id,
            'model'                => 'Plus (Quarterly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'amount_paid'          => 799,
            'starts_at'            => now()->subDays(90),
            'expires_at'           => now()->addDays(90),
        ]);

        $lead = NutritionLead::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'diet_subscription_id' => $dietSub->id,
            'status'               => 'completed',
            'completed_at'         => now()->subDays(85),
        ]);

        $generator = \Mockery::mock(DietChartGeneratorService::class);
        $generator->shouldReceive('generateDietChart')
            ->once()
            ->withArgs(function (ChildAssessment $newAssessment, array $answers) use ($assessment, $q18) {
                return $newAssessment->id !== $assessment->id
                    && (float) $newAssessment->current_weight_kg === 20.5
                    && ($answers[$q18->id] ?? null) === 'karela, brinjal';
            })
            ->andReturnUsing(function (ChildAssessment $newAssessment) {
                $updatedPlan = DietPlan::create([
                    'child_assessment_id' => $newAssessment->id,
                    'version'             => 1,
                    'status'              => 'pending_review',
                    'review_status'       => 'pending_review',
                    'plan_data'           => [
                        'schedule' => [
                            'start_date' => now()->toDateString(),
                            'days'       => 30,
                        ],
                    ],
                ]);

                return ['success' => true, 'diet_plan_id' => $updatedPlan->id];
            });
        $this->app->instance(DietChartGeneratorService::class, $generator);

        $this->actingAs($user)
            ->postJson('/nutrition/check-in', [
                'child_id'      => $child->id,
                'weight_kg'     => 20.5,
                'height_cm'     => 112.0,
                'illness_count' => 1,
                'focus_level'   => 'much-better',
                'energy_level'  => 'high',
                'life_events'   => ['sport'],
                'food_changes'  => 'Stopped liking paneer this month.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $newAssessment = $child->assessments()->latest('id')->firstOrFail();
        $this->assertNotSame($assessment->id, $newAssessment->id);
        $this->assertDatabaseHas('questionnaire_answers', [
            'child_assessment_id' => $newAssessment->id,
            'question_id'         => $q18->id,
        ]);
        $this->assertDatabaseHas('nutrition_leads', [
            'id'     => $lead->id,
            'status' => 'awaiting_review',
        ]);

        $reviewData = app(NutritionLeadReviewService::class)->buildReviewData($lead->fresh());
        $this->assertNotNull($reviewData['latestCheckIn']);
        $this->assertSame('Stopped liking paneer this month.', $reviewData['latestCheckIn']->food_changes);
    }

    public function test_multi_child_user_panel_defaults_to_approved_child_and_shows_switcher_for_pending_child(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlusPlan();

        $childOne = Child::create([
            'user_id' => $user->id,
            'name'    => 'First Approved Kid',
            'sex'     => 'girl',
            'dob'     => now()->subYears(9)->toDateString(),
        ]);
        $assessmentOne = ChildAssessment::create([
            'child_id'          => $childOne->id,
            'model_level'       => 'plus',
            'current_weight_kg' => 18,
            'current_height_cm' => 106,
            'diet_type'         => 'eggetarian',
            'meal_pattern'      => '3 meals',
        ]);
        DietPlan::create([
            'child_assessment_id' => $assessmentOne->id,
            'version'             => 1,
            'status'              => 'active',
            'review_status'       => 'approved',
            'plan_data'           => [
                'schedule' => ['start_date' => now()->toDateString(), 'days' => 30],
            ],
        ]);
        DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $childOne->id,
            'subscription_plan_id' => $plan->id,
            'model'                => 'Plus (Monthly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'amount_paid'          => 299,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(30),
        ]);

        // Second child added later whose plan is still under review.
        $childTwo = Child::create([
            'user_id' => $user->id,
            'name'    => 'Second Pending Kid',
            'sex'     => 'boy',
            'dob'     => now()->subYears(28)->toDateString(),
        ]);
        $assessmentTwo = ChildAssessment::create([
            'child_id'          => $childTwo->id,
            'model_level'       => 'plus',
            'current_weight_kg' => 14,
            'current_height_cm' => 95,
            'diet_type'         => 'vegan',
            'meal_pattern'      => '3 meals',
        ]);
        DietPlan::create([
            'child_assessment_id' => $assessmentTwo->id,
            'version'             => 1,
            'status'              => 'pending_review',
            'review_status'       => 'pending_review',
            'plan_data'           => [
                'schedule' => ['start_date' => now()->toDateString(), 'days' => 30],
            ],
        ]);
        DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $childTwo->id,
            'subscription_plan_id' => $plan->id,
            'model'                => 'Plus (Monthly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'amount_paid'          => 299,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(30),
        ]);

        // Default /nutrition prefers the child with an approved chart and renders switcher for both children.
        $this->actingAs($user)
            ->get(route('nutrition.index'))
            ->assertOk()
            ->assertViewHas('child', fn ($viewChild) => $viewChild->is($childOne))
            ->assertSee('First Approved Kid')
            ->assertSee('Second Pending Kid')
            ->assertSee('Under Review');

        // Explicit /nutrition/child/{childTwo} displays child two's under-review state while keeping switcher.
        $this->actingAs($user)
            ->get(route('nutrition.child', $childTwo))
            ->assertOk()
            ->assertViewHas('child', fn ($viewChild) => $viewChild->is($childTwo))
            ->assertSee('First Approved Kid')
            ->assertSee('Second Pending Kid');

        // Dashboard, Growth Signal & Supplements also default to approved child and switch via ?child_id=.
        $this->actingAs($user)
            ->get(route('userdashboard'))
            ->assertOk()
            ->assertViewHas('dashboardChild', fn ($c) => $c->is($childOne))
            ->assertSee('Second Pending Kid');

        $this->actingAs($user)
            ->get(route('userdashboard', ['child_id' => $childTwo->id]))
            ->assertOk()
            ->assertViewHas('dashboardChild', fn ($c) => $c->is($childTwo));

        $this->actingAs($user)
            ->get(route('growth-signal'))
            ->assertOk()
            ->assertViewHas('child', fn ($c) => $c->is($childOne))
            ->assertSee('Second Pending Kid');

        $supplementHtml = $this->actingAs($user)
            ->get(route('supplement'))
            ->assertOk()
            ->assertViewHas('child', fn ($c) => $c->is($childOne))
            ->assertSee('Second Pending Kid')
            ->getContent();

        $this->assertStringContainsString('panel-supplements', $supplementHtml);

        $css = file_get_contents(public_path('assets/css/user.css'));
        $this->assertNotFalse($css);
        $this->assertStringContainsString('.panel-supplements .nbStatBox', $css);
        $this->assertStringContainsString('.panel-supplements > .user-panel-page-hero', $css);

        // Switching child on Child Profile updates the top purple hero banner dynamically.
        $this->actingAs($user)
            ->get(route('child-profile', ['child_id' => $childTwo->id]))
            ->assertOk()
            ->assertSee("Second Pending Kid&#039;s Profile", false)
            ->assertSee('<strong>28</strong>', false)
            ->assertSee('<strong>Vegan</strong>', false)
            ->assertSee(route('subscription', ['child_id' => 'new']), false)
            ->assertDontSee('cpAddModal');

        // Clicking + Add Child goes to /user/pages/subscriptions?child_id=new with "+ New Child" pre-selected.
        $this->actingAs($user)
            ->get(route('subscription', ['child_id' => 'new']))
            ->assertOk()
            ->assertViewHas('selectedChildId', 'new')
            ->assertSee('class="child-target-pill is-new active"', false);
    }

    public function test_main_website_diet_chart_shows_child_selector_and_blocks_duplicate_child_with_active_subscription(): void
    {
        $user = User::factory()->create();
        $basicPlan = SubscriptionPlan::firstOrCreate(['slug' => 'basic'], [
            'name' => 'Basic', 'price' => 0, 'monthly_price' => 0, 'is_active' => true,
        ]);
        $plusPlan = $this->createPlusPlan();
        $proPlan = SubscriptionPlan::firstOrCreate(['slug' => 'pro'], [
            'name' => 'Pro', 'price' => 499, 'monthly_price' => 499, 'is_active' => true,
        ]);

        $dob1 = now()->subYears(8)->toDateString();
        $child1 = Child::create(['user_id' => $user->id, 'name' => 'Aman Patel', 'sex' => 'boy', 'dob' => $dob1]);
        $child2 = Child::create(['user_id' => $user->id, 'name' => 'Ananya Patel', 'sex' => 'girl', 'dob' => now()->subYears(5)->toDateString()]);

        DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child1->id,
            'subscription_plan_id' => $plusPlan->id,
            'model'                => 'Plus (Quarterly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'amount_paid'          => 799,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(90),
        ]);

        // Unsubscribed child2 is auto-selected on /diet-chart alongside Aman (Plus) and + New Child.
        $this->actingAs($user)
            ->get(route('diet_chart'))
            ->assertOk()
            ->assertSee('id="siteChildTargetBar"', false)
            ->assertSee('Aman Patel')
            ->assertSee('(Plus)')
            ->assertSee('Ananya Patel')
            ->assertSee('(No Plan)')
            ->assertSee('+ New Child');

        // Give child2 an active Plus plan too so default child1 shows Active/Upgrade buttons.
        DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child2->id,
            'subscription_plan_id' => $plusPlan->id,
            'model'                => 'Plus (Monthly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'amount_paid'          => 299,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(30),
        ]);

        $this->actingAs($user)
            ->get(route('diet_chart'))
            ->assertOk()
            ->assertSee('✓ Active Plan')
            ->assertSee('✓ Included in Plus')
            ->assertSee('Upgrade to ' . $proPlan->name);

        // Duplicate-child submission without child_id matching Aman Patel's name + DOB must return 422.
        $q1 = QuestionnaireQuestion::create([
            'model' => '1 Basic', 'section' => 'Basic', 'question' => "Child's name",
            'answer_type' => 'Text', 'sort_order' => 1, 'is_optional' => false,
        ]);
        $q2 = QuestionnaireQuestion::create([
            'model' => '1 Basic', 'section' => 'Basic', 'question' => 'Age / DOB',
            'answer_type' => 'Date', 'sort_order' => 2, 'is_optional' => false,
        ]);

        $this->actingAs($user)
            ->postJson(route('api.nutrition.questionnaire.submit'), [
                'plan_slug'          => 'plus',
                'cycle'              => 'monthly',
                'q_' . $q1->id       => 'aman patel',
                'q_' . $q2->id       => $dob1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['child_id']);

        $this->assertSame(2, Child::where('user_id', $user->id)->count());
    }

    public function test_upgrading_from_paid_plus_to_pro_cancels_old_cashfree_autopay_mandate(): void
    {
        config([
            'services.cashfree.app_id'     => 'test-app',
            'services.cashfree.secret_key' => 'test-secret',
            'services.cashfree.env'        => 'sandbox',
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'https://sandbox.cashfree.com/pg/subscriptions/sub_pro_new_1' => \Illuminate\Support\Facades\Http::response([
                'subscription_id'     => 'sub_pro_new_1',
                'cf_subscription_id'  => 'cf_sub_pro_new_1',
                'subscription_status' => 'ACTIVE',
            ], 200),
            'https://sandbox.cashfree.com/pg/subscriptions/sub_plus_old_1/manage' => \Illuminate\Support\Facades\Http::response([
                'subscription_id' => 'sub_plus_old_1',
                'action'          => 'CANCEL',
                'status'          => 'SUCCESS',
            ], 200),
        ]);

        $user = User::factory()->create();
        $plusPlan = $this->createPlusPlan();
        $proPlan = SubscriptionPlan::firstOrCreate(['slug' => 'pro'], [
            'name' => 'Pro', 'price' => 499, 'monthly_price' => 499, 'is_active' => true,
        ]);
        [$child] = $this->makeChildWithPlusAssessment($user);
        $assessmentPro = ChildAssessment::create([
            'child_id'          => $child->id,
            'model_level'       => 'pro',
            'current_weight_kg' => 18,
            'current_height_cm' => 106,
            'diet_type'         => 'vegetarian',
        ]);

        $oldGwSub = Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $plusPlan->id,
            'child_id'                 => $child->id,
            'cashfree_subscription_id' => 'sub_plus_old_1',
            'status'                   => 'ACTIVE',
            'current_period_start'     => now(),
            'current_period_end'       => now()->addDays(30),
        ]);

        $oldDietSub = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $plusPlan->id,
            'model'                => 'Plus (Monthly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'razorpay_order_id'    => 'sub_plus_old_1',
            'amount_paid'          => 299,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(30),
        ]);

        $newDietSub = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $proPlan->id,
            'model'                => 'Pro (Monthly)',
            'status'               => 'pending',
            'payment_status'       => 'pending',
            'razorpay_order_id'    => 'sub_pro_new_1',
            'amount_paid'          => 499,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(30),
        ]);

        $generator = \Mockery::mock(DietChartGeneratorService::class);
        $generator->shouldReceive('generateDietChart')
            ->once()
            ->andReturn(['success' => true, 'diet_plan_id' => null]);
        $this->app->instance(DietChartGeneratorService::class, $generator);

        $this->actingAs($user)
            ->get(route('diet.payment.cashfree.return') . '?order_id=sub_pro_new_1&subscription_id=' . $newDietSub->id)
            ->assertRedirect();

        $oldDietSub->refresh();
        $oldGwSub->refresh();
        $newDietSub->refresh();

        $this->assertSame('cancelled', $oldDietSub->status);
        $this->assertNotNull($oldDietSub->cancelled_at);
        $this->assertSame('CANCELLED', $oldGwSub->status);
        $this->assertSame('active', $newDietSub->status);
        $this->assertSame('paid', $newDietSub->payment_status);

        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_contains($request->url(), '/subscriptions/sub_plus_old_1/manage')
            && ($request['action'] ?? null) === 'CANCEL');
    }

    public function test_paused_subscription_blocks_duplicate_purchase_and_shows_paused_in_storefront(): void
    {
        $user = User::factory()->create();
        $plusPlan = $this->createPlusPlan();
        $proPlan = SubscriptionPlan::firstOrCreate(['slug' => 'pro'], [
            'name' => 'Pro', 'price' => 499, 'monthly_price' => 499, 'is_active' => true,
        ]);
        [$child] = $this->makeChildWithPlusAssessment($user);

        DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $plusPlan->id,
            'model'                => 'Plus (Monthly)',
            'status'               => 'paused',
            'payment_status'       => 'paid',
            'amount_paid'          => 299,
            'starts_at'            => now()->subDays(5),
            'expires_at'           => now()->addDays(25),
        ]);

        // Re-purchasing Plus for a paused child must be blocked with a clear 422 message.
        $this->actingAs($user)
            ->postJson(route('diet.payment.create'), [
                'plan_slug' => 'plus',
                'gateway'   => 'cashfree',
                'cycle'     => 'monthly',
                'child_id'  => $child->id,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This child has a paused subscription for this plan. Please resume or cancel it from Subscriptions.');

        // Main website /diet-chart reflects the paused status on the child pill and allows upgrade.
        $this->actingAs($user)
            ->get(route('diet_chart'))
            ->assertOk()
            ->assertSee('(Plus · Paused)')
            ->assertSee('✓ Active Plan')
            ->assertSee('Upgrade to ' . $proPlan->name);
    }

    public function test_free_basic_plan_hides_pause_button_and_rejects_api_pause(): void
    {
        $user = User::factory()->create();
        $basicPlan = SubscriptionPlan::firstOrCreate(['slug' => 'basic'], [
            'name' => 'Basic', 'price' => 0, 'monthly_price' => 0, 'is_active' => true,
        ]);
        $child = Child::create(['user_id' => $user->id, 'name' => 'Free Kid', 'sex' => 'girl']);

        $basicSub = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $basicPlan->id,
            'model'                => 'Basic',
            'status'               => 'active',
            'payment_status'       => 'free',
            'amount_paid'          => 0,
            'starts_at'            => now(),
            'expires_at'           => null,
        ]);

        $this->actingAs($user)
            ->get(route('subscription'))
            ->assertOk()
            ->assertDontSee("handleSubAction('pause', {$basicSub->id})", false)
            ->assertSee("handleSubAction('cancel', {$basicSub->id})", false)
            ->assertDontSee('benefits-row', false)
            ->assertDontSee('Free Delivery')
            ->assertDontSee('Secure Billing');

        $css = file_get_contents(public_path('assets/css/user.css'));
        $this->assertNotFalse($css);
        $this->assertStringContainsString('.panel-subscription .history-table td:nth-child(6)', $css);
        $this->assertStringContainsString('.panel-subscription .cycle-switch', $css);

        $this->actingAs($user)
            ->postJson(route('subscription.pause'), ['subscription_id' => $basicSub->id])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Free Basic plans cannot be paused.');
    }

    public function test_pause_resume_and_upi_customer_paused_lifecycle_guards(): void
    {
        config([
            'services.cashfree.app_id'     => 'test-app',
            'services.cashfree.secret_key' => 'test-secret',
            'services.cashfree.env'        => 'sandbox',
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'https://sandbox.cashfree.com/pg/subscriptions/*/manage' => \Illuminate\Support\Facades\Http::response([
                'status' => 'SUCCESS',
            ], 200),
        ]);

        $user = User::factory()->create();
        $plusPlan = $this->createPlusPlan();
        [$child, $assessment] = $this->makeChildWithPlusAssessment($user);

        // Month 1 approved chart already ended yesterday so resume should immediately generate Month 2.
        DietPlan::create([
            'child_assessment_id' => $assessment->id,
            'version'             => 1,
            'status'              => 'active',
            'review_status'       => 'approved',
            'plan_data'           => [
                'schedule' => [
                    'start_date' => now()->subDays(31)->toDateString(),
                    'days'       => 30,
                ],
            ],
        ]);

        $gwSub = Subscription::create([
            'user_id'                  => $user->id,
            'plan_id'                  => $plusPlan->id,
            'child_id'                 => $child->id,
            'cashfree_subscription_id' => 'sub_pause_resume_1',
            'status'                   => 'ACTIVE',
            'current_period_start'     => now()->subDays(31),
            'current_period_end'       => now()->addDays(29),
        ]);

        $dietSub = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $plusPlan->id,
            'model'                => 'Plus (Quarterly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'razorpay_order_id'    => 'sub_pause_resume_1',
            'amount_paid'          => 799,
            'starts_at'            => now()->subDays(31),
            'expires_at'           => now()->addDays(59),
        ]);

        // 1. Pause
        $this->actingAs($user)
            ->postJson(route('subscription.pause'), ['subscription_id' => $dietSub->id])
            ->assertOk()
            ->assertJsonPath('success', true);

        $dietSub->refresh();
        $gwSub->refresh();
        $this->assertSame('paused', $dietSub->status);
        $this->assertSame('user', $dietSub->paused_by);
        $this->assertSame('PAUSED', $gwSub->status);

        // 2. Resume triggers Month 2 generation immediately.
        $generator = \Mockery::mock(DietChartGeneratorService::class);
        $generator->shouldReceive('generateDietChart')
            ->once()
            ->andReturnUsing(function (ChildAssessment $a) {
                $plan2 = DietPlan::create([
                    'child_assessment_id' => $a->id,
                    'version'             => 2,
                    'status'              => 'pending_review',
                    'review_status'       => 'pending_review',
                    'plan_data'           => [
                        'schedule' => ['start_date' => now()->toDateString(), 'days' => 30],
                    ],
                ]);

                return ['success' => true, 'diet_plan_id' => $plan2->id];
            });
        $this->app->instance(DietChartGeneratorService::class, $generator);

        $this->actingAs($user)
            ->postJson(route('subscription.resume'), ['subscription_id' => $dietSub->id])
            ->assertOk()
            ->assertJsonPath('success', true);

        $dietSub->refresh();
        $gwSub->refresh();
        $this->assertSame('active', $dietSub->status);
        $this->assertNull($dietSub->paused_by);
        $this->assertSame('ACTIVE', $gwSub->status);
        $this->assertSame(2, DietPlan::where('child_assessment_id', $assessment->id)->count());

        // 3. UPI CUSTOMER_PAUSED blocks website/API resume with NPCI/RBI message.
        $gwSub->update(['status' => 'CUSTOMER_PAUSED']);
        $dietSub->update(['status' => 'paused', 'paused_by' => 'user']);

        $this->actingAs($user)
            ->postJson(route('subscription.resume'), ['subscription_id' => $dietSub->id])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);
    }

    public function test_back_to_back_checkins_archive_previous_pending_review_chart(): void
    {
        $user = User::factory()->create();
        $plusPlan = $this->createPlusPlan();
        [$child, $assessment] = $this->makeChildWithPlusAssessment($user);

        DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $plusPlan->id,
            'model'                => 'Plus (Quarterly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'amount_paid'          => 799,
            'starts_at'            => now()->subDays(10),
            'expires_at'           => now()->addDays(80),
        ]);

        // Pre-existing unreviewed chart on initial assessment.
        $oldPendingPlan = DietPlan::create([
            'child_assessment_id' => $assessment->id,
            'version'             => 1,
            'status'              => 'pending_review',
            'review_status'       => 'pending_review',
            'plan_data'           => ['schedule' => ['start_date' => now()->toDateString(), 'days' => 30]],
        ]);

        $generator = \Mockery::mock(DietChartGeneratorService::class);
        $generator->shouldReceive('generateDietChart')
            ->once()
            ->andReturnUsing(function (ChildAssessment $newAssessment) {
                $newPlan = DietPlan::create([
                    'child_assessment_id' => $newAssessment->id,
                    'version'             => 1,
                    'status'              => 'pending_review',
                    'review_status'       => 'pending_review',
                    'plan_data'           => ['schedule' => ['start_date' => now()->toDateString(), 'days' => 30]],
                ]);

                return ['success' => true, 'diet_plan_id' => $newPlan->id];
            });
        $this->app->instance(DietChartGeneratorService::class, $generator);

        $this->actingAs($user)
            ->postJson('/nutrition/check-in', [
                'child_id'      => $child->id,
                'weight_kg'     => 19.0,
                'height_cm'     => 108.0,
                'illness_count' => 0,
                'focus_level'   => 'same',
                'energy_level'  => 'high',
                'life_events'   => ['nothing'],
            ])
            ->assertOk();

        $this->assertSame('archived', $oldPendingPlan->fresh()->status);
        $this->assertSame(
            1,
            DietPlan::whereHas('assessment', fn ($q) => $q->where('child_id', $child->id))
                ->where('status', 'pending_review')
                ->count()
        );
    }

    public function test_by_question_order_isolates_offset_question_ids_from_sort_order_collisions(): void
    {
        // Question with id=3 has sort_order=7 (Allergies array), while sort_order=3 (Gender) is absent.
        QuestionnaireQuestion::create(['id' => 1, 'model' => '1 Basic', 'section' => 'S', 'question' => 'Extra 1', 'answer_type' => 'Text', 'sort_order' => 98]);
        QuestionnaireQuestion::create(['id' => 2, 'model' => '1 Basic', 'section' => 'S', 'question' => 'Extra 2', 'answer_type' => 'Text', 'sort_order' => 99]);
        $allergiesQ = QuestionnaireQuestion::create(['id' => 3, 'model' => '1 Basic', 'section' => 'S', 'question' => 'Allergies', 'answer_type' => 'Multi', 'sort_order' => 7]);
        $favQ = QuestionnaireQuestion::create(['id' => 18, 'model' => '2 Plus', 'section' => 'S', 'question' => 'Fav', 'answer_type' => 'Text', 'sort_order' => 17]);
        $dislikeQ = QuestionnaireQuestion::create(['id' => 17, 'model' => '2 Plus', 'section' => 'S', 'question' => 'Dislike', 'answer_type' => 'Text', 'sort_order' => 18]);

        $user = User::factory()->create();
        $child = Child::create(['user_id' => $user->id, 'name' => 'OffsetKid', 'sex' => 'girl']);
        $assessment = ChildAssessment::create([
            'child_id'          => $child->id,
            'model_level'       => 'plus',
            'current_weight_kg' => 18,
            'current_height_cm' => 105,
        ]);

        $profile = app(\App\Services\Nutrition\ChildProfileService::class)->normalize($assessment, [
            $allergiesQ->id => ['Nuts & seeds'],
            $favQ->id       => 'Ragi Idli',
            $dislikeQ->id   => 'karela',
        ]);

        $this->assertSame('girl', $profile['gender']);
        $this->assertSame(['nuts'], $profile['allergies']);
        $this->assertSame(['ragi idli'], $profile['favourite_foods']);
        $this->assertSame(['karela'], $profile['disliked_foods']);
    }

    public function test_cancelled_annual_plan_continues_monthly_rollover_and_checkins_through_paid_year_but_not_superseded_plans(): void
    {
        $user = User::factory()->create();
        $plusPlan = $this->createPlusPlan();
        $proPlan = SubscriptionPlan::firstOrCreate(['slug' => 'pro'], [
            'name' => 'Pro', 'price' => 499, 'monthly_price' => 499, 'is_active' => true,
        ]);
        [$child, $assessment] = $this->makeChildWithPlusAssessment($user);

        // User bought 1-year Plus plan and cancelled AutoPay in Month 1 (330 days still paid).
        $annualSub = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $plusPlan->id,
            'model'                => 'Plus (Annually)',
            'status'               => 'cancelled',
            'cancelled_at'         => now()->subDays(5),
            'payment_status'       => 'paid',
            'amount_paid'          => 2999,
            'starts_at'            => now()->subDays(35),
            'expires_at'           => now()->addDays(330),
        ]);

        NutritionLead::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'diet_subscription_id' => $annualSub->id,
            'status'               => 'completed',
            'completed_at'         => now()->subDays(34),
        ]);

        // Month 1 approved chart ended yesterday.
        DietPlan::create([
            'child_assessment_id' => $assessment->id,
            'version'             => 1,
            'status'              => 'active',
            'review_status'       => 'approved',
            'plan_data'           => [
                'schedule' => [
                    'start_date' => now()->subDays(31)->toDateString(),
                    'days'       => 30,
                ],
            ],
        ]);

        $capturedSlugs = [];
        $generator = \Mockery::mock(DietChartGeneratorService::class);
        $generator->shouldReceive('generateDietChart')
            ->twice()
            ->withArgs(function (ChildAssessment $a, array $answers) use (&$capturedSlugs) {
                $capturedSlugs[] = $answers['_plan_slug'] ?? null;

                return ($answers['_plan_slug'] ?? null) === 'plus';
            })
            ->andReturnUsing(function (ChildAssessment $a) {
                $plan = DietPlan::create([
                    'child_assessment_id' => $a->id,
                    'version'             => (int) $a->dietPlans()->max('version') + 1,
                    'status'              => 'pending_review',
                    'review_status'       => 'pending_review',
                    'plan_data'           => [
                        'schedule' => [
                            'start_date' => now()->toDateString(),
                            'days'       => now()->daysInMonth,
                        ],
                    ],
                ]);

                return ['success' => true, 'diet_plan_id' => $plan->id];
            });
        $this->app->instance(DietChartGeneratorService::class, $generator);

        // 1. Month 2 rollover generates even though AutoPay is cancelled (because 330 paid days remain).
        $this->artisan('diet:generate-monthly-charts')->assertSuccessful();
        $month2Plan = DietPlan::where('child_assessment_id', $assessment->id)->latest('id')->firstOrFail();
        $this->assertSame('pending_review', $month2Plan->review_status);

        // 2. Quarterly Check-in during cancelled 1-year term ALSO triggers updated chart.
        $this->actingAs($user)
            ->postJson('/nutrition/check-in', [
                'child_id'      => $child->id,
                'weight_kg'     => 19.5,
                'height_cm'     => 110.0,
                'illness_count' => 0,
                'focus_level'   => 'much-better',
                'energy_level'  => 'high',
                'life_events'   => ['nothing'],
            ])
            ->assertOk();

        $this->assertSame(['plus', 'plus'], $capturedSlugs);

        // 3. If superseded by a newer Pro plan on the same child, cancelled Plus is no longer eligible.
        DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $proPlan->id,
            'model'                => 'Pro (Monthly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'amount_paid'          => 499,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(30),
        ]);
        $this->assertFalse($annualSub->fresh()->isCancelledWithRemainingPaidTerm());
    }

    public function test_diet_subscription_invoice_renders_clean_pdf_and_blocks_other_parents(): void
    {
        $owner = User::factory()->create(['name' => 'Customer 6270', 'email' => '', 'phone' => '6261116270']);
        $other = User::factory()->create();
        $plan = SubscriptionPlan::firstOrCreate(['slug' => 'pro'], [
            'name'            => 'Pro',
            'price'           => 499,
            'monthly_price'   => 499,
            'quarterly_price' => 2499,
            'annual_price'    => 7999,
            'is_active'       => true,
        ]);
        $child = Child::create([
            'user_id' => $owner->id,
            'name'    => 'Adarsh Vishwakarma',
            'dob'     => now()->subYears(7)->toDateString(),
            'sex'     => 'boy',
        ]);
        $subscription = DietSubscription::create([
            'user_id'              => $owner->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $plan->id,
            'model'                => 'Pro (Quarterly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'amount_paid'          => 2499,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(90),
        ]);

        $html = view('pdf.invoices.diet-subscription', [
            'subscription'  => $subscription->load(['user', 'child', 'subscriptionPlan']),
            'invoiceNumber' => 'NB-DIET-' . $subscription->id,
        ])->render();

        $this->assertStringContainsString('Diet Chart Subscription Receipt', $html);
        $this->assertStringContainsString('Adarsh Vishwakarma', $html);
        $this->assertStringContainsString('Total Paid', $html);
        $this->assertStringNotContainsString('data:image/svg+xml', $html);

        $response = $this->actingAs($owner)
            ->get(route('diet-subscriptions.invoice-download', $subscription));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());

        $this->actingAs($other)
            ->get(route('diet-subscriptions.invoice-download', $subscription))
            ->assertForbidden();
    }

    public function test_subscription_page_moves_renew_pause_cancel_into_dynamic_bottom_manage_zone(): void
    {
        $user = User::factory()->create();
        $plusPlan = $this->createPlusPlan();
        $proPlan = SubscriptionPlan::create([
            'name'            => 'Pro',
            'slug'            => 'pro',
            'price'           => 999,
            'monthly_price'   => 999,
            'quarterly_price' => 2499,
            'annual_price'    => 7999,
            'is_active'       => true,
        ]);

        $childOne = Child::create(['user_id' => $user->id, 'name' => 'Aarav', 'dob' => now()->subYears(6)->toDateString(), 'sex' => 'boy']);
        $childTwo = Child::create(['user_id' => $user->id, 'name' => 'Diya', 'dob' => now()->subYears(8)->toDateString(), 'sex' => 'girl']);

        $renewDateOne = now()->addDays(25);
        $renewDateTwo = now()->addDays(50);

        $subOne = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $childOne->id,
            'subscription_plan_id' => $plusPlan->id,
            'model'                => 'Plus',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'razorpay_order_id'    => 'sub_child_one',
            'amount_paid'          => 799,
            'starts_at'            => now()->subDays(5),
            'expires_at'           => $renewDateOne,
        ]);

        $subTwo = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $childTwo->id,
            'subscription_plan_id' => $proPlan->id,
            'model'                => 'Pro',
            'status'               => 'paused',
            'payment_status'       => 'paid',
            'razorpay_order_id'    => 'sub_child_two',
            'amount_paid'          => 999,
            'starts_at'            => now()->subDays(10),
            'expires_at'           => $renewDateTwo,
        ]);

        $html = $this->actingAs($user)
            ->get(route('subscription', ['child_id' => $childOne->id]))
            ->assertOk()
            ->getContent();

        // Top .current-plan banner cards must not appear anymore.
        $this->assertStringNotContainsString('class="current-plan"', $html);

        // Child 1's bottom manage card is visible initially with Renew date, Pause, and Cancel.
        $this->assertStringContainsString('data-manage-sub="' . $subOne->id . '"', $html);
        $this->assertStringContainsString('data-sub-child-id="' . $childOne->id . '"', $html);
        $this->assertStringContainsString('Renews on ' . $renewDateOne->format('M d, Y'), $html);
        $this->assertStringContainsString("handleSubAction('pause', {$subOne->id})", $html);
        $this->assertStringContainsString("handleSubAction('cancel', {$subOne->id})", $html);

        // Child 2's manage card is also present (hidden until Child 2 pill is selected) with Resume & Valid till date.
        $this->assertStringContainsString('data-manage-sub="' . $subTwo->id . '"', $html);
        $this->assertStringContainsString('data-sub-child-id="' . $childTwo->id . '"', $html);
        $this->assertStringContainsString('Valid till ' . $renewDateTwo->format('M d, Y'), $html);
        $this->assertStringContainsString("handleSubAction('resume', {$subTwo->id})", $html);
        $this->assertStringContainsString("handleSubAction('cancel', {$subTwo->id})", $html);
    }

    public function test_pending_questionnaire_banner_ignores_unpaid_pending_and_deduplicates_per_child(): void
    {
        $user = User::factory()->create();
        $proPlan = SubscriptionPlan::create([
            'name'            => 'Pro',
            'slug'            => 'pro',
            'price'           => 999,
            'monthly_price'   => 999,
            'quarterly_price' => 2499,
            'annual_price'    => 7999,
            'is_active'       => true,
        ]);

        $unpaidChild = Child::create(['user_id' => $user->id, 'name' => 'UnpaidKid', 'dob' => now()->subYears(5)->toDateString(), 'sex' => 'girl']);
        ChildAssessment::create(['child_id' => $unpaidChild->id, 'model_level' => 'basic']);
        DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $unpaidChild->id,
            'subscription_plan_id' => $proPlan->id,
            'model'                => 'Pro (Monthly)',
            'status'               => 'pending',
            'payment_status'       => 'pending',
            'amount_paid'          => 999,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(30),
        ]);

        $paidChild = Child::create(['user_id' => $user->id, 'name' => 'PaidKid', 'dob' => now()->subYears(6)->toDateString(), 'sex' => 'boy']);
        ChildAssessment::create(['child_id' => $paidChild->id, 'model_level' => 'basic']);
        DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $paidChild->id,
            'subscription_plan_id' => $proPlan->id,
            'model'                => 'Pro (Monthly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'amount_paid'          => 999,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(30),
        ]);
        DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $paidChild->id,
            'subscription_plan_id' => $proPlan->id,
            'model'                => 'Pro (Quarterly)',
            'status'               => 'paused',
            'payment_status'       => 'paid',
            'amount_paid'          => 2499,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(90),
        ]);

        $html = $this->actingAs($user)
            ->get(route('subscription'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Your payment for UnpaidKid was successful!', $html);
        $this->assertSame(1, substr_count($html, 'Your payment for PaidKid was successful!'));
    }

    public function test_subscription_billing_history_paginates_ten_rows_per_page(): void
    {
        $user = User::factory()->create();
        $plusPlan = $this->createPlusPlan();
        $child = Child::create([
            'user_id' => $user->id,
            'name'    => 'HistKid',
            'dob'     => now()->subYears(7)->toDateString(),
            'sex'     => 'boy',
        ]);

        foreach (range(1, 11) as $i) {
            DietSubscription::create([
                'user_id'              => $user->id,
                'child_id'             => $child->id,
                'subscription_plan_id' => $plusPlan->id,
                'model'                => 'Plus (Monthly)',
                'status'               => 'cancelled',
                'payment_status'       => 'paid',
                'amount_paid'          => 799,
                'starts_at'            => now()->subDays(20 - $i),
                'expires_at'           => now()->subDays(1),
            ]);
        }

        $activeSub = DietSubscription::create([
            'user_id'              => $user->id,
            'child_id'             => $child->id,
            'subscription_plan_id' => $plusPlan->id,
            'model'                => 'Plus (Monthly)',
            'status'               => 'active',
            'payment_status'       => 'paid',
            'razorpay_order_id'    => 'sub_hist_active',
            'amount_paid'          => 799,
            'starts_at'            => now(),
            'expires_at'           => now()->addDays(29),
        ]);

        $pageOne = $this->actingAs($user)->get(route('subscription'));
        $pageOne->assertOk()
            ->assertSee('Showing 1 to 10 of 12 entries')
            ->assertSee('history-pagination');

        $pageTwo = $this->actingAs($user)->get(route('subscription', ['page' => 2]));
        $pageTwo->assertOk()
            ->assertSee('Showing 11 to 12 of 12 entries')
            ->assertSee('data-manage-sub="' . $activeSub->id . '"', false);
    }
}
