@extends('layouts.user-panel')
@section('title', 'Add New Address — NutriBuddy Kids')
@section('panel-page-class', 'panel-personal-info')

@section('panel-content')

    <div class="main">
        <div class="page">
            <!-- PAGE HEADER -->
            <div class="page-header fade-in d1">
                <div class="page-header-left">
                    <h1>Add New Address 📍</h1>
                    <p>Where should we deliver your wellness?</p>
                </div>
                <a href="{{ route('personal-info') }}" class="nb-back-link">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <line x1="19" y1="12" x2="5" y2="12" />
                        <polyline points="12 19 5 12 12 5" />
                    </svg>
                    Back to Profile
                </a>
            </div>

            <div class="nb-form-container fade-in d2">
                <div style="max-width: 700px;">
                    <div style="margin-bottom:32px;">
                        <label class="nb-form-label">Select Address Type</label>
                        <div class="nb-type-group">
                            <button type="button" class="nb-type-pill active" data-type="Home" onclick="selectType(this)">🏠 Home</button>
                            <button type="button" class="nb-type-pill" data-type="Work" onclick="selectType(this)">💼 Work</button>
                            <button type="button" class="nb-type-pill" data-type="Other" onclick="selectType(this)">📍 Other</button>
                        </div>
                    </div>

                    <div class="nb-form-grid" style="gap:32px;">
                        <div class="nb-form-group">
                            <label class="nb-form-label">Full Name *</label>
                            <input type="text" class="nb-form-input" id="addrFullName" placeholder="e.g. Priya Sharma">
                        </div>
                        <div class="nb-form-group">
                            <label class="nb-form-label">Mobile Number *</label>
                            <div style="display:flex;align-items:stretch;border:1.5px solid #e2e8f0;border-radius:12px;overflow:hidden;background:#fff;">
                                <span style="display:inline-flex;align-items:center;padding:0 12px;background:#f8fafc;color:#334155;font-weight:700;font-size:0.9rem;border-right:1.5px solid #e2e8f0;user-select:none;">+91</span>
                                <input type="tel" class="nb-form-input" id="addrPhone" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" data-nb-digits="10" placeholder="Enter 10-digit number" autocomplete="tel-national" style="border:0;border-radius:0;flex:1;min-width:0;">
                            </div>
                        </div>
                        <div class="nb-form-group nb-full">
                            <label class="nb-form-label">Flat / House / Apartment / Area *</label>
                            <input type="text" class="nb-form-input" id="addrLine1"
                                placeholder="e.g. 42, Sunshine Residency, HSR Layout">
                        </div>
                        <div class="nb-form-group nb-full">
                            <label class="nb-form-label">Landmark (Optional)</label>
                            <input type="text" class="nb-form-input" id="addrLandmark"
                                placeholder="Near park, opposite school…">
                        </div>
                        @include('partials.user-address-location-fields', [
                            'states' => $states ?? app(\App\Services\Checkout\StateCityService::class)->checkoutStates(),
                            'selectedState' => '',
                            'selectedStateCode' => '',
                            'selectedCity' => '',
                            'initialCities' => [],
                            'pincode' => '',
                        ])
                    </div>

                    <div style="margin-top:40px;display:flex;gap:15px;max-width: 450px;">
                        <a href="{{ route('personal-info') }}" class="nb-btn-cancel">Cancel</a>
                        <button class="nb-btn-save" id="addrSaveBtn" onclick="saveNewAddress()">💾 Save Address</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            const _addrStoreUrl = '{{ route("user.addresses.store") }}';
            const _csrf = '{{ csrf_token() }}';
            let _selectedType = 'Home';

            function selectType(btn) {
                document.querySelectorAll('.nb-type-pill').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                _selectedType = btn.dataset.type;
            }

            async function saveNewAddress() {
                const btn = document.getElementById('addrSaveBtn');
                const rawPhone = document.getElementById('addrPhone').value.trim().replace(/\D/g, '');
                const rawPincode = document.getElementById('addrPincode').value.trim().replace(/\D/g, '');
                if (!/^[0-9]{10}$/.test(rawPhone)) {
                    nbToast('Please enter a valid 10-digit mobile number (numbers only).', 'warning');
                    document.getElementById('addrPhone').focus();
                    return;
                }
                if (!/^[0-9]{6}$/.test(rawPincode)) {
                    nbToast('Please enter a valid 6-digit pincode (numbers only).', 'warning');
                    document.getElementById('addrPincode').focus();
                    return;
                }
                const fields = {
                    label: _selectedType,
                    full_name: document.getElementById('addrFullName').value.trim(),
                    phone: '91' + rawPhone,
                    address_line_1: document.getElementById('addrLine1').value.trim(),
                    landmark: document.getElementById('addrLandmark').value.trim(),
                    postal_code: rawPincode,
                    city: document.getElementById('addrCity').value.trim(),
                    state: document.getElementById('addrState').value,
                    enforce_catalog_city: 1
                };

                if (!fields.full_name || !fields.phone || !fields.address_line_1 || !fields.postal_code || !fields.city || !fields.state) {
                    nbToast('Please fill all required fields.', 'warning');
                    return;
                }

                btn.disabled = true;
                btn.textContent = 'Saving…';

                try {
                    const res = await fetch(_addrStoreUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': _csrf, 'Accept': 'application/json' },
                        body: JSON.stringify({ label: _selectedType, ...fields })
                    });
                    const json = await res.json();
                    if (!res.ok) { throw new Error(Object.values(json.errors || {}).flat().join(' ') || json.message || 'Error saving.'); }

                    nbToast('Address saved successfully!', 'success');
                    setTimeout(() => window.location.href = '{{ route("personal-info") }}', 800);
                } catch (err) {
                    nbToast(err.message || 'Could not save address.', 'error');
                    btn.disabled = false;
                    btn.textContent = '💾 Save Address';
                }
            }
        </script>
    @endpush
@endsection
