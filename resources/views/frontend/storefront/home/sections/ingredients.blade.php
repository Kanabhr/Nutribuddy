@push('styles')
    <style>
        .home-ing-slider-btn {
            display: none;
        }

        @media (max-width: 640px) {
            .home-ing-tabs-wrapper {
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0 3% 28px;
                gap: 8px;
                position: relative;
            }

            .home-ing-slider-btn {
                background: rgba(255, 255, 255, 0.1);
                border: 1px solid rgba(255, 255, 255, 0.2);
                color: #fff;
                width: 34px;
                height: 34px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                cursor: pointer;
                flex-shrink: 0;
                z-index: 10;
                transition: opacity 0.2s, background-color 0.2s;
            }

            .home-ing-slider-btn:disabled {
                opacity: 0.35;
                cursor: default;
            }

            .home-ing-tabs-wrapper .ing-tabs {
                position: relative;
                margin: 0 !important;
                flex: 1;
                min-width: 0;
                display: flex !important;
                flex-wrap: nowrap !important;
                justify-content: flex-start !important;
                overflow-x: auto !important;
                overflow-y: hidden !important;
                gap: 8px !important;
                padding: 6px 0;
                scroll-behavior: smooth;
                scrollbar-width: none;
                -webkit-overflow-scrolling: touch;
            }

            .home-ing-tabs-wrapper .ing-tabs::-webkit-scrollbar {
                display: none;
            }

            .home-ing-tabs-wrapper .itab {
                flex-shrink: 0 !important;
                white-space: nowrap;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 9px 14px !important;
                font-size: 0.78rem !important;
            }
        }
    </style>
@endpush

