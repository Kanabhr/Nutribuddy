@php
    $switcherChildren = $children ?? collect();
@endphp

@if($switcherChildren->count() > 1)
    <div class="nb-child-switcher" role="navigation" aria-label="Switch child profile"
        style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:18px;margin-top:18px;padding:10px 14px;background:#fff;border:1px solid #e9e4f5;border-radius:16px;box-shadow:0 4px 14px rgba(24,18,43,.04);">
        <span
            style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-right:4px;">Child:</span>
        @foreach($switcherChildren as $childOption)
            @php
                $isActive = isset($activeChild) && $activeChild && (int) $childOption->id === (int) $activeChild->id;
                $url = $routeBuilder($childOption);
                $statusMeta = $statuses[$childOption->id] ?? null;
            @endphp
            <a href="{{ $url }}"
                style="display:inline-flex;align-items:center;gap:8px;padding:7px 13px;border-radius:999px;text-decoration:none;font-size:13px;font-weight:700;border:1.5px solid {{ $isActive ? '#7c3aed' : '#e5e7eb' }};background:{{ $isActive ? '#f5f3ff' : '#f9fafb' }};color:{{ $isActive ? '#5b21b6' : '#374151' }};transition:all .15s ease;">
                <span
                    style="width:22px;height:22px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;background:{{ $isActive ? '#7c3aed' : '#e5e7eb' }};color:{{ $isActive ? '#fff' : '#374151' }};">
                    {{ mb_strtoupper(mb_substr(trim((string) $childOption->name), 0, 1)) ?: 'C' }}
                </span>
                <span>{{ $childOption->name }}</span>
                @if($statusMeta)
                    <span
                        style="font-size:11px;font-weight:700;padding:2px 7px;border-radius:999px;background:{{ $statusMeta['bg'] }};color:{{ $statusMeta['color'] }};">
                        {{ $statusMeta['label'] }}
                    </span>
                @endif
            </a>
        @endforeach
    </div>
@endif