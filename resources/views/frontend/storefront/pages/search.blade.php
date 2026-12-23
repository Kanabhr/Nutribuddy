@extends('layouts.main')
@section('title', ($query !== '' ? 'Search: ' . $query : 'Search') . ' - NutriBuddy')

@push('styles')
    <meta name="robots" content="noindex, follow">
    <style>
        .site-search { margin: 0 auto; max-width: 1100px; min-height: 60vh; padding: 150px 5% 70px; }
        .site-search h1 { color: var(--dk); font-family: 'Fredoka One', cursive; font-size: clamp(1.6rem, 4vw, 2.4rem); margin: 0 0 6px; overflow-wrap: anywhere; }
        .site-search-count { color: #666; margin: 0 0 28px; }
        .site-search h2 { color: var(--pk); font-family: 'Fredoka One', cursive; font-size: 1.25rem; margin: 30px 0 12px; }
        .site-search-grid { display: grid; gap: 14px; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); }
        .site-search-card { background: #fff; border: 2px solid var(--pkl); border-radius: 16px; color: var(--dk); display: block; padding: 16px 18px; text-decoration: none; }
        .site-search-card:hover, .site-search-card:focus-visible { border-color: var(--pk); }
        .site-search-card strong { display: block; margin-bottom: 4px; }
        .site-search-card span { color: #666; display: block; font-size: .9rem; line-height: 1.5; }
        .site-search-more { color: var(--pk); display: inline-block; font-weight: 700; margin-top: 12px; }
        @media (max-width: 640px) { .site-search { padding-top: 104px; } }
    </style>
@endpush

@section('content')
    <section class="site-search">
        @if ($query === '')
            <h1>Search NutriBuddy</h1>
            <p class="site-search-count">Use the search icon at the top to find products, blogs, ingredients and more.</p>
        @elseif ($total === 0)
            <h1>No results for “{{ $query }}”</h1>
            <p class="site-search-count">Check the spelling or try a shorter word, or <a href="{{ route('product') }}">browse all products</a>.</p>
        @else
            <h1>Results for “{{ $query }}”</h1>
            <p class="site-search-count">Showing {{ $total }} {{ \Illuminate\Support\Str::plural('result', $total) }}</p>

            @foreach ($groups as $label => $items)
                <h2>{{ $label }}</h2>
                <div class="site-search-grid">
                    @foreach ($items as $item)
                        <a class="site-search-card" href="{{ $item['url'] }}">
                            <strong>{{ $item['title'] }}</strong>
                            @if ($item['excerpt'] !== '')
                                <span>{{ $item['excerpt'] }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
                @if ($label === 'Products' && $productTotal > $items->count())
                    <a class="site-search-more" href="{{ route('product', ['q' => $query]) }}">View all {{ $productTotal }} products</a>
                @endif
            @endforeach
        @endif
    </section>
@endsection
