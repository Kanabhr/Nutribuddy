@php
    $brand = \App\Support\StorefrontSettings::resolve();
    $headerHasActiveDietSubscription = auth()->check()
        && \App\Support\PlanAccess::slugForUser(auth()->user()) !== null;
    $headerSearchQuery = request()->routeIs('product', 'search') && is_string(request()->query('q')) ? request()->query('q') : '';
@endphp

<nav id="mainNav">
         <button type="button" class="hamburger" id="hamburgerBtn" aria-expanded="false" aria-label="Open menu">
            <img src="{{ asset('img/menu.png') }}" alt="Menu"
                onerror="this.style.display='none';this.parentElement.innerHTML='<span></span><span></span><span></span>'">
        </button>
    <a href="{{ route('home') }}" class="logo-new">
        <img src="{{ $brand['logoUrl'] }}" alt="{{ $brand['siteName'] }}">
    </a>

    <ul class="nav-links">
        <li><a href="{{ route('home') }}">Home</a></li>
        <li><a href="{{ route('about') }}">About Us</a></li>
        <li><a href="{{ route('product') }}">Products</a></li>
        <li><a href="{{ route('diet_chart') }}">Personalized Diet Chart</a></li>
        <li><a href="{{ route('testimonials') }}">Testimonials</a></li>
        <li><a href="{{ route('ingredients') }}">Ingredients</a></li>
        <li><a href="{{ route('broadcast') }}">Podcast</a></li>
        @auth
            @if(request()->is('user/*') || request()->routeIs('userdashboard', 'supplement', 'child-profile', 'growth-signal', 'check-in', 'order', 'wallet', 'nutrition.index', 'user.assessment.*', 'user.orders.*', 'user.invoices.*', 'user.reviews.*', 'user.support-tickets', 'personal-info', 'change-password', 'subscription', 'my-coupons'))
            @unless(isset($isUserPanel) && $isUserPanel)
                <li class="divider">|</li>
                <li><a href="{{ route('userdashboard') }}">Overview</a></li>
                <li><a href="{{ route('supplement') }}">Supplement</a></li>
                <li><a href="{{ route('child-profile') }}">Child Profile</a></li>
                @if($headerHasActiveDietSubscription)
                    <li><a href="{{ route('growth-signal') }}">Growth Signals</a></li>
                @endif
                <li><a href="{{ route('check-in') }}">Quarterly Check-in</a></li>
                <li><a href="{{ route('order') }}">Order</a></li>
            @endunless
            @endif
        @endauth
    </ul>

    <div class="nav-actions">
        <button type="button" class="nav-search-btn" id="navSearchBtn" title="Search" aria-label="Search"
            aria-expanded="false" aria-controls="navSearchPanel">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="11" cy="11" r="7"></circle>
                <path d="m20 20-3.5-3.5"></path>
            </svg>
        </button>

        <button id="cartIconBtn" title="View Cart">
            <img src="{{ asset('img/shopping-cart.png') }}" alt="Cart"
                onerror="this.style.display='none';this.parentElement.insertAdjacentHTML('afterbegin','<span style=\'font-size:1.15rem\'>🛒</span>')">
            <span class="cart-count" id="cartCount" data-guest="{{ auth()->check() ? 'false' : 'true' }}">0</span>
        </button>

        <div class="profile-dropdown">
            <button type="button" id="profileIconBtn" class="nav-icon-link profile-btn" title="Account">
                <img src="{{ asset('img/user.png') }}" alt="Profile" style="width:24px;height:24px;border-radius:50%;"
                    onerror="this.style.display='none';this.parentElement.insertAdjacentHTML('afterbegin','<span style=\'font-size:1.15rem\'>👤</span>')">
            </button>
            <div class="dropdown-content">
                @auth
                    <div class="user-info-box">
                        <span class="user-name">{{ Auth::user()->name }}</span>
                        <span class="user-role">{{ ucfirst(Auth::user()->role) }}</span>
                    </div>
                    <hr>
                    <a href="{{ route('userdashboard') }}">
                        <iconify-icon icon="solar:widget-outline"></iconify-icon> Dashboard
                    </a>
                    <a href="{{ route('personal-info') }}">
                        <iconify-icon icon="solar:user-outline"></iconify-icon> My Profile
                    </a>
                    <hr>
                    <form action="{{ route('frontend.logout') }}" method="POST" id="logoutForm">
                        @csrf
                        <a href="#" onclick="document.getElementById('logoutForm').submit();" class="logout-link">
                            <iconify-icon icon="solar:logout-outline"></iconify-icon> Logout
                        </a>
                    </form>
                @else
                    <a href="javascript:void(0)" onclick="openLoginModal()" class="login-link">
                        <iconify-icon icon="solar:login-outline"></iconify-icon> Login
                    </a>
                @endauth
            </div>
        </div>

        <a href="{{ route('contact') }}" class="nav-cta">Contact Us</a>

   
    </div>

    <div class="nav-search-panel" id="navSearchPanel" hidden>
        <form class="nav-search" method="GET" action="{{ route('search') }}" role="search">
            <input type="search" name="q" id="navSearchInput" value="{{ $headerSearchQuery }}" required
                placeholder="Search products, blogs, ingredients and more" aria-label="Search the website"
                maxlength="100" autocomplete="off">
            <button type="submit">Search</button>
        </form>
    </div>
