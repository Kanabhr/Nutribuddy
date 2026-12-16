<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Ecommerce\TaxRateRequest;
use App\Models\Product;
use App\Models\ProductCashfreeSubscriptionPlan;
use App\Models\ProductSubscriptionPlan;
use App\Models\TaxRate;
use App\Services\Payments\CashfreeSubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TaxRateController extends Controller
{
    use \App\Http\Controllers\Admin\ResourceIndexFallbacks;
    public function index(): View
    {
        return view('admin.ecommerce.tax-rates.index', [
            'taxRates' => TaxRate::orderBy('sort_order')->latest('id')->get(),
        ]);
    }

    public function store(TaxRateRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);
        $validated['show_in_checkout'] = (bool) ($validated['show_in_checkout'] ?? false);

        TaxRate::create($validated);

        return back()->with('success', 'Tax rate created successfully.');
    }

    public function update(TaxRateRequest $request, TaxRate $taxRate): RedirectResponse
    {
        $validated = $request->validated();

        $validated['code'] = strtoupper(trim($validated['code']));
        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);
        $validated['show_in_checkout'] = (bool) ($validated['show_in_checkout'] ?? false);

        $previousRate = round((float) $taxRate->rate, 4);
        $taxRate->update($validated);

        if (abs($previousRate - round((float) $taxRate->rate, 4)) >= 0.0001) {
            $affectedProducts = Product::query()->where('tax_rate_id', $taxRate->id)->with('taxRate')->get();
            if ($affectedProducts->isNotEmpty()) {
                $affectedIds = $affectedProducts->pluck('id')->all();
                ProductSubscriptionPlan::query()
                    ->whereIn('product_id', $affectedIds)
                    ->each(function (ProductSubscriptionPlan $plan): void {
                        $nextVersion = max(1, (int) $plan->cashfree_plan_version) + 1;
                        $plan->forceFill([
                            'cashfree_plan_version' => $nextVersion,
                            'cashfree_plan_id' => null,
                            'cashfree_plan_synced_at' => null,
                        ])->save();
                    });

                ProductCashfreeSubscriptionPlan::query()
                    ->whereIn('product_id', $affectedIds)
                    ->each(function (ProductCashfreeSubscriptionPlan $mapping): void {
                        $nextVersion = max(1, (int) $mapping->cashfree_plan_version) + 1;
                        $mapping->forceFill([
                            'cashfree_plan_version' => $nextVersion,
                            'cashfree_plan_synced_at' => null,
                        ])->save();
                    });

                $cashfree = app(CashfreeSubscriptionService::class);
                foreach ($affectedProducts as $affectedProduct) {
                    $cashfree->syncAllPlansForProduct($affectedProduct);
                }
            }
        }

        return back()->with('success', 'Tax rate updated successfully.');
    }

    public function destroy(TaxRate $taxRate): RedirectResponse
    {
        if ($taxRate->products()->exists()) {
            return back()->with('error', 'Cannot delete tax rate while products are assigned.');
        }

        $taxRate->delete();

        return back()->with('success', 'Tax rate deleted successfully.');
    }
}
