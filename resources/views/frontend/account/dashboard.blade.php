@extends('layouts.user-panel')
@section('title', 'Dashboard — NutriBuddy Kids')
@section('panel-page-class', 'panel-userdashboard')

@section('panel-content')
  <div class="ud-main">
    {{-- ══ MOBILE TOPBAR ══ --}}
    <div class="page">

      <!-- WELCOME BANNER -->
      <div class="welcome-banner d1">
        <div class="welcome-text" style="position:relative;z-index:1">
          <h2>Welcome back, <span>{{ Auth::user()->name }}!</span> </h2>
          <p id="udWelcomeLine">Here's a quick overview of your account activity.<br>You have <strong
              style="color:var(--ye)">0 pending
              orders</strong> awaiting delivery.</p>
        </div>
        <div class="welcome-right">
          <div class="banner-stat">
            <div class="bs-num" id="udTotalSpent">₹0</div>
            <div class="bs-lbl">Total Spent</div>
          </div>
          <div class="banner-stat">
            <div class="bs-num" id="udOrdersCount">0</div>
            <div class="bs-lbl">Orders</div>
          </div>
          <div class="banner-emoji"></div>
        </div>
      </div>

      <!-- QUICK ACTIONS (3 CARDS) -->
      <div class="qa-grid">
        <a href="{{ route('product') }}" class="qa-btn is-shop d3">
          <div class="qi" style="background:#fff0f6;color:#db2777;">
            <svg class="qa-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor"
              stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
              <circle cx="9" cy="21" r="1" />
              <circle cx="20" cy="21" r="1" />
              <path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.8a2 2 0 0 0 2-1.6L23 6H6" />
            </svg>
          </div>
          <div class="qa-copy">
            <span>Shop Now</span>
            <small>Browse kids nutrition &amp; gummies</small>
          </div>
          <span class="qa-arrow" aria-hidden="true">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
              stroke-linecap="round" stroke-linejoin="round">
              <polyline points="9 18 15 12 9 6" />
            </svg>
          </span>
        </a>
        <a href="{{ route('order') }}" class="qa-btn is-track d4">
          <div class="qi" style="background:#ecfeff;color:#0284c7;">
            <svg class="qa-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor"
              stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
              <path d="m12 3 9 5-9 5-9-5 9-5Z" />
              <path d="M3 8v9l9 5 9-5V8M12 13v9M7.5 5.5l9 5" />
            </svg>
          </div>
          <div class="qa-copy">
            <span>My Orders</span>
            <small>Check shipments &amp; order updates</small>
          </div>
          <span class="qa-arrow" aria-hidden="true">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
              stroke-linecap="round" stroke-linejoin="round">
              <polyline points="9 18 15 12 9 6" />
            </svg>
          </span>
        </a>
        <a href="{{ route('child-profile') }}" class="qa-btn is-child d5">
          <div class="qi" style="background:#f3ecff;color:#7C3AED;">
            <svg class="qa-icon" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor"
              stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
              <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
              <circle cx="12" cy="7" r="4" />
            </svg>
          </div>
          <div class="qa-copy">
            <span>Child Profile</span>
            <small>View growth &amp; nutrient profile</small>
          </div>
          <span class="qa-arrow" aria-hidden="true">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
              stroke-linecap="round" stroke-linejoin="round">
              <polyline points="9 18 15 12 9 6" />
            </svg>
          </span>
        </a>
      </div>

      <!-- BOTTOM GRID -->
      <div class="bottom-grid">

        <!-- RECENT ORDERS -->
        <div class="box">
          <div class="box-head">
            <h3>📋 Recent Orders</h3>
            <a href="{{ route('order') }}" class="view-all">View All</a>
          </div>
          <div style="overflow-x:auto">
            <table class="orders-table">
              <thead>
                <tr>
                  <th>Order #</th>
                  <th>Date</th>
                  <th>Amount</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody id="udRecentOrdersBody"></tbody>
            </table>
          </div>
        </div>

        <!-- RIGHT COLUMN -->
        <div style="display:flex;flex-direction:column;gap:16px">
          <!-- Assessment Widget -->
          @php
            $latestAttempt = $dashboardChild
              ? auth()->user()->assessmentAttempts()->where('child_id', $dashboardChild->id)->latest()->first()
              : auth()->user()->assessmentAttempts()->latest()->first();
            $assessmentHref = $dashboardChild
              ? route('user.assessment.index', ['child_id' => $dashboardChild->id])
              : route('user.assessment.index');
          @endphp
          <div class="progress-card" onclick="window.location.href='{{ $assessmentHref }}'"
            style="cursor: pointer; background: linear-gradient(135deg, var(--pkl) 0%, var(--pul) 100%);">
            <h4 style="color: var(--pu);">🩺 Health Score{{ $dashboardChild ? ' · ' . $dashboardChild->name : '' }}</h4>
            @if($latestAttempt)
              <div style="font-family: 'Fredoka One', cursive; font-size: 1.8rem; color: var(--pu); margin: 8px 0;">
                {{ number_format($latestAttempt->percentage, 0) }}%
              </div>
              <p style="font-size: 0.8rem; color: var(--text-light);">{{ $latestAttempt->result_level }} (Latest)</p>
              <div class="progress-bar" style="height: 6px; margin-top: 10px;">
                <div class="progress-fill" style="width:{{ $latestAttempt->percentage }}%; background: var(--pu);"></div>
              </div>
            @else
              <div style="font-family: 'Fredoka One', cursive; font-size: 1.2rem; color: var(--pu); margin: 8px 0;">
                Not Taken Yet
              </div>
              <p style="font-size: 0.8rem; color: var(--text-light);">Take {{ $dashboardChild ? $dashboardChild->name . '\'s' : 'your' }} first assessment now!</p>
              <a href="{{ $assessmentHref }}" class="assessment-cta">Take Assessment <span
                  aria-hidden="true">&rarr;</span></a>
            @endif
          </div>
          <!-- Loyalty -->
          <div class="progress-card" onclick="window.location.href='{{ route('wallet') }}'" style="cursor: pointer;">
            <h4>NB Coins Wallet 🪙</h4>
            <div style="font-family: 'Fredoka One', cursive; font-size: 1.8rem; color: var(--or); margin: 8px 0;">
              {{ auth()->user()->coins_balance }}
            </div>
            <p style="font-size: 0.8rem; color: var(--text-light);">Available for your next discount!</p>
            <div class="progress-bar" style="height: 6px; margin-top: 10px;">
              <div class="progress-fill"
                style="width:{{ min(100, (auth()->user()->coins_balance / 1000) * 100) }}%; background: var(--or);"></div>
            </div>
            <div class="progress-labels"><span>0</span><span>Next goal: 1000</span></div>
          </div>
          <!-- Reviews -->
          <div class="box" style="flex:1">
            <div class="box-head">
              <h3>Recent Reviews</h3>
              <a href="{{ route('user.reviews.index') }}" class="view-all">See All</a>
            </div>
            <div class="reviews-list">
              @forelse($recentReviews as $review)
                <div class="review-item">
                  <div class="review-avatar" style="background:{{ $loop->odd ? 'var(--mnl)' : 'var(--skl)' }}">
                    @if($review->product?->primaryImage)
                      <img src="{{ asset('storage/' . $review->product->primaryImage->image_path) }}" alt="" loading="lazy"
                        style="width:100%;height:100%;object-fit:cover;border-radius:inherit">
                    @else
                      {{ strtoupper(substr($review->product?->name ?? 'P', 0, 1)) }}
                    @endif
                  </div>
                  <div>
                    <div class="rp">{{ $review->product?->name ?? 'Product unavailable' }}</div>
                    <div class="stars" role="img" aria-label="{{ $review->rating }} out of 5 stars">
                      @for($star = 1; $star <= 5; $star++)@if($star <= $review->rating)&#9733;@else&#9734;@endif @endfor
                    </div>
                    @if($review->comment)
                      <div class="rtxt">{{ $review->comment }}</div>
                    @endif
                  </div>
                </div>
              @empty
                <div style="padding:16px 20px;text-align:center;font-size:.82rem;color:var(--muted)">
                  You have not reviewed a product from your orders yet.
                  <a href="{{ route('user.reviews.index') }}" style="color:var(--pk);font-weight:700">Review an ordered
                    product</a>
                </div>
              @endforelse
            </div>
          </div>
        </div>

      </div><!-- /bottom-grid -->

      @php
        $dashPlanName = $dashboardDietSubscription?->subscriptionPlan?->name
          ?? ($dashboardAssessment?->model_level ? ucfirst($dashboardAssessment->model_level) . ' Plan' : 'Diet Chart');
        $dashPlanStatusText = $dashboardDietPlan
          ? 'Active'
          : ($dashboardLatestPlan ? 'Under Review' : ($dashboardChild ? 'Plan Needed' : 'Not Started'));
        $dashPlanStatusClass = $dashboardDietPlan
          ? 'is-active'
          : ($dashboardLatestPlan ? 'is-pending' : 'is-choose');
        $dashDietCtaUrl = ($dashboardChild && ($dashboardDietPlan || $dashboardLatestPlan))
          ? route('nutrition.child', $dashboardChild->id)
          : route('diet_chart') . '#pricing';
        $dashDietCtaLabel = ($dashboardChild && ($dashboardDietPlan || $dashboardLatestPlan))
          ? 'View diet chart'
          : 'Explore diet plans';
        $dashboardSubs = $recentProductSubscriptions
          ?? ($featuredProductSubscription ? collect([$featuredProductSubscription]) : collect());
        $activeSubsCount = (int) ($activeProductSubscriptionsCount ?? 0);
        $totalSubsCount = (int) ($totalProductSubscriptionsCount ?? $dashboardSubs->count());
      @endphp

      <!-- DIET & SUBSCRIPTIONS OVERVIEW ROW -->
      @include('partials.user-child-switcher', [
        'children' => $dashboardChildren ?? collect(),
        'activeChild' => $dashboardChild ?? null,
        'statuses' => $childPlanStatuses ?? [],
        'routeBuilder' => fn($option) => route('userdashboard', ['child_id' => $option->id]),
      ])
      <div class="ud-wellness-sub-grid">
        <section class="ud-overview-diet-card" aria-label="Diet &amp; Nutrition">
          <div class="ud-overview-diet-copy">
            <div class="ud-overview-card-head">
              <span class="ud-overview-card-icon" aria-hidden="true">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                  stroke-linecap="round" stroke-linejoin="round">
                  <path d="M3 10.5 12 3l9 7.5" />
                  <path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5" />
                  <path d="M9 21v-6h6v6" />
                </svg>
              </span>
              <h3>Diet &amp; Nutrition</h3>
            </div>

            <div class="ud-overview-pill-row">
              <span class="ud-overview-plan-pill">{{ $dashPlanName }}</span>
              <span class="ud-overview-status-pill {{ $dashPlanStatusClass }}">{{ $dashPlanStatusText }}</span>
            </div>

            <p class="ud-overview-diet-desc">
              @if($dashboardChild)
                Personalised diet guidance for {{ $dashboardChild->name }} with balanced, age-appropriate meals.
              @else
                Personalised diet guidance with balanced, age-appropriate meals for your child.
              @endif
            </p>

            <a href="{{ $dashDietCtaUrl }}" class="ud-overview-diet-cta">
              {{ $dashDietCtaLabel }} <span aria-hidden="true">&rarr;</span>
            </a>
          </div>

          <div class="ud-overview-diet-visual" aria-hidden="true">
            <img src="{{ asset('img/fruits-k.png') }}" alt="" loading="lazy">
          </div>
        </section>

        <section class="ud-overview-sub-card" aria-label="Subscriptions">
          <div class="ud-overview-sub-top">
            <div class="ud-overview-card-head">
              <span class="ud-overview-card-icon is-sub" aria-hidden="true">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                  stroke-linecap="round" stroke-linejoin="round">
                  <rect x="3" y="4" width="18" height="18" rx="2" />
                  <line x1="16" y1="2" x2="16" y2="6" />
                  <line x1="8" y1="2" x2="8" y2="6" />
                  <line x1="3" y1="10" x2="21" y2="10" />
                </svg>
              </span>
              <h3>Subscriptions</h3>
            </div>
            <a href="{{ route('user.product-subscriptions.index') }}"
              class="ud-overview-sub-badge {{ $activeSubsCount > 0 ? 'is-active' : 'is-neutral' }}"
              style="text-decoration:none;">
              {{ $activeSubsCount }} Active
            </a>
          </div>

          @if($dashboardSubs->isNotEmpty())
            <div class="ud-overview-sub-list {{ $dashboardSubs->count() > 1 ? 'is-multi' : '' }}">
              @foreach($dashboardSubs as $subItem)
                @php
                  $subItemImg = $subItem->product?->defaultCardImageUrl('img/product2.png') ?? asset('img/product2.png');
                @endphp
                <div class="ud-overview-sub-body">
                  <div class="ud-overview-sub-thumb">
                    <img src="{{ $subItemImg }}"
                      alt="{{ $subItem->product?->name ?? 'Subscription product' }}" loading="lazy">
                  </div>

                  <div class="ud-overview-sub-info">
                    <strong>{{ $subItem->product?->name ?? 'Product Subscription' }}</strong>
                    <div class="ud-overview-sub-meta">
                      @if($subItem->next_billing_at && $subItem->isActive())
                        <span>Next delivery: {{ $subItem->next_billing_at->format('d M Y') }}</span>
                      @else
                        <span>Status: {{ ucfirst(strtolower((string) $subItem->status)) }}</span>
                      @endif
                      <span>
                        {{ $subItem->max_cycles ? $subItem->max_cycles . ' Months Plan' : 'Monthly AutoPay' }}
                        @if($subItem->recurring_price)
                          &middot; ₹{{ number_format((float) $subItem->recurring_price, 0) }}/mo
                        @endif
                      </span>
                    </div>
                  </div>

                  <a href="{{ route('user.product-subscriptions.show', $subItem) }}"
                    class="ud-overview-sub-manage">
                    Manage
                  </a>
                </div>
              @endforeach
            </div>

            @if($totalSubsCount > $dashboardSubs->count())
              <div class="ud-overview-sub-footer">
                <a href="{{ route('user.product-subscriptions.index') }}" class="ud-overview-sub-view-all">
                  View all {{ $totalSubsCount }} subscriptions &rarr;
                </a>
              </div>
            @endif
          @else
            <div class="ud-overview-sub-body is-empty">
              <div class="ud-overview-sub-info">
                <strong>No active product subscriptions yet</strong>
                <div class="ud-overview-sub-meta">
                  <span>Monthly AutoPay product refills and schedules appear here.</span>
                </div>
              </div>

              <a href="{{ route('user.product-subscriptions.index') }}" class="ud-overview-sub-manage">
                Manage
              </a>
            </div>
          @endif
        </section>
      </div>

      <!-- REWARDS & EXPERT CORNER PROMO ROW -->
      <div class="ud-promo-grid">
        <!-- <a href="{{ route('my-coupons') }}" class="ud-promo-card ud-promo-rewards">
            <div class="ud-rewards-top">
              <div class="ud-rewards-coin-badge" aria-hidden="true">
                <svg viewBox="0 0 64 64" width="54" height="54" fill="none" xmlns="http://www.w3.org/2000/svg">
                  <defs>
                    <linearGradient id="udCoinGold1" x1="12" y1="8" x2="54" y2="54" gradientUnits="userSpaceOnUse">
                      <stop offset="0%" stop-color="#FFE57F" />
                      <stop offset="55%" stop-color="#F5B727" />
                      <stop offset="100%" stop-color="#D97706" />
                    </linearGradient>
                    <linearGradient id="udCoinGold2" x1="8" y1="24" x2="40" y2="58" gradientUnits="userSpaceOnUse">
                      <stop offset="0%" stop-color="#FDE68A" />
                      <stop offset="100%" stop-color="#D97706" />
                    </linearGradient>
                  </defs>
                  <circle cx="36" cy="27" r="20" fill="url(#udCoinGold1)" stroke="#F59E0B" stroke-width="2" />
                  <circle cx="36" cy="27" r="15" fill="none" stroke="#FEF3C7" stroke-width="1.6" stroke-opacity="0.75" />
                  <path
                    d="M36 18.5L38.4 23.6L44 24.4L39.9 28.3L40.9 33.8L36 31.1L31.1 33.8L32.1 28.3L28 24.4L33.6 23.6L36 18.5Z"
                    fill="#FFFBEB" />
                  <ellipse cx="22" cy="46" rx="14" ry="5.5" fill="#D97706" />
                  <path d="M8 40V46C8 49 14.3 51.5 22 51.5C29.7 51.5 36 49 36 46V40H8Z" fill="url(#udCoinGold2)" />
                  <ellipse cx="22" cy="40" rx="14" ry="5.5" fill="#FCD34D" stroke="#F59E0B" stroke-width="1.5" />
                </svg>
              </div>

              <div class="ud-rewards-copy">
                <div class="ud-rewards-title">Rewards &amp; Coupons</div>
                <div class="ud-rewards-balance">
                  <strong>{{ number_format((int) (auth()->user()->coins_balance ?? 0)) }}</strong>
                  <span>NB Coins</span>
                </div>
              </div>

              <span class="ud-rewards-arrow" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                  stroke-linecap="round" stroke-linejoin="round">
                  <polyline points="9 18 15 12 9 6" />
                </svg>
              </span>
            </div>

            <div class="ud-rewards-note">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9" />
                <path d="M12 8v8" />
                <path d="m8.5 13 3.5 3 3.5-3" />
              </svg>
              <span>Earn more coins on your next order!</span>
            </div>
          </a> -->

        <div class="ud-promo-card ud-promo-podcast">
          <div class="ud-podcast-copy">
            <div class="ud-podcast-eyebrow">
              <span class="ud-podcast-eyebrow-icon" aria-hidden="true">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                  stroke-linecap="round" stroke-linejoin="round">
                  <rect x="2" y="4" width="20" height="16" rx="4" />
                  <polygon points="10 9 15 12 10 15 10 9" fill="currentColor" stroke="none" />
                </svg>
              </span>
              <span>The Expert Corner</span>
            </div>

            <h3>Raising healthy kids, together.</h3>
            <p>Expert conversations. Real parenting questions.</p>

            <div class="ud-podcast-actions">
              <a href="{{ route('broadcast') }}" class="ud-podcast-cta">
                Explore episodes <span aria-hidden="true">&rarr;</span>
              </a>
            </div>
          </div>

          <a href="{{ route('broadcast') }}" class="ud-podcast-media" aria-label="Watch NutriBuddy Podcast episodes">
            <img src="{{ asset('img/podcast.png') }}" alt="NutriBuddy Podcast — Kids &amp; Immunity" loading="lazy">
            <span class="ud-podcast-tag">
              <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <polygon points="6 4 20 12 6 20 6 4" />
              </svg>
              Podcast
            </span>
            <span class="ud-podcast-play" aria-hidden="true">
              <svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor">
                <polygon points="6 4 20 12 6 20 6 4" />
              </svg>
            </span>
          </a>
        </div>
      </div>

    </div><!-- /page -->
  </div><!-- /ud-main -->

  @push('scripts')
    <script>
    </script>
  @endpush
