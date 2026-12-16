<?php

namespace App\Http\Controllers\Frontend\Account;

use App\Http\Controllers\Controller;
use App\Models\DietSubscription;
use App\Models\Nutrition\DietPlan;
use App\Models\ProductSubscription;
use App\Services\Nutrition\NutritionPageService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserDashboardController extends Controller
{
    public function index(Request $request, NutritionPageService $nutritionPages): View
    {
        $user = auth()->user();
        $recentReviews = $user->reviews()
            ->with('product.primaryImage')
            ->latest()
            ->limit(2)
            ->get();

        $selection = $nutritionPages->resolveChildSelection((int) $user->id, $request->query('child_id'));
        $dashboardChildren = $selection['children'];
        $childPlanStatuses = $selection['statuses'];
        $dashboardChild = $selection['child'] ?? $dashboardChildren->first();
        $dashboardAssessment = $dashboardChild?->assessments()->latest('id')->first();
        $dashboardDietPlan = $dashboardChild
            ? DietPlan::whereHas('assessment', fn ($query) => $query->where('child_id', $dashboardChild->id))
                ->where('status', 'active')
                ->where('review_status', 'approved')
                ->latest('id')
                ->first()
            : null;
        $dashboardLatestPlan = $dashboardDietPlan ?: ($dashboardChild
            ? DietPlan::whereHas('assessment', fn ($query) => $query->where('child_id', $dashboardChild->id))
                ->latest('id')
                ->first()
            : null);
        $dashboardDietSubscription = $dashboardChild
            ? DietSubscription::with('subscriptionPlan')
                ->where('child_id', $dashboardChild->id)
                ->where('payment_status', 'paid')
                ->latest('id')
                ->first()
            : null;

        $activeProductSubscriptionsCount = ProductSubscription::where('user_id', $user->id)
            ->where('status', 'ACTIVE')
            ->count();
        $totalProductSubscriptionsCount = ProductSubscription::where('user_id', $user->id)->count();
        $recentProductSubscriptions = ProductSubscription::with([
            'product.primaryImage',
            'product.images',
            'variant',
            'plan',
        ])
            ->where('user_id', $user->id)
            ->orderByRaw("CASE WHEN UPPER(status) = 'ACTIVE' THEN 0 ELSE 1 END")
            ->latest('id')
            ->limit(2)
            ->get();
        $featuredProductSubscription = $recentProductSubscriptions->first();

        return view('frontend.account.dashboard', compact(
            'recentReviews',
            'dashboardChild',
            'dashboardChildren',
            'childPlanStatuses',
            'dashboardAssessment',
            'dashboardDietPlan',
            'dashboardLatestPlan',
            'dashboardDietSubscription',
            'activeProductSubscriptionsCount',
            'totalProductSubscriptionsCount',
            'recentProductSubscriptions',
            'featuredProductSubscription'
        ));
    }
}
