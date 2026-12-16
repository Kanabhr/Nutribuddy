<?php

namespace App\Services\Nutrition;

use App\Models\DietSubscription;
use App\Models\SubscriptionPlan;
use App\Services\Payments\CashfreeSubscriptionService;

class SubscriptionPlanService
{
    /** @param array<string, mixed> $validated */
    public function create(array $validated, bool $isActive): SubscriptionPlan
    {
        $features = collect(preg_split('/\R/', (string) ($validated['features_text'] ?? '')))
            ->map(fn (string $feature) => trim($feature))
            ->filter()
            ->map(fn (string $feature) => mb_substr($feature, 0, 255))
            ->values()
            ->all();
        unset($validated['features_text']);

        return SubscriptionPlan::create([
            ...$validated,
            'features' => $features,
            'is_active' => $isActive,
        ]);
    }

    public function find(int $id): SubscriptionPlan
    {
        return SubscriptionPlan::findOrFail($id);
    }

    /** @return array<string, mixed> */
    public function listingData(): array
    {
        $plans = SubscriptionPlan::query()
            ->withCount('dietSubscriptions')
            ->orderBy('id')
            ->get();

        $summary = DietSubscription::query()
            ->selectRaw("
                COUNT(*) as total_purchases,
                COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN amount_paid ELSE 0 END), 0) as total_revenue,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_subscriptions
            ")
            ->first();

        return [
            'plans' => $plans,
            'totalPlans' => $plans->count(),
            'totalPurchases' => (int) ($summary->total_purchases ?? 0),
            'totalRevenue' => (float) ($summary->total_revenue ?? 0),
            'activeSubscriptions' => (int) ($summary->active_subscriptions ?? 0),
            'planPurchasesData' => $plans->pluck('diet_subscriptions_count', 'name')->toArray(),
        ];
    }

    /** @param array<string, mixed> $validated */
    public function update(SubscriptionPlan $plan, array $validated, bool $isActive): void
    {
        $plan->update([
            'name' => $validated['name'],
            'monthly_price' => $validated['monthly_price'] ?? null,
            'quarterly_price' => $validated['quarterly_price'] ?? null,
            'annual_price' => $validated['annual_price'] ?? null,
            'is_active' => $isActive,
        ]);

        app(CashfreeSubscriptionService::class)->syncDietPlanCycles($plan->fresh());
    }

    public function delete(SubscriptionPlan $plan): bool
    {
        if ($plan->dietSubscriptions()->exists()) {
            return false;
        }

        return (bool) $plan->delete();
    }
}
