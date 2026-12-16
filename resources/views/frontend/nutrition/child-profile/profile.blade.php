@extends('layouts.user-panel')
@section('title', 'Health Scores')



@push('styles')
  <link rel="stylesheet"
    href="{{ asset('css/child-profile.css') }}?v={{ filemtime(public_path('css/child-profile.css')) }}">
  <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush


@section('panel-content')

  @php
    $children = $children ?? collect($child ? [$child] : []);
    $routineSupplements = $routineSupplements ?? collect();
    $nutrientGaps = $nutrientGaps ?? [];
    $gapTotal = count($nutrientGaps);
    $gapMet = collect($nutrientGaps)->where('class', 'met')->count();
    $childAge = $child && $child->dob ? \Carbon\Carbon::parse($child->dob)->age : null;
    $notProvided = 'Not provided';
    $planName = $subscription?->subscriptionPlan?->name
      ?? ($assessment?->model_level ? ucfirst($assessment->model_level) . ' Plan' : 'Diet Chart Plan');
    $planBadgeText = $dietPlan ? 'Active' : (($latestPlan ?? null) ? 'Under Review' : ($child ? 'Plan Needed' : 'Not Started'));
    $planBadgeClass = $dietPlan ? 'is-active' : (($latestPlan ?? null) ? 'is-pending' : 'is-choose');
    $simplePricingUrl = route('diet_chart') . '#pricing';
    $routineCount = $routineSupplements->count();
  @endphp

  <div class="view on" id="{{ $child ? 'vProfile' : 'vProfileEmpty' }}">
    <main class="shell">

      {{-- Top Child Switcher Strip --}}
      <div class="cp-children-bar a1">
        @if($children->isNotEmpty())
          @foreach($children as $childOption)
            @php
              $optAge = $childOption->dob ? \Carbon\Carbon::parse($childOption->dob)->age : null;
              $optInitial = $childOption->name ? mb_strtoupper(mb_substr(trim($childOption->name), 0, 1)) : 'C';
              $isSelectedChild = $child && $childOption->id === $child->id;
            @endphp
            <a href="{{ route('child-profile', ['child_id' => $childOption->id]) }}"
              class="cp-child-pill {{ $isSelectedChild ? 'is-active' : '' }}">
              <span class="cp-child-pill-avatar {{ ($childOption->sex ?? '') === 'girl' ? 'is-girl' : '' }}"
                aria-hidden="true">{{ $optInitial }}</span>
              <span class="cp-child-pill-text">
                <strong>{{ $childOption->name }}</strong>
                <small>{{ $optAge !== null ? $optAge . ' years old' : 'Profile active' }}</small>
              </span>
              <span class="cp-child-pill-chev" aria-hidden="true">&#8964;</span>
            </a>
          @endforeach
        @else
          <div class="cp-child-pill is-active is-empty">
            <span class="cp-child-pill-avatar" aria-hidden="true">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                <circle cx="12" cy="7" r="4" />
              </svg>
            </span>
            <span class="cp-child-pill-text">
              <strong>No child profile yet</strong>
              <small>Fill out the Diet Chart form to appear here</small>
            </span>
          </div>
        @endif

        <div style="margin-left:auto; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
          <a href="{{ route('subscription', ['child_id' => 'new']) }}" class="cp-outline-btn"
            style="padding:10px 16px; border-radius:14px; text-decoration:none;">
            + Add Child
          </a>
          @if($child)
            <button type="button" class="cp-edit-profile-btn" style="margin-left:0;" onclick="openChildEditModal()">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 20h9" />
                <path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z" />
              </svg>
              Edit Profile
            </button>
          @else
            <a href="{{ route('personal-info') }}" class="cp-edit-profile-btn" style="margin-left:0;">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 20h9" />
                <path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4Z" />
              </svg>
              Edit Profile
            </a>
          @endif
        </div>
      </div>

      {{-- Main Two-Card Row: My Nutrition Plan + Today's Wellness Routine --}}
      <div class="cp-wellness-grid a2">
        <section class="cp-diet-card" aria-label="My Nutrition Plan">
          <div class="cp-diet-copy">
            <div class="cp-card-title-row">
              <span class="cp-card-icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                  stroke-linecap="round" stroke-linejoin="round">
                  <path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2" />
                  <path d="M7 2v20" />
                  <path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7" />
                </svg>
              </span>
              <h2>My Nutrition Plan</h2>
            </div>

            <div class="cp-pill-row">
              <span class="cp-plan-pill">{{ $child ? $planName : 'Diet Chart' }}</span>
              <span class="cp-status-pill {{ $planBadgeClass }}">{{ $planBadgeText }}</span>
            </div>

            <p class="cp-card-desc">
              @if($child)
                Personalised diet guidance for {{ $child->name }} with balanced, age-appropriate meals.
              @else
                Your child profile and personalised diet chart will appear here once you complete the Diet Chart form.
              @endif
            </p>

            @if($child && $dietPlan)
              <a href="{{ route('nutrition.index', ['child_id' => $child->id]) }}" class="cp-primary-cta">
                View diet chart <span aria-hidden="true">&rarr;</span>
              </a>
            @elseif($child && ($latestPlan ?? null))
              <a href="{{ route('nutrition.index', ['child_id' => $child->id]) }}" class="cp-primary-cta">
                View nutrition status <span aria-hidden="true">&rarr;</span>
              </a>
            @elseif($child)
              <a href="{{ route('subscription', ['child_id' => $child->id]) }}" class="cp-primary-cta">
                Choose Diet Plan for {{ $child->name }} <span aria-hidden="true">&rarr;</span>
              </a>
            @else
              <a href="{{ $simplePricingUrl }}" class="cp-primary-cta">
                Go to Simple Pricing <span aria-hidden="true">&rarr;</span>
              </a>
            @endif
          </div>

          <div class="cp-diet-visual" aria-hidden="true">
            <img src="{{ asset('img/fruits-k.png') }}" alt="">
          </div>
        </section>

        <section class="cp-routine-card" aria-label="Check your supplement" data-routine-total="{{ $routineCount }}">
          <div class="cp-routine-head">
            <div class="cp-card-title-row">
              <span class="cp-card-icon" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                  stroke-linecap="round" stroke-linejoin="round">
                  <rect x="3" y="4" width="18" height="18" rx="2" />
                  <line x1="16" y1="2" x2="16" y2="6" />
                  <line x1="8" y1="2" x2="8" y2="6" />
                  <line x1="3" y1="10" x2="21" y2="10" />
                </svg>
              </span>
              <h2>Check your supplement</h2>
            </div>
            <span class="cp-routine-count" id="cpRoutineCount">
              @if($routineCount > 0)
                0 of {{ $routineCount }} completed
              @else
                0 items yet
              @endif
            </span>
          </div>

          <div class="cp-routine-progress-track">
            <div class="cp-routine-progress-fill" id="cpRoutineFill"
              style="width: {{ $routineCount > 0 ? '0%' : '18%' }};"></div>
          </div>

          @if($child && $routineCount > 0)
            <div class="cp-routine-list">
              @foreach($routineSupplements as $sup)
                @php
                  $supFallbackUrl = asset($sup->fallbackSupplementImagePath());
                  $supImgUrl = $sup->supplementCardImageUrl();
                  $supFlavour = $sup->recommended_flavour ?? null;
                  $supDosage = $sup->recommended_dosage ?? $sup->dosage;
                  $supRoutine = $sup->recommended_routine ?? $sup->routine;
                  $supNote = $sup->recommended_note ?? null;
                  $supMeta = implode(' · ', array_filter([
                    $supRoutine,
                    $supDosage,
                    $supFlavour ? 'Flavour: ' . $supFlavour : null,
                  ]));
                @endphp
                <div class="cp-routine-item">
                  <label class="cp-routine-check-wrap" title="Mark completed">
                    <input type="checkbox" class="cp-routine-checkbox" onchange="updateRoutineProgress()">
                    <span class="cp-routine-check" aria-hidden="true">
                      <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"
                        stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="20 6 9 17 4 12" />
                      </svg>
                    </span>
                  </label>
                  <a href="{{ route('product.show', $sup->slug) }}" class="cp-routine-link">
                    <span class="cp-routine-thumb">
                      <img src="{{ $supImgUrl }}" alt="{{ $sup->name }}"
                        onerror="this.onerror=null;this.src='{{ $supFallbackUrl }}';">
                    </span>
                    <span class="cp-routine-copy">
                      <strong>{{ $sup->name }}</strong>

                    </span>
                    <span class="cp-routine-arrow" aria-hidden="true">&rarr;</span>
                  </a>
                </div>
              @endforeach
            </div>
          @else
            <div class="cp-routine-empty">
              <div class="cp-routine-empty-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                  stroke-linecap="round" stroke-linejoin="round">
                  <path d="M12 2v4" />
                  <path d="m16.2 7.8 2.9-2.9" />
                  <path d="M18 12h4" />
                  <path d="m16.2 16.2 2.9 2.9" />
                  <path d="M12 18v4" />
                  <path d="m4.9 19.1 2.9-2.9" />
                  <path d="M2 12h4" />
                  <path d="m4.9 4.9 2.9 2.9" />
                </svg>
              </div>
              <div class="cp-routine-copy">
                <strong>{{ $child ? 'No supplements recommended yet' : 'Daily wellness routine unlocks with your Diet Chart' }}</strong>
                <small>{{ $child ? 'Recommended supplements and daily reminders will appear here once your diet plan is active.' : 'Complete a personalised Diet Chart form via Simple Pricing to track daily wellness habits.' }}</small>
              </div>
              @if(!$child)
                <a href="{{ $simplePricingUrl }}" class="cp-outline-btn">Simple Pricing</a>
              @else
                <a href="{{ route('supplement') }}" class="cp-outline-btn">View Supplements</a>
              @endif
            </div>
          @endif
        </section>
      </div>

      @if($child)
        <!-- METRICS -->
        <div class="tiles a2" id="cpProfileDetails">
          <div class="tile">
            <div class="tv cg" id="scoreVal">{{ $gapTotal > 0 ? $gapMet . '/' . $gapTotal : "\u{2014}" }}</div>
            <div class="tl">Nutrients Met</div>
          </div>
          <div class="tile">
            <div class="tv co" id="weightTile">{{ $assessment?->current_weight_kg ?? "\u{2014}" }}
              @if($assessment?->current_weight_kg)<span class="tu">kg</span>@endif
            </div>
            <div class="tl">Weight</div>
          </div>
          <div class="tile">
            <div class="tv cp" id="heightTile">{{ $assessment?->current_height_cm ?? "\u{2014}" }}
              @if($assessment?->current_height_cm)<span class="tu">cm</span>@endif
            </div>
            <div class="tl">Height</div>
          </div>
          <div class="tile">
            <div class="tv cr">{{ $assessment?->times_sick_last_quarter ?? "\u{2014}" }}</div>
            <div class="tl">Sick This Qtr</div>
          </div>
        </div>

        <div class="tab-bar a3">
          <button class="tab-btn on" onclick="switchTab(this,'tProfile')">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
              stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
              <polyline points="14 2 14 8 20 8" />
              <line x1="16" y1="13" x2="8" y2="13" />
              <line x1="16" y1="17" x2="8" y2="17" />
            </svg>
            {{ $child->name }}'s Profile Details
          </button>
        </div>

        <!-- Profile tab -->
        <div id="tProfile" class="tp on a4">
          <div class="pcols">
            <div class="ic">
              <div class="cp-panel-head">
                <div class="cp-panel-head-title">
                  <span class="cp-panel-icon" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                      stroke-linecap="round" stroke-linejoin="round">
                      <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" />
                      <circle cx="12" cy="7" r="4" />
                    </svg>
                  </span>
                  <span>Nutrition Profile &amp; Reports</span>
                </div>
                @if($assessment?->model_level)
                  <span class="cp-panel-chip">{{ ucfirst($assessment->model_level) }}</span>
                @endif
              </div>
              <div class="cp-panel-body">
                @if($subscription)
                  <div class="ir"><span class="ik">Current plan</span><span
                      class="iv gr">{{ $subscription->subscriptionPlan?->name ?? $subscription->model }}</span></div>
                  <div class="ir">
                    <span class="ik">Plan invoice</span>
                    <a class="cp-inline-action" href="{{ route('diet-subscriptions.invoice-download', $subscription) }}">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                        <polyline points="7 10 12 15 17 10" />
                        <line x1="12" y1="15" x2="12" y2="3" />
                      </svg>
                      Download PDF
                    </a>
                  </div>
                @endif
                @if($dietPlan)
                  <div class="ir">
                    <span class="ik">Meal Plan</span>
                    <a class="cp-inline-action" href="{{ route('nutrition.index', ['child_id' => $child->id]) }}">View Full
                      Diet Chart &rarr;</a>
                  </div>
                  <div class="ir">
                    <span class="ik">Diet Chart PDF</span>
                    <a class="cp-inline-action" href="{{ route('child.diet-chart.download-pdf', $child->id) }}">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                        <polyline points="7 10 12 15 17 10" />
                        <line x1="12" y1="15" x2="12" y2="3" />
                      </svg>
                      Download PDF
                    </a>
                  </div>
                @endif
                <div class="ir"><span class="ik">Age phase</span><span class="iv"
                    id="ptPhase">{{ $childAge === null ? $notProvided : 'Phase ' . ($childAge <= 6 ? '1' : ($childAge <= 9 ? '2' : '3')) }}</span>
                </div>
                <div class="ir"><span class="ik">Diet type</span><span class="iv"
                    id="ptDiet">{{ $assessment?->diet_type ? ucfirst($assessment->diet_type) : $notProvided }}</span></div>
                <div class="ir"><span class="ik">Appetite</span><span class="iv"
                    id="ptPicky">{{ $assessment?->picky_level ?: $notProvided }}</span></div>
                <div class="ir"><span class="ik">Allergies</span><span class="iv"
                    id="ptAllergies">{{ $assessment?->allergies ? implode(', ', (array) $assessment->allergies) : 'None' }}</span>
                </div>
                <div class="ir"><span class="ik">Activity</span><span class="iv"
                    id="ptActivity">{{ $assessment?->activity_level ?: $notProvided }}</span></div>
                <div class="ir"><span class="ik">Region</span><span class="iv"
                    id="ptRegion">{{ $assessment?->region ?: $notProvided }}</span></div>
                <div class="ir"><span class="ik">Current season</span><span
                    class="iv">{{ $assessment?->current_season ?: $notProvided }}</span></div>
                <div class="ir"><span class="ik">Plan</span><span class="iv gr"
                    id="ptPlan">{{ $assessment?->model_level ? ucfirst($assessment->model_level) . " \u{2713}" : $notProvided }}</span>
                </div>
                <div class="ir"><span class="ik">Parental Consent</span><span class="iv"
                    id="ptConsent">{{ !empty($parentalConsent) ? 'v' . $parentalConsent->consent_version . ' · ' . ($parentalConsent->consented_at?->format('d M Y') ?? 'Recorded') : 'Recorded on submit' }}</span>
                </div>
              </div>
            </div>
            <div style="display:flex;flex-direction:column;gap:14px;" id="cpNutrientGaps">
              <div class="gap-card">
                <div class="gap-head">
                  <div class="cp-panel-head-title">
                    <span class="cp-panel-icon is-rose" aria-hidden="true">
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 12h-4l-3 9L9 3l-3 9H2" />
                      </svg>
                    </span>
                    <span>Detected Nutrient Gaps</span>
                  </div>
                  @if($gapTotal > 0)
                    <span class="cp-panel-chip is-met">{{ $gapMet }}/{{ $gapTotal }} met</span>
                  @endif
                </div>
                <div class="cp-gap-list">
                  @forelse($nutrientGaps as $gap)
                    <div class="gap-row">
                      <span class="gn">{{ $gap['label'] }}</span>
                      <span class="gb {{ $gap['class'] }}">{{ $gap['badge'] }}@if($gap['class'] === 'met')
                      &#10003;@endif</span>
                    </div>
                  @empty
                    <div class="gap-row is-empty"><span class="gn">Your nutrient gaps will appear here once your diet chart
                        has been reviewed and approved.</span></div>
                  @endforelse
                </div>
              </div>

              @php
                $flags = $assessment?->clinicalFlags()->orderedByPriority()->get() ?? collect([]);
              @endphp
              @if($flags->count() > 0)
                <div class="gap-card">
                  <div class="gap-head">
                    <div class="cp-panel-head-title">
                      <span class="cp-panel-icon is-amber" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                          stroke-linecap="round" stroke-linejoin="round">
                          <path
                            d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
                          <line x1="12" y1="9" x2="12" y2="13" />
                          <line x1="12" y1="17" x2="12.01" y2="17" />
                        </svg>
                      </span>
                      <span>Health Flags Noticed</span>
                    </div>
                    <span class="cp-panel-chip">{{ $flags->count() }}</span>
                  </div>
                  <div class="cp-gap-list">
                    @foreach($flags as $flag)
                      <div class="gap-row">
                        <span class="gn">{{ $flag->flag_name }}</span>
                        <span
                          class="gb {{ $flag->priority === 'high' ? 'crit' : ($flag->priority === 'medium' ? 'gap' : ($flag->priority === 'low' ? 'part' : 'met')) }}">
                          @if($flag->priority === 'high')
                            Critical
                          @elseif($flag->priority === 'medium')
                            Gap
                          @elseif($flag->priority === 'low')
                            Partial
                          @else
                            Met &#10003;
                          @endif
                        </span>
                      </div>
                    @endforeach
                  </div>
                </div>
              @endif

              <div class="gap-card" id="cpPrivacyPortability">
                <div class="gap-head">
                  <div class="cp-panel-head-title">
                    <span class="cp-panel-icon is-sage" aria-hidden="true">
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                      </svg>
                    </span>
                    <span>Consent, Export &amp; Privacy</span>
                  </div>
                  @if(!empty($parentalConsent))
                    <span class="cp-panel-chip is-met">v{{ $parentalConsent->consent_version }}</span>
                  @endif
                </div>
                <div style="padding: 12px 16px 16px; display:flex; flex-direction:column; gap:10px; font-size:0.86rem; color:#4b5563;">
                  <div>
                    <strong>Parental Consent:</strong>
                    @if(!empty($parentalConsent))
                      Granted v{{ $parentalConsent->consent_version }} on {{ $parentalConsent->consented_at?->format('d M Y, h:i A') }}
                    @else
                      Verified upon questionnaire / subscription submission
                    @endif
                  </div>
                  <div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:4px;">
                    <a href="{{ route('child-profile.export', $child->id) }}" class="cp-outline-btn" style="font-size:0.82rem;">
                      Download Health Data (ZIP/JSON)
                    </a>
                    <button type="button" class="cp-outline-btn" onclick="openChildDeleteModal()" style="font-size:0.82rem; border-color:#fca5a5; color:#b91c1c;">
                      Request Data Deletion
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      @endif

    </main>
  </div>

  <div class="toast" id="toast"></div>

  @if($child)
    <div class="cp-edit-modal" id="cpEditModal" role="dialog" aria-modal="true" aria-labelledby="cpEditModalTitle" hidden>
      <div class="cp-edit-modal-backdrop" onclick="closeChildEditModal()"></div>
      <div class="cp-edit-modal-dialog">
        <div class="cp-edit-modal-head">
          <h2 id="cpEditModalTitle">Edit {{ $child->name }}'s Profile</h2>
          <button type="button" class="cp-edit-modal-close" onclick="closeChildEditModal()"
            aria-label="Close">&times;</button>
        </div>

        <form method="POST" action="{{ route('child-profile.update', $child->id) }}" class="cp-edit-modal-form">
          @csrf
          @method('PATCH')

          <div class="cp-edit-field">
            <label for="cpEditName">Child Name</label>
            <input id="cpEditName" name="name" type="text" value="{{ old('name', $child->name) }}" required maxlength="120">
            @error('name')<span class="cp-edit-err">{{ $message }}</span>@enderror
          </div>

          <div class="cp-edit-grid">
            <div class="cp-edit-field">
              <label for="cpEditSex">Gender</label>
              <select id="cpEditSex" name="sex" required>
                <option value="boy" @selected(old('sex', $child->sex) === 'boy')>Boy</option>
                <option value="girl" @selected(old('sex', $child->sex) === 'girl')>Girl</option>
              </select>
              @error('sex')<span class="cp-edit-err">{{ $message }}</span>@enderror
            </div>

            <div class="cp-edit-field">
              <label for="cpEditDob">Date of Birth</label>
              <input id="cpEditDob" name="dob" type="date" max="{{ now()->toDateString() }}"
                value="{{ old('dob', $child->dob ? \Carbon\Carbon::parse($child->dob)->toDateString() : '') }}" required>
              @error('dob')<span class="cp-edit-err">{{ $message }}</span>@enderror
            </div>
          </div>

          @if($assessment)
            <div class="cp-edit-grid">
              <div class="cp-edit-field">
                <label for="cpEditWeight">Weight (kg)</label>
                <input id="cpEditWeight" name="current_weight_kg" type="number" step="0.1" min="3" max="200"
                  value="{{ old('current_weight_kg', $assessment->current_weight_kg) }}">
                @error('current_weight_kg')<span class="cp-edit-err">{{ $message }}</span>@enderror
              </div>

              <div class="cp-edit-field">
                <label for="cpEditHeight">Height (cm)</label>
                <input id="cpEditHeight" name="current_height_cm" type="number" step="0.1" min="40" max="230"
                  value="{{ old('current_height_cm', $assessment->current_height_cm) }}">
                @error('current_height_cm')<span class="cp-edit-err">{{ $message }}</span>@enderror
              </div>
            </div>
          @endif

          <div class="cp-edit-modal-actions">
            <button type="button" class="cp-outline-btn" onclick="closeChildEditModal()">Cancel</button>
            <button type="submit" class="cp-primary-cta">Save Changes</button>
          </div>
        </form>
      </div>
    </div>

    <div class="cp-edit-modal" id="cpDeleteDataModal" role="dialog" aria-modal="true" aria-labelledby="cpDeleteDataModalTitle" hidden>
      <div class="cp-edit-modal-backdrop" onclick="closeChildDeleteModal()"></div>
      <div class="cp-edit-modal-dialog">
        <div class="cp-edit-modal-head">
          <h2 id="cpDeleteDataModalTitle">Delete {{ $child->name }}'s Health Data</h2>
          <button type="button" class="cp-edit-modal-close" onclick="closeChildDeleteModal()" aria-label="Close">&times;</button>
        </div>

        <form method="POST" action="{{ route('child-profile.delete', $child->id) }}" class="cp-edit-modal-form">
          @csrf
          <p style="font-size:0.88rem;color:#4b5563;margin:0 0 12px;">
            This will withdraw parental consent and permanently erase {{ $child->name }}'s child profile, health assessments, questionnaire responses, generated diet charts, and uploaded lab/blood report files. Any active recurring diet subscription will be cancelled, while statutory GST invoice records remain safely retained without child health details.
          </p>

          <div class="cp-edit-field">
            <label for="cpDeleteReason">Reason (optional)</label>
            <textarea id="cpDeleteReason" name="reason" rows="2" maxlength="500" placeholder="Why are you requesting deletion?">{{ old('reason') }}</textarea>
          </div>

          <div class="cp-edit-field" style="margin-top:8px;">
            <label style="display:flex;align-items:flex-start;gap:8px;cursor:pointer;font-size:0.86rem;">
              <input type="checkbox" name="confirm_deletion" value="1" required style="margin-top:3px;width:16px;height:16px;">
              <span>I confirm that I am the parent or legal guardian and want to permanently delete all health data for {{ $child->name }}.</span>
            </label>
            @error('confirm_deletion')<span class="cp-edit-err">{{ $message }}</span>@enderror
          </div>

          <div class="cp-edit-modal-actions">
            <button type="button" class="cp-outline-btn" onclick="closeChildDeleteModal()">Cancel</button>
            <button type="submit" class="cp-primary-cta" style="background:#dc2626;border-color:#dc2626;">Permanently Delete Data</button>
          </div>
        </form>
      </div>
    </div>
  @endif

  @push('scripts')
    <script src="{{ asset('js/child-profile.js') }}?v={{ filemtime(public_path('js/child-profile.js')) }}"></script>
    <script>
      function updateRoutineProgress() {
        const card = document.querySelector('[data-routine-total]');
        if (!card) return;
        const boxes = card.querySelectorAll('.cp-routine-checkbox');
        const total = boxes.length;
        if (!total) return;
        const checked = Array.from(boxes).filter(b => b.checked).length;
        const countEl = document.getElementById('cpRoutineCount');
        const fillEl = document.getElementById('cpRoutineFill');
        if (countEl) countEl.textContent = checked + ' of ' + total + ' completed';
        if (fillEl) fillEl.style.width = Math.round((checked / total) * 100) + '%';
      }

      function openChildEditModal() {
        const modal = document.getElementById('cpEditModal');
        if (!modal) return;
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
      }

      function closeChildEditModal() {
        const modal = document.getElementById('cpEditModal');
        if (!modal) return;
        modal.hidden = true;
        document.body.style.overflow = '';
      }

      function openChildDeleteModal() {
        const modal = document.getElementById('cpDeleteDataModal');
        if (!modal) return;
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
      }

      function closeChildDeleteModal() {
        const modal = document.getElementById('cpDeleteDataModal');
        if (!modal) return;
        modal.hidden = true;
        document.body.style.overflow = '';
      }

      document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
          closeChildEditModal();
          closeChildDeleteModal();
          if (typeof closeChildAddModal === 'function') closeChildAddModal();
        }
      });

      @if($errors->has('confirm_deletion'))
        openChildDeleteModal();
      @elseif($errors->any())
        openChildEditModal();
      @endif

      @if(session('success'))
        if (typeof showToast === 'function') {
          showToast(@json(session('success')));
        }
      @endif
    </script>
  @endpush
@endsection