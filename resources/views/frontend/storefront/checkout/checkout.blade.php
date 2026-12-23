@extends('layouts.main')
@section('title', 'Checkout — NutriBuddy Kids')

@section('content')
<script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
    window.NB_CHECKOUT_CONFIG = {
        enabled: true,
        isGuest: @json(auth()->guest()),
        isLoggedIn: @json((bool) auth()->check()),
        selectedAddressId: @json((string)(auth()->check() && isset($savedAddresses) && $savedAddresses->first() ? $savedAddresses->first()->id : '')),
        email: @json(auth()->user()->email ?? ''),
        phone: @json(auth()->user()->phone ?? ''),
        userCoinsBalance: @json((int)(auth()->user()->coins_balance ?? 0)),
        cartPageUrl: @json(route('cart.page')),
        citiesUrlTemplate: @json(route('checkout.cities', ['stateCode' => '__STATE__'])),
        states: @json($states),
        api: {
            cartUrl: '/user/cart',
            cartUpdateTemplate: @json(route('user.cart.items.update', ['itemId' => '__ITEM__'])),
            addressesUrl: '/user/addresses',
            checkoutSummaryUrl: '/user/checkout/summary',
            placeOrderUrl: '/user/checkout/place-order',
            paymentFailedUrl: '/user/checkout/payment-failed',
            sendCodOtpUrl: '/user/checkout/cod/send-otp',
            csrfTokenUrl: @json(route('csrf.token')),
        },
        codOtpEnabled: @json(\App\Models\Setting::get('cod_otp_enabled', '1') === '1'),
        paymentFailedBanner: @json(request()->boolean('payment_failed') ? (session('error') ?: 'Your online payment was not completed. Your cart items are safe — please try again.') : (request()->boolean('payment_conflict') ? (session('error') ?: 'An item sold out during payment.') : '')),
        paymentConflict: @json(request()->boolean('payment_conflict')),
        prepaidSwitchAccepted: @json($retryPrepaidOfferAccepted ?? false),
    };