</nav>

<script>
    (function () {
        const btn = document.getElementById('navSearchBtn');
        const panel = document.getElementById('navSearchPanel');
        const input = document.getElementById('navSearchInput');
        if (!btn || !panel || !input) return;

        function toggle(open) {
            panel.hidden = !open;
            btn.setAttribute('aria-expanded', String(open));
            if (open) {
                input.focus();
                input.select();
            }
        }

        btn.addEventListener('click', () => toggle(panel.hidden));
        document.addEventListener('click', (event) => {
            if (!panel.hidden && !panel.contains(event.target) && !btn.contains(event.target)) toggle(false);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !panel.hidden) {
                toggle(false);
                btn.focus();
            }
        });
    })();
</script>

<style>
    /* Header site search: an icon that opens a search bar under the header */
    .nav-search-btn {
        align-items: center;
        background: var(--cr);
        border: 2.5px solid var(--pkl);
        border-radius: 50%;
        color: var(--dk);
        cursor: pointer;
        display: flex;
        flex-shrink: 0;
        height: 44px;
        justify-content: center;
        padding: 0;
        transition: all .2s;
        width: 44px;
    }

    .nav-search-btn:hover,
    .nav-search-btn[aria-expanded="true"] {
        background: var(--pkl);
        border-color: var(--pk);
    }

    .nav-search-panel {
        background: #fff;
        box-shadow: 0 12px 24px rgba(0, 0, 0, .1);
        left: 0;
        padding: 16px 5%;
        position: absolute;
        right: 0;
        top: 100%;
    }

    .nav-search-panel[hidden] {
        display: none;
    }

    .nav-search {
        align-items: center;
        background: #fff;
        border: 2px solid var(--pkl);
        border-radius: 999px;
        display: flex;
        margin: 0 auto;
        max-width: 720px;
        overflow: hidden;
    }

    .nav-search:focus-within {
        border-color: var(--pk);
    }

    .nav-search input {
        background: transparent;
        border: 0;
        flex: 1 1 auto;
        font-family: 'DM Sans', sans-serif;
        font-size: 16px;
        min-width: 0;
        outline: none;
        padding: 11px 8px 11px 20px;
    }

    .nav-search button {
        align-self: stretch;
        background: var(--pk);
        border: 0;
        color: #fff;
        cursor: pointer;
        font-weight: 700;
        padding: 0 22px;
    }

    @media (max-width: 1024px) {
        .nav-search-btn { height: 40px; width: 40px; }
    }

    @media (max-width: 640px) {
        .nav-search-btn { height: 38px; width: 38px; }
        .nav-search-panel { padding: 12px; }
    }

    @media (max-width: 400px) {
        .nav-search-btn { height: 34px; width: 34px; }
    }

    /* Profile Dropdown Styles */
    .profile-dropdown {
        position: relative;
        display: inline-block;
    }

    .profile-btn {
        background: var(--cr);
        border: 2.5px solid var(--pkl);
        border-radius: 50%;
        cursor: pointer;
        padding: 0;
        width: 44px;
        height: 44px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s;
        flex-shrink: 0;
    }

    .profile-btn:hover {
        background: var(--pkl);
        border-color: var(--pk);
        transform: scale(1.08);
    }

    .dropdown-content {
        display: none;
        position: absolute;
        right: 0;
        top: 100%;
        background-color: #fff;
        min-width: 220px;
        box-shadow: 0px 10px 25px rgba(0,0,0,0.1);
        z-index: 1000;
        border-radius: 16px;
        padding: 12px 0;
        margin-top: 12px; /* Visual gap */
        border: 1px solid rgba(255, 107, 156, 0.1);
        animation: fadeInDown 0.3s ease;
    }

    /* Invisible bridge to prevent losing hover when moving mouse across the gap */
    .profile-dropdown::after {
        content: "";
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        height: 20px; /* Bridge height covers the 12px gap + overlap */
        display: none;
    }

    .profile-dropdown:hover::after {
        display: block;
    }

    @keyframes fadeInDown {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .profile-dropdown:hover .dropdown-content {
        display: block;
    }

    .profile-dropdown:focus-within .dropdown-content {
        display: block;
    }

    .dropdown-content a {
        color: #444;
        padding: 12px 20px;
        text-decoration: none;
        display: flex;
        align-items: center;
        gap: 12px;
        font-size: 0.9rem;
        font-weight: 500;
        transition: all 0.3s;
    }

    .dropdown-content a:hover {
        background-color: rgba(255, 107, 156, 0.05);
        color: var(--pk);
        padding-left: 25px;
    }

    .dropdown-content hr {
        border: 0;
        border-top: 1px solid #f0f0f0;
        margin: 8px 0;
    }

    .user-info-box {
        padding: 10px 20px 15px;
        display: flex;
        flex-direction: column;
        border-bottom: 1px solid #f0f0f0;
        margin-bottom: 8px;
    }

    .user-name {
        font-weight: 800;
        color: #333;
        font-size: 1rem;
        font-family: 'Fredoka One', cursive;
        color: var(--pk);
    }

    .user-role {
        font-size: 0.75rem;
        color: #999;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-top: 2px;
    }

    .logout-link {
        color: #ff4757 !important;
    }

    .logout-link:hover {
        background-color: #fff1f2 !important;
    }

    .login-link {
        font-weight: 700 !important;
        color: var(--pk) !important;
    }

    @media (max-width: 900px) {
        .dropdown-content {
            position: fixed;
            right: 12px;
            top: 72px;
            max-width: calc(100vw - 24px);
        }
    }

    /* User panel menu items styling */
    .nav-links li.divider {
        display: none;
        opacity: 0.3;
        padding: 0 12px;
    }

    @media (min-width: 1200px) {
        .nav-links li.divider {
            display: block;
        }
        
        .nav-links li.divider::before {
            content: "•";
            color: #ccc;
        }
    }

    @media (max-width: 900px) {
        .nav-links li.divider {
            display: none !important;
        }
    }
</style>

<div class="menu-overlay" id="menuOverlay"></div>

<style>
    @if(isset($isUserPanel) && $isUserPanel)
    .mobile-menu.open {
        max-height: unset !important;
        overflow-y: auto !important;
        overflow-x: hidden !important;
        height: calc(100vh - 68px) !important;
    }
    .mobile-menu ul {
        padding-bottom: 16px !important;
    }
    @endif
</style>

<div class="mobile-menu" id="mobileMenu" aria-hidden="true">
    <ul>
        @if(isset($isUserPanel) && $isUserPanel)
            {{-- ORDERS & PRODUCTS SECTION --}}
            <li class="mob-cat-title"
                style="font-family:'Fredoka One',cursive;font-size:.7rem;color:var(--pk);padding:10px 6%;letter-spacing:1px;text-transform:uppercase;">
                ORDERS &amp; PRODUCTS</li>
            <li><a href="{{ route('userdashboard') }}">Overview</a></li>
            <li><a href="{{ route('wallet') }}">NB Coins Wallet</a></li>
            <li><a href="{{ route('order') }}">Order</a></li>
            <li><a href="{{ route('user.orders.returns.index') }}">Returns</a></li>
            <li><a href="{{ route('user.invoices.index') }}">Invoices</a></li>
            <li><a href="{{ route('user.product-subscriptions.index') }}">Product Subscriptions</a></li>
            <li><a href="{{ route('user.reviews.index') }}">My Reviews</a></li>
            <li><a href="{{ route('user.support-tickets') }}">Support Tickets</a></li>

            {{-- DIET CHART SECTION --}}
            <li class="mob-cat-title"
                style="font-family:'Fredoka One',cursive;font-size:.7rem;color:var(--pk);padding:10px 6%;letter-spacing:1px;text-transform:uppercase;margin-top:12px;">
                DIET CHART</li>
            <li><a href="{{ route('child-profile') }}">Child Profile</a></li>
            <li><a href="{{ route('nutrition.index') }}">Nutrition</a></li>
            <li><a href="{{ route('supplement') }}">Supplement</a></li>
            @if($headerHasActiveDietSubscription)
                <li><a href="{{ route('growth-signal') }}">Growth Signals</a></li>
            @endif
            <li><a href="{{ route('check-in') }}">Quarterly Check-in</a></li>
            <li><a href="{{ route('subscription') }}">Diet Chart Subscription</a></li>

            {{-- HEALTH ASSESSMENT SECTION --}}
            <li class="mob-cat-title"
                style="font-family:'Fredoka One',cursive;font-size:.7rem;color:var(--pk);padding:10px 6%;letter-spacing:1px;text-transform:uppercase;margin-top:12px;">
                HEALTH ASSESSMENT</li>
            <li><a href="{{ route('user.assessment.index') }}">Start Assessment</a></li>
            <li><a href="{{ route('user.assessment.history') }}">Assessment History</a></li>
            @auth
                @php $mobileLatestAttempt = auth()->user()->assessmentAttempts()->latest()->first(); @endphp
                @if($mobileLatestAttempt)
                    <li><a href="{{ route('user.assessment.result', $mobileLatestAttempt) }}">Latest Result</a></li>
                @endif
            @endauth

            {{-- ACCOUNT SECTION --}}
            <li class="mob-cat-title"
                style="font-family:'Fredoka One',cursive;font-size:.7rem;color:var(--pk);padding:10px 6%;letter-spacing:1px;text-transform:uppercase;margin-top:12px;">
                ACCOUNT</li>
            <li><a href="{{ route('personal-info') }}">Personal Info</a></li>
            <li><a href="{{ route('my-coupons') }}">My Coupons</a></li>
        @else
            <li class="mob-cat-title"
                style="font-family:'Fredoka One',cursive;font-size:.7rem;color:var(--pk);padding:10px 6%;letter-spacing:1px;text-transform:uppercase;">
                GLOBAL</li>
            <li><a href="{{ route('home') }}">Home</a></li>
            <li><a href="{{ route('about') }}">About Us</a></li>
            <li><a href="{{ route('product') }}">Products</a></li>
            <li><a href="{{ route('diet_chart') }}">Personalized Diet Chart</a></li>
            <li><a href="{{ route('testimonials') }}">Testimonials</a></li>
            <li><a href="{{ route('ingredients') }}">Ingredients</a></li>
            <li><a href="{{ route('broadcast') }}">Podcast</a></li>
        @endif
    </ul>
    <div class="mobile-cta-wrap">
        @if(isset($isUserPanel) && $isUserPanel)
            @auth
                <form action="{{ route('frontend.logout') }}" method="POST" style="margin:0;">
                    @csrf
                    <button type="submit" class="mobile-logout-cta">Logout</button>
                </form>
            @endauth
        @else
            <a href="{{ route('contact') }}">Contact Us</a>
        @endif
    </div>
</div>

<div id="cart-popup">
    <div class="popup-inner">
        <button type="button" class="close-cart" id="closeCart" aria-label="Close cart">&times;</button>
        <div class="cart-inner">
            <h4 class="title-text"> Cart Items <span id="cartPopupCount">0</span></h4>

            <div id="cartPopupItems"></div>

            <div class="text-box">
                <h5>Subtotal</h5>
                <span id="cartPopupSubtotal">Rs. 0</span>
            </div>

            <div class="btn-box">
                <a href="{{ route('cart.page') }}">View Cart</a>
                <a href="{{ route('checkout.index') }}">Checkout &rarr;</a>
            </div>
        </div>
    </div>
</div>