<section class="ing-section" id="ingredients">
    <div class="stars-bg" id="starsBg"></div>

    <div class="ing-header reveal">
        <span class="sec-eye">Ingredient Transparency</span>
        <h2 class="sec-title">Journey of Every <span class="acc">Ingredient</span></h2>
        <p class="sec-sub" style="color:rgba(255,255,255,.5);margin:0 auto">Every ingredient has a purpose. Explore the natural goodness, thoughtful choices, and care behind everything we create for your child.</p>
    </div>

    <div class="home-ing-tabs-wrapper reveal">
        <button type="button" class="home-ing-slider-btn" data-home-ing-nav="prev" aria-label="Previous ingredient">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round">
                <path d="M15 18l-6-6 6-6" />
            </svg>
        </button>
        <div class="ing-tabs">
            <button class="itab active" data-ing="0"><img src="img/Algal.png" alt="">
                Algal DHA</button>
            <button class="itab" data-ing="1"> <img src="img/bb.png" alt="">Brahmi</button>
            <button class="itab" data-ing="2"> <img src="img/haldi.webp" alt=""> Turmeric</button>
            <button class="itab" data-ing="3"> <img src="img/Amla.webp" alt=""> Amla</button>
            <button class="itab" data-ing="4"> <img src="img/Shankhapushpi.png" alt=""> Shankhapushpi</button>
            <button class="itab" data-ing="5"> <img src="img/vitamin.webp" alt=""> Vitamins</button>
            <button class="itab" data-ing="6"> <img src="img/minerals.webp" alt=""> Minerals</button>
            <button class="itab" data-ing="7"> <img src="img/mulethi.png" alt=""
                    style="height:16px;border-radius:50%;object-fit:cover"> Mulethi</button>
            <button class="itab" data-ing="8"> <img src="img/veggi.png" alt=""
                    style="height:16px;border-radius:50%;object-fit:cover"> Vegetable Extract</button>
        </div>
        <button type="button" class="home-ing-slider-btn" data-home-ing-nav="next" aria-label="Next ingredient">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 18l6-6-6-6" />
            </svg>
        </button>
    </div>

    <div class="ing-panels">

        <!-- Algal DHA -->
        <div class="ing-panel active" id="ing-panel-0">
            <div class="for-large-img" style="display:flex;justify-content:center ">
                <div class="ing-planet"
                    style="background:radial-gradient(circle at 35% 35%,#3A3108,#241B06);--pglow:rgba(255,214,0,.35)">
                    <img class="image-big" src="img/Algal.png" alt="Algal DHA">
                    <div class="orbit-i" style="--orr:8s">⭐</div>
                    <div class="orbit-i" style="--orr:8s">⭐</div>
                    <div class="orbit-i" style="--orr:13s;font-size:1.1rem">⭐</div>
                    <div class="orbit-i" style="--orr:18s;font-size:.9rem">⭐</div>
                </div>
            </div>
            <div class="ing-text">
                <div class="ing-num">01</div>
                <div class="ing-pill"
                    style="background:rgba(255,214,0,.12);color:var(--ye);border:1px solid rgba(255,214,0,.2)">
                    Omega-3 Nutrient</div>
                <h3 class="ing-name">Algal DHA</h3>
                <p class="ing-sci">Docosahexaenoic acid (DHA) · algae-derived omega-3</p>
                <p class="ing-story">Algal DHA is an omega-3 fatty acid sourced from microalgae. DHA is a
                    structural component of the brain and retina, making it an important nutrient in a balanced
                    diet. We include algae-derived DHA alongside the other nutrients in our formula.</p>
                <div class="ing-powers">
                    <div class="ptag">Algae-Sourced</div>
                    <div class="ptag">Omega-3 DHA</div>
                    <div class="ptag">Brain &amp; Eye Nutrient</div>
                    <div class="ptag">Plant-Based Source</div>
                    <div class="ptag">Balanced Nutrition</div>
                </div>
            </div>
        </div>

        <!-- Brahmi -->
        <div class="ing-panel" id="ing-panel-1">
            <div class="for-large-img" style="display:flex;justify-content:center">
                <div class="ing-planet"
                    style="background:radial-gradient(circle at 35% 35%,#0A1A3A,#0A0A2A);--pglow:rgba(0,191,255,.35)">
                    <img class="image-big" src="img/bb.png" alt="Brahmi">
                    <div class="orbit-i" style="--orr:6s">⭐</div>
                    <div class="orbit-i" style="--orr:7s">⭐</div>
                    <div class="orbit-i" style="--orr:11s;font-size:1rem">⭐</div>
                </div>
            </div>
            <div class="ing-text">
                <div class="ing-num">02</div>
                <div class="ing-pill"
                    style="background:rgba(0,191,255,.12);color:var(--sk);border:1px solid rgba(0,191,255,.2)">Brain
                    Tonic</div>
                <h3 class="ing-name">Brahmi</h3>
                <p class="ing-sci">Bacopa monnieri, Standardised Bacosides </p>
                <p class="ing-story">Growing along riverbanks across India, Brahmi was the herb ancient scholars used
                    before studying sacred texts. Its active Bacosides literally rebuild neural pathways — making your
                    child's brain sharper, one gummy at a time.
                </p>
                <div class="ing-powers">
                    <div class="ptag"> Laser Focus</div>
                    <div class="ptag">Memory Boost</div>
                    <div class="ptag">Problem Solving</div>
                    <div class="ptag">Calm Alertness</div>
                    <div class="ptag">Better Grades</div>
                </div>
            </div>
        </div>

        <!-- Turmeric -->
        <div class="ing-panel" id="ing-panel-2">
            <div class="for-large-img" style="display:flex;justify-content:center">
                <div class="ing-planet"
                    style="background:radial-gradient(circle at 35% 35%,#3A2A00,#2A1800);--pglow:rgba(255,214,0,.4)">
                    <img class="image-big" src="img/haldi.webp" alt="Turmeric">
                    <div class="orbit-i" style="--orr:7s">⭐</div>
                    <div class="orbit-i" style="--orr:9s">⭐</div>
                    <div class="orbit-i" style="--orr:14s;font-size:.9rem">⭐</div>
                </div>
            </div>
            <div class="ing-text">
                <div class="ing-num">03</div>
                <div class="ing-pill"
                    style="background:rgba(255,214,0,.1);color:var(--ye);border:1px solid rgba(255,214,0,.2)">Golden
                    Healer
                </div>
                <h3 class="ing-name">Turmeric Curcumin</h3>
                <p class="ing-sci">Curcuma longa, 95% Curcuminoids </p>
                <p class="ing-story">India's golden spice - used in every kitchen and every healing ritual for 5,000
                    years. Curcumin's anti-inflammatory magic protects your child's developing cells, soothes tummies,
                    and builds a fortress of immunity around them.We use the most potent 95% Curcuminoid form so your
                    child gets the full benefit of this golden gift from nature. </p>
                <div class="ing-powers">
                    <div class="ptag">Natural Anti-Inflammatory for Kids</div>
                    <div class="ptag">Antioxidant Shield, Gut Health Support</div>
                    <div class="ptag">Joint and Bone development</div>
                    <div class="ptag">Cell Protection for Growing Kids</div>

                </div>
            </div>
        </div>

        <!-- Amla -->
        <div class="ing-panel" id="ing-panel-3">
            <div class="for-large-img" style="display:flex;justify-content:center">
                <div class="ing-planet"
                    style="background:radial-gradient(circle at 35% 35%,#1A3A1A,#0A2A0A);--pglow:rgba(0,214,143,.3)">
                    <img class="image-big" src="img/Amla.webp" alt="Amla">
                    <div class="orbit-i" style="--orr:8.5s">⭐</div>
                    <div class="orbit-i" style="--orr:15s;font-size:.9rem">⭐</div>
                    <div class="orbit-i" style="--orr:18s">⭐</div>
                </div>
            </div>
            <div class="ing-text">
                <div class="ing-num">04</div>
                <div class="ing-pill"
                    style="background:rgba(0,214,143,.12);color:var(--mn);border:1px solid rgba(0,214,143,.2)">
                    Superfruit</div>
                <h3 class="ing-name">Amla</h3>
                <p class="ing-sci">Phyllanthus emblica · Indian Gooseberry</p>
                <p class="ing-story">The holy fruit of Ayurveda — revered as the "mother" of all medicines. One tiny
                    Amla
                    holds 20× the Vitamin C of an orange. Our grandmothers were right all along, and now science has
                    proven it
                    beyond any doubt.</p>
                <div class="ing-powers">
                    <div class="ptag">20× Vitamin C</div>
                    <div class="ptag">Iron Absorption</div>
                    <div class="ptag">Gut Healing</div>
                    <div class="ptag">Skin Health</div>
                    <div class="ptag">Super Immunity</div>
                </div>
            </div>
        </div>

        <!-- Shankhapushpi -->
        <div class="ing-panel" id="ing-panel-4">
            <div class="for-large-img" style="display:flex;justify-content:center">
                <div class="ing-planet"
                    style="background:radial-gradient(circle at 35% 35%,#18331A,#071A0D);--pglow:rgba(0,214,143,.3)">
                    <img class="image-big" src="img/Shankhapushpi.png" alt="Shankhapushpi">
                    <div class="orbit-i" style="--orr:7.5s">⭐</div>
                    <div class="orbit-i" style="--orr:10s;font-size:.9rem">⭐</div>
                    <div class="orbit-i" style="--orr:18s">⭐</div>
                </div>
            </div>
            <div class="ing-text">
                <div class="ing-num">05</div>
                <div class="ing-pill"
                    style="background:rgba(0,214,143,.12);color:var(--mn);border:1px solid rgba(0,214,143,.2)">
                    Ayurvedic Botanical</div>
                <h3 class="ing-name">Shankhapushpi</h3>
                <p class="ing-sci">Traditional Ayurvedic herb · botanical ingredient</p>
                <p class="ing-story">Shankhapushpi is a traditional Ayurvedic herb with a long history of use in
                    herbal wellness preparations. It is often paired with botanicals such as Brahmi, and is included
                    in our formula as one of its selected plant ingredients.
                </p>
                <div class="ing-powers">
                    <div class="ptag">Traditional Ayurvedic Herb</div>
                    <div class="ptag">Herbal Preparation</div>
                    <div class="ptag">Paired with Brahmi</div>
                    <div class="ptag">Plant-Based Botanical</div>

                </div>
            </div>
        </div>

        <!-- vitamins -->
        <div class="ing-panel " id="ing-panel-5">
            <div class="for-large-img" style="display:flex;justify-content:center">
                <div class="ing-planet"
                    style="background:radial-gradient(circle at 35% 35%,#2A4A2A,#0D2A0D);--pglow:rgba(0,214,143,.35)">
                    <img class="image-big" src="img/vitamin.webp" alt="Vitamins">
                    <div class="orbit-i" style="--orr:8s">⭐</div>
                    <div class="orbit-i" style="--orr:8s">⭐</div>
                    <div class="orbit-i" style="--orr:13s;font-size:1.1rem">⭐</div>
                    <div class="orbit-i" style="--orr:18s;font-size:.9rem">⭐</div>
                </div>
            </div>
            <div class="ing-text">
                <div class="ing-num">06</div>
                <div class="ing-pill"
                    style="background:rgba(0,214,143,.12);color:var(--mn);border:1px solid rgba(0,214,143,.2)">
                    COMPLETE NUTRITION</div>
                <h3 class="ing-name">Vitamins</h3>
                <p class="ing-sci">Vitamin A, B-Complex, C, D3 & E — Complete Daily Nutrition</p>
                <p class="ing-story"> Your child's body is growing every single day — and it needs the right vitamins to
                    keep up. No single vitamin does it all — that's why children need a complete, balanced mix. Vitamin
                    D3 builds strong bones, Vitamin C fights off seasonal illness, the B-Complex vitamins power focus
                    and energy, and Vitamin A keeps eyesight sharp — all working together behind the scenes, so your
                    child can run, learn, and play without missing a beat.</p>
                <div class="ing-powers">
                    <div class="ptag"> Immunity Boost</div>
                    <div class="ptag"> Bone Strength</div>
                    <div class="ptag"> Energy & Focus</div>
                    <div class="ptag">Cell Protection</div>

                </div>
            </div>
        </div>


        <!-- Brahmi -->
        <div class="ing-panel" id="ing-panel-6">
            <div class="for-large-img" style="display:flex;justify-content:center">
                <div class="ing-planet"
                    style="background:radial-gradient(circle at 35% 35%,#0A1A3A,#0A0A2A);--pglow:rgba(0,191,255,.35)">
                    <img class="image-big" src="img/minerals.webp"" alt=" Minerals">
                    <div class="orbit-i" style="--orr:6s">⭐</div>
                    <div class="orbit-i" style="--orr:7s">⭐</div>
                    <div class="orbit-i" style="--orr:11s;font-size:1rem">⭐</div>
                </div>
            </div>
            <div class="ing-text">
                <div class="ing-num">07</div>
                <div class="ing-pill"
                    style="background:rgba(0,191,255,.12);color:var(--sk);border:1px solid rgba(0,191,255,.2)">ESSENTIAL
                    MINERALS
                </div>
                <h3 class="ing-name">Minerals</h3>
                <p class="ing-sci">Zinc · Magnesium · Iodine · Selenium — Vital Trace Minerals</p>
                <p class="ing-story"> Growth doesn't happen by chance — it happens through the right minerals, every
                    single day. From Zinc that fuels immunity, to Magnesium that supports calm and restful sleep, to
                    Iodine and Selenium that protect your child's developing body from within, these trace minerals
                    quietly power some of the most important processes in childhood.
                </p>
                <div class="ing-powers">
                    <div class="ptag">Immune Defense</div>
                    <div class="ptag"> Better Sleep</div>
                    <div class="ptag">Thyroid Health Cell Protection</div>
                    <div class="ptag">Stronger Growth
                    </div>

                </div>
            </div>
        </div>

        <!-- Mulethi -->
        <div class="ing-panel" id="ing-panel-7">
            <div class="for-large-img" style="display:flex;justify-content:center">
                <div class="ing-planet"
                    style="background:radial-gradient(circle at 35% 35%,#3A2A00,#2A1800);--pglow:rgba(255,214,0,.4)">
                    <img class="image-big" src="img/mulethi.png" alt="Mulethi"
                        style="width:100%;height:100%;border-radius:50%;object-fit:cover">
                    <div class="orbit-i" style="--orr:7s">⭐</div>
                    <div class="orbit-i" style="--orr:9s">⭐</div>
                    <div class="orbit-i" style="--orr:14s;font-size:.9rem">⭐</div>
                </div>
            </div>
            <div class="ing-text">
                <div class="ing-num">08</div>
                <div class="ing-pill"
                    style="background:rgba(255,214,0,.1);color:var(--ye);border:1px solid rgba(255,214,0,.2)">
                    Throat Soother</div>
                <h3 class="ing-name">Mulethi</h3>
                <p class="ing-sci">Glycyrrhiza glabra · Licorice Root</p>
                <p class="ing-story">Mulethi has been used for generations to soothe sore throats, calm digestion,
                    and support seasonal respiratory wellness. Its gentle, naturally sweet botanical profile makes it
                    easy for kids to enjoy while helping protect growing bodies.</p>
                <div class="ing-powers">
                    <div class="ptag">Soothes Throat</div>
                    <div class="ptag">Respiratory Care</div>
                    <div class="ptag">Digestive Comfort</div>
                    <div class="ptag">Antioxidant Support</div>
                </div>
            </div>
        </div>

        <!-- Vegetable Extract -->
        <div class="ing-panel" id="ing-panel-8">
            <div class="for-large-img" style="display:flex;justify-content:center">
                <div class="ing-planet"
                    style="background:radial-gradient(circle at 35% 35%,#1A3A1A,#0A2A0A);--pglow:rgba(0,214,143,.35)">
                    <img class="image-big" src="img/veggi.png" alt="Vegetable Extract"
                        style="width:100%;height:100%;border-radius:50%;object-fit:cover">
                    <div class="orbit-i" style="--orr:8s">⭐</div>
                    <div class="orbit-i" style="--orr:11s;font-size:1rem">⭐</div>
                    <div class="orbit-i" style="--orr:16s;font-size:.9rem">⭐</div>
                </div>
            </div>
            <div class="ing-text">
                <div class="ing-num">09</div>
                <div class="ing-pill"
                    style="background:rgba(0,214,143,.12);color:var(--mn);border:1px solid rgba(0,214,143,.2)">
                    Plant Phytonutrients</div>
                <h3 class="ing-name">Vegetable Extract</h3>
                <p class="ing-sci">Carrot · Spinach · Beetroot — Real Vegetable Blend</p>
                <p class="ing-story">Carefully extracted from nutrient-dense vegetables like carrot, spinach, and
                    beetroot, our vegetable extract brings natural phytonutrients, antioxidants, and everyday plant
                    goodness to support growing children without any artificial colours.</p>
                <div class="ing-powers">
                    <div class="ptag">Real Veggie Goodness</div>
                    <div class="ptag">Natural Phytonutrients</div>
                    <div class="ptag">Daily Immunity</div>
                    <div class="ptag">No Artificial Colours</div>
                </div>
            </div>
        </div>

    </div><!-- /ing-panels -->