</script>
<style>
    .nb-phone-prefix-wrap {
        display: flex;
        align-items: stretch;
        width: 100%;
        border: 1.5px solid #e5e7eb;
        border-radius: 10px;
        overflow: hidden;
        background: #fff;
        transition: border-color .2s;
    }
    .nb-phone-prefix-wrap:focus-within {
        border-color: var(--pu, #7C3AED);
    }
    .nb-phone-prefix {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0 12px;
        background: #f5f3ff;
        color: #4c1d95;
        font-weight: 800;
        font-size: .9rem;
        border-right: 1.5px solid #e5e7eb;
        user-select: none;
        flex-shrink: 0;
    }
    .nb-phone-prefix-wrap input {
        border: 0 !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        flex: 1;
        min-width: 0;
    }
</style>

    @if ($errors->any())
        <div class="checkout-validation-errors">
            <strong>Please fix the following:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- HERO -->
    <section class="product-listing-hero reveal">
        <div class="product-listing-hero-inner">
            <div class="product-listing-breadcrumb">
                <a href="{{ route('home') }}">Home</a>
                <span>/</span>
                <a href="{{ route('cart.page') }}">Cart</a>
                <span>/</span>
                <span>Checkout</span>
            </div>
            <span class="product-listing-hero-badge">Secure Checkout</span>
            <h1 class="product-listing-hero-title">Complete Your Order</h1>
            <p class="product-listing-hero-sub">Review your delivery details, confirm payment, and place your NutriBuddy order securely.</p>
        </div>
    </section>
    <!-- Menu Overlay -->
    <div class="menu-overlay" id="menuOverlay"></div>

    <!-- Mobile Dropdown Menu -->
    <div class="mobile-menu" id="mobileMenu" aria-hidden="true">
        <ul>
            <li><a href="#"><span class="link-emoji"></span> Home</a></li>
            <li><a href="#"><span class="link-emoji"></span> About Us</a></li>
            <li><a href="#"><span class="link-emoji"></span> Products</a></li>
            <li><a href="#"><span class="link-emoji"></span> Personalized Diet Chart</a></li>
            <li><a href="#"><span class="link-emoji"></span> Testimonials</a></li>
        </ul>
        <div class="mobile-cta-wrap">
            <a href="#">Contact Us</a>
        </div>
    </div>

    <!-- ══ TOPBAR ══ -->
    <header class="checkout-topbar">

        <div class="topbar-steps">
            <div class="ts-arrow">›</div>
            <div class="ts active" id="step-addr">
                <div class="ts-num">1</div> Billing &amp; Shipping
            </div>
            <div class="ts-arrow">›</div>
            <div class="ts" id="step-pay">
                <div class="ts-num">2</div> Payment
            </div>
        </div>
    </header>
    <div class="progress-strip">
        <div class="progress-fill" id="progressFill"></div>
    </div>

    <!-- ══ MAIN ══ -->
    <main class="checkout-main">

        <!-- ══ LEFT ══ -->
        <div class="left-panel">

            <!-- STEP 1: ADDRESS -->
            <div class="co-card active-card" id="addressCard">
                <div class="card-head">
                    <div class="card-head-left">
                        <div class="step-badge" id="addrBadge">1</div>
                        <h3>Billing &amp; Shipping Address</h3>
                    </div>
                    @auth
                    <span style="font-size:.78rem;color:var(--text-light)" id="savedAddrCount">
                        {{ $savedAddresses->count() }} saved {{ \Illuminate\Support\Str::plural('address', $savedAddresses->count()) }}
                    </span>
                    @endauth
                </div>
                <div class="card-body">
                    <div style="font-size:.82rem;font-weight:800;text-transform:uppercase;letter-spacing:.04em;color:#4b5563;margin-bottom:10px;">Billing Address</div>

                    @auth
                    @if($savedAddresses->count() > 0)
                    {{-- ── TABS ── --}}
                    <div class="addr-tabs">
                        <button class="addr-tab active" id="tabSaved" onclick="switchAddrTab('saved')">📍 Saved Addresses</button>
                        <button class="addr-tab" id="tabNew" onclick="switchAddrTab('new')">➕ Add New</button>
                    </div>

                    {{-- ── SAVED ADDRESS LIST ── --}}
                    <div id="savedAddrPanel">
                        <div class="saved-addresses" id="savedAddressList">
                            @foreach($savedAddresses as $addr)
                            <div class="addr-item {{ $loop->first ? 'selected' : '' }}"
                                 data-address-id="{{ $addr->id }}"
                                 onclick="selectSavedAddress(this, '{{ $addr->id }}')">
                                <div class="addr-radio"></div>
                                <div class="addr-info" style="flex:1">
                                    <div class="addr-name">
                                        {{ $addr->full_name }}
                                        <span class="addr-type-tag">{{ $addr->label ?? 'Home' }}</span>
                                    </div>
                                    <div class="addr-line">
                                        {{ $addr->address_line_1 }}{{ $addr->address_line_2 ? ', '.$addr->address_line_2 : '' }}{{ $addr->landmark ? ', Near '.$addr->landmark : '' }}
                                    </div>
                                    <div class="addr-line">
                                        {{ $addr->city }}, {{ $addr->state }} — {{ $addr->postal_code }}
                                    </div>
                                    <div class="addr-phone">📱 {{ $addr->phone }}</div>
                                </div>
                                <button class="addr-del-btn" title="Delete"
                                    onclick="deleteAddress(event, {{ $addr->id }}, this)">🗑</button>
                            </div>
                            @endforeach
                        </div>
                        <button class="add-addr-btn" onclick="switchAddrTab('new')" style="margin-top:8px">
                            <span>➕</span> Add a New Address
                        </button>
                    </div>
                    @endif
                    @endauth

                    {{-- ── NEW ADDRESS FORM ── --}}
                    <div id="newAddrPanel" @auth @if($savedAddresses->count() > 0) style="display:none" @endif @endauth>
                        <div id="addressFormPanel">
                            <div class="new-addr-form show">
                                <div class="form-grid">
                                    <div class="form-group"><label>First Name *</label><input type="text" id="firstName" placeholder="e.g. Priya"></div>
                                    <div class="form-group"><label>Last Name *</label><input type="text" id="lastName" placeholder="e.g. Sharma"></div>
                                </div>
                                <div class="form-grid single" style="margin-top:14px">
                                    <div class="form-group">
                                        <label>Mobile Number *</label>
                                        <div class="nb-phone-prefix-wrap">
                                            <span class="nb-phone-prefix">+91</span>
                                            <input type="tel" id="addressPhone" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" data-nb-digits="10" placeholder="Enter 10-digit mobile number" autocomplete="tel-national">
                                        </div>
                                    </div>
                                </div>
                                <div class="form-grid single" style="margin-top:14px">
                                    <div class="form-group"><label>Flat / House / Apartment *</label><input type="text" id="addressLine1" placeholder="e.g. 42, Sunshine Residency"></div>
                                </div>
                                <div class="form-grid single" style="margin-top:14px">
                                    <div class="form-group"><label>Street / Area / Colony *</label><input type="text" id="addressLine2" placeholder="e.g. HSR Layout, Sector 3"></div>
                                </div>
                                <div class="form-grid" style="margin-top:14px">
                                    <div class="form-group">
                                        <label>State *</label>
                                        <div class="checkout-combobox">
                                            <input type="text" id="stateField" placeholder="Select State" readonly autocomplete="off" data-old-state="{{ old('state') }}" style="cursor:pointer;">
                                            <input type="hidden" id="stateCodeField">
                                            <div class="checkout-combobox-menu" id="stateDropdown" hidden></div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>City / District *</label>
                                        <div class="checkout-combobox checkout-city-select-wrap">
                                            <input type="text" id="cityField" placeholder="Select State First" readonly autocomplete="off" data-old-city="{{ old('city') }}" disabled style="cursor:pointer;">
                                            <div class="checkout-combobox-menu" id="cityDropdown" hidden></div>
                                            <span class="checkout-city-spinner" id="citySpinner" aria-hidden="true"></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-grid" style="margin-top:14px">
                                    <div class="form-group"><label>Pincode *</label><input type="tel" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" data-nb-digits="6" placeholder="6-digit pincode" id="newPincode" autocomplete="postal-code" oninput="autoFillCity()"></div>
                                    <div class="form-group">
                                        <label>Address Type</label>
                                        <div class="addr-type-row">
                                            <button class="addr-type-btn active" data-type="Home" onclick="toggleAddrType(this)">🏠 Home</button>
                                            <button class="addr-type-btn" data-type="Work" onclick="toggleAddrType(this)">💼 Work</button>
                                            <button class="addr-type-btn" data-type="Other" onclick="toggleAddrType(this)">📍 Other</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-grid single" style="margin-top:16px">
                        <label for="shippingSameAsBilling" style="display:flex;align-items:center;gap:10px;padding:12px 14px;border:1.5px solid #e5e7eb;border-radius:12px;background:#faf8ff;cursor:pointer;font-weight:800;font-size:.9rem;color:#1A0A3E;">
                            <input type="checkbox" id="shippingSameAsBilling" checked onchange="toggleShippingSameAsBilling(this.checked)" style="width:18px;height:18px;accent-color:#7C3AED;cursor:pointer;">
                            <span>Shipping address is same as billing address</span>
                        </label>
                    </div>

                    <div id="shippingAddressSection" style="display:none;margin-top:18px;padding-top:16px;border-top:1.5px dashed #e5e7eb;">
                        <div style="font-size:.82rem;font-weight:800;text-transform:uppercase;letter-spacing:.04em;color:#4b5563;margin-bottom:10px;">Shipping Address</div>

                        @auth
                        @if($savedAddresses->count() > 0)
                        <div class="addr-tabs">
                            <button type="button" class="addr-tab active" id="tabShipSaved" onclick="switchShipAddrTab('saved')">📍 Saved Addresses</button>
                            <button type="button" class="addr-tab" id="tabShipNew" onclick="switchShipAddrTab('new')">➕ Add New</button>
                        </div>

                        <div id="savedShipAddrPanel">
                            <div class="saved-addresses" id="savedShippingAddressList">
                                @foreach($savedAddresses as $addr)
                                <div class="addr-item {{ $loop->first ? 'selected' : '' }}"
                                     data-address-id="{{ $addr->id }}"
                                     data-state="{{ $addr->state }}"
                                     onclick="selectSavedShippingAddress(this, '{{ $addr->id }}')">
                                    <div class="addr-radio"></div>
                                    <div class="addr-info" style="flex:1">
                                        <div class="addr-name">
                                            {{ $addr->full_name }}
                                            <span class="addr-type-tag">{{ $addr->label ?? 'Home' }}</span>
                                        </div>
                                        <div class="addr-line">
                                            {{ $addr->address_line_1 }}{{ $addr->address_line_2 ? ', '.$addr->address_line_2 : '' }}{{ $addr->landmark ? ', Near '.$addr->landmark : '' }}
                                        </div>
                                        <div class="addr-line">
                                            {{ $addr->city }}, {{ $addr->state }} — {{ $addr->postal_code }}
                                        </div>
                                        <div class="addr-phone">📱 {{ $addr->phone }}</div>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                            <button type="button" class="add-addr-btn" onclick="switchShipAddrTab('new')" style="margin-top:8px">
                                <span>➕</span> Add a New Shipping Address
                            </button>
                        </div>
                        @endif
                        @endauth

                        <div id="newShipAddrPanel" @auth @if($savedAddresses->count() > 0) style="display:none" @endif @endauth>
                            <div class="new-addr-form show">
                                <div class="form-grid">
                                    <div class="form-group"><label>Recipient First Name *</label><input type="text" id="shipFirstName" placeholder="e.g. Priya"></div>
                                    <div class="form-group"><label>Recipient Last Name *</label><input type="text" id="shipLastName" placeholder="e.g. Sharma"></div>
                                </div>
                                <div class="form-grid single" style="margin-top:14px">
                                    <div class="form-group">
                                        <label>Recipient Mobile Number *</label>
                                        <div class="nb-phone-prefix-wrap">
                                            <span class="nb-phone-prefix">+91</span>
                                            <input type="tel" id="shipAddressPhone" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" data-nb-digits="10" placeholder="Enter 10-digit mobile number" autocomplete="tel-national">
                                        </div>
                                    </div>
                                </div>
                                <div class="form-grid single" style="margin-top:14px">
                                    <div class="form-group"><label>Flat / House / Apartment *</label><input type="text" id="shipAddressLine1" placeholder="e.g. 42, Sunshine Residency"></div>
                                </div>
                                <div class="form-grid single" style="margin-top:14px">
                                    <div class="form-group"><label>Street / Area / Colony *</label><input type="text" id="shipAddressLine2" placeholder="e.g. HSR Layout, Sector 3"></div>
                                </div>
                                <div class="form-grid" style="margin-top:14px">
                                    <div class="form-group">
                                        <label>State *</label>
                                        <div class="checkout-combobox">
                                            <input type="text" id="shipStateField" placeholder="Select State" readonly autocomplete="off" style="cursor:pointer;">
                                            <input type="hidden" id="shipStateCodeField">
                                            <div class="checkout-combobox-menu" id="shipStateDropdown" hidden></div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>City / District *</label>
                                        <div class="checkout-combobox checkout-city-select-wrap">
                                            <input type="text" id="shipCityField" placeholder="Select State First" readonly autocomplete="off" disabled style="cursor:pointer;">
                                            <div class="checkout-combobox-menu" id="shipCityDropdown" hidden></div>
                                            <span class="checkout-city-spinner" id="shipCitySpinner" aria-hidden="true"></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-grid" style="margin-top:14px">
                                    <div class="form-group"><label>Pincode *</label><input type="tel" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" data-nb-digits="6" placeholder="6-digit pincode" id="shipNewPincode" autocomplete="postal-code" oninput="autoFillCity('shipping')"></div>
                                    <div class="form-group">
                                        <label>Address Type</label>
                                        <div class="addr-type-row">
                                            <button type="button" class="addr-type-btn ship-addr-type-btn active" data-type="Home" onclick="toggleShipAddrType(this)">🏠 Home</button>
                                            <button type="button" class="addr-type-btn ship-addr-type-btn" data-type="Work" onclick="toggleShipAddrType(this)">💼 Work</button>
                                            <button type="button" class="addr-type-btn ship-addr-type-btn" data-type="Other" onclick="toggleShipAddrType(this)">📍 Other</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-grid single" style="margin-top:14px">
                        <div class="form-group">
                            <label for="customerEmailInput">Email Address <span style="font-weight:500;color:var(--text-light)">(For order updates &amp; invoice)</span></label>
                            <input type="email"
                                   id="customerEmailInput"
                                   name="customer_email"
                                   value="{{ old('customer_email', auth()->user()->email ?? optional($savedAddresses->first())->email ?? '') }}"
                                   placeholder="e.g. priya@example.com"
                                   autocomplete="email"
                                   inputmode="email">
                        </div>
                    </div>

                    <div class="form-grid single" style="margin-top:14px">
                        <div class="form-group">
                            <label for="customerGstinInput">GST Number / GSTIN <span style="font-weight:500;color:var(--text-light)">(Optional — for Business Tax Invoice)</span></label>
                            <input type="text"
                                   id="customerGstinInput"
                                   name="customer_gstin"
                                   maxlength="15"
                                   value="{{ old('customer_gstin') }}"
                                   placeholder="e.g. 24AAAAA0000A1Z5"
                                   autocomplete="off"
                                   style="text-transform:uppercase"
                                   oninput="this.value = this.value.toUpperCase().replace(/[^0-9A-Z]/g, '').slice(0, 15)">
                            <small style="display:block;margin-top:4px;color:var(--text-light);font-size:.75rem;">
                                Leave blank for personal orders. If entered, your 15-character GSTIN will appear on your tax invoice.
                            </small>
                        </div>
                    </div>

                    <button class="continue-btn" id="addressContinueBtn" onclick="saveAndGoToPayment()">
                        Continue to Payment
                    </button>
                </div>
            </div>

            <!-- STEP 2: PAYMENT -->
            <div class="co-card" id="paymentCard" style="opacity:.5;pointer-events:none">
                <div class="card-head">
                    <div class="card-head-left">
                        <div class="step-badge" id="payBadge">2</div>
                        <h3>Payment Method</h3>
                    </div>
                    <span style="font-size:.78rem;color:var(--text-light)">Choose how to pay</span>
                </div>
                <div class="card-body">
                    @php
                        $cashfreeEnabled = \App\Models\Setting::get('cashfree_enabled', config('services.cashfree.app_id') ? '1' : '0') === '1';
                        $razorpayEnabled = \App\Models\Setting::get('razorpay_enabled', config('services.razorpay.key_id') ? '1' : '0') === '1';
                        $codEnabled      = \App\Models\Setting::get('cod_enabled', '1') === '1';

                        $defaultMethod = 'cashfree';
                        if (!$cashfreeEnabled) {
                            if ($razorpayEnabled) {
                                $defaultMethod = 'razorpay';
                            } elseif ($codEnabled) {
                                $defaultMethod = 'cod';
                            }
                        }
                    @endphp
                    
                    <div class="payment-methods">
                        @if ($cashfreeEnabled)
                            <div class="pay-method {{ $defaultMethod === 'cashfree' ? 'selected' : '' }}" id="payMethodCashfree" data-method="cashfree"
                                onclick="selectPayMethod(this,'cashfree',true)">
                                <div class="pay-head">
                                    <div class="pay-radio"></div>
                                    <div class="pay-icon" style="color:#059669;" aria-hidden="true">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M6 3h12"/>
                                            <path d="M6 8h12"/>
                                            <path d="m6 13 8.5 8"/>
                                            <path d="M6 13h3"/>
                                            <path d="M9 13c6.667 0 6.667-10 0-10"/>
                                        </svg>
                                    </div>
                                    <div>
                                        <div class="pay-name">Cashfree Online Payment</div>
                                        <div class="pay-sub">Pay securely with UPI, cards, wallets or netbanking</div>
                                    </div>
                                    <div class="pay-tags"></div>
                                </div>
                            </div>
                        @endif

                        @if ($razorpayEnabled)
                            <div class="pay-method {{ $defaultMethod === 'razorpay' ? 'selected' : '' }}" id="payMethodRazorpay" data-method="razorpay"
                                onclick="selectPayMethod(this,'razorpay',true)">
                                <div class="pay-head">
                                    <div class="pay-radio"></div>
                                    <div class="pay-icon">💳</div>
                                    <div>
                                        <div class="pay-name">Razorpay Secure</div>
                                        <div class="pay-sub">Pay with UPI, Cards, Netbanking or Wallets</div>
                                    </div>
                                    <div class="pay-tags"></div>
                                </div>
                            </div>
                        @endif

                        @if ($codEnabled)
                            <div class="pay-method {{ $defaultMethod === 'cod' ? 'selected' : '' }}" id="payMethodCod" data-method="cod"
                                onclick="selectPayMethod(this,'cod',true)">
                                <div class="pay-head">
                                    <div class="pay-radio"></div>
                                    <div class="pay-icon">🤝</div>
                                    <div>
                                        <div class="pay-name">Cash on Delivery (COD)</div>
                                        <div class="pay-sub">Pay in cash upon delivery</div>
                                    </div>
                                    <div class="pay-tags"></div>
                                </div>
                            </div>
                        @endif

                        @if (!$cashfreeEnabled && !$razorpayEnabled && !$codEnabled)
                            <div class="text-danger p-3 text-center w-100" style="font-weight: 800; font-family: 'Nunito', sans-serif;">
                                ⚠️ No payment methods are currently active.
                            </div>
                        @endif
                    </div>
                </div>
            </div>

        </div><!-- /left-panel -->

        <!-- ══ RIGHT: ORDER SUMMARY ══ -->
        <div class="order-summary">
            <div class="os-head">
                <h3>Order Summary</h3>
                <div class="item-count">3 Items</div>
            </div>
            <div class="os-body">
                <div class="cart-items" id="checkoutCartItems"></div>

                <!-- Coupon -->
                <div class="coupon-row" id="couponRow">
                    <div class="coupon-label">Coupon / Promo Code</div>
                    <div class="coupon-input-row">
                        <input class="coupon-input" type="text" placeholder="Enter coupon code" id="couponInput" autocomplete="off">
                        <button type="button" class="coupon-apply-btn" id="couponApplyBtn" onclick="applyCoupon()">Apply</button>
                        <button type="button" class="coupon-remove-btn" id="couponRemoveBtn" onclick="removeCoupon()" aria-label="Remove applied coupon" title="Remove coupon" hidden>&times;</button>
                    </div>
                    <div class="coupon-applied-msg" id="couponMsg"></div>
                </div>

                <!-- Loyalty Coins — Auto Applied -->
                @auth
                @php
                    $userCoinBalance = (int) auth()->user()->coins_balance;
                    $checkoutCoinPolicy = \App\Services\Loyalty\CoinRewardCalculator::policy();
                @endphp
                @if ($userCoinBalance > 0)
                <div class="loyalty-row" id="coinRedeemRow" style="margin-top: 20px; border-top: 2px dashed var(--border); padding-top: 20px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                        <div style="font-family: 'Nunito', sans-serif; font-weight: 800; font-size: 0.82rem; color: var(--dk);">NB Coins 🪙</div>
                        <div id="userCoinBalance" data-balance="{{ $userCoinBalance }}" style="font-family: 'Fredoka One', cursive; color: var(--or); font-size: 0.85rem;">{{ $userCoinBalance }} Available</div>
                    </div>
                    <div id="coinRedeemBox" style="background: #fff8f0; border: 1.5px solid #f5c18a; border-radius: 12px; padding: 12px 16px; display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <span style="font-size: 1.1rem;">🪙</span>
                            <div>
                                <div id="coinsToRedeemValue" style="font-family: 'Fredoka One', cursive; color: var(--or); font-size: 0.9rem; line-height: 1.2;">Calculating...</div>
                                <div id="coinCapRuleNote" style="font-size: 0.7rem; color: #888; margin-top: 2px;">
                                    Applied automatically &middot; Up to {{ $checkoutCoinPolicy['max_redemption_percent'] }}%@if($checkoutCoinPolicy['max_redeemable_coins'] > 0) (max {{ number_format($checkoutCoinPolicy['max_redeemable_coins']) }} coins/order)@endif &middot; {{ $checkoutCoinPolicy['conversion_rate'] }} coins = ₹1
                                </div>
                            </div>
                        </div>
                        <div id="coinDiscountText" style="font-family: 'Nunito', sans-serif; font-weight: 800; font-size: 0.88rem; color: #00a870;">−₹0</div>
                    </div>
                </div>
                @endif
                @endauth


                <!-- Price Breakdown -->
                <div class="price-breakdown" id="priceBreakdown">
                    <div class="pb-row">
                        <span class="pb-label" id="pbMrpLabel">Price (0 items)</span>
                        <span class="pb-val" id="pbMrpValue">₹0</span>
                    </div>
                    <div class="pb-row">
                        <span class="pb-label">Product Discount</span>
                        <span class="pb-val green" id="pbProductDiscount">− ₹0</span>
                    </div>
                       <div class="pb-row" id="couponRow2" style="display:none">
                        <span class="pb-label">Coupon</span>
                        <span class="pb-val green" id="couponDiscount">− ₹0</span>
                    </div>
                    <div class="pb-row" id="pbDeliveryRow">
                        <span class="pb-label">Delivery Charges</span>
                        <span class="pb-val green" id="pbDelivery">FREE 🎉</span>
                    </div>
                    <div class="pb-row" id="pbGstRow">
                        <span class="pb-label" id="pbGstLabel">GST (Applied on top)</span>
                        <span class="pb-val" id="pbGst">₹0</span>
                    </div>
                 
                    <div class="pb-row" id="coinDiscountRow" style="display:none">
                        <span class="pb-label">NB Coins Discount</span>
                        <span class="pb-val green" id="coinDiscountVal">− ₹0</span>
                    </div>
                    <div class="pb-row" id="onlineSwitchRow" style="display:none">
                        <span class="pb-label">Online Payment Discount</span>
                        <span class="pb-val green" id="onlineSwitchVal">− ₹0</span>
                    </div>
                    <div class="pb-row" id="roundOffRow" style="display:none">
                        <span class="pb-label">Round-off</span>
                        <span class="pb-val" id="roundOffVal">₹0.00</span>
                    </div>
                    <div class="text-xs" id="bottomPriceCapNote" style="display:none; color:#9a3412; background:#fff7ed; border:1px solid #fed7aa; border-radius:8px; padding:6px 10px; margin:6px 0 8px; font-weight:700;">
                        Maximum discount limit applied to honor minimum product selling price.
                    </div>
                    <div class="pb-row" id="codFeeRow" style="display:none">
                        <span class="pb-label">COD Fee</span>
                        <span class="pb-val" id="codFeeVal">+ ₹0</span>
                    </div>
                    <div class="pb-divider"></div>
                    <div class="pb-total-row">
                        <div>
                            <div class="pb-total-label">Total Amount</div>
                            <div class="tax-note">Incl. all taxes</div>
                        </div>
                        <div>
                            <div class="pb-total-val" id="totalDisplay">₹0</div>
                        </div>
                    </div>
                </div>
                <!-- Place Order (shown after payment section is active) -->
                <div id="placeOrderWrap" style="display:none;margin-top:16px">
                    <button class="place-order-btn" onclick="openOtpModal()">
                        🔒 Place Order Securely — ₹0
                    </button>
                    <div class="trust-row">
                        <div class="tr-badge">🔒 SSL Secure</div>
                        <div class="tr-badge">✅ FSSAI Certified</div>
                        <div class="tr-badge">🔄 Easy Returns</div>
                    </div>
                </div>

            </div>
        </div>

    </main>

    <!-- ══════════════════════════════
         COD TO PREPAID SWITCH MODAL
    ══════════════════════════════ -->
    <div class="cod-otp-overlay" id="codSwitchOverlay" style="display: none;">
        <div class="cod-otp-backdrop" onclick="closeCodSwitchModal()"></div>
        <div class="cod-otp-card">
            <button type="button" class="cod-otp-close" onclick="closeCodSwitchModal()" aria-label="Close">&times;</button>
            <div class="cod-otp-icon" aria-hidden="true" style="background:linear-gradient(135deg,#ecfdf5 0%,#ede9fe 100%);color:#059669;border-color:#a7f3d0;">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 3h12"/>
                    <path d="M6 8h12"/>
                    <path d="m6 13 8.5 8"/>
                    <path d="M6 13h3"/>
                    <path d="M9 13c6.667 0 6.667-10 0-10"/>
                </svg>
            </div>
            <h3 class="cod-otp-title" id="codSwitchTitle">Switch to Prepaid &amp; Save!</h3>
            <p class="cod-otp-subtitle" id="codSwitchSubtitle">
                Pay online with UPI, Cards, or NetBanking and unlock instant savings on this order.
            </p>
            <div id="codSwitchComparison" style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:18px;text-align:left;">
                <div style="background:#f9fafb;border:1.5px solid #e5e7eb;border-radius:14px;padding:12px;">
                    <div style="font-size:.75rem;font-weight:700;color:#6b7280;">Cash on Delivery</div>
                    <div id="codSwitchCodTotal" style="font-size:1.15rem;font-weight:800;color:#111827;margin-top:2px;">₹0</div>
                </div>
                <div style="background:#ecfdf5;border:1.5px solid #6ee7b7;border-radius:14px;padding:12px;">
                    <div style="font-size:.75rem;font-weight:700;color:#047857;">Prepaid Online</div>
                    <div id="codSwitchOnlineTotal" style="font-size:1.15rem;font-weight:800;color:#065f46;margin-top:2px;">₹0</div>
                </div>
            </div>
            <button type="button" class="cod-otp-submit-btn" id="codSwitchAcceptBtn" onclick="acceptCodPrepaidSwitch()">
                ⚡ Switch to Prepaid &amp; Save ₹0
            </button>
            <button type="button" id="codSwitchRejectBtn" onclick="continueWithCodAfterNudge()" style="margin-top:12px;width:100%;height:44px;background:#f8f7fc;border:1.5px solid #e5dff5;border-radius:12px;color:#4b5563;font-family:'Nunito',sans-serif;font-weight:800;font-size:.92rem;cursor:pointer;">
                Continue with COD Instead
            </button>
        </div>
    </div>

    <!-- ══════════════════════════════
         COD OTP VERIFICATION MODAL
    ══════════════════════════════ -->
    <div class="cod-otp-overlay" id="codOtpOverlay" style="display: none;">
        <div class="cod-otp-backdrop" onclick="closeCodOtpModal()"></div>
        <div class="cod-otp-card">
            <button type="button" class="cod-otp-close" onclick="closeCodOtpModal()" aria-label="Close">&times;</button>
            <div class="cod-otp-icon" aria-hidden="true">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m7.5 4.27 9 5.15" />
                    <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                    <path d="m3.3 7 8.7 5 8.7-5" />
                    <path d="M12 22V12" />
                </svg>
            </div>
            <h3 class="cod-otp-title">Confirm Cash on Delivery</h3>
            <p class="cod-otp-subtitle">
                Please enter the 6-digit verification code sent to <strong id="codOtpMaskedPhone">your phone</strong> to confirm your order.
            </p>
            
            <div class="cod-otp-input-wrap">
                <input type="text" id="codOtpInput" class="cod-otp-input" inputmode="numeric" autocomplete="one-time-code" pattern="\d{6}" maxlength="6" placeholder="• • • • • •">
            </div>
            <div class="cod-otp-error" id="codOtpError" style="display: none;"></div>

            <button type="button" class="cod-otp-submit-btn" id="codOtpSubmitBtn" onclick="submitCodOtp()">
                Verify &amp; Place Order
            </button>

            <div class="cod-otp-resend-wrap">
                <span id="codOtpResendTimer">Resend code in <strong id="codOtpCountdown">30</strong>s</span>
                <button type="button" id="codOtpResendBtn" class="cod-otp-resend-btn" style="display: none;" onclick="resendCodOtp()">Resend Code</button>
            </div>
        </div>
    </div>

    <style>
        .cod-otp-overlay {
            position: fixed;
            inset: 0;
            z-index: 99999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .cod-otp-backdrop {
            position: absolute;
            inset: 0;
            background: rgba(26, 10, 62, 0.48);
            backdrop-filter: blur(4px);
        }
        .cod-otp-card {
            position: relative;
            background: #ffffff;
            border-radius: 24px;
            max-width: 420px;
            width: 100%;
            padding: 32px 28px;
            text-align: center;
            box-shadow: 0 24px 60px rgba(26, 10, 62, 0.22);
            border: 1.5px solid #ebe4f7;
            animation: codModalPop 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards;
            z-index: 1;
        }
        @keyframes codModalPop {
            from { opacity: 0; transform: scale(0.92) translateY(8px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }
        .cod-otp-close {
            position: absolute;
            top: 16px;
            right: 16px;
            background: #f5f0ff;
            border: 1px solid #e4d8fa;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            font-size: 20px;
            line-height: 1;
            color: #5B21B6;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.15s, color 0.15s;
        }
        .cod-otp-close:hover {
            background: #ede4ff;
            color: #1A0A3E;
        }
        .cod-otp-icon {
            width: 60px;
            height: 60px;
            margin: 0 auto 14px;
            border-radius: 18px;
            background: linear-gradient(135deg, #fff0f6 0%, #f3ecff 100%);
            border: 1.5px solid #eadcf8;
            color: #7C3AED;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(124, 58, 237, 0.12);
        }
        .cod-otp-title {
            font-family: 'Fredoka One', cursive;
            font-size: 1.35rem;
            font-weight: 400;
            color: #1A0A3E;
            margin-bottom: 8px;
        }
        .cod-otp-subtitle {
            font-family: 'Nunito', sans-serif;
            font-size: 0.9rem;
            font-weight: 700;
            color: #6b6b80;
            margin-bottom: 22px;
            line-height: 1.5;
        }
        .cod-otp-subtitle strong {
            color: #1A0A3E;
        }
        .cod-otp-input-wrap {
            margin-bottom: 12px;
        }
        .cod-otp-input {
            width: 100%;
            height: 54px;
            text-align: center;
            font-family: 'Nunito', sans-serif;
            font-size: 1.6rem;
            font-weight: 800;
            letter-spacing: 12px;
            color: #1A0A3E;
            background: #faf8ff;
            border: 1.5px solid #ddd0f6;
            border-radius: 14px;
            outline: none;
            transition: border-color 0.15s, box-shadow 0.15s, background 0.15s;
            box-sizing: border-box;
            padding-left: 12px;
        }
        .cod-otp-input:focus {
            border-color: #7C3AED;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.14);
        }
        .cod-otp-error {
            color: #dc2626;
            font-size: 0.85rem;
            font-weight: 700;
            margin-bottom: 14px;
            line-height: 1.35;
        }
        .cod-otp-submit-btn {
            width: 100%;
            height: 50px;
            background: linear-gradient(135deg, #FF4D8F 0%, #7C3AED 100%);
            color: #ffffff;
            border: none;
            border-radius: 14px;
            font-family: 'Nunito', sans-serif;
            font-size: 1rem;
            font-weight: 800;
            cursor: pointer;
            box-shadow: 0 10px 24px rgba(124, 58, 237, 0.26);
            transition: transform 0.15s, box-shadow 0.15s, opacity 0.15s;
        }
        .cod-otp-submit-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 28px rgba(255, 77, 143, 0.32);
        }
        .cod-otp-submit-btn:disabled {
            opacity: 0.65;
            cursor: not-allowed;
            transform: none;
        }
        .cod-otp-resend-wrap {
            margin-top: 16px;
            font-family: 'Nunito', sans-serif;
            font-size: 0.86rem;
            font-weight: 700;
            color: #6b6b80;
        }
        .cod-otp-resend-btn {
            background: none;
            border: none;
            color: #7C3AED;
            font-weight: 800;
            cursor: pointer;
            padding: 0;
            text-decoration: underline;
        }
        .cod-otp-resend-btn:hover {
            color: #5B21B6;
        }
    </style>

    <!-- ══════════════════════════════
                     PHONE / OTP MODAL
                ══════════════════════════════ -->
    <div class="cod-otp-overlay" id="paymentFailedOverlay" style="display: {{ request()->boolean('payment_failed') || request()->boolean('payment_conflict') ? 'flex' : 'none' }};">
        <div class="cod-otp-backdrop" onclick="closePaymentFailedModal()"></div>
        <div class="cod-otp-card" role="dialog" aria-modal="true" aria-labelledby="paymentFailedTitle">
            <button type="button" class="cod-otp-close" aria-label="Close" onclick="closePaymentFailedModal()">&times;</button>
            <div class="cod-otp-icon" style="background:linear-gradient(135deg,#fff1f2 0%,#ffe4e6 100%);border-color:#fecdd3;color:#e11d48;">
                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="15" y1="9" x2="9" y2="15"></line>
                    <line x1="9" y1="9" x2="15" y2="15"></line>
                </svg>
            </div>
            <h3 class="cod-otp-title" id="paymentFailedTitle">{{ request()->boolean('payment_conflict') ? 'Stock Changed During Payment' : 'Payment Not Completed' }}</h3>
            <p class="cod-otp-subtitle" id="paymentFailedMessage">
                {{ session('error') ?: 'No order was placed and your cart items are still saved. You can retry placing your order or choose another payment method.' }}
            </p>
            <div style="display:flex;flex-direction:column;gap:10px;">
                @if (! request()->boolean('payment_conflict'))
                    <button type="button" class="cod-otp-submit-btn" id="retryPaymentBtn" onclick="retryCheckoutPayment()">
                        Retry Payment &amp; Place Order
                    </button>
                @endif
                <button type="button" class="cod-otp-submit-btn" style="background:#f8fafc;color:#1e293b;border:1.5px solid #e2e8f0;box-shadow:none;" onclick="switchPaymentMethodFromFailure()">
                    Change Payment Method / Review Cart
                </button>
            </div>
        </div>
    </div>

    <div class="success-overlay" id="successOverlay">
        <div class="success-box">
            <span class="success-icon">🎉</span>
            <h2>Order Placed!</h2>
            <p>Yay! Your NutriBuddy order has been placed successfully. Your little superheroes will receive their gummies soon!</p>
            <div class="order-id-box" id="successOrderNumber">Order ID: —</div>
            <p style="font-size:.82rem;color:var(--text-light);margin-bottom:20px">Estimated delivery: <strong>2–5 business days</strong><br>You'll receive an SMS confirmation shortly.</p>
            <div class="success-btns">
                <a class="btn-details" id="orderDetailBtn" href="#">📋 View Order Details</a>
                <a class="btn-home" href="{{ route('home') }}">🏠 Back to Home</a>
            </div>
            <div class="redirect-countdown" id="redirectCountdownWrap">
                Auto-redirecting to your order in <strong id="redirectCountdown">5</strong>s…
            </div>
        </div>
    </div>

    <!-- footer -->
    <!-- ══════════════════════════════════════════
                       NEWSLETTER
                  ══════════════════════════════════════════ -->
    <!-- ══════════════════════════════════════════
                       FOOTER
                  ══════════════════════════════════════════ -->@endsection
