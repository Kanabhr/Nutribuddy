@php
    $defaultFaqs = trans('faq.default_items');
    $defaultFaqs = is_array($defaultFaqs) ? $defaultFaqs : [];

    $items = isset($faqs) && is_array($faqs) && count($faqs) > 0 ? $faqs : $defaultFaqs;
    $title = isset($faqTitle) && trim((string) $faqTitle) !== '' ? $faqTitle : __('faq.default_title');
@endphp

@if (!empty($items))
<section class="faq-section reveal" id="faqs">
    <h2 class="sec-title">{!! \App\Support\HtmlSanitizer::clean($title) !!}</h2>
    <div class="faq-list">
        @foreach($items as $faq)
            @if(!empty(trim($faq['question'] ?? '')) && !empty(trim($faq['answer'] ?? '')))
                <div class="faq-item {{ $loop->first ? 'open' : '' }}">
                    <button class="faq-q">{{ $faq['question'] }}<span class="faq-tog">+</span></button>
                    <div class="faq-ans">
                        @if(\Illuminate\Support\Str::startsWith(trim($faq['answer']), '<p>'))
                            {!! \App\Support\HtmlSanitizer::clean($faq['answer']) !!}
                        @else
                            <p>{!! nl2br(e($faq['answer'])) !!}</p>
                        @endif
                    </div>
                </div>
            @endif
        @endforeach
    </div>
</section>
@endif