@endsection

@push('scripts')
  <script>
    (function () {
      const ordersUrl = @json(route('user.orders.index'));
      const orderDetailPageTemplate = @json(route('user.orders.detail-page', ['order' => '__ORDER_ID__']));

      function money(value) {
        return `₹${Number(value || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
      }

      function dateText(value) {
        const dt = new Date(value);
        return Number.isNaN(dt.getTime()) ? '-' : dt.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
      }

      function badgeClass(status) {
        if (status === 'delivered') return 's-delivered';
        if (status === 'cancelled') return 's-cancelled';
        return 's-pending';
      }

      async function loadDashboardOrders() {
        const res = await fetch(ordersUrl, { headers: { 'Accept': 'application/json' } });
        if (res.status === 401 || res.status === 419) {
          window.location.href = '/login';
          return;
        }
        if (!res.ok) return;

        const payload = await res.json();
        const orders = payload.data || [];

        const total = orders.length;
        const pending = orders.filter(o => ['pending', 'confirmed', 'processing', 'packed', 'shipped'].includes(o.status)).length;
        const totalSpent = orders.reduce((sum, o) => sum + Number(o.grand_total || 0), 0);

        document.getElementById('udOrdersCount').textContent = total;
        document.getElementById('udTotalSpent').textContent = money(totalSpent);
        document.getElementById('udWelcomeLine').innerHTML =
          `Here's a quick overview of your account activity.<br>You have <strong style="color:var(--ye)">${pending} pending orders</strong> awaiting delivery.`;

        const body = document.getElementById('udRecentOrdersBody');
        body.innerHTML = '';
        orders.slice(0, 4).forEach(o => {
          const detailUrl = orderDetailPageTemplate.replace('__ORDER_ID__', o.id);
          const tr = document.createElement('tr');
          tr.innerHTML = `
              <td><a href="${detailUrl}" class="order-id">${o.order_number}</a></td>
              <td>${dateText(o.placed_at || o.created_at)}</td>
              <td><strong>${money(o.grand_total)}</strong></td>
              <td><span class="status-badge ${badgeClass(o.status)}">${String(o.status || '').toUpperCase()}</span></td>
            `;
          body.appendChild(tr);
        });

        if (!orders.length) {
          body.innerHTML = `<tr><td colspan="4" style="padding:14px 10px;color:var(--muted)">No orders yet.</td></tr>`;
        }
      }

      document.addEventListener('DOMContentLoaded', loadDashboardOrders);
    })();
  </script>
@endpush