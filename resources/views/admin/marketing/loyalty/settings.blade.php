@extends('layouts.admin')
@php
    $title = 'Loyalty Settings';
    $subTitle = 'Manage NB Coins earning and redemption rules';
@endphp

@section('content')
<style>
    .coin-input-group {
        display: flex;
        align-items: stretch;
        border: 1.5px solid #e2e8f0;
        border-radius: 10px;
        overflow: hidden;
        background: #fff;
        transition: border-color 0.2s;
    }
    .coin-input-group:focus-within {
        border-color: #be185d;
        box-shadow: 0 0 0 3px rgba(190,24,93,0.08);
    }
    .coin-input-group .coin-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 0 14px;
        background: #fdf2f8;
        color: #be185d;
        font-size: 18px;
        border-right: 1.5px solid #e2e8f0;
        flex-shrink: 0;
    }
    .coin-input-group .coin-icon.warning {
        background: #fffbeb;
        color: #d97706;
        border-right: 1.5px solid #e2e8f0;
    }
    .coin-input-group input {
        border: none !important;
        box-shadow: none !important;
        outline: none !important;
        border-radius: 0 !important;
        flex: 1;
        padding: 10px 14px;
        font-size: 0.95rem;
        background: transparent;
    }
    .coin-input-group .coin-suffix {
        display: flex;
        align-items: center;
        padding: 0 14px;
        background: #f8fafc;
        color: #64748b;
        font-size: 0.82rem;
        font-weight: 600;
        border-left: 1.5px solid #e2e8f0;
        white-space: nowrap;
        flex-shrink: 0;
    }
</style>

<div class="row g-4">
    <div class="col-12">
        <div class="card border-0 radius-12 mb-24">
            <div class="card-header bg-base border-bottom py-16 px-24">
                <h5 class="card-title mb-0">NB Coins Configuration</h5>
            </div>
            <div class="card-body p-24">

                <form action="{{ route('admin.ecommerce.loyalty.settings.update') }}" method="POST">
                    @csrf
                    <div class="row g-4">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Conversion Rate (Coins to INR)</label>
                            <div class="coin-input-group">
                                <span class="coin-icon">
                                    <iconify-icon icon="solar:money-bag-outline"></iconify-icon>
                                </span>
                                <input type="number" name="loyalty_conversion_rate"
                                    value="{{ old('loyalty_conversion_rate', $settings['loyalty_conversion_rate']) }}"
                                    class="form-control" placeholder="e.g. 10">
                                <span class="coin-suffix">Coins = ₹1</span>
                            </div>
                            <p class="text-xs text-secondary-light mt-2">Example: If set to 10, then 100 coins = ₹10 discount.</p>
                            @error('loyalty_conversion_rate')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">Coins Discount Percentage</label>
                            <div class="coin-input-group">
                                <span class="coin-icon warning">
                                    <iconify-icon icon="solar:bag-check-outline"></iconify-icon>
                                </span>
                                <input type="number" name="loyalty_discount_percentage"
                                    value="{{ old('loyalty_discount_percentage', $settings['loyalty_discount_percentage'] ?? 10) }}"
                                    class="form-control" placeholder="e.g. 10" min="0" max="100">
                                <span class="coin-suffix">% of Order Total</span>
                            </div>
                            <p class="text-xs text-secondary-light mt-2">Maximum percentage of order value that can be discounted using coins.</p>
                            @error('loyalty_discount_percentage')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>



                        <div class="col-md-6">
                            <label class="form-label fw-bold">Coins Earned (% of cart value)</label>
                            <div class="coin-input-group">
                                <span class="coin-icon">
                                    <iconify-icon icon="solar:medal-ribbons-star-outline"></iconify-icon>
                                </span>
                                <input type="number" name="loyalty_earn_percent" step="0.01" min="0" max="100"
                                    value="{{ old('loyalty_earn_percent', $settings['loyalty_earn_percent'] ?? 0.5) }}"
                                    class="form-control" placeholder="e.g. 0.5">
                                <span class="coin-suffix">% of cart value</span>
                            </div>
                            <p class="text-xs text-secondary-light mt-2">Value percentage of the product total before coupon, coins and other discounts. Shipping and COD fee earn nothing. Example: 0.5 with 10 coins = ₹1 gives 5 coins per ₹100.</p>
                            @error('loyalty_earn_percent')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">Max Redeemable Coins Cap (Per Order)</label>
                            <div class="coin-input-group">
                                <span class="coin-icon warning">
                                    <iconify-icon icon="solar:shield-check-outline"></iconify-icon>
                                </span>
                                <input type="number" name="loyalty_max_redeemable_coins" min="0"
                                    value="{{ old('loyalty_max_redeemable_coins', $settings['loyalty_max_redeemable_coins'] ?? 0) }}"
                                    class="form-control" placeholder="0 = no fixed coin cap">
                                <span class="coin-suffix">Coins (0 = Unlimited)</span>
                            </div>
                            <p class="text-xs text-secondary-light mt-2">Optional hard cap on coins per order on top of the % limit. Set 0 to allow full percentage-based redemption.</p>
                            @error('loyalty_max_redeemable_coins')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">Pending Coin Unlock Window (Return Window)</label>
                            <div class="coin-input-group">
                                <span class="coin-icon">
                                    <iconify-icon icon="solar:clock-circle-outline"></iconify-icon>
                                </span>
                                <input type="number" name="return_window_days" min="0" max="90"
                                    value="{{ old('return_window_days', $settings['return_window_days'] ?? 7) }}"
                                    class="form-control" placeholder="e.g. 7">
                                <span class="coin-suffix">Days after delivery</span>
                            </div>
                            <p class="text-xs text-secondary-light mt-2">Days after delivery before pending order coins unlock. Set 0 on UAT/staging for immediate eligibility after delivery.</p>
                            @error('return_window_days')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">Coin Expiry Duration</label>
                            <div class="coin-input-group">
                                <span class="coin-icon warning">
                                    <iconify-icon icon="solar:calendar-outline"></iconify-icon>
                                </span>
                                <input type="number" name="coin_expiry_months" min="1" max="60"
                                    value="{{ old('coin_expiry_months', $settings['coin_expiry_months'] ?? 6) }}"
                                    class="form-control" placeholder="e.g. 6">
                                <span class="coin-suffix">Months</span>
                            </div>
                            <p class="text-xs text-secondary-light mt-2">Validity of unlocked/credited coin lots before unused coins expire.</p>
                            @error('coin_expiry_months')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-bold">System Status</label>
                            <div class="d-flex align-items-center gap-3 mt-1">
                                <input type="hidden" name="loyalty_enabled" value="0">
                                <div class="form-check form-switch d-flex align-items-center gap-2 p-0 m-0">
                                    <input class="form-check-input m-0 float-none" type="checkbox" name="loyalty_enabled" value="1" id="loyalty_enabled" {{ $settings['loyalty_enabled'] ? 'checked' : '' }}>
                                    <label class="form-check-label m-0" for="loyalty_enabled">Enable NB Coins System</label>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 mt-4 d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary-600 px-32 d-inline-flex align-items-center gap-2">
                                <iconify-icon icon="solar:check-read-outline" style="font-size: 20px;"></iconify-icon> Update Loyalty Rules
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
