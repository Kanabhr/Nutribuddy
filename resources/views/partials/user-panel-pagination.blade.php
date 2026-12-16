@props(['paginator', 'label' => 'entries'])

@if(isset($paginator) && method_exists($paginator, 'hasPages') && $paginator->hasPages())
    @once
        @push('styles')
        <style>
            .nb-panel-pagination {
                margin-top: 14px;
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 10px;
                flex-wrap: wrap;
                padding: 14px 20px;
                border-top: 1.5px solid var(--border, #ece7f5);
            }

            .nb-panel-pagination__info {
                color: var(--muted, #64748b);
                font-size: 0.78rem;
                font-weight: 600;
            }

            .nb-panel-pagination__btns {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                flex-wrap: wrap;
            }

            .nb-panel-pagination__btn {
                border: 1.5px solid var(--border, #ece7f5);
                background: #fff;
                width: 34px;
                height: 34px;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                border-radius: 10px;
                font-weight: 800;
                color: var(--muted, #64748b);
                text-decoration: none;
                font-size: 0.85rem;
                transition: 0.2s ease;
            }

            .nb-panel-pagination__btn.active {
                background: var(--pkl, #fdf2f8);
                border-color: var(--pk, #ff4d8f);
                color: var(--pkd, #db2777);
            }

            .nb-panel-pagination__btn.is-disabled {
                opacity: 0.45;
                cursor: not-allowed;
            }

            @media (max-width: 768px) {
                .nb-panel-pagination {
                    padding: 12px 14px;
                    justify-content: space-between;
                    align-items: center;
                }

                .nb-panel-pagination__btn {
                    width: 32px;
                    height: 32px;
                }
            }
        </style>
        @endpush
    @endonce

    <div class="nb-panel-pagination">
        <span class="nb-panel-pagination__info">
            Showing {{ $paginator->firstItem() }} to {{ $paginator->lastItem() }} of {{ $paginator->total() }} {{ $label }}
        </span>
        <div class="nb-panel-pagination__btns">
            @if ($paginator->onFirstPage())
                <span class="nb-panel-pagination__btn is-disabled">‹</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="nb-panel-pagination__btn">‹</a>
            @endif

            @php
                $start = max($paginator->currentPage() - 2, 1);
                $end = min($start + 4, $paginator->lastPage());
                if ($end - $start < 4) {
                    $start = max($end - 4, 1);
                }
            @endphp

            @for ($i = $start; $i <= $end; $i++)
                @if ($i == $paginator->currentPage())
                    <span class="nb-panel-pagination__btn active">{{ $i }}</span>
                @else
                    <a href="{{ $paginator->url($i) }}" class="nb-panel-pagination__btn">{{ $i }}</a>
                @endif
            @endfor

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="nb-panel-pagination__btn">›</a>
            @else
                <span class="nb-panel-pagination__btn is-disabled">›</span>
            @endif
        </div>
    </div>
@endif
