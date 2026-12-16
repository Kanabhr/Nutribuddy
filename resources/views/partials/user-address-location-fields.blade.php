@props([
    'states' => [],
    'selectedState' => '',
    'selectedStateCode' => '',
    'selectedCity' => '',
    'initialCities' => [],
    'pincode' => '',
])

@once
    @push('styles')
    <style>
        .panel-personal-info .nb-form-container {
            position: relative !important;
            z-index: 20 !important;
            overflow: visible !important;
        }

        .panel-personal-info .nb-form-grid,
        .panel-personal-info .nb-form-group {
            overflow: visible !important;
        }

        .panel-personal-info .nb-loc-select {
            position: relative !important;
            z-index: 10;
        }

        .panel-personal-info .nb-loc-select.is-open {
            z-index: 400 !important;
        }

        .panel-personal-info .nb-loc-trigger {
            width: 100% !important;
            min-height: 50px !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            gap: 10px !important;
            padding: 13px 16px !important;
            text-align: left !important;
            cursor: pointer !important;
            background: #f8fafc !important;
            border: 2px solid #e2e8f0 !important;
            border-radius: 16px !important;
            font-size: 15px !important;
            font-weight: 600 !important;
            color: #0f172a !important;
        }

        .panel-personal-info .nb-loc-trigger:focus,
        .panel-personal-info .nb-loc-select.is-open .nb-loc-trigger {
            border-color: var(--pk, #ff4d8f) !important;
            background: #fff !important;
        }

        .panel-personal-info .nb-loc-trigger.is-disabled {
            background: #f1f5f9 !important;
            color: #94a3b8 !important;
            cursor: not-allowed !important;
        }

        .panel-personal-info .nb-loc-trigger__text {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            flex: 1;
            min-width: 0;
        }

        .panel-personal-info .nb-loc-trigger__text.is-placeholder {
            color: #94a3b8 !important;
            font-weight: 500 !important;
        }

        .panel-personal-info .nb-loc-menu {
            position: absolute !important;
            top: calc(100% + 8px) !important;
            bottom: auto !important;
            left: 0 !important;
            right: 0 !important;
            z-index: 500 !important;
            background: #fff !important;
            border: 1.5px solid #cbd5e1 !important;
            border-radius: 16px !important;
            box-shadow: 0 20px 44px rgba(15, 23, 42, 0.16) !important;
            overflow: hidden !important;
        }

        .panel-personal-info .nb-loc-menu.is-dropup {
            top: auto !important;
            bottom: calc(100% + 8px) !important;
        }

        .panel-personal-info .nb-loc-menu[hidden] {
            display: none !important;
        }

        .panel-personal-info .nb-loc-search-wrap {
            display: flex !important;
            align-items: center !important;
            gap: 10px !important;
            padding: 10px 12px !important;
            margin: 0 !important;
            border-bottom: 1.5px solid #e2e8f0 !important;
            background: #f8fafc !important;
        }

        .panel-personal-info .nb-loc-search {
            width: 100% !important;
            min-height: 38px !important;
            border: 1.5px solid #cbd5e1 !important;
            border-radius: 10px !important;
            padding: 8px 12px !important;
            margin: 0 !important;
            font-size: 0.9rem !important;
            font-weight: 600 !important;
            outline: none !important;
            background: #fff !important;
            color: #0f172a !important;
        }

        .panel-personal-info .nb-loc-search:focus {
            border-color: var(--pk, #ff4d8f) !important;
        }

        .panel-personal-info .nb-loc-list {
            max-height: 220px !important;
            overflow-y: auto !important;
            padding: 8px !important;
            margin: 0 !important;
        }

        .panel-personal-info .nb-loc-option {
            width: 100% !important;
            border: 0 !important;
            background: transparent !important;
            text-align: left !important;
            padding: 10px 12px !important;
            margin: 2px 0 !important;
            border-radius: 10px !important;
            font-size: 0.9rem !important;
            font-weight: 600 !important;
            line-height: 1.35 !important;
            color: #1e293b !important;
            cursor: pointer !important;
            display: flex !important;
            align-items: center !important;
            justify-content: space-between !important;
            transition: background 0.15s ease, color 0.15s ease !important;
        }

        .panel-personal-info .nb-loc-option:hover,
        .panel-personal-info .nb-loc-option.is-selected {
            background: var(--pkl, #fdf2f8) !important;
            color: var(--pkd, #c0306f) !important;
        }

        .panel-personal-info .nb-loc-empty {
            padding: 16px 12px !important;
            margin: 0 !important;
            text-align: center !important;
            font-size: 0.86rem !important;
            color: #64748b !important;
        }

        @media (max-width: 640px) {
            .panel-personal-info .nb-form-grid {
                grid-template-columns: 1fr !important;
                gap: 18px !important;
            }
        }
    </style>
    @endpush
@endonce

<div class="nb-form-group nb-full">
    <label class="nb-form-label" for="addrPincode">Pincode *</label>
    <input type="tel" class="nb-form-input" id="addrPincode" value="{{ $pincode }}"
        inputmode="numeric" pattern="[0-9]{6}" maxlength="6" data-nb-digits="6"
        placeholder="6-digit pincode" autocomplete="postal-code">
</div>

<div class="nb-form-group">
    <label class="nb-form-label" id="addrStateLabel">State *</label>
    <div class="nb-loc-select" id="stateComboboxWrap">
        <input type="hidden" id="addrState" value="{{ $selectedState }}">
        <input type="hidden" id="addrStateCode" value="{{ $selectedStateCode }}">
        <button type="button" class="nb-form-input nb-loc-trigger" id="addrStateTrigger"
            aria-haspopup="listbox" aria-expanded="false" aria-labelledby="addrStateLabel">
            <span class="nb-loc-trigger__text {{ $selectedState ? '' : 'is-placeholder' }}" id="addrStateDisplay">
                {{ $selectedState ?: 'Select State' }}
            </span>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
        </button>
        <div class="nb-loc-menu" id="addrStateMenu" hidden>
            <div class="nb-loc-search-wrap">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" class="nb-loc-search" id="addrStateSearch" placeholder="Search state..." autocomplete="off">
            </div>
            <div class="nb-loc-list" id="addrStateList" role="listbox"></div>
        </div>
    </div>
</div>

<div class="nb-form-group">
    <label class="nb-form-label" id="addrCityLabel">City / District *</label>
    <div class="nb-loc-select" id="cityComboboxWrap">
        <input type="hidden" id="addrCity" value="{{ $selectedCity }}">
        <button type="button" class="nb-form-input nb-loc-trigger {{ $selectedStateCode ? '' : 'is-disabled' }}" id="addrCityTrigger"
            aria-haspopup="listbox" aria-expanded="false" aria-labelledby="addrCityLabel" {{ $selectedStateCode ? '' : 'disabled' }}>
            <span class="nb-loc-trigger__text {{ $selectedCity ? '' : 'is-placeholder' }}" id="addrCityDisplay">
                {{ $selectedCity ?: ($selectedStateCode ? 'Select City / District' : 'Select State First') }}
            </span>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
        </button>
        <div class="nb-loc-menu" id="addrCityMenu" hidden>
            <div class="nb-loc-search-wrap">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" class="nb-loc-search" id="addrCitySearch" placeholder="Search city / district..." autocomplete="off">
            </div>
            <div class="nb-loc-list" id="addrCityList" role="listbox"></div>
        </div>
    </div>
</div>

@once
    @push('scripts')
    <script>
        (function () {
            const statesCatalog = @json(array_values($states));
            const initialCitiesList = @json(array_values($initialCities));
            const citiesUrlTemplate = @json(route('checkout.cities', ['stateCode' => '__STATE__']));
            const citiesCache = new Map();

            const stateInput = document.getElementById('addrState');
            const stateCodeInput = document.getElementById('addrStateCode');
            const stateWrap = document.getElementById('stateComboboxWrap');
            const stateTrigger = document.getElementById('addrStateTrigger');
            const stateDisplay = document.getElementById('addrStateDisplay');
            const stateMenu = document.getElementById('addrStateMenu');
            const stateSearch = document.getElementById('addrStateSearch');
            const stateList = document.getElementById('addrStateList');

            const cityInput = document.getElementById('addrCity');
            const cityWrap = document.getElementById('cityComboboxWrap');
            const cityTrigger = document.getElementById('addrCityTrigger');
            const cityDisplay = document.getElementById('addrCityDisplay');
            const cityMenu = document.getElementById('addrCityMenu');
            const citySearch = document.getElementById('addrCitySearch');
            const cityList = document.getElementById('addrCityList');

            let activeCities = Array.isArray(initialCitiesList) ? initialCitiesList.slice() : [];
            if (stateCodeInput?.value && activeCities.length) {
                citiesCache.set(stateCodeInput.value, activeCities);
            }

            const normalize = (v) => String(v || '').trim().toLowerCase();

            function closeMenus(except = null) {
                if (except !== 'state' && stateMenu) {
                    stateMenu.hidden = true;
                    stateMenu.classList.remove('is-dropup');
                    stateWrap?.classList.remove('is-open');
                    stateTrigger?.setAttribute('aria-expanded', 'false');
                }
                if (except !== 'city' && cityMenu) {
                    cityMenu.hidden = true;
                    cityMenu.classList.remove('is-dropup');
                    cityWrap?.classList.remove('is-open');
                    cityTrigger?.setAttribute('aria-expanded', 'false');
                }
            }

            function positionMenuDirection(triggerEl, menuEl) {
                if (!triggerEl || !menuEl) return;
                const rect = triggerEl.getBoundingClientRect();
                const spaceBelow = window.innerHeight - rect.bottom;
                const spaceAbove = rect.top;
                menuEl.classList.toggle('is-dropup', spaceBelow < 285 && spaceAbove > spaceBelow);
            }

            function renderOptions(container, items, selectedVal, emptyText, onSelect) {
                if (!container) return;
                container.innerHTML = '';

                if (!items.length) {
                    const emptyEl = document.createElement('div');
                    emptyEl.className = 'nb-loc-empty';
                    emptyEl.textContent = emptyText;
                    container.appendChild(emptyEl);
                    return;
                }

                const normSel = normalize(selectedVal);
                items.forEach(item => {
                    const label = typeof item === 'string' ? item : item.name;
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'nb-loc-option' + (normSel && normalize(label) === normSel ? ' is-selected' : '');
                    btn.textContent = label;
                    btn.addEventListener('click', () => onSelect(item));
                    container.appendChild(btn);
                });
            }

            function filterStates() {
                const q = normalize(stateSearch?.value);
                const filtered = q
                    ? statesCatalog.filter(s => normalize(s.name).includes(q))
                    : statesCatalog;
                renderOptions(stateList, filtered, stateInput?.value, 'No matching state found.', selectState);
            }

            function filterCities() {
                const q = normalize(citySearch?.value);
                const filtered = q
                    ? activeCities.filter(c => normalize(c).includes(q))
                    : activeCities;
                renderOptions(cityList, filtered, cityInput?.value, 'No matching city / district found.', selectCity);
            }

            function setCityDisplay(val, placeholderText) {
                if (!cityDisplay) return;
                if (val) {
                    cityDisplay.textContent = val;
                    cityDisplay.classList.remove('is-placeholder');
                } else {
                    cityDisplay.textContent = placeholderText;
                    cityDisplay.classList.add('is-placeholder');
                }
            }

            function selectCity(cityName) {
                if (cityInput) cityInput.value = cityName;
                setCityDisplay(cityName, 'Select City / District');
                closeMenus();
            }

            async function loadCitiesForState(stateCode, preserveCity = '') {
                if (!stateCode) {
                    activeCities = [];
                    if (cityInput) cityInput.value = '';
                    if (cityTrigger) {
                        cityTrigger.disabled = true;
                        cityTrigger.classList.add('is-disabled');
                    }
                    setCityDisplay('', 'Select State First');
                    return;
                }

                if (cityTrigger) {
                    cityTrigger.disabled = true;
                    cityTrigger.classList.add('is-disabled');
                }
                setCityDisplay('', 'Loading cities...');

                let cities = citiesCache.get(stateCode);
                if (!cities) {
                    try {
                        const res = await fetch(citiesUrlTemplate.replace('__STATE__', encodeURIComponent(stateCode)), {
                            headers: { 'Accept': 'application/json' }
                        });
                        const payload = await res.json().catch(() => ({}));
                        cities = Array.isArray(payload.cities) ? payload.cities : [];
                        citiesCache.set(stateCode, cities);
                    } catch (_) {
                        cities = [];
                    }
                }

                activeCities = cities;
                if (cityTrigger) {
                    cityTrigger.disabled = false;
                    cityTrigger.classList.remove('is-disabled');
                }

                const matchedCity = preserveCity
                    ? activeCities.find(c => normalize(c) === normalize(preserveCity))
                    : null;

                if (matchedCity) {
                    if (cityInput) cityInput.value = matchedCity;
                    setCityDisplay(matchedCity, 'Select City / District');
                } else {
                    if (cityInput) cityInput.value = '';
                    setCityDisplay('', 'Select City / District');
                }

                if (citySearch) citySearch.value = '';
                filterCities();
            }

            function selectState(stateObj) {
                const prevCode = stateCodeInput?.value || '';
                if (stateInput) stateInput.value = stateObj.name || '';
                if (stateCodeInput) stateCodeInput.value = stateObj.code || '';
                if (stateDisplay) {
                    stateDisplay.textContent = stateObj.name || 'Select State';
                    stateDisplay.classList.remove('is-placeholder');
                }
                closeMenus();
                if (prevCode !== (stateObj.code || '')) {
                    loadCitiesForState(stateObj.code || '', '');
                }
            }

            stateTrigger?.addEventListener('click', () => {
                const opening = stateMenu.hidden;
                closeMenus(opening ? 'state' : null);
                if (opening) {
                    stateWrap?.classList.add('is-open');
                    positionMenuDirection(stateTrigger, stateMenu);
                    stateMenu.hidden = false;
                    stateTrigger.setAttribute('aria-expanded', 'true');
                    if (stateSearch) {
                        stateSearch.value = '';
                        filterStates();
                        setTimeout(() => stateSearch.focus(), 10);
                    }
                }
            });

            cityTrigger?.addEventListener('click', () => {
                if (cityTrigger.disabled) return;
                const opening = cityMenu.hidden;
                closeMenus(opening ? 'city' : null);
                if (opening) {
                    cityWrap?.classList.add('is-open');
                    positionMenuDirection(cityTrigger, cityMenu);
                    cityMenu.hidden = false;
                    cityTrigger.setAttribute('aria-expanded', 'true');
                    if (citySearch) {
                        citySearch.value = '';
                        filterCities();
                        setTimeout(() => citySearch.focus(), 10);
                    }
                }
            });

            stateSearch?.addEventListener('input', filterStates);
            citySearch?.addEventListener('input', filterCities);

            const pincodeInput = document.getElementById('addrPincode');
            let lastPincodeLookup = '';
            pincodeInput?.addEventListener('input', async () => {
                const pin = pincodeInput.value.trim();
                if (!/^\d{6}$/.test(pin) || pin === lastPincodeLookup) return;
                lastPincodeLookup = pin;

                try {
                    const res = await fetch(`https://api.postalpincode.in/pincode/${encodeURIComponent(pin)}`);
                    if (!res.ok) return;
                    const data = await res.json();
                    const offices = data?.[0]?.Status === 'Success' ? data[0].PostOffice : null;
                    if (!Array.isArray(offices) || !offices.length) return;

                    const po = offices[0];
                    const matchedState = statesCatalog.find(s => normalize(s.name) === normalize(po.State));
                    if (!matchedState) return;

                    if (stateInput) stateInput.value = matchedState.name;
                    if (stateCodeInput) stateCodeInput.value = matchedState.code;
                    if (stateDisplay) {
                        stateDisplay.textContent = matchedState.name;
                        stateDisplay.classList.remove('is-placeholder');
                    }
                    await loadCitiesForState(matchedState.code, po.District || po.Block || po.Name || '');
                } catch (_) {
                    // Keep manual searchable selection if lookup is unavailable.
                }
            });

            document.addEventListener('click', (e) => {
                if (stateWrap && !stateWrap.contains(e.target) && cityWrap && !cityWrap.contains(e.target)) {
                    closeMenus();
                }
            });

            filterStates();
            filterCities();
        })();
    </script>
    @endpush
@endonce
