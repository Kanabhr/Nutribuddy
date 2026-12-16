@extends('layouts.user-panel')
@section('title', 'Health Assessment — NutriBuddy Kids')
@section('panel-page-class', 'panel-assessment')

@section('panel-content')
  <div class="page">

    {{-- PAGE HEADER --}}
    <div class="page-header fade-in d1">
      <div class="page-header-left">
        <h1>🩺 Child Health Assessment</h1>
        <p>Explore all health sections using tabs below and watch your child's live score update as you answer.</p>
      </div>
      @if($selectedChild)
        <div class="page-header-right">
          <a href="{{ route('user.assessment.history', ['child_id' => $selectedChild->id]) }}" class="asmnt-btn-outline" style="text-decoration:none;">
            📋 {{ $selectedChild->name }}'s History
          </a>
        </div>
      @endif
    </div>

    @if(isset($children) && $children->isNotEmpty())
      <div class="asmnt-child-bar fade-in d1">
        <span class="asmnt-child-bar__label">Select Child:</span>
        <div class="asmnt-child-chips">
          @foreach($children as $childItem)
            <a href="{{ route('user.assessment.index', ['child_id' => $childItem->id]) }}"
               class="asmnt-child-chip {{ $selectedChild && $selectedChild->id === $childItem->id ? 'is-active' : '' }}">
              <span>{{ $childItem->sex === 'girl' ? '👧' : '👦' }}</span>
              <span>{{ $childItem->name }}</span>
            </a>
          @endforeach
        </div>
      </div>
    @endif

    @if($errors->any())
      <div class="quiz-validation-msg" style="margin-bottom: 16px;">
        <span>⚠️ {{ $errors->first() }}</span>
      </div>
    @endif

    @if($totalQuestions === 0)
      <div class="asmnt-empty-state" style="text-align: center; padding: 60px 20px; background: #fff; border-radius: 20px; border: 1.5px solid #ede8f5; margin-top: 24px;">
        <div style="font-size: 4rem; margin-bottom: 16px;">⏳</div>
        <h2 style="font-family: 'Fredoka One', cursive; color: #1a0040; margin-bottom: 12px; font-size: 1.8rem;">Questions Coming Soon!</h2>
        <p style="color: #666; font-size: 1.05rem; max-width: 500px; margin: 0 auto;">We are currently preparing our new health assessment. Please check back later!</p>
      </div>
    @else
      @php
        $totalSections = count($questionsGrouped);
        $sectorWeights = $sectorWeights ?? \App\Services\AssessmentService::SECTORS;
        $sectionMeta = [];
        $totalMaxScore = 0;
        $idx = 0;
        foreach ($questionsGrouped as $secName => $secQuestions) {
            $idx++;
            $secMax = 0;
            foreach ($secQuestions as $q) {
                $secMax += (int) ($q->options->max('score') ?? 0);
            }
            $totalMaxScore += $secMax;
            $sectionMeta[$idx] = [
                'name' => $secName,
                'count' => $secQuestions->count(),
                'maxScore' => $secMax,
                'weight' => (int) ($sectorWeights[$secName] ?? 0),
            ];
        }
      @endphp

    {{-- QUIZ FORM --}}
    <form id="quizForm" action="{{ route('user.assessment.store') }}" method="POST" class="quiz-form" novalidate>
      @csrf
      <input type="hidden" name="child_id" value="{{ old('child_id', $selectedChild?->id) }}">

      {{-- TOP LIVE SCORE & PROGRESS SUMMARY --}}
      <div class="asmnt-live-summary fade-in d2">
        <div class="asmnt-live-stats">
          <div class="asmnt-live-stat asmnt-live-stat--score">
            <span class="asmnt-live-stat__label">Total Score</span>
            <div class="asmnt-live-stat__value-row">
              <strong class="asmnt-live-stat__value" id="topTotalScorePct">0%</strong>
              <span class="asmnt-live-stat__sub" id="topTotalPts">0 / {{ $totalMaxScore }} pts</span>
            </div>
          </div>
          <div class="asmnt-live-stat">
            <span class="asmnt-live-stat__label">Questions Answered</span>
            <div class="asmnt-live-stat__value-row">
              <strong class="asmnt-live-stat__value" id="topAnsweredCount">0</strong>
              <span class="asmnt-live-stat__sub">of {{ $totalQuestions }}</span>
            </div>
          </div>
          <div class="asmnt-live-stat">
            <span class="asmnt-live-stat__label">Sections Completed</span>
            <div class="asmnt-live-stat__value-row">
              <strong class="asmnt-live-stat__value" id="topSectionsDone">0</strong>
              <span class="asmnt-live-stat__sub">of {{ $totalSections }}</span>
            </div>
          </div>
        </div>

        <div class="quiz-progress-header" style="margin-top: 14px; margin-bottom: 8px;">
          <span class="quiz-progress-label" id="progressLabel">Section 1 of {{ $totalSections }} · {{ $sectionMeta[1]['name'] ?? '' }}</span>
          <span class="quiz-progress-pct" id="progressPct">0%</span>
        </div>
        <div class="quiz-progress-track">
          <div class="quiz-progress-fill" id="progressFill" style="width:0%"></div>
        </div>
      </div>

      {{-- SECTION TABS --}}
      <div class="asmnt-tabs-wrap fade-in d2" role="tablist" aria-label="Assessment Sections">
        @foreach($sectionMeta as $sIdx => $meta)
          <button type="button"
                  role="tab"
                  aria-selected="{{ $sIdx === 1 ? 'true' : 'false' }}"
                  aria-controls="scard-{{ $sIdx }}"
                  id="stab-{{ $sIdx }}"
                  class="asmnt-tab {{ $sIdx === 1 ? 'is-active' : '' }}"
                  data-sindex="{{ $sIdx }}"
                  onclick="switchSection({{ $sIdx }})">
            <span class="asmnt-tab__num">{{ $sIdx }}</span>
            <span class="asmnt-tab__body">
              <span class="asmnt-tab__title">{{ $meta['name'] }}</span>
              <span class="asmnt-tab__meta">
                <span class="asmnt-tab__count" id="tab-count-{{ $sIdx }}">0/{{ $meta['count'] }}</span>
                <span class="asmnt-tab__score" id="tab-score-{{ $sIdx }}" hidden>0%</span>
              </span>
            </span>
          </button>
        @endforeach
      </div>

      {{-- SECTION PANELS --}}
      <div class="quiz-sections-wrap fade-in d3" id="quizWrap">
        @php
          $sIndex = 0;
          $qIndex = 0;
        @endphp

        @foreach($questionsGrouped as $section => $sectionQuestions)
          @php
            $sIndex++;
            $sectionMaxScore = $sectionMeta[$sIndex]['maxScore'];
          @endphp
          <div class="quiz-section-card {{ $sIndex === 1 ? 'active' : '' }}"
               role="tabpanel"
               aria-labelledby="stab-{{ $sIndex }}"
               id="scard-{{ $sIndex }}"
               data-sindex="{{ $sIndex }}"
               data-section="{{ $section }}"
               data-maxscore="{{ $sectionMaxScore }}"
               style="display: {{ $sIndex === 1 ? 'block' : 'none' }};">

            <div class="quiz-card-header asmnt-section-head">
              <div class="asmnt-section-head__left">
                <span class="quiz-section-badge">{{ $sIndex }}. {{ $section }}</span>
                <span class="asmnt-section-qcount">{{ $sectionQuestions->count() }} {{ \Illuminate\Support\Str::plural('question', $sectionQuestions->count()) }}</span>
              </div>
              <div class="asmnt-section-head__score" id="sec-live-badge-{{ $sIndex }}">
                Section Score: <strong id="sec-live-pct-{{ $sIndex }}">0%</strong>
                <span id="sec-live-pts-{{ $sIndex }}">(0 / {{ $sectionMaxScore }} pts)</span>
              </div>
            </div>

            <div class="quiz-section-questions">
              @foreach($sectionQuestions as $question)
                @php
                  $qIndex++;
                  $qMaxScore = (int) ($question->options->max('score') ?? 0);
                  $oldSelected = old("answers.{$question->id}");
                @endphp

                <div class="quiz-question-block"
                     id="qblock-{{ $qIndex }}"
                     data-qindex="{{ $qIndex }}"
                     data-sindex="{{ $sIndex }}"
                     data-qmax="{{ $qMaxScore }}">
                  <div class="asmnt-q-head">
                    <p class="quiz-question-text">
                      <span class="asmnt-q-num">Q{{ $loop->iteration }}.</span> {{ $question->title }}
                    </p>
                    <span class="asmnt-q-status" id="qstatus-{{ $qIndex }}" hidden>✓ Answered</span>
                  </div>

                  @if($question->description)
                    <p class="quiz-question-hint">{{ $question->description }}</p>
                  @endif

                  <div class="quiz-options-wrap">
                    @foreach($question->options as $option)
                      <label class="quiz-option {{ (string) $oldSelected === (string) $option->id ? 'selected' : '' }}"
                             for="opt-{{ $question->id }}-{{ $option->id }}">
                        <input type="radio"
                               id="opt-{{ $question->id }}-{{ $option->id }}"
                               name="answers[{{ $question->id }}]"
                               value="{{ $option->id }}"
                               class="quiz-radio"
                               data-qindex="{{ $qIndex }}"
                               data-sindex="{{ $sIndex }}"
                               data-score="{{ (int) $option->score }}"
                               @checked((string) $oldSelected === (string) $option->id)
                               onchange="onOptionSelect({{ $qIndex }})">
                        <span class="quiz-option-mark" aria-hidden="true"></span>
                        <span class="quiz-option-text">{{ $option->option_text }}</span>
                      </label>
                    @endforeach
                  </div>

                  <div class="quiz-validation-msg" id="qerr-{{ $qIndex }}" style="display:none;">
                    ⚠️ Please select an answer to continue.
                  </div>
                </div>
              @endforeach
            </div>

            {{-- Section Navigation --}}
            <div class="quiz-nav asmnt-tab-footer">
              <div class="asmnt-tab-footer__left">
                @if($sIndex > 1)
                  <button type="button" class="quiz-btn-prev" onclick="switchSection({{ $sIndex - 1 }})">
                    ← Previous Section
                  </button>
                @endif
              </div>

              <div class="asmnt-tab-footer__right">
                @if($sIndex < $totalSections)
                  <button type="button" class="quiz-btn-next" onclick="switchSection({{ $sIndex + 1 }})">
                    Next Section →
                  </button>
                @endif
                <button type="submit"
                        class="quiz-btn-submit asmnt-submit-btn"
                        data-submit-btn="1"
                        onclick="handleSubmit(event)">
                  <span>Submit Full Assessment</span>
                  <span style="white-space:nowrap;">(<span class="js-submit-count">0</span>/{{ $totalQuestions }})</span>
                  <span aria-hidden="true">→</span>
                </button>
              </div>
            </div>

          </div>
        @endforeach

      </div>{{-- /quiz-sections-wrap --}}

    </form>
    @endif

  </div>{{-- /page --}}

