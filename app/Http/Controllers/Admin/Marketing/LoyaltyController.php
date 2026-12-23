<?php

namespace App\Http\Controllers\Admin\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Marketing\UpdateLoyaltySettingsRequest;
use App\Models\CoinTransaction;
use App\Models\Setting;
use App\Services\Loyalty\CoinLedgerService;
use App\Services\Loyalty\CoinRewardCalculator;
use App\Support\StorefrontCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LoyaltyController extends Controller
{
    public function settings()
    {
        $policy = CoinRewardCalculator::policy();

        $settings = [
            'loyalty_conversion_rate' => $policy['conversion_rate'],
            'loyalty_discount_percentage' => $policy['max_redemption_percent'],
            'loyalty_enabled' => $policy['enabled'] ? 1 : 0,
            'loyalty_earn_percent' => $policy['earn_percent'],
            'loyalty_max_redeemable_coins' => $policy['max_redeemable_coins'],
            'return_window_days' => $policy['return_window_days'],
            'coin_expiry_months' => $policy['expiry_months'],
        ];

        return view('admin.marketing.loyalty.settings', compact('settings'));
    }

    public function updateSettings(UpdateLoyaltySettingsRequest $request): RedirectResponse
    {
        Setting::set('loyalty_conversion_rate', $request->loyalty_conversion_rate);
        Setting::set('loyalty_discount_percentage', $request->loyalty_discount_percentage);
        // Keep legacy override key synced so PricingService always reflects the saved admin %.
        Setting::set('loyalty_max_redemption_percent', $request->loyalty_discount_percentage);
        Setting::set('loyalty_enabled', $request->loyalty_enabled);

        if ($request->filled('loyalty_earn_percent')) {
            Setting::set(CoinRewardCalculator::EARN_PERCENT_KEY, $request->loyalty_earn_percent);
        }
        if ($request->filled('loyalty_max_redeemable_coins')) {
            Setting::set('loyalty_max_redeemable_coins', (int) $request->loyalty_max_redeemable_coins);
        }
        if ($request->filled('return_window_days')) {
            Setting::set('return_window_days', (int) $request->return_window_days);
        }
        if ($request->filled('coin_expiry_months')) {
            Setting::set('coin_expiry_months', (int) $request->coin_expiry_months);
        }

        StorefrontCache::forgetSettings();
        StorefrontCache::forgetPdpStatic();

        return back()->with('success', 'Loyalty settings updated successfully.');
    }

    public function transactions()
    {
        $transactions = CoinTransaction::with(['user', 'order'])->latest('id')->paginate(20);
        $liability = app(CoinLedgerService::class)->liabilitySummary();
        $canUseUatMaturity = ! app()->isProduction();

        return view('admin.marketing.loyalty.transactions', compact('transactions', 'liability', 'canUseUatMaturity'));
    }

    public function unlockPending(CoinLedgerService $ledger): RedirectResponse
    {
        $res = $ledger->unlockDueCoins();

        return back()->with('success', "Processed pending coins: {$res['unlocked']} unlocked, {$res['cancelled']} cancelled, {$res['waiting']} still waiting.");
    }

    public function expireDue(CoinLedgerService $ledger): RedirectResponse
    {
        $expired = $ledger->expireDueCoins();

        return back()->with('success', "Expired {$expired} due coins.");
    }

    public function matureTransaction(CoinTransaction $transaction, CoinLedgerService $ledger): RedirectResponse
    {
        abort_if(app()->isProduction(), 403, 'Early maturity override is disabled in production.');

        $outcome = $ledger->forceMatureLot((int) $transaction->id, auth('admin')->user());

        return back()->with(
            $outcome === 'unlocked' ? 'success' : 'error',
            $outcome === 'unlocked'
                ? "Matured {$transaction->amount} pending coins for customer."
                : "Could not mature transaction (status: {$outcome})."
        );
    }

    public function expireTransaction(CoinTransaction $transaction, CoinLedgerService $ledger): RedirectResponse
    {
        abort_if(app()->isProduction(), 403, 'Manual expiry trigger is disabled in production.');

        $expired = $ledger->forceExpireLot((int) $transaction->id);

        return back()->with(
            $expired > 0 ? 'success' : 'error',
            $expired > 0 ? "Expired {$expired} coins from lot #{$transaction->id}." : 'No unexpired available coins left in this lot.'
        );
    }
}
