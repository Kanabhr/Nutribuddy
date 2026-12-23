<div class="col-md-4">
    <label class="form-label">GST Number / GSTIN</label>
    <div class="icon-field">
        <span class="icon">
            <iconify-icon icon="lucide:file-text"></iconify-icon>
        </span>
        <input type="text"
               name="gst_number"
               maxlength="15"
               value="{{ old('gst_number', $settings['gst_number'] ?? '') }}"
               class="form-control text-uppercase"
               placeholder="e.g. 24AAAAA0000A1Z5"
               oninput="this.value = this.value.toUpperCase().replace(/[^0-9A-Z]/g, '').slice(0, 15)">
    </div>
    @error('gst_number')<span class="text-danger small">{{ $message }}</span>@enderror
    <p class="text-xs text-secondary-light mt-1">15-character company GSTIN shown on all invoices. Leave blank if unregistered.</p>
</div>

<div class="col-md-4">
    <label class="form-label">PAN Number</label>
    <div class="icon-field">
        <span class="icon">
            <iconify-icon icon="lucide:credit-card"></iconify-icon>
        </span>
        <input type="text" name="pan_number" maxlength="10" value="{{ old('pan_number', $settings['pan_number'] ?? '') }}" class="form-control text-uppercase" placeholder="e.g. AAAAA0000A">
    </div>
    @error('pan_number')<span class="text-danger small">{{ $message }}</span>@enderror
    <p class="text-xs text-secondary-light mt-1">Must match the PAN inside the GSTIN (characters 3 to 12). Invoices print the one from the GSTIN.</p>
</div>

<div class="col-md-4">
    <label class="form-label">CIN Number</label>
    <div class="icon-field">
        <span class="icon">
            <iconify-icon icon="lucide:hash"></iconify-icon>
        </span>
        <input type="text" name="cin_number" maxlength="30" value="{{ old('cin_number', $settings['cin_number'] ?? '') }}" class="form-control text-uppercase" placeholder="e.g. U74999GJ2020PTC123456">
    </div>
    @error('cin_number')<span class="text-danger small">{{ $message }}</span>@enderror
    <p class="text-xs text-secondary-light mt-1">Corporate Identification Number.</p>
</div>

<div class="col-md-4">
    <label class="form-label">Invoice Number Prefix</label>
    <div class="icon-field">
        <span class="icon">
            <iconify-icon icon="lucide:tag"></iconify-icon>
        </span>
        <input type="text"
               name="invoice_prefix"
               maxlength="11"
               value="{{ old('invoice_prefix', $settings['invoice_prefix'] ?? '') }}"
               class="form-control text-uppercase"
               placeholder="e.g. NB/26-27/ (default: NB/FY/)"
               oninput="this.value = this.value.toUpperCase().replace(/[^A-Z0-9\/-]/g, '').slice(0, 11)">
    </div>
    @error('invoice_prefix')<span class="text-danger small">{{ $message }}</span>@enderror
    <p class="text-xs text-secondary-light mt-1">Optional prefix (A-Z, 0-9, /, -). Total invoice number is capped at <strong>15 characters max</strong>.</p>
</div>

<div class="col-md-4">
    <label class="form-label">Next Invoice Sequence Number</label>
    <div class="icon-field">
        <span class="icon">
            <iconify-icon icon="lucide:list-ordered"></iconify-icon>
        </span>
        <input type="number"
               name="invoice_next_number"
               min="1"
               max="99999999"
               value="{{ old('invoice_next_number', $settings['invoice_next_number'] ?? '') }}"
               class="form-control"
               placeholder="e.g. 1001">
    </div>
    @error('invoice_next_number')<span class="text-danger small">{{ $message }}</span>@enderror
    <p class="text-xs text-secondary-light mt-1">Starting sequence number for upcoming orders.</p>
</div>

<div class="col-md-4">
    <label class="form-label">Next Invoice Preview (Max 15 chars)</label>
    <div class="form-control bg-neutral-50 fw-semibold d-flex align-items-center justify-content-between">
        <span>{{ $settings['invoice_preview'] ?? 'NB/2026-27/0001' }}</span>
        <span class="badge bg-primary-light text-primary-600">{{ strlen((string) ($settings['invoice_preview'] ?? '')) }}/15</span>
    </div>
    <p class="text-xs text-secondary-light mt-1">Preview of the next generated tax invoice number.</p>
</div>

<div class="col-md-6">
    <label class="form-label">Storewide Default GST Rate (Unmapped Products)</label>
    <div class="icon-field">
        <span class="icon">
            <iconify-icon icon="lucide:percent"></iconify-icon>
        </span>
        <select name="default_tax_rate_id" class="form-select form-control">
            <option value="">No Default (Treat as 0% GST)</option>
            @foreach(($taxRates ?? collect()) as $rate)
                @php $rateFmt = rtrim(rtrim(number_format((float) $rate->rate, 2), '0'), '.'); @endphp
                <option value="{{ $rate->id }}" {{ (string) old('default_tax_rate_id', $settings['default_tax_rate_id'] ?? '') === (string) $rate->id ? 'selected' : '' }}>
                    {{ $rate->name }} ({{ $rateFmt }}%)
                </option>
            @endforeach
        </select>
    </div>
    @error('default_tax_rate_id')<span class="text-danger small">{{ $message }}</span>@enderror
    <p class="text-xs text-secondary-light mt-1">Applied as <strong>GST-Inclusive</strong> when a product has no specific Tax Rate selected—customer price stays unchanged while invoices extract CGST+SGST or IGST cleanly.</p>
</div>


<div class="col-md-6">
    <label class="form-label">Diet Plan GST Rate (%)</label>
    <div class="icon-field">
        <span class="icon">
            <iconify-icon icon="lucide:percent"></iconify-icon>
        </span>
        <input type="number" name="diet_plan_gst_rate" min="0" max="100" step="0.01"
               value="{{ old('diet_plan_gst_rate', $settings['diet_plan_gst_rate'] ?? '') }}"
               class="form-control" placeholder="Leave blank if not decided">
    </div>
    @error('diet_plan_gst_rate')<span class="text-danger small">{{ $message }}</span>@enderror
    <p class="text-xs text-secondary-light mt-1">Diet plan prices are treated as <strong>GST-inclusive</strong>: the customer pays the same price and the invoice shows the tax inside it. Applies to new purchases only. Blank or 0 shows no GST on diet invoices.</p>
</div>
