/**
 * ==========================================
 * Admin Panel Custom Scripts
 * ==========================================
 * Contains global initializations and custom JS logic 
 * for various components in the NutriBuddy admin panel.
 */

document.addEventListener('DOMContentLoaded', function() {
    
    /* --- Searchable Customer Picker (self-contained, no CDN dependency) --- */
    function initUserPickers() {
        document.querySelectorAll('.select2-user').forEach(selectEl => {
            if (selectEl.dataset.pickerInit === '1') return;
            selectEl.dataset.pickerInit = '1';

            const searchUrl = selectEl.dataset.searchUrl;
            const initialItems = Array.from(selectEl.options)
                .filter(opt => opt.value !== '')
                .map(opt => ({ value: String(opt.value), text: opt.textContent.trim() }));

            const wrapper = document.createElement('div');
            wrapper.className = 'nb-user-picker';

            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'form-select nb-user-picker-trigger text-start text-truncate';
            trigger.setAttribute('aria-expanded', 'false');

            const menu = document.createElement('div');
            menu.className = 'nb-user-picker-menu d-none';

            const searchInput = document.createElement('input');
            searchInput.type = 'search';
            searchInput.className = 'form-control form-control-sm nb-user-picker-search';
            searchInput.placeholder = 'Search by name, phone, or email...';
            searchInput.autocomplete = 'off';

            const list = document.createElement('div');
            list.className = 'nb-user-picker-list';

            menu.appendChild(searchInput);
            menu.appendChild(list);
            wrapper.appendChild(trigger);
            wrapper.appendChild(menu);

            selectEl.classList.add('d-none');
            selectEl.parentNode.insertBefore(wrapper, selectEl.nextSibling);

            let currentItems = initialItems.slice();
            let debounceTimer = null;
            let activeRequestId = 0;

            function getSelectedLabel() {
                const val = String(selectEl.value || '');
                if (!val) return 'Any User';
                const opt = Array.from(selectEl.options).find(o => String(o.value) === val);
                return opt ? opt.textContent.trim() : ('Customer #' + val);
            }

            function syncTriggerText() {
                const label = getSelectedLabel();
                trigger.textContent = label;
                trigger.classList.toggle('is-placeholder', !selectEl.value);
            }

            function ensureOption(value, text) {
                const strVal = String(value || '');
                if (!strVal) return;
                let opt = Array.from(selectEl.options).find(o => String(o.value) === strVal);
                if (!opt) {
                    opt = new Option(text || ('Customer #' + strVal), strVal, false, false);
                    selectEl.add(opt);
                } else if (text) {
                    opt.textContent = text;
                }
            }

            function selectValue(value, text) {
                const strVal = String(value || '');
                if (strVal) {
                    ensureOption(strVal, text);
                }
                selectEl.value = strVal;
                syncTriggerText();
                closeMenu();
            }

            function renderList(items, isLoading) {
                list.innerHTML = '';
                const selectedVal = String(selectEl.value || '');

                const anyBtn = document.createElement('button');
                anyBtn.type = 'button';
                anyBtn.className = 'nb-user-picker-item' + (selectedVal === '' ? ' active' : '');
                anyBtn.textContent = 'Any User';
                anyBtn.addEventListener('click', () => selectValue('', 'Any User'));
                list.appendChild(anyBtn);

                if (isLoading) {
                    const loadingEl = document.createElement('div');
                    loadingEl.className = 'nb-user-picker-empty';
                    loadingEl.textContent = 'Searching customers...';
                    list.appendChild(loadingEl);
                    return;
                }

                if (!items.length) {
                    const emptyEl = document.createElement('div');
                    emptyEl.className = 'nb-user-picker-empty';
                    emptyEl.textContent = 'No matching customer found';
                    list.appendChild(emptyEl);
                    return;
                }

                items.forEach(item => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    const isSelected = String(item.value) === selectedVal;
                    btn.className = 'nb-user-picker-item' + (isSelected ? ' active' : '');
                    btn.textContent = item.text;
                    btn.addEventListener('click', () => selectValue(item.value, item.text));
                    list.appendChild(btn);
                });
            }

            function fetchCustomers(query) {
                if (!searchUrl) {
                    const q = (query || '').trim().toLowerCase();
                    const filtered = q === ''
                        ? initialItems
                        : initialItems.filter(i => i.text.toLowerCase().includes(q));
                    currentItems = filtered;
                    renderList(filtered, false);
                    return;
                }

                const reqId = ++activeRequestId;
                renderList(currentItems, true);

                fetch(searchUrl + '?q=' + encodeURIComponent(query || ''), {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                })
                    .then(res => (res.ok ? res.json() : { items: [] }))
                    .then(data => {
                        if (reqId !== activeRequestId) return;
                        currentItems = Array.isArray(data.items) ? data.items : [];
                        renderList(currentItems, false);
                    })
                    .catch(() => {
                        if (reqId !== activeRequestId) return;
                        renderList(initialItems, false);
                    });
            }

            function openMenu() {
                document.querySelectorAll('.nb-user-picker-menu').forEach(m => {
                    if (m !== menu) m.classList.add('d-none');
                });
                menu.classList.remove('d-none');
                trigger.setAttribute('aria-expanded', 'true');
                searchInput.value = '';
                currentItems = initialItems.slice();
                renderList(currentItems, false);
                setTimeout(() => searchInput.focus(), 10);
                if (searchUrl) {
                    fetchCustomers('');
                }
            }

            function closeMenu() {
                menu.classList.add('d-none');
                trigger.setAttribute('aria-expanded', 'false');
            }

            trigger.addEventListener('click', (e) => {
                e.stopPropagation();
                if (menu.classList.contains('d-none')) {
                    openMenu();
                } else {
                    closeMenu();
                }
            });

            menu.addEventListener('click', (e) => e.stopPropagation());

            searchInput.addEventListener('input', () => {
                clearTimeout(debounceTimer);
                const q = searchInput.value;
                debounceTimer = setTimeout(() => fetchCustomers(q), 180);
            });

            searchInput.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    closeMenu();
                    trigger.focus();
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                }
            });

            document.addEventListener('click', (e) => {
                if (!wrapper.contains(e.target)) {
                    closeMenu();
                }
            });

            selectEl._setPickerValue = function(value, label) {
                const strVal = String(value || '');
                if (strVal) {
                    ensureOption(strVal, label);
                }
                selectEl.value = strVal;
                syncTriggerText();
                closeMenu();
            };

            syncTriggerText();
        });
    }

    initUserPickers();

    /* --- DataTable Initialization --- */
    if (document.getElementById('dataTable') && typeof DataTable !== 'undefined') {
        new DataTable('#dataTable');
    }

    /* --- Edit Coupon Modal Logic --- */
    const editModal = document.getElementById('editCouponModal');
    if (editModal) {
        editModal.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            
            const action = button.getAttribute('data-action');
            const userId = button.getAttribute('data-user_id');
            const code = button.getAttribute('data-code');
            const name = button.getAttribute('data-name');
            const discountType = button.getAttribute('data-discount_type');
            const discountValue = button.getAttribute('data-discount_value');
            const minOrderAmount = button.getAttribute('data-min_order_amount');
            const maxDiscountAmount = button.getAttribute('data-max_discount_amount');
            const usageLimit = button.getAttribute('data-usage_limit');
            const usageLimitPerUser = button.getAttribute('data-usage_limit_per_user');
            const startsAt = button.getAttribute('data-starts_at');
            const endsAt = button.getAttribute('data-ends_at');
            const isActive = button.getAttribute('data-is_active');
            const isFeatured = button.getAttribute('data-is_featured');

            const form = editModal.querySelector('#editCouponForm');
            form.setAttribute('action', action);
            
            // Update customer picker value
            const selectEl = editModal.querySelector('#edit_coupon_user_id');
            const userLabel = button.getAttribute('data-user_label');
            if (selectEl && typeof selectEl._setPickerValue === 'function') {
                selectEl._setPickerValue(userId || '', userLabel || '');
            } else if (selectEl) {
                if (userId && !Array.from(selectEl.options).some(o => String(o.value) === String(userId))) {
                    selectEl.add(new Option(userLabel || ('Customer #' + userId), String(userId), false, false));
                }
                selectEl.value = userId || '';
            }
            
            editModal.querySelector('#edit_coupon_code').value = code || '';
            editModal.querySelector('#edit_coupon_name').value = name || '';
            editModal.querySelector('#edit_coupon_discount_type').value = discountType;
            editModal.querySelector('#edit_coupon_discount_value').value = discountValue;
            editModal.querySelector('#edit_coupon_min_order_amount').value = minOrderAmount || '';
            editModal.querySelector('#edit_coupon_max_discount_amount').value = maxDiscountAmount || '';
            editModal.querySelector('#edit_coupon_usage_limit').value = usageLimit || '';
            editModal.querySelector('#edit_coupon_usage_limit_per_user').value = usageLimitPerUser || '';
            editModal.querySelector('#edit_coupon_starts_at').value = startsAt || '';
            editModal.querySelector('#edit_coupon_ends_at').value = endsAt || '';
            editModal.querySelector('#edit_coupon_is_active').checked = isActive === '1';
            const featuredCb = editModal.querySelector('#edit_coupon_is_featured');
            if (featuredCb) featuredCb.checked = isFeatured === '1';

            // Trigger change to update icon
            editModal.querySelector('#edit_coupon_discount_type').dispatchEvent(new Event('change'));
        });
    }

    /* --- Handle Icon change for Discount Type --- */
    function updateDiscountIcon(selectElement, iconElement) {
        if (!iconElement) return;
        if (selectElement.value === 'percentage') {
            iconElement.setAttribute('icon', 'lucide:percent');
        } else {
            iconElement.setAttribute('icon', 'lucide:indian-rupee');
        }
    }

    // Bind event for Create Coupon form
    const createTypeSelect = document.querySelector('select[name="discount_type"]');
    if (createTypeSelect) {
        const iconElement = createTypeSelect.closest('.row').querySelector('input[name="discount_value"]').closest('.icon-field').querySelector('iconify-icon');
        createTypeSelect.addEventListener('change', () => updateDiscountIcon(createTypeSelect, iconElement));
    }

    // Bind event for Edit Coupon modal
    const editTypeSelect = document.getElementById('edit_coupon_discount_type');
    if (editTypeSelect) {
        const iconElement = editTypeSelect.closest('.row').querySelector('#edit_coupon_discount_value').closest('.icon-field').querySelector('iconify-icon');
        editTypeSelect.addEventListener('change', () => updateDiscountIcon(editTypeSelect, iconElement));
    }
});
