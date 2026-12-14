@extends('layouts.user-panel')
@section('title', 'Edit Address — NutriBuddy Kids')
@section('panel-page-class', 'panel-personal-info')

@section('panel-content')

<div class="main">
    <div class="page">
        <!-- PAGE HEADER -->
        <div class="page-header fade-in d1">
            <div class="page-header-left">
                <h1>Edit Address ✏️</h1>
                <p>Update your delivery details</p>
            </div>
            <a href="{{ route('personal-info') }}" class="nb-back-link">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
                Back to Profile
            </a>
        </div>

        <div class="nb-form-container fade-in d2">
            <div style="max-width: 700px;">
                <div style="margin-bottom:32px;">
                    <label class="nb-form-label">Select Address Type</label>
                    <div style="display:flex;gap:12px;">
                        <button class="nb-type-pill {{ $address->label === 'Home' ? 'active' : '' }}" data-type="Home" onclick="selectType(this)">🏠 Home</button>
                        <button class="nb-type-pill {{ $address->label === 'Work' ? 'active' : '' }}" data-type="Work" onclick="selectType(this)">💼 Work</button>
                        <button class="nb-type-pill {{ $address->label === 'Other' ? 'active' : '' }}" data-type="Other" onclick="selectType(this)">📍 Other</button>
                    </div>
                </div>

                <div class="nb-form-grid" style="gap:32px;">
                    <div class="nb-form-group">
                        <label class="nb-form-label">Full Name *</label>
                        <input type="text" class="nb-form-input" id="addrFullName" value="{{ $address->full_name }}" placeholder="e.g. Priya Sharma">
                    </div>
                    <div class="nb-form-group">
                        <label class="nb-form-label">Mobile Number *</label>
                        <div style="display:flex;align-items:stretch;border:1.5px solid #e2e8f0;border-radius:12px;overflow:hidden;background:#fff;">
                            <span style="display:inline-flex;align-items:center;padding:0 12px;background:#f8fafc;color:#334155;font-weight:700;font-size:0.9rem;border-right:1.5px solid #e2e8f0;user-select:none;">+91</span>
                            <input type="tel" class="nb-form-input" id="addrPhone" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" data-nb-digits="10" value="{{ \App\Support\PhoneNumber::toTenDigits($address->phone) }}" placeholder="Enter 10-digit number" autocomplete="tel-national" style="border:0;border-radius:0;flex:1;min-width:0;">
                        </div>
                    </div>
                    <div class="nb-form-group nb-full">
                        <label class="nb-form-label">Flat / House / Apartment / Area *</label>
                        <input type="text" class="nb-form-input" id="addrLine1" value="{{ $address->address_line_1 }}" placeholder="e.g. 42, Sunshine Residency, HSR Layout">
                    </div>
                    <div class="nb-form-group nb-full">
                        <label class="nb-form-label">Landmark (Optional)</label>
                        <input type="text" class="nb-form-input" id="addrLandmark" value="{{ $address->landmark }}" placeholder="Near park, opposite school…">
                    </div>
                    <div class="nb-form-group">
                        <label class="nb-form-label">Pincode *</label>
                        <input type="tel" class="nb-form-input" id="addrPincode" value="{{ $address->postal_code }}" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" data-nb-digits="6" placeholder="6-digit pincode" autocomplete="postal-code">
                    </div>
                    <div class="nb-form-group">
                        <label class="nb-form-label">City *</label>
                        <input type="text" class="nb-form-input" id="addrCity" value="{{ $address->city }}" placeholder="City">
                    </div>
                    <div class="nb-form-group nb-full">
                        <label class="nb-form-label">State *</label>
                        <select class="nb-form-input" id="addrState">
                            <option value="">Select State</option>
                            @php
                                $states = ['Andhra Pradesh','Assam','Bihar','Delhi','Goa','Gujarat','Haryana','Himachal Pradesh','Jharkhand','Karnataka','Kerala','Madhya Pradesh','Maharashtra','Odisha','Punjab','Rajasthan','Tamil Nadu','Telangana','Uttar Pradesh','Uttarakhand','West Bengal'];
                            @endphp
                            @foreach($states as $state)
                                <option {{ $address->state === $state ? 'selected' : '' }}>{{ $state }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div style="margin-top:40px;display:flex;gap:15px;max-width: 450px;">
                    <a href="{{ route('personal-info') }}" class="nb-btn-cancel">Cancel</a>
                    <button class="nb-btn-save" id="addrSaveBtn" onclick="updateAddress()">💾 Update Address</button>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
const _addrUpdateUrl = '{{ route("user.addresses.update", $address->id) }}';
const _csrf = '{{ csrf_token() }}';
let _selectedType = '{{ $address->label ?? "Home" }}';

function selectType(btn){
    document.querySelectorAll('.nb-type-pill').forEach(b=>b.classList.remove('active'));
    btn.classList.add('active');
    _selectedType = btn.dataset.type;
}

async function updateAddress(){
    const btn = document.getElementById('addrSaveBtn');
    const rawPhone = document.getElementById('addrPhone').value.trim().replace(/\D/g, '');
    const rawPincode = document.getElementById('addrPincode').value.trim().replace(/\D/g, '');
    if(!/^[0-9]{10}$/.test(rawPhone)){
        nbToast('Please enter a valid 10-digit mobile number (numbers only).', 'warning');
        document.getElementById('addrPhone').focus();
        return;
    }
    if(!/^[0-9]{6}$/.test(rawPincode)){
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
        state: document.getElementById('addrState').value
    };

    if(!fields.full_name||!fields.phone||!fields.address_line_1||!fields.postal_code||!fields.city||!fields.state){
        nbToast('Please fill all required fields.', 'warning');
        return;
    }

    btn.disabled = true;
    btn.textContent = 'Updating…';

    try {
        const res = await fetch(_addrUpdateUrl, {
            method: 'PATCH',
            headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': _csrf, 'Accept':'application/json' },
            body: JSON.stringify(fields)
        });
        const json = await res.json();
        if(!res.ok){ throw new Error(Object.values(json.errors||{}).flat().join(' ') || json.message || 'Error updating.'); }
        
        nbToast('Address updated successfully!', 'success');
        setTimeout(() => window.location.href = '{{ route("personal-info") }}', 800);
    } catch(err){
        nbToast(err.message || 'Could not update address.', 'error');
        btn.disabled = false;
        btn.textContent = '💾 Update Address';
    }
}
</script>
@endpush
@endsection