@push('scripts')
@if($totalQuestions > 0)
<script>
(function () {
  const totalSections = {{ $totalSections }};
  const totalQuestions = {{ $totalQuestions }};
  const totalMaxScore = {{ $totalMaxScore }};
  const sectionMeta = @json($sectionMeta);
  let currentSection = 1;

  const fill = document.getElementById('progressFill');
  const label = document.getElementById('progressLabel');
  const pct = document.getElementById('progressPct');
  const topScorePctEl = document.getElementById('topTotalScorePct');
  const topScorePtsEl = document.getElementById('topTotalPts');
  const topAnsweredEl = document.getElementById('topAnsweredCount');
  const topSectionsDoneEl = document.getElementById('topSectionsDone');

  function recomputeAllStats() {
    let totalAnswered = 0;
    let totalObtained = 0;
    let sectionsDone = 0;
    let weightedSum = 0;
    let answeredWeightSum = 0;

    for (let s = 1; s <= totalSections; s++) {
      const card = document.getElementById('scard-' + s);
      if (!card) continue;

      const meta = sectionMeta[s] || { count: 0, maxScore: 0, weight: 0, name: '' };
      const qBlocks = card.querySelectorAll('.quiz-question-block');
      let secAnswered = 0;
      let secObtained = 0;
      let secAnsweredMax = 0;

      qBlocks.forEach(qBlock => {
        const checked = qBlock.querySelector('input.quiz-radio:checked');
        const qi = qBlock.dataset.qindex;
        const statusEl = document.getElementById('qstatus-' + qi);
        if (checked) {
          secAnswered++;
          secObtained += parseInt(checked.dataset.score || '0', 10);
          secAnsweredMax += parseInt(qBlock.dataset.qmax || '0', 10);
          qBlock.classList.add('is-answered');
          if (statusEl) statusEl.hidden = false;
        } else {
          qBlock.classList.remove('is-answered');
          if (statusEl) statusEl.hidden = true;
        }
      });

      totalAnswered += secAnswered;
      totalObtained += secObtained;
      if (meta.count > 0 && secAnswered === meta.count) {
        sectionsDone++;
      }

      const secPct = secAnsweredMax > 0 ? Math.round((secObtained / secAnsweredMax) * 100) : 0;
      if (secAnsweredMax > 0 && meta.weight > 0) {
        weightedSum += (secObtained / secAnsweredMax) * 100 * meta.weight;
        answeredWeightSum += meta.weight;
      }

      // Update section header live score
      const secPctEl = document.getElementById('sec-live-pct-' + s);
      const secPtsEl = document.getElementById('sec-live-pts-' + s);
      if (secPctEl) secPctEl.textContent = secPct + '%';
      if (secPtsEl) secPtsEl.textContent = '(' + secObtained + ' / ' + meta.maxScore + ' pts)';

      // Update tab pill counts & score
      const tabEl = document.getElementById('stab-' + s);
      const tabCountEl = document.getElementById('tab-count-' + s);
      const tabScoreEl = document.getElementById('tab-score-' + s);
      if (tabCountEl) {
        tabCountEl.textContent = secAnswered + '/' + meta.count;
      }
      if (tabScoreEl) {
        tabScoreEl.hidden = secAnswered === 0;
        tabScoreEl.textContent = secPct + '%';
      }
      if (tabEl) {
        tabEl.classList.toggle('is-complete', meta.count > 0 && secAnswered === meta.count);
      }
    }

    const overallWeightedPct = answeredWeightSum > 0
      ? Math.round(weightedSum / answeredWeightSum)
      : (totalMaxScore > 0 ? Math.round((totalObtained / totalMaxScore) * 100) : 0);
    const completionPct = totalQuestions > 0 ? Math.round((totalAnswered / totalQuestions) * 100) : 0;

    if (topScorePctEl) topScorePctEl.textContent = overallWeightedPct + '%';
    if (topScorePtsEl) topScorePtsEl.textContent = totalObtained + ' / ' + totalMaxScore + ' pts';
    if (topAnsweredEl) topAnsweredEl.textContent = totalAnswered;
    if (topSectionsDoneEl) topSectionsDoneEl.textContent = sectionsDone;
    if (fill) fill.style.width = completionPct + '%';
    if (pct) pct.textContent = completionPct + '%';

    const curMeta = sectionMeta[currentSection] || { name: '' };
    if (label) {
      label.textContent = 'Section ' + currentSection + ' of ' + totalSections + (curMeta.name ? ' · ' + curMeta.name : '');
    }

    const ready = totalAnswered === totalQuestions;
    document.querySelectorAll('.js-submit-count').forEach(el => {
      el.textContent = totalAnswered;
    });
    document.querySelectorAll('[data-submit-btn]').forEach(btn => {
      btn.classList.toggle('is-ready', ready);
    });
  }

  window.switchSection = function (sIndex, shouldScroll = true) {
    if (sIndex < 1 || sIndex > totalSections) return;

    for (let s = 1; s <= totalSections; s++) {
      const card = document.getElementById('scard-' + s);
      const tab = document.getElementById('stab-' + s);
      const isTarget = s === sIndex;
      if (card) {
        card.style.display = isTarget ? 'block' : 'none';
        card.classList.toggle('active', isTarget);
      }
      if (tab) {
        tab.classList.toggle('is-active', isTarget);
        tab.setAttribute('aria-selected', isTarget ? 'true' : 'false');
        if (isTarget) {
          tab.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        }
      }
    }

    currentSection = sIndex;
    recomputeAllStats();

    if (shouldScroll) {
      const tabsWrap = document.querySelector('.asmnt-tabs-wrap');
      if (tabsWrap) {
        tabsWrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }
  };

  window.onOptionSelect = function (qIndex) {
    const errEl = document.getElementById('qerr-' + qIndex);
    if (errEl) errEl.style.display = 'none';

    const qBlock = document.getElementById('qblock-' + qIndex);
    if (qBlock) {
      qBlock.querySelectorAll('.quiz-option').forEach(o => o.classList.remove('selected'));
      const checked = qBlock.querySelector('input.quiz-radio:checked');
      if (checked) {
        checked.closest('.quiz-option')?.classList.add('selected');
      }
    }

    recomputeAllStats();
  };

  window.handleSubmit = function (event) {
    event.preventDefault();

    let firstMissingBlock = null;
    let firstMissingSection = null;

    document.querySelectorAll('.quiz-question-block').forEach(qBlock => {
      const qi = qBlock.dataset.qindex;
      const errEl = document.getElementById('qerr-' + qi);
      const checked = qBlock.querySelector('input.quiz-radio:checked');
      if (!checked) {
        if (errEl) errEl.style.display = 'flex';
        if (!firstMissingBlock) {
          firstMissingBlock = qBlock;
          firstMissingSection = parseInt(qBlock.dataset.sindex || '1', 10);
        }
      } else if (errEl) {
        errEl.style.display = 'none';
      }
    });

    if (firstMissingBlock) {
      if (firstMissingSection && firstMissingSection !== currentSection) {
        switchSection(firstMissingSection, false);
      }
      setTimeout(() => {
        firstMissingBlock.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }, 60);
      return;
    }

    document.querySelectorAll('[data-submit-btn]').forEach(btn => {
      btn.disabled = true;
      btn.textContent = 'Submitting...';
    });
    document.getElementById('quizForm').submit();
  };

  // Sync checked state on initial load / back navigation
  document.querySelectorAll('.quiz-radio').forEach(radio => {
    if (radio.checked) {
      radio.closest('.quiz-option')?.classList.add('selected');
    }
  });

  recomputeAllStats();
})();
</script>
@endif
@endpush
@endsection
