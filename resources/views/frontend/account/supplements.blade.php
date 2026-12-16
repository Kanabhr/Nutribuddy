@extends('layouts.user-panel')
@section('title', 'Supplements')
@section('panel-page-class', 'panel-supplements')
@section('panel-content')
  <div class="nbPage">
    @include('partials.user-child-switcher', [
      'children' => $children ?? collect(),
      'activeChild' => $child ?? null,
      'statuses' => $childPlanStatuses ?? [],
      'routeBuilder' => fn ($option) => route('supplement', ['child_id' => $option->id]),
    ])
    <div class="nbPageHead">
      <h1 class="nbPageTitle">Supplement Schedule</h1>
      <p class="nbPageMeta">{{ $child?->name ?? 'Your child' }} · Products selected for this diet plan</p>
    </div>
    <div class="nbCardGrid">
      @forelse($products as $product)
        @php
          $fallbackUrl = asset($product->fallbackSupplementImagePath());
          $imgUrl = $product->supplementCardImageUrl();
          $cleanDescription = \Illuminate\Support\Str::limit(
            trim(preg_replace('/\s+/', ' ', strip_tags((string) ($product->short_description ?: $product->description))) ?? ''),
            145
          );
          $flavour = $product->recommended_flavour ?? null;
          $dosage = $product->recommended_dosage ?? $product->dosage;
          $routine = $product->recommended_routine ?? $product->routine;
          $note = $product->recommended_note ?? null;
        @endphp
        <article class="nbCard">
          <div class="nbCardTop">
            <div class="nbCardMedia">
              <img src="{{ $imgUrl }}" alt="{{ $product->name }}" loading="lazy"
                onerror="this.onerror=null;this.src='{{ $fallbackUrl }}';">
            </div>
            <div class="nbCardMeta">
              <div class="nbCardWhen">
                <i class="ri-time-line" aria-hidden="true"></i>
                <span>{{ $routine ?: 'Use as directed by your nutritionist' }}</span>
              </div>
              <h2 class="nbCardName">{{ $product->name }}</h2>
              @if($flavour || $dosage)
                <div class="nbStatRow">
                  @if($flavour)
                    <div class="nbStatBox nbStatBox--flavour">
                      <span class="nbStatLabel">Flavour</span>
                      <span class="nbStatVal">{{ $flavour }}</span>
                    </div>
                  @endif
                  @if($dosage)
                    <div class="nbStatBox nbStatBox--dosage">
                      <span class="nbStatLabel">Dosage</span>
                      <span class="nbStatVal">{{ $dosage }}</span>
                    </div>
                  @endif
                </div>
              @endif
            </div>
          </div>

          @if($note)
            @php
              $trimmedNote = trim((string) $note);
              $isLongNote  = mb_strlen($trimmedNote) > 95;
              $shortNote   = $isLongNote ? \Illuminate\Support\Str::limit($trimmedNote, 95, '...') : $trimmedNote;
            @endphp
            <div class="nbNoteBox">
              <span class="nbNotePrefix">Nutrition Note:</span>
              @if($isLongNote)
                <span class="nbNoteText" data-short="{{ $shortNote }}" data-full="{{ $trimmedNote }}">{{ $shortNote }}</span>
                <button type="button" class="nbNoteToggle" aria-expanded="false">More</button>
              @else
                <span class="nbNoteText">{{ $trimmedNote }}</span>
              @endif
            </div>
          @endif

          <div class="nbCardFooter">
            <a class="nbReorderBtn" href="{{ route('product.show', $product->slug) }}">View product <span
                class="nbReorderArrow">→</span></a>
          </div>
        </article>
      @empty
        <div class="nbAlertBox">
          <div class="nbAlertHead">No supplements selected</div>
          <div class="nbAlertBody">Your nutritionist can add products while reviewing your diet chart.</div>
        </div>
      @endforelse
    </div>
  </div>
  @push('scripts')
  <script>
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.nbNoteToggle');
    if (!btn) return;
    var box = btn.closest('.nbNoteBox');
    var textEl = box ? box.querySelector('.nbNoteText') : null;
    if (!textEl) return;
    var expanded = btn.getAttribute('aria-expanded') === 'true';
    textEl.textContent = expanded ? textEl.dataset.short : textEl.dataset.full;
    btn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
    btn.textContent = expanded ? 'More' : 'Less';
  });
  </script>
  @endpush
@endsection