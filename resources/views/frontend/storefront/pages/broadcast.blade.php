@extends('layouts.main')
@section('title', 'Podcast - NutriBuddy')

@push('styles')
    <link rel="stylesheet"
        href="{{ asset('assets/css/broadcast.css') }}?v={{ filemtime(public_path('assets/css/broadcast.css')) }}">
    <style>
        .broadcast-hero .benefit-card {
            display: none;
        }

        .broadcast-hero .gummy-showcase {
            display: flex;
            align-items: center;
            justify-content: center;
        }
    </style>
@endpush

@push('scripts')
    <script defer
        src="{{ asset('assets/js/pages/broadcast.js') }}?v={{ filemtime(public_path('assets/js/pages/broadcast.js')) }}"></script>
@endpush

@section('content')
    @include('frontend.storefront.home.sections.hero', ['onlyFirstBanner' => true])

    @if ($latestPodcastEpisode)
    <section class="nb-episode-section" aria-labelledby="nbEpisodeHeading">
        <div class="nb-episode-container">
            <header class="nb-episode-header">
                <div class="nb-episode-eyebrow">
                    <span class="nb-episode-eyebrow-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="11" height="11" fill="currentColor">
                            <path d="M8 5.14v14l11-7-11-7z" />
                        </svg>
                    </span>
                    <span>FEATURED CONVERSATION</span>
                </div>
                <h2 id="nbEpisodeHeading" class="nb-episode-heading">
                    Latest <span class="nb-episode-heading-accent">Episode</span>
                </h2>
                <p class="nb-episode-sub">A must-watch conversation for every parent!</p>
            </header>

            @php($episode = $latestPodcastEpisode)
            <article class="nb-episode-card">
                @if ($episode->embed_url)
                    <div class="nb-episode-media">
                        <div class="nb-episode-video-wrap">
                            @if ($episode->youtube_id)
                                <a href="{{ $episode->youtube_url }}" target="_blank" rel="noopener noreferrer"
                                    class="nb-episode-mobile-link"
                                    aria-label="Watch {{ $episode->title ?: 'this podcast episode' }} on YouTube">
                                    <img src="https://img.youtube.com/vi/{{ $episode->youtube_id }}/hqdefault.jpg"
                                        alt="{{ $episode->title ?: 'Podcast episode' }}" loading="lazy">
                                    <span class="nb-episode-mobile-play" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor">
                                            <path d="M8 5.14v14l11-7-11-7z" />
                                        </svg>
                                    </span>
                                </a>
                            @endif
                            <iframe src="{{ $episode->embed_url }}" @if ($episode->title) title="{{ $episode->title }}" @endif
                                loading="lazy" referrerpolicy="strict-origin-when-cross-origin"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                allowfullscreen></iframe>
                        </div>
                    </div>
                @endif

                <div class="nb-episode-content">
                    @if ($episode->tag_list)
                        <div class="nb-episode-tags">
                            @foreach ($episode->tag_list as $tagIndex => $tag)
                                <span class="nb-episode-tag {{ $tagIndex % 2 === 0 ? 'nb-episode-tag--purple' : 'nb-episode-tag--pink' }}">{{ $tag }}</span>
                            @endforeach
                        </div>
                    @endif

                    @if ($episode->title)
                        <h3 class="nb-episode-title">{{ $episode->title }}</h3>
                    @endif

                    @if ($episode->description)
                        <p class="nb-episode-desc">{{ $episode->description }}</p>
                    @endif

                    @if ($episode->expert_name || $episode->expert_designation || $episode->expert_image_url || $episode->host_name)
                        <div class="nb-episode-meta">
                            @if ($episode->expert_name || $episode->expert_designation || $episode->expert_image_url)
                                <div class="nb-episode-person">
                                    @if ($episode->expert_image_url)
                                        <div class="nb-episode-avatar">
                                            <img src="{{ $episode->expert_image_url }}" @if ($episode->expert_name) alt="{{ $episode->expert_name }}" @endif loading="lazy">
                                        </div>
                                    @endif
                                    @if ($episode->expert_name || $episode->expert_designation)
                                        <div class="nb-episode-person-info">
                                            @if ($episode->expert_name)<strong>{{ $episode->expert_name }}</strong>@endif
                                            @if ($episode->expert_designation)<span>{{ $episode->expert_designation }}</span>@endif
                                        </div>
                                    @endif
                                </div>
                            @endif

                            @if ($episode->host_name)
                                <div class="nb-episode-person">
                                    <div class="nb-episode-host-icon" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z" />
                                            <path d="M19 10v2a7 7 0 0 1-14 0v-2" />
                                            <line x1="12" y1="19" x2="12" y2="22" />
                                        </svg>
                                    </div>
                                    <div class="nb-episode-person-info">
                                        <span class="nb-episode-host-label">{{ $episode->host_label ?: 'Hosted by' }}</span>
                                        <strong>{{ $episode->host_name }}</strong>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </article>

            @if ($episode->youtube_id)
                <div class="nb-episode-actions">
                    <a href="{{ $episode->youtube_url }}" target="_blank" rel="noopener noreferrer" class="nb-episode-cta">
                        <span class="nb-episode-cta-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="12" height="12" fill="currentColor">
                                <path d="M8 5.14v14l11-7-11-7z" />
                            </svg>
                        </span>
                        <span>Watch Full Episode</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            @endif
        </div>
    </section>
    @endif

    <section class="nb-topics-section" aria-labelledby="nbTopicsHeading">
        <div class="nb-topics-container">
            <header class="nb-topics-header">
                <div class="nb-topics-eyebrow">
                    <span class="nb-topics-eyebrow-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor"
                            stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z" />
                            <path d="M19 10v2a7 7 0 0 1-14 0v-2" />
                            <line x1="12" y1="19" x2="12" y2="22" />
                        </svg>
                    </span>
                    <span>PODCAST TOPICS</span>
                </div>
                <h2 id="nbTopicsHeading" class="nb-topics-heading">
                    Topics We <span class="nb-topics-heading-accent">Cover</span>
                </h2>
                <p class="nb-topics-sub">Expert conversations on the real questions parents ask every day.</p>
            </header>

            <div class="nb-topics-grid">
                <div class="nb-topic-item">
                    <div class="nb-topic-icon nb-topic-icon--immunity" aria-hidden="true">
                        <svg viewBox="0 0 64 64" width="52" height="52">
                            <defs>
                                <linearGradient id="nbTopicShieldGrad" x1="0" y1="0" x2="1" y2="1">
                                    <stop offset="0%" stop-color="#ff6aa4" />
                                    <stop offset="100%" stop-color="#e3226f" />
                                </linearGradient>
                            </defs>
                            <path d="M32 8L13 15.5V30c0 12.6 8.2 21.8 19 25.5C42.8 51.8 51 42.6 51 30V15.5L32 8z"
                                fill="url(#nbTopicShieldGrad)" />
                            <path d="M32 11.5L16.5 17.8V30c0 10.6 6.7 18.4 15.5 21.6V11.5z"
                                fill="#ffffff" fill-opacity="0.16" />
                            <path d="M35 23h-6v6h-6v6h6v6h6v-6h6v-6h-6v-6z" fill="#ffffff" />
                        </svg>
                    </div>
                    <span class="nb-topic-label">Immunity<br>&amp; Seasonal Care</span>
                </div>

                <div class="nb-topic-item">
                    <div class="nb-topic-icon nb-topic-icon--brain" aria-hidden="true">
                        <svg viewBox="0 0 64 64" width="52" height="52">
                            <defs>
                                <linearGradient id="nbTopicBrainGrad" x1="0" y1="0" x2="1" y2="1">
                                    <stop offset="0%" stop-color="#d49bff" />
                                    <stop offset="100%" stop-color="#8b42e5" />
                                </linearGradient>
                            </defs>
                            <path d="M31 15c-4.5-3.2-11.5-1.5-14 3.5-4.8.8-8 5.4-7 10.2-2.6 2.8-2.3 7.5.8 10-.5 4.7 3 8.8 7.7 9.1 2.2 3.8 7.5 4.8 11.2 2.2h2.6c3.7 2.6 9 1.6 11.2-2.2 4.7-.3 8.2-4.4 7.7-9.1 3.1-2.5 3.4-7.2.8-10 1-4.8-2.2-9.4-7-10.2-2.5-5-9.5-6.7-14-3.5z"
                                fill="url(#nbTopicBrainGrad)" />
                            <path d="M32 15v35" stroke="#6622b8" stroke-width="2.2" stroke-linecap="round" />
                            <path d="M21 25c2.2 1.2 3.2 3.2 2.5 5.4M19 37c2.4-.5 4.2.5 5.2 2.4M43 25c-2.2 1.2-3.2 3.2-2.5 5.4M45 37c-2.4-.5-4.2.5-5.2 2.4"
                                fill="none" stroke="#f7ebff" stroke-width="2.2" stroke-linecap="round" />
                        </svg>
                    </div>
                    <span class="nb-topic-label">Brain<br>&amp; Learning</span>
                </div>

                <div class="nb-topic-item">
                    <div class="nb-topic-icon nb-topic-icon--nutrition" aria-hidden="true">
                        <svg viewBox="0 0 64 64" width="54" height="54">
                            <defs>
                                <linearGradient id="nbTopicBowlGrad" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#ffd43b" />
                                    <stop offset="100%" stop-color="#f59f00" />
                                </linearGradient>
                            </defs>
                            <circle cx="22" cy="24" r="7" fill="#5cc94c" />
                            <circle cx="17" cy="27" r="5" fill="#46b336" />
                            <circle cx="28" cy="21" r="6" fill="#70d65c" />
                            <ellipse cx="42" cy="25" rx="8" ry="5" transform="rotate(-25 42 25)" fill="#ff8928" />
                            <circle cx="33" cy="26" r="5" fill="#ff4d8f" />
                            <path d="M12 31h40c0 12.2-8.9 21-20 21s-20-8.8-20-21z" fill="url(#nbTopicBowlGrad)" />
                            <ellipse cx="32" cy="31" rx="20" ry="3.2" fill="#ffe066" />
                        </svg>
                    </div>
                    <span class="nb-topic-label">Nutrition<br>&amp; Food Habits</span>
                </div>

                <div class="nb-topic-item">
                    <div class="nb-topic-icon nb-topic-icon--growth" aria-hidden="true">
                        <svg viewBox="0 0 64 64" width="52" height="52">
                            <rect x="12" y="38" width="8" height="14" rx="2.5" fill="#845ef7" />
                            <rect x="23" y="32" width="8" height="20" rx="2.5" fill="#20c997" />
                            <rect x="34" y="25" width="8" height="27" rx="2.5" fill="#fcc419" />
                            <rect x="45" y="19" width="8" height="33" rx="2.5" fill="#ff7a33" />
                            <path d="M14 31c12-1 22-7 32-17" fill="none" stroke="#ff3b7d" stroke-width="3.4"
                                stroke-linecap="round" />
                            <path d="M40 13l8 1-1 8" fill="none" stroke="#ff3b7d" stroke-width="3.4"
                                stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </div>
                    <span class="nb-topic-label">Growth<br>&amp; Development</span>
                </div>

                <div class="nb-topic-item">
                    <div class="nb-topic-icon nb-topic-icon--parenting" aria-hidden="true">
                        <svg viewBox="0 0 64 64" width="52" height="52">
                            <defs>
                                <linearGradient id="nbTopicHeartGrad" x1="0" y1="0" x2="1" y2="1">
                                    <stop offset="0%" stop-color="#ff74aa" />
                                    <stop offset="100%" stop-color="#f02875" />
                                </linearGradient>
                            </defs>
                            <path d="M32 52S11 38.8 11 23.8C11 16.7 16.5 11.5 23 11.5c3.9 0 7.4 2 9 5.1 1.6-3.1 5.1-5.1 9-5.1 6.5 0 12 5.2 12 12.3C53 38.8 32 52 32 52z"
                                fill="url(#nbTopicHeartGrad)" />
                            <ellipse cx="21" cy="21" rx="4.2" ry="2.2" transform="rotate(-35 21 21)"
                                fill="#ffffff" fill-opacity="0.32" />
                        </svg>
                    </div>
                    <span class="nb-topic-label">Parenting<br>&amp; Behaviour</span>
                </div>

                <div class="nb-topic-item">
                    <div class="nb-topic-icon nb-topic-icon--sleep" aria-hidden="true">
                        <svg viewBox="0 0 64 64" width="54" height="54">
                            <rect x="12" y="36" width="40" height="10" rx="3" fill="#9c59f5" />
                            <rect x="12" y="25" width="7" height="25" rx="3" fill="#7c3aed" />
                            <rect x="46" y="34" width="6" height="16" rx="2.5" fill="#7c3aed" />
                            <rect x="19" y="30" width="10" height="6" rx="3" fill="#e5d4ff" />
                            <path d="M29 33h18c2.2 0 4 1.8 4 4v3H29v-7z" fill="#b783ff" />
                            <text x="27" y="24" fill="#6b21c8" font-family="Nunito, sans-serif" font-size="11"
                                font-weight="900">Z</text>
                            <text x="35" y="18" fill="#7c3aed" font-family="Nunito, sans-serif" font-size="9"
                                font-weight="900">Z</text>
                            <path d="M48 11l1.5 3 3.3.5-2.4 2.3.6 3.2-3-1.6-3 1.6.6-3.2-2.4-2.3 3.3-.5z"
                                fill="#ffd43b" />
                        </svg>
                    </div>
                    <span class="nb-topic-label">Sleep, Screen Time<br>&amp; Daily Routine</span>
                </div>

                <div class="nb-topic-item">
                    <div class="nb-topic-icon nb-topic-icon--wellness" aria-hidden="true">
                        <svg viewBox="0 0 64 64" width="52" height="52">
                            <defs>
                                <linearGradient id="nbTopicLeafGrad" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#a3e635" />
                                    <stop offset="100%" stop-color="#4ea812" />
                                </linearGradient>
                            </defs>
                            <path d="M32 13c-6.5 8-8 19-3 31 5 0 10 0 11 0 5-12 3.5-23-8-31z" fill="url(#nbTopicLeafGrad)" />
                            <path d="M12 24c10.5.5 18 7.5 19.5 20-8.5.8-16.8-5.5-19.5-20z" fill="#82d41e" />
                            <path d="M52 24c-10.5.5-18 7.5-19.5 20 8.5.8 16.8-5.5 19.5-20z" fill="#65ba12" />
                            <path d="M32 20v24" stroke="#e9fcc8" stroke-width="2" stroke-linecap="round" />
                        </svg>
                    </div>
                    <span class="nb-topic-label">Overall Wellness<br>&amp; Holistic Care</span>
                </div>
            </div>

            <div class="nb-ask-card">
                <div class="nb-ask-top">
                    <div class="nb-ask-illustration" aria-hidden="true">
                        <svg viewBox="0 0 116 88" width="112" height="84">
                            <path d="M67 12l4-8M76 17l7-5M80 26l8 1" stroke="#FFD600" stroke-width="3.2"
                                stroke-linecap="round" />
                            <path d="M40 16c-17.7 0-32 11.6-32 26 0 7.7 4.1 14.7 10.8 19.4L14 73l14.2-6.1c3.7 1 7.7 1.6 11.8 1.6 17.7 0 32-11.6 32-26S57.7 16 40 16z"
                                fill="#FF4D8F" />
                            <text x="40" y="51" text-anchor="middle" fill="#FFFFFF" font-family="Fredoka, Nunito, sans-serif"
                                font-size="31" font-weight="700">?</text>
                            <path d="M77 40c-12.7 0-23 8.2-23 18.4 0 10.1 10.3 18.4 23 18.4 3.1 0 6.1-.5 8.8-1.4L97 80l-3.6-8.4c4.1-3.3 6.6-8 6.6-13.2C100 48.2 89.7 40 77 40z"
                                fill="#FFD600" />
                            <circle cx="69" cy="58.5" r="2.6" fill="#FFFFFF" />
                            <circle cx="77" cy="58.5" r="2.6" fill="#FFFFFF" />
                            <circle cx="85" cy="58.5" r="2.6" fill="#FFFFFF" />
                        </svg>
                    </div>
                    <div class="nb-ask-copy">
                        <h3 class="nb-ask-title">
                            If You Want Us to Discuss or Ask Any Question with an Expert,
                            <span class="nb-ask-highlight">Let Us Know!</span>
                        </h3>
                        <p class="nb-ask-sub">We'll try to cover it in our next podcast.</p>
                    </div>
                </div>

                <form class="nb-ask-form" method="POST" action="{{ route('broadcast.question.store') }}" data-nb-podcast-question-form data-recaptcha-action="podcast_question" data-recaptcha-ajax="1">
                    @csrf
                    <div class="nb-ask-field">
                        <span class="nb-ask-field-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                                stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21a8 8 0 0 0-16 0" />
                                <circle cx="12" cy="8" r="4" />
                            </svg>
                        </span>
                        <input type="text" name="parent_name" class="nb-ask-input"
                            placeholder="Your Name (Optional)" aria-label="Your Name (Optional)" maxlength="100">
                    </div>

                    <div class="nb-ask-field nb-ask-field--select">
                        <span class="nb-ask-field-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                                stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="9" />
                                <path d="M9 14c.8 1 2 1.5 3 1.5s2.2-.5 3-1.5" />
                                <path d="M9 10h.01M15 10h.01M12 3a3 3 0 0 1 2 3" />
                            </svg>
                        </span>
                        <select name="child_age" class="nb-ask-input nb-ask-select"
                            aria-label="Child's Age (Optional)">
                            <option value="">Child's Age (Optional)</option>
                            <option value="1-3 years">1-3 Years</option>
                            <option value="4-6 years">4-6 Years</option>
                            <option value="7-10 years">7-10 Years</option>
                            <option value="11+ years">11+ Years</option>
                        </select>
                        <span class="nb-ask-select-chevron" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor"
                                stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m6 9 6 6 6-6" />
                            </svg>
                        </span>
                    </div>

                    <div class="nb-ask-field nb-ask-field--question">
                        <span class="nb-ask-field-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                                stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
                                <path d="M8 10h.01M12 10h.01M16 10h.01" />
                            </svg>
                        </span>
                        <input type="text" name="question" class="nb-ask-input" required
                            placeholder="Your Question or Topic of Interest*"
                            aria-label="Your Question or Topic of Interest" maxlength="300">
                    </div>

                    <button type="submit" class="nb-ask-submit">
                        <span>Submit Question</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </form>

                <p class="nb-ask-feedback" data-nb-podcast-question-feedback role="status" aria-live="polite" @if (! session('podcast_question_success')) hidden @endif>{{ session('podcast_question_success') }}</p>
            </div>
        </div>
    </section>

    @if ($podcastEpisodes->isNotEmpty())
    <section class="nb-library-section" aria-labelledby="nbLibraryHeading">
        <div class="nb-library-container">
            <header class="nb-library-header">
                <div class="nb-library-eyebrow">
                    <span class="nb-library-eyebrow-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="11" height="11" fill="currentColor">
                            <path d="M8 5.14v14l11-7-11-7z" />
                        </svg>
                    </span>
                    <span>PODCAST LIBRARY</span>
                </div>
                <h2 id="nbLibraryHeading" class="nb-library-heading">
                    Conversations <span class="nb-library-heading-accent">Worth Your Time</span>
                </h2>
                <p class="nb-library-sub">
                    Expert insights, real questions and practical answers for everyday parenting.
                </p>
            </header>

            <div class="nb-library-grid" data-nb-library-grid>
                @foreach ($podcastEpisodes as $episode)
                    <article class="nb-library-card" data-nb-library-card
                        @if ($loop->index >= 3) hidden @endif
                        data-nb-episode-categories="all @foreach ($episode->tag_list as $tag) {{ \Illuminate\Support\Str::slug($tag) }} @endforeach">
                        @if ($episode->embed_url)
                            <div class="nb-library-video-wrap">
                                @if ($episode->youtube_id)
                                    <a href="{{ $episode->youtube_url }}" target="_blank" rel="noopener noreferrer"
                                        class="nb-library-mobile-link"
                                        aria-label="Watch {{ $episode->title ?: 'this podcast episode' }} on YouTube">
                                        <img src="https://img.youtube.com/vi/{{ $episode->youtube_id }}/hqdefault.jpg"
                                            alt="{{ $episode->title ?: 'Podcast episode' }}" loading="lazy">
                                        <span class="nb-library-mobile-play" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor">
                                                <path d="M8 5.14v14l11-7-11-7z" />
                                            </svg>
                                        </span>
                                    </a>
                                @endif
                                <iframe src="{{ $episode->embed_url }}" @if ($episode->title) title="{{ $episode->title }}" @endif
                                    loading="lazy" referrerpolicy="strict-origin-when-cross-origin"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                    allowfullscreen></iframe>
                            </div>
                        @endif
                        <div class="nb-library-card-body">
                            @if ($episode->tag_list)
                                <div class="nb-library-card-tags">
                                    @foreach ($episode->tag_list as $tag)
                                        <span class="nb-library-card-tag">{{ $tag }}</span>
                                    @endforeach
                                </div>
                            @endif
                            @if ($episode->title)
                                <h3 class="nb-library-card-title">{{ $episode->title }}</h3>
                            @endif
                            @if ($episode->expert_name || $episode->expert_designation || $episode->expert_image_url || $episode->host_name)
                                <div class="nb-library-card-meta">
                                    @if ($episode->expert_name || $episode->expert_designation || $episode->expert_image_url)
                                        <div class="nb-library-speaker">
                                            @if ($episode->expert_image_url)
                                                <div class="nb-library-avatar">
                                                    <img src="{{ $episode->expert_image_url }}" @if ($episode->expert_name) alt="{{ $episode->expert_name }}" @endif loading="lazy">
                                                </div>
                                            @endif
                                            @if ($episode->expert_name || $episode->expert_designation)
                                                <div class="nb-library-speaker-info">
                                                    @if ($episode->expert_name)<strong>{{ $episode->expert_name }}</strong>@endif
                                                    @if ($episode->expert_designation)<span>{{ $episode->expert_designation }}</span>@endif
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                    @if ($episode->host_name)
                                        <div class="nb-library-host">
                                            <span class="nb-library-host-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor"
                                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z" />
                                                    <path d="M19 10v2a7 7 0 0 1-14 0v-2" />
                                                    <line x1="12" y1="19" x2="12" y2="22" />
                                                </svg>
                                            </span>
                                            <div class="nb-library-host-info">
                                                <span>{{ $episode->host_label ?: 'Hosted by' }}</span>
                                                <strong>{{ $episode->host_name }}</strong>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            @if ($podcastEpisodes->count() > 1)
            <div class="nb-library-slider-controls" data-nb-library-slider-controls>
                <button type="button" class="nb-library-slider-btn" data-nb-library-prev aria-label="Previous podcast episode">&lsaquo;</button>
                <span class="nb-library-slider-status" data-nb-library-status>1 / {{ min(3, $podcastEpisodes->count()) }}</span>
                <button type="button" class="nb-library-slider-btn" data-nb-library-next aria-label="Next podcast episode">&rsaquo;</button>
            </div>
            @endif
            @if ($podcastEpisodes->count() > 3)
            <div class="nb-library-actions">
                <button type="button" class="nb-library-view-all" data-nb-library-view-all aria-expanded="false">
                    <span data-nb-library-view-all-label>View All Episodes</span>
                    <span aria-hidden="true" data-nb-library-view-all-arrow>&rsaquo;</span>
                </button>
            </div>
            @endif
        </div>
    </section>
    @endif

    @if ($podcastShorts->isNotEmpty())
    <section class="nb-shorts-section" aria-labelledby="nbShortsHeading">
        <div class="nb-shorts-container">
            <header class="nb-shorts-header">
                <div class="nb-shorts-eyebrow">
                    <span class="nb-shorts-eyebrow-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="11" height="11" fill="currentColor">
                            <path d="M8 5.14v14l11-7-11-7z" />
                        </svg>
                    </span>
                    <span>NUTRI BUDDY SHORTS</span>
                </div>
                <h2 id="nbShortsHeading" class="nb-shorts-heading">
                    Quick Answers to Everyday <span class="nb-shorts-heading-accent">Parenting Questions</span>
                </h2>
                <p class="nb-shorts-sub">
                    Bite-sized tips, real insights and simple solutions for your child's nutrition, health and habits.
                </p>
            </header>

            @if ($shortCategories->isNotEmpty())
                <div class="nb-shorts-filters" role="tablist" aria-label="Filter NutriBuddy shorts by topic">
                    <button type="button" class="nb-shorts-filter is-active" data-nb-shorts-filter="all"
                        role="tab" aria-selected="true">
                        <span>All Shorts</span>
                    </button>
                    @foreach ($shortCategories as $category)
                        <button type="button" class="nb-shorts-filter" data-nb-shorts-filter="{{ $category->slug }}"
                            role="tab" aria-selected="false">
                            <span class="nb-shorts-filter-icon" aria-hidden="true">
                                @switch($category->icon_key)
                                    @case('shield')
                                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor"
                                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                                            <path d="M12 8v6M9 11h6" />
                                        </svg>
                                        @break
                                    @case('brain')
                                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor"
                                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M9.5 2A2.5 2.5 0 0 1 12 4.5v15a2.5 2.5 0 0 1-4.96.44 2.5 2.5 0 0 1-2.96-3.08 3 3 0 0 1-.34-5.58 2.5 2.5 0 0 1 1.32-4.24 2.5 2.5 0 0 1 4.44-5.04Z" />
                                            <path d="M14.5 2A2.5 2.5 0 0 0 12 4.5v15a2.5 2.5 0 0 0 4.96.44 2.5 2.5 0 0 0 2.96-3.08 3 3 0 0 0 .34-5.58 2.5 2.5 0 0 0-1.32-4.24 2.5 2.5 0 0 0-4.44-5.04Z" />
                                        </svg>
                                        @break
                                    @case('bowl')
                                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor"
                                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M4 12h16a8 8 0 0 1-16 0z" />
                                            <path d="M8 12 6.5 7.5M12 12V6M16 12l1.5-4.5" />
                                        </svg>
                                        @break
                                    @case('heart')
                                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor"
                                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" />
                                        </svg>
                                        @break
                                    @case('sprout')
                                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor"
                                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M7 20h10" />
                                            <path d="M12 20v-9" />
                                            <path d="M12 11c0-4.4 3.6-7 8-7 0 4.4-2.6 8-7 8" />
                                            <path d="M12 11c0-4.4-3.6-7-8-7 0 4.4 2.6 8 7 8" />
                                        </svg>
                                        @break
                                    @case('sparkles')
                                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor"
                                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3z" />
                                            <path d="M5 17l.9 2.1L8 20l-2.1.9L5 23l-.9-2.1L2 20l2.1-.9L5 17z" />
                                        </svg>
                                        @break
                                    @default
                                        <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor"
                                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="12" r="9" />
                                            <polygon points="10 8 16 12 10 16 10 8" />
                                        </svg>
                                @endswitch
                            </span>
                            <span>{{ $category->name }}</span>
                        </button>
                    @endforeach
                </div>
            @endif

            <div class="nb-shorts-grid" data-nb-shorts-grid>
                @foreach ($podcastShorts as $short)
                    <article class="nb-short-card" data-nb-short-card
                        @if ($loop->index >= 4) hidden @endif
                        data-nb-short-categories="all @foreach ($short->categories as $category) {{ $category->slug }} @endforeach">
                        @if ($short->embed_url)
                            <div class="nb-short-video-wrap">
                                @if ($short->youtube_id)
                                    <a href="{{ $short->youtube_url }}" target="_blank" rel="noopener noreferrer"
                                        class="nb-short-mobile-link"
                                        aria-label="Watch {{ $short->title ?: 'this podcast short' }} on YouTube">
                                        <img src="https://img.youtube.com/vi/{{ $short->youtube_id }}/hqdefault.jpg"
                                            alt="{{ $short->title ?: 'Podcast short' }}" loading="lazy">
                                        <span class="nb-short-mobile-play" aria-hidden="true">
                                            <svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor">
                                                <path d="M8 5.14v14l11-7-11-7z" />
                                            </svg>
                                        </span>
                                    </a>
                                @endif
                                <iframe
                                    src="{{ $short->embed_url }}?rel=0"
                                    @if ($short->title) title="{{ $short->title }}" @endif
                                    loading="lazy"
                                    referrerpolicy="strict-origin-when-cross-origin"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                    allowfullscreen></iframe>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>

            <p class="nb-shorts-empty" data-nb-shorts-empty hidden>No shorts available in this category yet.</p>

            @if ($podcastShorts->count() > 1)
            <div class="nb-shorts-slider-controls" data-nb-shorts-slider-controls>
                <button type="button" class="nb-shorts-slider-btn" data-nb-shorts-prev aria-label="Previous short">&lsaquo;</button>
                <span class="nb-shorts-slider-status" data-nb-shorts-status>1 / {{ min(4, $podcastShorts->count()) }}</span>
                <button type="button" class="nb-shorts-slider-btn" data-nb-shorts-next aria-label="Next short">&rsaquo;</button>
            </div>
            @endif

            @if ($podcastShorts->count() > 4)
            <div class="nb-shorts-actions">
                <button type="button" class="nb-shorts-view-all" data-nb-shorts-view-all aria-expanded="false">
                    <span data-nb-shorts-view-all-label>View All Shorts</span>
                    <span aria-hidden="true" data-nb-shorts-view-all-arrow>&rsaquo;</span>
                </button>
            </div>
            @endif
        </div>
    </section>
    @endif

    @if ($expertThoughts->isNotEmpty())
    <section class="nb-experts-section" aria-labelledby="nbExpertsHeading">
        <div class="nb-experts-container">
            <header class="nb-experts-header">
                <div class="nb-experts-eyebrow">
                    <span class="nb-experts-eyebrow-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="11" height="11" fill="currentColor">
                            <path d="M8 5.14v14l11-7-11-7z" />
                        </svg>
                    </span>
                    <span>EXPERT THOUGHTS</span>
                </div>
                <h2 id="nbExpertsHeading" class="nb-experts-heading">
                    A Few Thoughtful Words <span class="nb-experts-heading-accent">From Our Experts</span>
                </h2>
                <p class="nb-experts-sub">
                    Real guidance, honest perspectives and everyday wisdom for parents.
                </p>
            </header>

            <div class="nb-experts-grid" data-nb-experts-grid>
                @foreach ($expertThoughts as $thought)
                    <article class="nb-expert-card" data-nb-expert-card>
                        <div class="nb-expert-avatar">
                            <img src="{{ $thought->image_url }}" alt="{{ $thought->name }}" loading="lazy">
                        </div>
                        <h3 class="nb-expert-name">{{ $thought->name }}</h3>
                        <span class="nb-expert-role">
                            <span class="nb-expert-role-icon" aria-hidden="true">
                                @switch($thought->role_icon_key)
                                    @case('apple')
                                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 20.94c1.5 0 2.75 1.06 4 1.06 3 0 6-8 6-12.22A4.91 4.91 0 0 0 17 5c-2.22 0-4 1.44-5 2-1-.56-2.78-2-5-2a4.9 4.9 0 0 0-5 4.78C2 14 5 22 8 22c1.25 0 2.5-1.06 4-1.06Z" />
                                            <path d="M10 2c1 .5 2 2 2 5" />
                                        </svg>
                                        @break
                                    @case('sprout')
                                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M7 20h10" />
                                            <path d="M12 20v-9" />
                                            <path d="M12 11c0-4.4 3.6-7 8-7 0 4.4-2.6 8-7 8" />
                                            <path d="M12 11c0-4.4-3.6-7-8-7 0 4.4 2.6 8 7 8" />
                                        </svg>
                                        @break
                                    @case('heart')
                                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" />
                                        </svg>
                                        @break
                                    @case('brain')
                                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M9.5 2A2.5 2.5 0 0 1 12 4.5v15a2.5 2.5 0 0 1-4.96.44 2.5 2.5 0 0 1-2.96-3.08 3 3 0 0 1-.34-5.58 2.5 2.5 0 0 1 1.32-4.24 2.5 2.5 0 0 1 4.44-5.04Z" />
                                            <path d="M14.5 2A2.5 2.5 0 0 0 12 4.5v15a2.5 2.5 0 0 0 4.96.44 2.5 2.5 0 0 0 2.96-3.08 3 3 0 0 0 .34-5.58 2.5 2.5 0 0 0-1.32-4.24 2.5 2.5 0 0 0-4.44-5.04Z" />
                                        </svg>
                                        @break
                                    @case('sparkles')
                                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3z" />
                                            <path d="M5 17l.9 2.1L8 20l-2.1.9L5 23l-.9-2.1L2 20l2.1-.9L5 17z" />
                                        </svg>
                                        @break
                                    @default
                                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor"
                                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                                            <path d="M12 8v6M9 11h6" />
                                        </svg>
                                @endswitch
                            </span>
                            <span>{{ $thought->role }}</span>
                        </span>
                        <blockquote class="nb-expert-quote">
                            "{{ trim((string) $thought->quote, " \t\n\r\0\x0B\"“”") }}"
                        </blockquote>
                    </article>
                @endforeach
            </div>
            @if ($expertThoughts->count() > 1)
            <div class="nb-experts-slider-controls" data-nb-experts-slider-controls>
                <button type="button" class="nb-experts-slider-btn" data-nb-experts-prev aria-label="Previous expert thoughts">&lsaquo;</button>
                <span class="nb-experts-slider-status" data-nb-experts-status>1 / {{ max(1, (int) ceil($expertThoughts->count() / 3)) }}</span>
                <button type="button" class="nb-experts-slider-btn" data-nb-experts-next aria-label="Next expert thoughts">&rsaquo;</button>
            </div>
            @endif
        </div>
    </section>
    @endif

    <section class="nb-guest-section" aria-labelledby="nbGuestHeading">
        <div class="nb-guest-container">
            <div class="nb-guest-copy">
                <h2 id="nbGuestHeading" class="nb-guest-heading">
                    Be a Guest on the<br>
                    <span class="nb-guest-heading-accent">Nutri Buddy Podcast</span>
                </h2>
                <p class="nb-guest-desc">
                    Are you a pediatrician, nutritionist, parent expert or someone with valuable insights for parents?
                    We'd love to have you on our show.
                </p>

                <div class="nb-guest-benefits">
                    <div class="nb-guest-benefit">
                        <span class="nb-guest-benefit-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor"
                                stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 2a3 3 0 0 0-3 3v6a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z" />
                                <path d="M19 10v1a7 7 0 0 1-14 0v-1" />
                                <line x1="12" y1="18" x2="12" y2="22" />
                                <line x1="9" y1="22" x2="15" y2="22" />
                                <path d="M5 6.5c-.8.8-.8 2.2 0 3M19 6.5c.8.8.8 2.2 0 3" />
                            </svg>
                        </span>
                        <span class="nb-guest-benefit-label">Share Your<br>Expertise</span>
                    </div>

                    <div class="nb-guest-benefit">
                        <span class="nb-guest-benefit-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor"
                                stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                                <circle cx="9" cy="7" r="4" />
                                <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                                <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                            </svg>
                        </span>
                        <span class="nb-guest-benefit-label">Reach<br>Mindful Parents</span>
                    </div>

                    <div class="nb-guest-benefit">
                        <span class="nb-guest-benefit-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="currentColor"
                                stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" />
                            </svg>
                        </span>
                        <span class="nb-guest-benefit-label">Create<br>a Real Impact</span>
                    </div>
                </div>
            </div>

            <div class="nb-guest-form-card">
                <form class="nb-guest-form" method="POST" action="{{ route('broadcast.guest.store') }}" data-nb-guest-form data-recaptcha-action="podcast_guest" data-recaptcha-ajax="1">
                    @csrf
                    <div class="nb-guest-form-grid">
                        <input type="text" name="guest_name" class="nb-guest-input" required
                            placeholder="Your Name *" aria-label="Your Name" maxlength="100">
                        <input type="text" name="expertise" class="nb-guest-input" required
                            placeholder="Your Expertise / Designation *"
                            aria-label="Your Expertise or Designation" maxlength="120">
                        <input type="email" name="email" class="nb-guest-input" required
                            placeholder="Email ID *" aria-label="Email ID" maxlength="150">
                        <input type="tel" name="phone" class="nb-guest-input" required
                            placeholder="Contact Number *" aria-label="Contact Number" maxlength="20">
                    </div>

                    <textarea name="topic" rows="4" class="nb-guest-textarea" required
                        placeholder="Tell us about the topic you'd like to discuss *"
                        aria-label="Tell us about the topic you'd like to discuss" maxlength="1000"></textarea>

                    <div class="nb-guest-submit-wrap">
                        <button type="submit" class="nb-guest-submit">
                            <span>Apply to Be a Guest</span>
                            <span aria-hidden="true">&rarr;</span>
                        </button>
                    </div>

                    <p class="nb-guest-feedback" data-nb-guest-feedback role="status" aria-live="polite" @if (! session('podcast_guest_success')) hidden @endif>{{ session('podcast_guest_success') }}</p>
                </form>
            </div>
        </div>
    </section>
@endsection
