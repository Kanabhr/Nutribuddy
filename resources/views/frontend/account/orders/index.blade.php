@extends('layouts.user-panel')
@section('title', 'My Orders — NutriBuddy Kids')
@section('panel-page-class', 'panel-order')
@section('panel-content')
    @include('frontend.account.orders.partials.cancel-modal')
    <!-- ════════════ MAIN ════════════ -->
    <div class="page">
        <!-- SUMMARY STRIP -->
        <!-- WELCOME BANNER -->
      

        <!-- PAGE HEADER -->
        <div class="page-header fade-in d2">
            <div class="page-header-left">
                <h1>My Orders 📋</h1>
                <p>Track and manage all your NutriBuddy purchases</p>
            </div>
            <div class="search-bar">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2.5" color="var(--muted)">
                    <circle cx="11" cy="11" r="8" />
                    <line x1="21" y1="21" x2="16.65" y2="16.65" />
                </svg>
                <input type="text" placeholder="Search by order ID..." id="searchInput" oninput="filterOrders()">
            </div>
            <div class="page-header-right">
                <div class="date-filter">
                    <label>
                        <span>From</span>
                        <input type="date" id="dateFromInput">
                    </label>
                    <label>
                        <span>To</span>
                        <input type="date" id="dateToInput">
                    </label>
                    <button type="button" class="date-filter-btn" onclick="applyDateFilter()">Apply</button>
                    <button type="button" class="date-filter-clear" onclick="clearDateFilter()">Clear</button>
                </div>
                <div class="filter-tabs">
                    <button class="ftab active" id="tab-all" onclick="filterTab(this,'all')">All (0)</button>
                    <button class="ftab" id="tab-pending" onclick="filterTab(this,'pending')">Pending (0)</button>
                    <button class="ftab" id="tab-delivered" onclick="filterTab(this,'delivered')">Delivered (0)</button>
                    <button class="ftab" id="tab-cancelled" onclick="filterTab(this,'cancelled')">Cancelled (0)</button>
                </div>
            </div>
        </div>

      

         <div class="summary-strip fade-in d1">
            <div class="sum-card">
                <div class="sum-icon" style="background:var(--mnl); color:var(--purple, #7c3aed)">
                    <svg class="order-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="m3 7 9-4 9 4-9 4-9-4Z" />
                        <path d="M3 7v10l9 4 9-4V7M12 11v10" />
                    </svg>
                </div>
                <div><div class="s-num" id="totalOrdersCount">0</div><div class="s-lbl">Total Orders</div></div>
            </div>
            <div class="sum-card">
                <div class="sum-icon" style="background:var(--yel); color:#b7791f">
                    <svg class="order-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" />
                    </svg>
                </div>
                <div><div class="s-num" id="pendingOrdersCount">0</div><div class="s-lbl">Pending</div></div>
            </div>
            <div class="sum-card">
                <div class="sum-icon" style="background:var(--mnl); color:#16a36a">
                    <svg class="order-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <circle cx="12" cy="12" r="9" /><path d="m7.5 12.5 3 3 6-7" />
                    </svg>
                </div>
                <div><div class="s-num" id="deliveredOrdersCount">0</div><div class="s-lbl">Delivered</div></div>
            </div>
            <div class="sum-card">
                <div class="sum-icon" style="background:#ffe4e6; color:#e11d48">
                    <svg class="order-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <circle cx="12" cy="12" r="9" /><path d="m9 9 6 6m0-6-6 6" />
                    </svg>
                </div>
                <div><div class="s-num" id="cancelledOrdersCount">0</div><div class="s-lbl">Cancelled</div></div>
            </div>
        </div>


        <!-- ORDERS TABLE (desktop) -->
        <div class="orders-card fade-in d3">
            <div style="overflow-x:auto">
                <table class="orders-table" id="ordersTable">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="ordersBody"></tbody>
                </table>
            </div>

            <!-- MOBILE CARDS -->
            <div class="mobile-orders" id="mobileOrders"></div>

            <!-- empty state (hidden by default) -->
            <div class="empty-state" id="emptyState" style="display:none">
                <span class="empty-icon">📭</span>
                <h3>No orders found</h3>
                <p>We couldn't find any orders matching your filter.</p>
                <a href="#" class="shop-btn">🛒 Shop Now</a>
            </div>

            <!-- pagination -->
            <div class="pagination" id="ordersPaginationWrap">
                <span class="pag-info" id="ordersPaginationInfo">Showing 0 of 0 orders</span>
                <div class="pag-btns" id="ordersPaginationBtns"></div>
            </div>
        </div>

    </div><!-- /page -->
    @push('scripts')
        <script>
            // API configuration
            const apiConfig = {
                listUrl: @json(route('user.orders.index')),
                invoiceUrlTemplate: @json(route('user.orders.invoice', ['order' => '__ORDER_ID__'])),
                detailUrlTemplate: @json(route('user.orders.show', ['order' => '__ORDER_ID__'])),
                detailPageUrlTemplate: @json(route('user.orders.detail-page', ['order' => '__ORDER_ID__'])),
                invoicePageUrlTemplate: @json(route('user.orders.invoice-page', ['order' => '__ORDER_ID__'])),
                cancelUrlTemplate: @json(route('user.orders.cancel', ['order' => '__ORDER_ID__'])),
                csrfToken: @json(csrf_token())
            };

            let allOrders = [];
            let activeStatusFilter = 'all';
            let currentOrderPage = 1;
            let searchDebounceTimer = null;
            let lastPaginationMeta = { current_page: 1, last_page: 1, from: 0, to: 0, total: 0 };

            function statusClass(status) {
                if (status === 'delivered') return 's-delivered';
                if (status === 'cancelled') return 's-cancelled';
                return 's-pending';
            }

            function money(value) {
                return `₹${Number(value || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            }

            function dateText(value) {
                const dt = new Date(value);
                return Number.isNaN(dt.getTime()) ? '-' : dt.toLocaleDateString('en-IN');
            }

            function renderActions(order) {
                const viewBtn = `<a href="${apiConfig.detailPageUrlTemplate.replace('__ORDER_ID__', order.id)}" class="act-btn act-view">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                        <circle cx="12" cy="12" r="3" />
                    </svg>View</a>`;

                const invoiceBtn = `<a href="${apiConfig.invoicePageUrlTemplate.replace('__ORDER_ID__', order.id)}" class="act-btn act-review">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <path d="M9 14l2 2 4-4"></path><path d="M21 12c0 1.66-4.03 6-9 6s-9-4.34-9-6 4.03-6 9-6 9 4.34 9 6z"></path>
                    </svg>Invoice</a>`;

                const canCancel = ['pending', 'confirmed', 'processing', 'packed'].includes(order.status);
                const cancelBtn = canCancel ?
                    `<button class="act-btn act-cancel" onclick="openCancelModal('${order.order_number}', ${order.id})">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <line x1="18" y1="6" x2="6" y2="18" /><line x1="6" y1="6" x2="18" y2="18" />
                        </svg>Cancel</button>` :
                    '';

                return `${viewBtn}${invoiceBtn}${cancelBtn}`;
            }

            function renderOrders(orders) {
                const body = document.getElementById('ordersBody');
                const mobile = document.getElementById('mobileOrders');
                body.innerHTML = '';
                mobile.innerHTML = '';

                orders.forEach(order => {
                    const detailUrl = apiConfig.detailPageUrlTemplate.replace('__ORDER_ID__', order.id);
                    const row = document.createElement('tr');
                    row.dataset.status = order.status;
                    row.innerHTML = `
                        <td>
                            <a href="${detailUrl}" class="order-id">${order.order_number}</a>
                            <span class="order-product">${(order.items_count || 0)} item(s)</span>
                        </td>
                        <td>${dateText(order.placed_at || order.created_at)}</td>
                        <td class="amount-cell"><strong>${money(order.grand_total)}</strong><small>${String(order.payment_method || '').toUpperCase()}</small></td>
                        <td><span class="status-badge ${statusClass(order.status)}">${String(order.status || '').toUpperCase()}</span></td>
                        <td><div class="actions-cell">${renderActions(order)}</div></td>
                    `;
                    body.appendChild(row);

                    const card = document.createElement('div');
                    card.className = 'm-order-card';
                    card.dataset.status = order.status;
                    card.innerHTML = `
                        <div class="m-card-top">
                            <div>
                                <a href="${detailUrl}" class="m-id">${order.order_number}</a>
                                <div class="m-date">${(order.items_count || 0)} item(s) · ${dateText(order.placed_at || order.created_at)}</div>
                            </div>
                            <span class="status-badge ${statusClass(order.status)}">${String(order.status || '').toUpperCase()}</span>
                        </div>
                        <div class="m-card-mid">
                            <div class="m-amount">${money(order.grand_total)}</div>
                            <small style="color:var(--muted);font-size:.73rem">${String(order.payment_method || '').toUpperCase()}</small>
                        </div>
                        <div class="m-card-actions">${renderActions(order)}</div>
                    `;
                    mobile.appendChild(card);
                });
            }

            function updateStats(counts, fallbackOrders) {
                const safeCounts = counts || {
                    total: (fallbackOrders || []).length,
                    pending: (fallbackOrders || []).filter(o => o.status === 'pending').length,
                    delivered: (fallbackOrders || []).filter(o => o.status === 'delivered').length,
                    cancelled: (fallbackOrders || []).filter(o => o.status === 'cancelled').length,
                };

                document.getElementById('totalOrdersCount').textContent = safeCounts.total;
                document.getElementById('pendingOrdersCount').textContent = safeCounts.pending;
                document.getElementById('deliveredOrdersCount').textContent = safeCounts.delivered;
                document.getElementById('cancelledOrdersCount').textContent = safeCounts.cancelled;
                const bannerOrdersCount = document.getElementById('bannerOrdersCount');
                const bannerPendingCount = document.getElementById('bannerPendingCount');
                if (bannerOrdersCount) bannerOrdersCount.textContent = safeCounts.total;
                if (bannerPendingCount) bannerPendingCount.textContent = safeCounts.pending;

                document.getElementById('tab-all').textContent = `All (${safeCounts.total})`;
                document.getElementById('tab-pending').textContent = `Pending (${safeCounts.pending})`;
                document.getElementById('tab-delivered').textContent = `Delivered (${safeCounts.delivered})`;
                document.getElementById('tab-cancelled').textContent = `Cancelled (${safeCounts.cancelled})`;
            }

            function renderPagination(meta) {
                const wrap = document.getElementById('ordersPaginationWrap');
                const info = document.getElementById('ordersPaginationInfo');
                const btns = document.getElementById('ordersPaginationBtns');
                if (!info || !btns) return;

                const total = Number(meta?.total || 0);
                const cur = Number(meta?.current_page || 1);
                const last = Math.max(1, Number(meta?.last_page || 1));
                const from = Number(meta?.from || 0);
                const to = Number(meta?.to || 0);

                if (total === 0) {
                    info.textContent = 'Showing 0 of 0 orders';
                } else {
                    info.textContent = `Showing ${from} to ${to} of ${total} orders`;
                }

                btns.innerHTML = '';
                if (wrap) {
                    wrap.style.display = total > 0 ? 'flex' : 'none';
                }
                if (last <= 1) return;

                const makeBtn = (label, page, disabled, active) => {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'pag-btn' + (active ? ' active' : '');
                    b.textContent = label;
                    b.disabled = Boolean(disabled);
                    if (disabled) {
                        b.style.opacity = '0.45';
                        b.style.cursor = 'not-allowed';
                    } else if (!active) {
                        b.addEventListener('click', () => loadOrders(page));
                    }
                    return b;
                };

                btns.appendChild(makeBtn('‹', cur - 1, cur <= 1, false));

                let start = Math.max(cur - 2, 1);
                let end = Math.min(start + 4, last);
                if (end - start < 4) {
                    start = Math.max(end - 4, 1);
                }

                for (let p = start; p <= end; p++) {
                    btns.appendChild(makeBtn(String(p), p, false, p === cur));
                }

                btns.appendChild(makeBtn('›', cur + 1, cur >= last, false));
            }

            async function loadOrders(page = 1) {
                currentOrderPage = Math.max(1, Number(page || 1));
                const dateFrom = document.getElementById('dateFromInput')?.value || '';
                const dateTo = document.getElementById('dateToInput')?.value || '';
                const search = document.getElementById('searchInput')?.value.trim() || '';

                if (dateFrom && dateTo && dateFrom > dateTo) {
                    if (typeof nbToast === 'function') {
                        nbToast('Please choose an end date after the start date.', 'warning');
                    }
                    return;
                }

                const url = new URL(apiConfig.listUrl, window.location.origin);
                url.searchParams.set('page', String(currentOrderPage));
                if (activeStatusFilter && activeStatusFilter !== 'all') url.searchParams.set('status', activeStatusFilter);
                if (search) url.searchParams.set('search', search);
                if (dateFrom) url.searchParams.set('date_from', dateFrom);
                if (dateTo) url.searchParams.set('date_to', dateTo);

                const response = await fetch(url.toString(), {
                    headers: {
                        'Accept': 'application/json'
                    }
                });
                if (!response.ok) {
                    checkEmpty();
                    return;
                }

                const payload = await response.json();
                allOrders = payload.data || [];
                lastPaginationMeta = {
                    current_page: payload.current_page || 1,
                    last_page: payload.last_page || 1,
                    from: payload.from || 0,
                    to: payload.to || 0,
                    total: payload.total || allOrders.length,
                };
                renderOrders(allOrders);
                updateStats(payload.counts, allOrders);
                renderPagination(lastPaginationMeta);
                checkEmpty();
            }

            // filter tabs
            function filterTab(btn, status) {
                document.querySelectorAll('.ftab').forEach(t => t.classList.remove('active'));
                btn.classList.add('active');
                activeStatusFilter = status;
                loadOrders(1);
            }

            // search
            function filterOrders() {
                clearTimeout(searchDebounceTimer);
                searchDebounceTimer = setTimeout(() => {
                    loadOrders(1);
                }, 250);
            }

            async function applyDateFilter() {
                await loadOrders(1);
            }

            async function clearDateFilter() {
                document.getElementById('dateFromInput').value = '';
                document.getElementById('dateToInput').value = '';
                await loadOrders(1);
            }

            function checkEmpty() {
                const empty = allOrders.length === 0;
                document.getElementById('emptyState').style.display = empty ? 'block' : 'none';
            }

            // cancel modal
            let pendingCancel = null;
            let pendingCancelOrderId = null;

            function toggleCancelOtherNote() {
                const reason = document.getElementById('cancelReasonSelect')?.value || '';
                const reqMark = document.getElementById('cancelCommentsRequiredMark');
                if (reqMark) reqMark.style.display = reason === 'Other' ? 'inline' : 'none';
            }

            function openCancelModal(orderNumber, orderId) {
                pendingCancel = orderNumber;
                pendingCancelOrderId = orderId;
                document.getElementById('cancelOrderId').textContent = '#' + orderNumber;
                const reasonEl = document.getElementById('cancelReasonSelect');
                const commentsEl = document.getElementById('cancelCommentsInput');
                const confirmEl = document.getElementById('cancelConfirmCheckbox');
                const errEl = document.getElementById('cancelModalError');
                if (reasonEl) reasonEl.value = '';
                if (commentsEl) commentsEl.value = '';
                if (confirmEl) confirmEl.checked = false;
                if (errEl) { errEl.textContent = ''; errEl.style.display = 'none'; }
                toggleCancelOtherNote();
                document.getElementById('cancelModal').classList.add('show');
            }

            function closeModal() {
                pendingCancel = null;
                pendingCancelOrderId = null;
                document.getElementById('cancelModal').classList.remove('show');
            }

            async function confirmCancel() {
                if (!pendingCancelOrderId) return;
                const reason = document.getElementById('cancelReasonSelect')?.value || '';
                const comments = (document.getElementById('cancelCommentsInput')?.value || '').trim();
                const confirmed = Boolean(document.getElementById('cancelConfirmCheckbox')?.checked);
                const errEl = document.getElementById('cancelModalError');
                const btn = document.getElementById('confirmCancelBtn');

                const showErr = (msg) => {
                    if (errEl) {
                        errEl.textContent = msg;
                        errEl.style.display = 'block';
                    }
                };

                if (!reason) {
                    showErr('Please select a cancellation reason.');
                    return;
                }
                if (reason === 'Other' && !comments) {
                    showErr('Please enter brief details for selecting "Other".');
                    return;
                }
                if (!confirmed) {
                    showErr('Please tick the confirmation checkbox to proceed.');
                    return;
                }
                if (errEl) errEl.style.display = 'none';
                if (btn) { btn.disabled = true; btn.textContent = 'Cancelling...'; }

                try {
                    const url = apiConfig.cancelUrlTemplate.replace('__ORDER_ID__', pendingCancelOrderId);
                    const response = await fetch(url, {
                        method: 'PATCH',
                        headers: {
                            'X-CSRF-TOKEN': apiConfig.csrfToken,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({ cancel_form_rendered: 1, reason, comments: comments || null })
                    });
                    const payload = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        const firstError = payload.errors ? Object.values(payload.errors).flat()[0] : null;
                        showErr(firstError || payload.message || 'Could not cancel order.');
                        return;
                    }
                    closeModal();
                    if (typeof nbToast === 'function') nbToast('Order cancelled successfully.', 'success');
                    await loadOrders();
                } catch (_) {
                    showErr('Network error while cancelling order. Please try again.');
                } finally {
                    if (btn) { btn.disabled = false; btn.textContent = 'Yes, Cancel Order'; }
                }
            }
            // close modal on backdrop click
            document.getElementById('cancelModal').addEventListener('click', function(e) {
                if (e.target === this) closeModal()
            });

            document.addEventListener('DOMContentLoaded', function() {
                loadOrders();
            });
        </script>
    @endpush
@endsection
