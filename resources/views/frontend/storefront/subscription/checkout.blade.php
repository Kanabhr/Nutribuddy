@extends('layouts.main')
@section('title', 'Subscribe & Save Checkout - NutriBuddy')

@section('content')
<div style="background:#faf8f5;min-height:85vh;padding:40px 16px;">
    <div style="max-width:980px;margin:0 auto;">
        <div style="margin-bottom:28px;">
            <a href="{{ route('product.show', $product->slug) }}" style="color:#64748b;font-size:0.88rem;text-decoration:none;font-weight:600;">&larr; Back to {{ $product->name }}</a>
            <h1 style="font-family:'DM Sans',sans-serif;font-size:1.85rem;color:#1e293b;margin:8px 0 4px;font-weight:800;">
                Subscribe &amp; Save Checkout
            </h1>
            <p style="color:#64748b;font-size:0.95rem;margin:0;">
                Monthly Cashfree AutoPay mandate &middot; Pause, resume, or cancel anytime from your account.
            </p>
        </div>

        @if (! $inStock)
            <div style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:12px;padding:14px 18px;margin-bottom:20px;font-weight:600;">
                Selected variant is currently out of stock. Please choose another variant on the product page.
            </div>
        @endif

        <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(320px, 1fr));gap:32px;">
            {{-- Left Column: Shipping Address & Mandate Authorization --}}
            <div style="background:#fff;border-radius:16px;padding:28px;box-shadow:0 4px 20px rgba(0,0,0,0.04);border:1px solid #f1f5f9;">
                <h2 style="font-size:1.2rem;color:#1e293b;font-weight:800;margin:0 0 20px;">1. Billing &amp; Shipping Details</h2>

                <form id="subscribeForm" method="POST" action="{{ route('subscribe.initiate') }}">
                    @csrf
                    <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                    <input type="hidden" name="variant_id" value="{{ $variant->id }}">

                    @php
                        $prefillName = $user->hasPlaceholderName() ? '' : ($user->name ?? '');
                        $stateOptions = $states ?? app(\App\Services\Checkout\StateCityService::class)->checkoutStates();
                    @endphp

                    {{-- Billing Address --}}
                    <div style="margin-bottom:18px;">
                        <div style="font-size:0.86rem;font-weight:800;color:#1e293b;margin-bottom:10px;text-transform:uppercase;letter-spacing:0.04em;">Billing Address</div>

                        @if ($addresses->isNotEmpty())
                            <div style="margin-bottom:14px;">
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                                    <label style="font-size:0.85rem;font-weight:700;color:#475569;">Choose Saved Billing Address:</label>
                                    <label style="font-size:0.8rem;font-weight:700;color:#6b21a8;cursor:pointer;display:inline-flex;align-items:center;gap:5px;">
                                        <input type="checkbox" id="useNewBillingAddressToggle" name="use_new_billing_address" value="1">
                                        Use new address
                                    </label>
                                </div>
                                <div id="savedBillingAddressList" style="display:flex;flex-direction:column;gap:10px;">
                                    @foreach ($addresses as $addr)
                                        <label style="display:flex;align-items:flex-start;gap:12px;padding:12px;border:1.5px solid #e2e8f0;border-radius:10px;cursor:pointer;">
                                            <input type="radio" name="billing_address_id" value="{{ $addr->id }}" data-state="{{ $addr->state }}" @checked(($selectedAddressId ?? $addresses->first()->id) === $addr->id) style="margin-top:3px;">
                                            <span style="font-size:0.88rem;color:#334155;line-height:1.4;">
                                                <strong>{{ $addr->full_name ?: $prefillName }}</strong> ({{ $addr->phone }})<br>
                                                {{ $addr->address_line_1 }}{{ $addr->address_line_2 ? ', '.$addr->address_line_2 : '' }}, {{ $addr->city }}, {{ $addr->state }} - {{ $addr->postal_code }}
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div id="newBillingAddressFields" style="{{ $addresses->isNotEmpty() ? 'display:none;' : '' }}">
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px;">
                                <div>
                                    <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">Full Name *</label>
                                    <input type="text" name="billing_name" value="{{ $prefillName }}" @if($addresses->isEmpty()) required @endif style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;">
                                </div>
                                <div>
                                    <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">Phone Number *</label>
                                    <div style="display:flex;align-items:stretch;border:1.5px solid #cbd5e1;border-radius:8px;overflow:hidden;background:#fff;">
                                        <span style="display:inline-flex;align-items:center;padding:0 11px;background:#f8fafc;color:#334155;font-weight:700;font-size:0.88rem;border-right:1.5px solid #cbd5e1;user-select:none;">+91</span>
                                        <input type="tel" name="billing_phone" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" data-nb-digits="10" placeholder="10-digit mobile number" autocomplete="tel-national" value="{{ \App\Support\PhoneNumber::toTenDigits($user->phone) }}" @if($addresses->isEmpty()) required @endif style="width:100%;padding:10px 12px;border:0;font-size:0.9rem;outline:none;">
                                    </div>
                                </div>
                            </div>
                            <div style="margin-bottom:14px;">
                                <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">Street Address *</label>
                                <input type="text" name="billing_address_line_1" placeholder="Flat / House no / Street" @if($addresses->isEmpty()) required @endif style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;">
                            </div>
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:16px;">
                                <div>
                                    <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">State *</label>
                                    <select name="billing_state" id="newBillingState" @if($addresses->isEmpty()) required @endif style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;background:#fff;">
                                        <option value="">Select State</option>
                                        @foreach ($stateOptions as $st)
                                            <option value="{{ $st['name'] }}" data-code="{{ $st['code'] }}">{{ $st['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">City / District *</label>
                                    <select name="billing_city" id="newBillingCity" disabled style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;background:#fff;">
                                        <option value="">Select State First</option>
                                    </select>
                                </div>
                                <div>
                                    <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">Pincode *</label>
                                    <input type="tel" name="billing_postal_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" data-nb-digits="6" placeholder="6-digit pincode" autocomplete="postal-code" @if($addresses->isEmpty()) required @endif style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;">
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Same as Billing Toggle --}}
                    <div style="margin-bottom:18px;padding:12px 14px;background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:10px;">
                        <label style="display:flex;align-items:center;gap:10px;cursor:pointer;font-size:0.88rem;font-weight:700;color:#1e293b;">
                            <input type="hidden" name="shipping_same_as_billing" value="0">
                            <input type="checkbox" id="subShippingSameAsBilling" name="shipping_same_as_billing" value="1" checked style="width:17px;height:17px;accent-color:#6b21a8;">
                            <span>Shipping address is same as billing address</span>
                        </label>
                    </div>

                    {{-- Separate Shipping Address --}}
                    <div id="subShippingSection" style="display:none;margin-bottom:18px;padding-top:14px;border-top:1px dashed #cbd5e1;">
                        <div style="font-size:0.86rem;font-weight:800;color:#1e293b;margin-bottom:10px;text-transform:uppercase;letter-spacing:0.04em;">Shipping Address</div>

                        @if ($addresses->isNotEmpty())
                            <div style="margin-bottom:14px;">
                                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                                    <label style="font-size:0.85rem;font-weight:700;color:#475569;">Choose Saved Shipping Address:</label>
                                    <label style="font-size:0.8rem;font-weight:700;color:#6b21a8;cursor:pointer;display:inline-flex;align-items:center;gap:5px;">
                                        <input type="checkbox" id="useNewAddressToggle" name="use_new_address" value="1">
                                        Use new address
                                    </label>
                                </div>
                                <div id="savedAddressList" style="display:flex;flex-direction:column;gap:10px;">
                                    @foreach ($addresses as $addr)
                                        <label style="display:flex;align-items:flex-start;gap:12px;padding:12px;border:1.5px solid #e2e8f0;border-radius:10px;cursor:pointer;">
                                            <input type="radio" name="address_id" value="{{ $addr->id }}" data-state="{{ $addr->state }}" @checked(($selectedAddressId ?? $addresses->first()->id) === $addr->id) style="margin-top:3px;">
                                            <span style="font-size:0.88rem;color:#334155;line-height:1.4;">
                                                <strong>{{ $addr->full_name ?: $prefillName }}</strong> ({{ $addr->phone }})<br>
                                                {{ $addr->address_line_1 }}{{ $addr->address_line_2 ? ', '.$addr->address_line_2 : '' }}, {{ $addr->city }}, {{ $addr->state }} - {{ $addr->postal_code }}
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        <div id="newAddressFields" style="{{ $addresses->isNotEmpty() ? 'display:none;' : '' }}">
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px;">
                                <div>
                                    <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">Full Name *</label>
                                    <input type="text" name="shipping_name" value="{{ $prefillName }}" style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;">
                                </div>
                                <div>
                                    <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">Phone Number *</label>
                                    <div style="display:flex;align-items:stretch;border:1.5px solid #cbd5e1;border-radius:8px;overflow:hidden;background:#fff;">
                                        <span style="display:inline-flex;align-items:center;padding:0 11px;background:#f8fafc;color:#334155;font-weight:700;font-size:0.88rem;border-right:1.5px solid #cbd5e1;user-select:none;">+91</span>
                                        <input type="tel" name="shipping_phone" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" data-nb-digits="10" placeholder="10-digit mobile number" autocomplete="tel-national" value="{{ \App\Support\PhoneNumber::toTenDigits($user->phone) }}" style="width:100%;padding:10px 12px;border:0;font-size:0.9rem;outline:none;">
                                    </div>
                                </div>
                            </div>
                            <div style="margin-bottom:14px;">
                                <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">Street Address *</label>
                                <input type="text" name="shipping_address_line_1" placeholder="Flat / House no / Street" style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;">
                            </div>
                            <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:16px;">
                                <div>
                                    <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">State *</label>
                                    <select name="shipping_state" id="newShippingState" style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;background:#fff;">
                                        <option value="">Select State</option>
                                        @foreach ($stateOptions as $st)
                                            <option value="{{ $st['name'] }}" data-code="{{ $st['code'] }}">{{ $st['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">City / District *</label>
                                    <select name="shipping_city" id="newShippingCity" disabled style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;background:#fff;">
                                        <option value="">Select State First</option>
                                    </select>
                                </div>
                                <div>
                                    <label style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">Pincode *</label>
                                    <input type="tel" name="shipping_postal_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" data-nb-digits="6" placeholder="6-digit pincode" autocomplete="postal-code" style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;">
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Billing Tax Invoice Email & GSTIN --}}
                    <div style="background:#f8fafc;border:1.5px solid #e2e8f0;border-radius:12px;padding:16px;margin-bottom:18px;">
                        <div style="font-size:0.82rem;font-weight:800;color:#1e293b;margin-bottom:12px;text-transform:uppercase;letter-spacing:0.04em;">
                            Tax Invoice &amp; B2B Billing Details
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                            <div>
                                <label for="subCustomerEmail" style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">
                                    Email Address <span style="font-weight:500;color:#64748b;">(For invoices &amp; alerts)</span>
                                </label>
                                <input type="email"
                                    id="subCustomerEmail"
                                    name="customer_email"
                                    value="{{ old('customer_email', $user->email ?? '') }}"
                                    placeholder="you@example.com"
                                    autocomplete="email"
                                    inputmode="email"
                                    style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;background:#fff;">
                            </div>
                            <div>
                                <label for="subCustomerGstin" style="display:block;font-size:0.82rem;font-weight:700;color:#475569;margin-bottom:4px;">
                                    GST Number / GSTIN <span style="font-weight:500;color:#64748b;">(Optional)</span>
                                </label>
                                <input type="text"
                                    id="subCustomerGstin"
                                    name="customer_gstin"
                                    maxlength="15"
                                    value="{{ old('customer_gstin') }}"
                                    placeholder="e.g. 24AAAAA0000A1Z5"
                                    autocomplete="off"
                                    style="width:100%;padding:10px 12px;border:1.5px solid #cbd5e1;border-radius:8px;font-size:0.9rem;background:#fff;text-transform:uppercase;"
                                    oninput="this.value = this.value.toUpperCase().replace(/[^0-9A-Z]/g, '').slice(0, 15)">
                            </div>
                        </div>
                        <small style="display:block;margin-top:6px;color:#64748b;font-size:0.76rem;">
                            Leave GSTIN blank for personal orders. If entered, your 15-character GSTIN will appear on every monthly Cycle GST Tax Invoice.
                        </small>
                    </div>

                    <div id="subscribeErrorBox" style="display:none;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:10px;padding:10px 12px;font-size:0.85rem;margin-bottom:12px;"></div>

                    <button type="submit" id="submitBtn" @disabled(! $inStock) style="width:100%;padding:14px;background:{{ $inStock ? '#6b21a8' : '#94a3b8' }};color:#fff;border:none;border-radius:12px;font-size:1rem;font-weight:800;cursor:{{ $inStock ? 'pointer' : 'not-allowed' }};margin-top:8px;transition:background 0.2s;">
                        Authorize AutoPay Mandate (Starts {{ now('Asia/Kolkata')->addMonth()->format('d M Y') }}) &rarr;
                    </button>
                    <p style="text-align:center;font-size:0.78rem;color:#64748b;margin:8px 0 0;">
                        Secured by Cashfree AutoPay (UPI / Card / eMandate) &middot; Monthly Billing
                    </p>
                </form>
            </div>

            {{-- Right Column: Plan & Indian GST Summary --}}
            <div style="background:#fff;border-radius:16px;padding:28px;box-shadow:0 4px 20px rgba(0,0,0,0.04);border:1px solid #f1f5f9;height:fit-content;">
                <h2 style="font-size:1.2rem;color:#1e293b;font-weight:800;margin:0 0 16px;">2. Plan &amp; GST Summary</h2>

                <div style="display:flex;gap:16px;align-items:center;padding-bottom:16px;border-bottom:1px solid #e2e8f0;margin-bottom:16px;">
                    <div style="width:64px;height:64px;border-radius:10px;background:#f8fafc;display:flex;align-items:center;justify-content:center;overflow:hidden;border:1px solid #e2e8f0;">
                        @if ($product->images->isNotEmpty())
                            <img src="{{ asset('storage/' . $product->images->first()->image_path) }}" alt="{{ $product->name }}" style="max-width:100%;max-height:100%;object-fit:contain;">
                        @else
                            <img src="{{ asset('img/product2.png') }}" alt="{{ $product->name }}" style="max-width:100%;max-height:100%;object-fit:contain;">
                        @endif
                    </div>
                    <div>
                        <strong style="display:block;font-size:1rem;color:#0f172a;">{{ $product->name }}</strong>
                        <span style="font-size:0.82rem;color:#64748b;">
                            {{ $variant->name ?: collect($variant->attributes)->implode(' · ') }}
                        </span>
                        <span style="display:inline-block;background:#ede9fe;color:#6b21a8;font-size:0.75rem;font-weight:700;padding:2px 8px;border-radius:12px;margin-top:4px;">
                            {{ $plan->duration_months }} Months Plan &middot; Monthly AutoPay
                        </span>
                    </div>
                </div>

                @if ($plan->free_gift_label)
                    <div style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;padding:10px 14px;display:flex;align-items:center;gap:10px;margin-bottom:18px;">
                        <span style="font-size:1.2rem;">🎁</span>
                        <div style="font-size:0.85rem;color:#065f46;font-weight:700;">
                            Cycle 1 Bonus Perk: {{ $plan->free_gift_label }}
                        </div>
                    </div>
                @endif

                <div style="display:flex;flex-direction:column;gap:10px;font-size:0.9rem;color:#334155;margin-bottom:18px;">
                    @if (!empty($month1Pricing['is_inclusive_tax']))
                        <div style="display:flex;justify-content:space-between;">
                            <span>Month 1 Price</span>
                            <strong>₹{{ number_format($month1Pricing['grand_total'], 2) }}</strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;color:#64748b;font-size:0.82rem;">
                            <span>GST</span>
                            <span>Inclusive</span>
                        </div>
                    @else
                        <div style="display:flex;justify-content:space-between;">
                            <span>Month 1 Price</span>
                            <strong>₹{{ number_format($month1Pricing['subtotal'], 2) }}</strong>
                        </div>
                        @if ($month1Pricing['tax_amount'] > 0)
                            <div style="display:flex;justify-content:space-between;color:#475569;font-size:0.85rem;">
                                <span id="gstLabel">
                                    @if ($month1Pricing['is_interstate'])
                                        IGST ({{ number_format($month1Pricing['tax_percent'], 0) }}%)
                                    @else
                                        CGST + SGST ({{ number_format($month1Pricing['tax_percent'], 0) }}%)
                                    @endif
                                </span>
                                <strong>₹{{ number_format($month1Pricing['tax_amount'], 2) }}</strong>
                            </div>
                        @else
                            <div style="display:flex;justify-content:space-between;color:#64748b;font-size:0.82rem;">
                                <span>GST</span>
                                <span>Inclusive</span>
                            </div>
                        @endif
                    @endif
                    <div style="display:flex;justify-content:space-between;padding-top:8px;border-top:1px solid #e2e8f0;font-size:0.95rem;">
                        <strong>Mandate Authorization (Today)</strong>
                        <strong>₹1.00 (Refundable)</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;color:#0f172a;font-size:0.95rem;">
                        <strong>Cycle 1 Charge ({{ now('Asia/Kolkata')->addMonth()->format('d M Y') }})</strong>
                        <strong>₹{{ number_format($month1Pricing['grand_total'], 2) }}</strong>
                    </div>
                    @if ($plan->duration_months > 1)
                        <div style="display:flex;justify-content:space-between;color:#059669;">
                            <span>Cycles 2 to {{ $plan->duration_months }} (Monthly AutoPay)</span>
                            <strong>₹{{ number_format($recurringPricing['grand_total'], 2) }} / month</strong>
                        </div>
                    @endif
                    <div style="display:flex;justify-content:space-between;padding-top:10px;border-top:1px dashed #cbd5e1;font-size:1rem;">
                        <strong>Total Plan Value</strong>
                        <strong>₹{{ number_format($calculation['total'], 2) }}</strong>
                    </div>
                    @if ($calculation['saving'] > 0)
                        <div style="display:flex;justify-content:space-between;color:#059669;font-weight:700;font-size:0.85rem;">
                            <span>Total Savings vs MRP</span>
                            <span>Save ₹{{ number_format($calculation['saving'], 2) }}</span>
                        </div>
                    @endif
                </div>

                <div style="background:#f8fafc;border-radius:10px;padding:12px;font-size:0.8rem;color:#64748b;line-height:1.55;">
                    ✓ Separate GST Tax Invoice generated for every monthly cycle<br>
                    ✓ Pause, resume, or cancel future AutoPay cycles anytime<br>
                    ✓ Automatic monthly doorstep delivery &amp; cycle tracking
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
<script>
(function () {
    const newBillingToggle = document.getElementById('useNewBillingAddressToggle');
    const savedBillingList = document.getElementById('savedBillingAddressList');
    const newBillingFields = document.getElementById('newBillingAddressFields');
    const sameAsBillingToggle = document.getElementById('subShippingSameAsBilling');
    const shippingSection = document.getElementById('subShippingSection');
    const newAddrToggle = document.getElementById('useNewAddressToggle');
    const savedList = document.getElementById('savedAddressList');
    const newAddrFields = document.getElementById('newAddressFields');
    const submitBtn = document.getElementById('submitBtn');
    const errorBox = document.getElementById('subscribeErrorBox');
    const originalBtnText = submitBtn ? submitBtn.textContent : '';
    const storeState = @json(strtolower(trim($storeState ?? 'Gujarat')));
    const taxPercent = @json((float) ($month1Pricing['tax_percent'] ?? 0));
    const gstLabelEl = document.getElementById('gstLabel');

    function updateGstLabel(stateText) {
        if (!gstLabelEl || taxPercent <= 0) return;
        const clean = (stateText || '').trim().toLowerCase();
        const isSame = !clean || clean === storeState;
        gstLabelEl.textContent = (isSame ? 'CGST + SGST' : 'IGST') + ' (' + Math.round(taxPercent) + '%)';
    }

    function refreshActiveGstState() {
        const useBillingForState = !sameAsBillingToggle || sameAsBillingToggle.checked;
        if (useBillingForState) {
            const useNewBill = (newBillingToggle && newBillingToggle.checked) || !savedBillingList;
            if (useNewBill) {
                updateGstLabel(document.getElementById('newBillingState')?.value || '');
            } else {
                const checked = document.querySelector('input[name="billing_address_id"]:checked');
                updateGstLabel(checked?.dataset.state || '');
            }
            return;
        }
        const useNewShip = (newAddrToggle && newAddrToggle.checked) || !savedList;
        if (useNewShip) {
            updateGstLabel(document.getElementById('newShippingState')?.value || '');
        } else {
            const checked = document.querySelector('input[name="address_id"]:checked');
            updateGstLabel(checked?.dataset.state || '');
        }
    }

    function bindAddressBlock(toggleEl, savedEl, newFieldsEl, requiredSelector) {
        if (!toggleEl || !savedEl || !newFieldsEl) return;
        const sync = () => {
            const useNew = toggleEl.checked;
            savedEl.style.opacity = useNew ? '0.45' : '1';
            savedEl.querySelectorAll('input[type="radio"]').forEach(r => { r.disabled = useNew; });
            newFieldsEl.style.display = useNew ? 'block' : 'none';
            newFieldsEl.querySelectorAll('input, select').forEach(el => { el.disabled = !useNew; });
            newFieldsEl.querySelectorAll(requiredSelector).forEach(el => {
                el.required = useNew;
            });
            const bState = newFieldsEl.querySelector('select[name$="_state"]');
            const bCity = newFieldsEl.querySelector('select[name$="_city"]');
            if (useNew && bCity && bState && !bState.value) {
                bCity.disabled = true;
            }
            refreshActiveGstState();
        };
        toggleEl.addEventListener('change', sync);
        sync();
    }

    function syncShippingVisibility() {
        if (!sameAsBillingToggle || !shippingSection) return;
        const same = sameAsBillingToggle.checked;
        shippingSection.style.display = same ? 'none' : 'block';
        if (same) {
            newAddrFields?.querySelectorAll('input, select').forEach(el => { el.required = false; el.disabled = true; });
        } else {
            const useNewShip = !newAddrToggle || newAddrToggle.checked || !savedList;
            newAddrFields?.querySelectorAll('input, select').forEach(el => { el.disabled = !useNewShip; });
            if (useNewShip) {
                newAddrFields?.querySelectorAll('input[name="shipping_name"],input[name="shipping_phone"],input[name="shipping_address_line_1"],select[name="shipping_city"],select[name="shipping_state"],input[name="shipping_postal_code"]').forEach(el => {
                    el.required = true;
                });
                const sState = document.getElementById('newShippingState');
                const sCity = document.getElementById('newShippingCity');
                if (sCity && sState && !sState.value) {
                    sCity.disabled = true;
                }
            }
        }
        refreshActiveGstState();
    }

    bindAddressBlock(
        newBillingToggle,
        savedBillingList,
        newBillingFields,
        'input[name="billing_name"],input[name="billing_phone"],input[name="billing_address_line_1"],select[name="billing_city"],select[name="billing_state"],input[name="billing_postal_code"]'
    );
    bindAddressBlock(
        newAddrToggle,
        savedList,
        newAddrFields,
        'input[name="shipping_name"],input[name="shipping_phone"],input[name="shipping_address_line_1"],select[name="shipping_city"],select[name="shipping_state"],input[name="shipping_postal_code"]'
    );

    const citiesUrlTemplate = @json(route('checkout.cities', ['stateCode' => '__STATE__']));
    async function populateSubCityList(stateSelectId, citySelectId) {
        const sel = document.getElementById(stateSelectId);
        const citySel = document.getElementById(citySelectId);
        if (!sel || !citySel) return;
        const opt = sel.options[sel.selectedIndex];
        const code = opt?.dataset?.code || sel.value;
        citySel.innerHTML = '';
        if (!code) {
            const ph = document.createElement('option');
            ph.value = '';
            ph.textContent = 'Select State First';
            citySel.appendChild(ph);
            citySel.disabled = true;
            return;
        }
        const loadingOpt = document.createElement('option');
        loadingOpt.value = '';
        loadingOpt.textContent = 'Loading cities...';
        citySel.appendChild(loadingOpt);
        citySel.disabled = true;
        try {
            const res = await fetch(citiesUrlTemplate.replace('__STATE__', encodeURIComponent(code)), { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('City load failed');
            const payload = await res.json();
            const cities = Array.isArray(payload.cities) ? payload.cities : [];
            citySel.innerHTML = '';
            const defaultOpt = document.createElement('option');
            defaultOpt.value = '';
            defaultOpt.textContent = cities.length ? 'Select City / District' : 'No cities found';
            citySel.appendChild(defaultOpt);
            cities.forEach(c => {
                const o = document.createElement('option');
                o.value = c;
                o.textContent = c;
                citySel.appendChild(o);
            });
            citySel.disabled = cities.length === 0;
        } catch (_) {
            citySel.innerHTML = '<option value="">Unable to load cities</option>';
            citySel.disabled = true;
        }
    }

    document.getElementById('newBillingState')?.addEventListener('change', () => {
        refreshActiveGstState();
        populateSubCityList('newBillingState', 'newBillingCity');
    });
    document.getElementById('newShippingState')?.addEventListener('change', () => {
        refreshActiveGstState();
        populateSubCityList('newShippingState', 'newShippingCity');
    });

    sameAsBillingToggle?.addEventListener('change', syncShippingVisibility);

    document.querySelectorAll('input[name="billing_address_id"], input[name="address_id"]').forEach(radio => {
        radio.addEventListener('change', refreshActiveGstState);
    });

    syncShippingVisibility();

    function showError(msg) {
        if (errorBox) {
            errorBox.textContent = msg;
            errorBox.style.display = 'block';
        } else if (typeof nbAlert === 'function') {
            nbAlert(msg, { title: 'Checkout Error', type: 'error' });
        }
    }

    function resetSubmitButton() {
        if (!submitBtn) return;
        submitBtn.disabled = false;
        submitBtn.textContent = originalBtnText;
    }

    document.getElementById('subscribeForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (!submitBtn || submitBtn.disabled) return;
        if (errorBox) errorBox.style.display = 'none';

        const gstEl = document.getElementById('subCustomerGstin');
        if (gstEl && gstEl.value.trim() !== '') {
            const gstClean = gstEl.value.trim().toUpperCase();
            gstEl.value = gstClean;
            if (!/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/.test(gstClean)) {
                showError('Please enter a valid 15-character GSTIN (e.g. 24AAAAA0000A1Z5).');
                gstEl.focus();
                return;
            }
        }

        submitBtn.disabled = true;
        submitBtn.textContent = 'Setting up Cashfree AutoPay...';

        const formData = new FormData(this);

        try {
            const res = await fetch(this.action, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
                body: formData
            });

            const rawText = await res.text();
            let data = {};
            try {
                data = rawText ? JSON.parse(rawText) : {};
            } catch (_) {
                data = {};
            }

            if (!res.ok) {
                const firstFieldError = data.errors ? Object.values(data.errors).flat()[0] : null;
                showError(firstFieldError || data.message || data.error || 'Failed to initiate subscription mandate.');
                resetSubmitButton();
                return;
            }

            if (data.subscription_session_id) {
                if (typeof Cashfree !== 'function') {
                    showError('Cashfree Checkout SDK failed to load. Please disable ad-blockers or refresh the page and try again.');
                    resetSubmitButton();
                    return;
                }
                const cashfree = Cashfree({ mode: data.mode || 'sandbox' });
                const result = await cashfree.subscriptionsCheckout({
                    subsSessionId: data.subscription_session_id,
                    redirectTarget: '_self'
                });
                if (result && result.error) {
                    showError(result.error.message || 'AutoPay authorization was cancelled or failed.');
                    resetSubmitButton();
                }
                return;
            }

            if (data.redirect_url || data.auth_url) {
                window.location.href = data.redirect_url || data.auth_url;
                return;
            }

            showError(data.message || 'Unable to launch Cashfree AutoPay checkout.');
            resetSubmitButton();
        } catch (err) {
            console.error(err);
            showError('An unexpected network error occurred. Please try again.');
            resetSubmitButton();
        }
    });
})();
</script>
@endsection