</section>

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var section = document.getElementById('ingredients');
            if (!section) return;

            var tabsWrap = section.querySelector('.ing-tabs');
            var panelsWrap = section.querySelector('.ing-panels');
            var tabs = Array.from(section.querySelectorAll('.ing-tabs .itab'));
            var prevBtn = section.querySelector('[data-home-ing-nav="prev"]');
            var nextBtn = section.querySelector('[data-home-ing-nav="next"]');
            if (!tabsWrap || !tabs.length) return;

            var programmaticUntil = 0;
            var scrollTimer = null;

            function getActiveIndex() {
                var idx = tabs.findIndex(function (t) { return t.classList.contains('active'); });
                return idx >= 0 ? idx : 0;
            }

            function updateNavState(index) {
                if (prevBtn) prevBtn.disabled = index <= 0;
                if (nextBtn) nextBtn.disabled = index >= tabs.length - 1;
            }

            function scrollTabIntoView(tab) {
                if (!window.matchMedia('(max-width: 640px)').matches) return;
                programmaticUntil = Date.now() + 550;
                var targetLeft = tab.offsetLeft - (tabsWrap.clientWidth - tab.offsetWidth) / 2;
                tabsWrap.scrollTo({ left: Math.max(0, targetLeft), behavior: 'smooth' });
            }

            function selectIndex(index, shouldScrollTab) {
                var clamped = Math.max(0, Math.min(tabs.length - 1, index));
                var targetTab = tabs[clamped];
                if (!targetTab) return;

                clearTimeout(scrollTimer);
                if (!targetTab.classList.contains('active')) {
                    targetTab.click();
                } else if (shouldScrollTab) {
                    scrollTabIntoView(targetTab);
                }
                updateNavState(clamped);
            }

            tabs.forEach(function (tab, idx) {
                tab.addEventListener('click', function () {
                    clearTimeout(scrollTimer);
                    scrollTabIntoView(tab);
                    updateNavState(idx);
                });
            });

            if (prevBtn) {
                prevBtn.addEventListener('click', function () {
                    selectIndex(getActiveIndex() - 1, true);
                });
            }

            if (nextBtn) {
                nextBtn.addEventListener('click', function () {
                    selectIndex(getActiveIndex() + 1, true);
                });
            }

            tabsWrap.addEventListener('scroll', function () {
                if (!window.matchMedia('(max-width: 640px)').matches) return;
                if (Date.now() < programmaticUntil) return;

                clearTimeout(scrollTimer);
                scrollTimer = setTimeout(function () {
                    var maxScroll = tabsWrap.scrollWidth - tabsWrap.clientWidth;
                    if (maxScroll <= 0) return;

                    var chosenIdx = 0;
                    if (tabsWrap.scrollLeft <= 6) {
                        chosenIdx = 0;
                    } else if (tabsWrap.scrollLeft >= maxScroll - 6) {
                        chosenIdx = tabs.length - 1;
                    } else {
                        var centerX = tabsWrap.getBoundingClientRect().left + tabsWrap.clientWidth / 2;
                        var bestDist = Infinity;
                        tabs.forEach(function (tab, idx) {
                            var rect = tab.getBoundingClientRect();
                            var dist = Math.abs((rect.left + rect.width / 2) - centerX);
                            if (dist < bestDist) {
                                bestDist = dist;
                                chosenIdx = idx;
                            }
                        });
                    }

                    if (chosenIdx !== getActiveIndex()) {
                        selectIndex(chosenIdx, false);
                    }
                }, 120);
            }, { passive: true });

            if (panelsWrap) {
                var touchStartX = 0;
                var touchStartY = 0;
                panelsWrap.addEventListener('touchstart', function (e) {
                    if (e.touches.length !== 1) return;
                    touchStartX = e.touches[0].clientX;
                    touchStartY = e.touches[0].clientY;
                }, { passive: true });

                panelsWrap.addEventListener('touchend', function (e) {
                    if (!window.matchMedia('(max-width: 640px)').matches || !e.changedTouches.length) return;
                    var dx = e.changedTouches[0].clientX - touchStartX;
                    var dy = e.changedTouches[0].clientY - touchStartY;
                    if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.2) {
                        selectIndex(getActiveIndex() + (dx < 0 ? 1 : -1), true);
                    }
                }, { passive: true });
            }

            tabsWrap.scrollLeft = 0;
            updateNavState(getActiveIndex());
        });
    </script>
@endpush