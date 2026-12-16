@php
$isBroadcastHero = (bool) ($onlyFirstBanner ?? false);
@endphp
<section class="hero {{ $isBroadcastHero ? 'broadcast-hero' : '' }}">
        <!-- Slide 1 -->
        <div class="slide slide-1 active" data-slide="0">
            <!-- <img src="{{ asset('img/img1.jpeg') }}" alt=""> -->
            <div class="blob b1"></div>
            <div class="blob b2"></div>
            <div class="slide-text">
                @if ($isBroadcastHero)
                    <div class="slide-badge badge-pk broadcast-hero-badge">
                        <span class="broadcast-hero-badge-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor"
                                stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z" />
                                <path d="M19 10v2a7 7 0 0 1-14 0v-2" />
                                <line x1="12" y1="19" x2="12" y2="22" />
                            </svg>
                        </span>
                        <span>THE NUTRI BUDDY PODCAST</span>
                    </div>
                    <h1 class="htitle">Expert Conversations <br>for Happier, <span class="pops">Healthier Kids</span></h1>
                    <p class="slide-desc">Real, practical and science-backed discussions on child nutrition, immunity,
                        growth, brain development and everyday parenting.</p>
                    <div class="hero-btns">
                        <a href="#nbEpisodeHeading" class="hbtn hbtn-main">Watch Latest Episode →</a>
                        <a href="#nbLibraryHeading" class="hbtn hbtn-ghost">Explore All Episodes →</a>
                    </div>
                @else
                    <div class="slide-badge badge-pk">AYURVEDA MEETS MODERN BRAIN NUTRITION
</div>
                    <h1 class="htitle">Big Dreams Begin <br>With <span class="pop">Healthy Mind</span></h1>
                    <p class="slide-desc">With Brahmi, Ashwagandha, Flaxseed oil, Vitamin D3 and essential nutrients, these
                        delicious gummies help support focus, memory and healthy brain development.</p>
                    <div class="hero-btns">
                        <a href="{{ route('product.show', 'dha-brahmi-brain-gummies') }}" class="hbtn hbtn-main">Shop Brain Gummies →</a>
                        <a href="{{ route('product.show', 'dha-brahmi-brain-gummies') }}#transform-section" class="hbtn hbtn-ghost">
   Explore Benefits →
</a>
                        
                    </div>
                    <div class="hero-trust">
                        <div class="htrust"><img src="{{ asset('img/act1.png') }}" alt=""> Supports Focus</div>
                        <div class="htrust"><img src="{{ asset('img/act2.png') }}" alt="">No Refined Sugar</div>
                        <div class="htrust"> <img src="{{ asset('img/act3.png') }}" alt="">Brain Development</div>
                        <div class="htrust"><img src="{{ asset('img/act4.png') }}" alt="">Fruits and Vegetable Extract</div>
                    </div>
                @endif
            </div>
            <div class="slide-visual">
                <div class="gummy-showcase">
                    <!-- <div class="bb bb1">Boosts Energy</div> -->
                    <div class="benefit-card bb1">

                        <!-- Left Icon Circle -->
                        <div class="icon-circle">
                            <img src="{{ asset('img/b-2.png') }}" alt="">
                        </div>

                        <!-- Right Text Card -->
                        <div class="text-card">
                            <div class="label">Sharper <br>Focus</div>
                        </div>

                    </div>
                    <div class="benefit-card bb2">

                        <!-- Left Icon Circle -->
                        <div class="icon-circle">
                            <img src="{{ asset('img/b-3.png') }}" alt="">
                        </div>

                        <!-- Right Text Card -->
                        <div class="text-card">
                            <div class="label"> Better <br>Memory</div>
                        </div>

                    </div>
                    <div class="benefit-card bb3">

                        <!-- Left Icon Circle -->
                        <div class="icon-circle">
                            <img src="{{ asset('img/brahmi.png') }}" alt="">
                        </div>

                        <!-- Right Text Card -->
                        <div class="text-card">
                            <div class="label">  Brahmi<br>Powered
</div>
                        </div>

                    </div>
                    <div class="benefit-card bb4">

                        <!-- Left Icon Circle -->
                        <div class="icon-circle">
                            <img src="{{ asset('img/b-1.png') }}" alt="">
                        </div>

                        <!-- Right Text Card -->
                        <div class="text-card">
                            <div class="label"> Calm <br>Learning</div>
                        </div>

                    </div>
                    <div class="benefit-card bb5">

                        <!-- Left Icon Circle -->
                        <div class="icon-circle">
                            <img src="{{ asset('img/b-6.png') }}" alt="">
                        </div>

                        <!-- Right Text Card -->
                        <div class="text-card">
                            <div class="label"> Healthy <br>Brain Growth
</div>
                        </div>

                    </div>

                    <!-- <span class="fg fg1"></span><span class="fg fg2">🧠</span><span class="fg fg3">⭐</span><span
                                                                                                                                                                        class="fg fg4">🍊</span><span class="fg fg5">✨</span><span class="fg fg6">💊</span> -->
                    @if ($isBroadcastHero)
                        <div class="broadcast-hero-visual">
                            <img src="{{ asset('img/podcast.png') }}"
                                alt="The Nutri Buddy Podcast — Expert Conversations">
                        </div>
                    @else
                        <div class="jar-wrap">

                            <div class="jar-body1 for-sat">
                                <img src="{{ asset('img/02.png') }}" alt="">
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @unless($onlyFirstBanner ?? false)
                    <!-- Slide 2 -->
                    <div class="slide slide-2" data-slide="1">
                        <div class="blob b1" style="background:rgb(82, 162, 82)"></div>
                        <div class="blob b2" style="background:var(--mn)"></div>
                        <div class="slide-text">
                            <div class="slide-badge badge-sk">Original Kadha, Reinvented!</div>

                            <h1 class="htitle">Grandma Kadha <br><span class="blue">Made Delicious</span> For Kids</h1>
                            <!-- <h1 class="htitle">Unlock Your Child's<br><span class="blue">Brainpower</span><br>With Every Chew!</h1> -->
                            <p class="slide-desc">Made with 11 Ayurvedic herbs like tulsi, mulethi, long pepper, etc. NutriBuddy Tasty
                                Kadha turns traditional age old granny’s kadha formula into a refreshing Ginger Lemon effervescent drink
                                that kids actually enjoy.</p>
                            <div class="hero-btns">
                                <a href="{{ route('product.show', 'tasty-kadha') }}"class="hbtn hbtn-sky">Shop Tasty Kadha →</a>
                               <a href="{{ route('product.show', 'tasty-kadha') }}#section-wrap"
   class="hbtn hbtn-ghost">
    Learn More →
</a>
                            </div>
                            <div class="hero-trust">
                                <div class="htrust"><img src="{{ asset('img/b-5.png') }}" alt=""> Contains Long Pepper</div>
                                <div class="htrust"><img src="{{ asset('img/btn-3.png') }}" alt=""> Effervescent Formula</div>
                                <div class="htrust"><img src="{{ asset('img/bread1.png') }}" alt=""> Ginger Lemon Flavour</div>
                                <div class="htrust"><img src="{{ asset('img/sec-2.png') }}" alt=""> For Kids 5+</div>
                            </div>
                        </div>
                        <div class="slide-visual">
                            <div class="gummy-showcase">
                                <div class="benefit-card bb1">

                                    <!-- Left Icon Circle -->
                                    <div class="icon-circle">
                                        <img src="{{ asset('img/c4.png') }}" alt="">
                                    </div>

                                    <!-- Right Text Card -->
                                    <div class="text-card">
                                        <div class="label">Kids<br>  Love It
            </div>
                                    </div>

                                </div>
                                <div class="benefit-card bb2">

                                    <!-- Left Icon Circle -->
                                    <div class="icon-circle">
                                        <img src="{{ asset('img/bb2.png') }}" alt="">
                                    </div>

                                    <!-- Right Text Card -->
                                    <div class="text-card">
                                        <div class="label">  Cold<br>  Season Care
            </div>
                                    </div>

                                </div>
                                <div class="benefit-card bb3">

                                    <!-- Left Icon Circle -->
                                    <div class="icon-circle">
                                        <img src="{{ asset('img/im.png') }}" alt="">
                                    </div>

                                    <!-- Right Text Card -->
                                    <div class="text-card">
                                        <div class="label">  Immune <br>Support</div>
                                    </div>

                                </div>
                                <div class="benefit-card bb4">

                                    <!-- Left Icon Circle -->
                                    <div class="icon-circle">
                                        <img src="{{ asset('img/lemon.png') }}" alt="">
                                    </div>

                                    <!-- Right Text Card -->
                                    <div class="text-card">
                                        <div class="label"> Ginger <br>Lemon Taste
            </div>
                                    </div>

                                </div>
                                <div class="benefit-card bb5">

                                    <!-- Left Icon Circle -->
                                    <div class="icon-circle">
                                        <img src="{{ asset('img/btn-3.png') }}" alt="">
                                    </div>

                                    <!-- Right Text Card -->
                                    <div class="text-card">
                                        <div class="label"> Ayurvedic<br>Herbs</div>
                                    </div>

                                </div>

                                <div class="jar-wrap">

                                    <div class="jar-body1">
                                        <img src="{{ asset('img/kadda.png') }}" alt="">


                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>


                    <!-- Slide 3 -->
                    <div class="slide slide-3" data-slide="2">
                        <div class="blob b1" style="background:var(--ye)"></div>
                        <div class="blob b2" style="background:var(--or)"></div>
                        <div class="slide-text">
                            <div class="slide-badge badge-ye">DAILY WELLNESS, </div>
                            <h1 class="htitle">Daily Multivitamin And<br><span class="green">Immunity For
                                    Stronger, </span>Healthier Kids</h1>
                            <p class="slide-desc">Packed with 12+ essential vitamins & minerals plus Turmeric, Amla and Ginger to
                                support your child’s healthy growth and immune system.</p>
                            <div class="hero-btns">
                                <a href="{{ route('product.show', 'multivitamins-immunity-gummies') }}" class="hbtn hbtn-or">Shop Immunity Gummies →</a>
                    <a href="{{ route('product.show', 'multivitamins-immunity-gummies') }}#section-wrap" class="hbtn hbtn-ghost">
                        Discover More →
                    </a>
                            </div>
                            <div class="hero-trust">
                                <div class="htrust"><img src="{{ asset('img/vegan.png') }}" alt=""> Supports Immunity</div>
                                <div class="htrust"><img src="{{ asset('img/b-2.png') }}" alt=""> 12+ Essential Nutrients</div>
                                <div class="htrust"><img src="{{ asset('img/new-btn-4.png') }}" alt=""> No Refined Sugar</div>
                                <div class="htrust"><img src="{{ asset('img/new-btn-2.png') }}" alt=""> Mango Flavour</div>
                            </div>
                        </div>
                        <div class="slide-visual">
                            <div class="gummy-showcase">
                                <div class="benefit-card bb1">

                                    <!-- Left Icon Circle -->
                                    <div class="icon-circle">
                                        <img src="{{ asset('img/every.png') }}" alt="">
                                    </div>

                                    <!-- Right Text Card -->
                                    <div class="text-card">
                                        <div class="label">Daily <br> Immunity</div>
                                    </div>

                                </div>
                                <div class="benefit-card bb2">

                                    <!-- Left Icon Circle -->
                                    <div class="icon-circle">
                                        <img src="{{ asset('img/bread3.png') }}" alt="">
                                    </div>

                                    <!-- Right Text Card -->
                                    <div class="text-card">
                                        <div class="label"> 12+ Essential <br> Vitamins</div>
                                    </div>

                                </div>
                                <div class="benefit-card bb3">

                                    <!-- Left Icon Circle -->
                                    <div class="icon-circle">
                                        <img src="{{ asset('img/hh1.png') }}" alt="">
                                    </div>

                                    <!-- Right Text Card -->
                                    <div class="text-card">
                                        <div class="label">Healthy <br> Growth</div>
                                    </div>

                                </div>
                                <div class="benefit-card bb4">

                                    <!-- Left Icon Circle -->
                                    <div class="icon-circle">
                                        <img src="{{ asset('img/about-boy.png') }}" alt="">
                                    </div>

                                    <!-- Right Text Card -->
                                    <div class="text-card">
                                        <div class="label">  Everyday <br> Energy</div>
                                    </div>

                                </div>
                                <div class="benefit-card bb5">

                                    <!-- Left Icon Circle -->
                                    <div class="icon-circle">
                                        <img src="{{ asset('img/manggo.png') }}" alt="">
                                    </div>

                                    <!-- Right Text Card -->
                                    <div class="text-card">
                                        <div class="label"> Tasty Mango<br>Flavour</div>
                                    </div>

                                </div>

                                <div class="jar-wrap">

                                    <div class="jar-body1">
                                        <img src="{{ asset('img/01.png') }}" alt="">


                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Slide 4 -->
                    <div class="slide slide-4" data-slide="3">
                        <div class="blob b1" style="background:var(--pk)"></div>
                        <div class="blob b2" style="background:var(--pu)"></div>
                        <div class="slide-text">
                            <div class="slide-badge badge-pk">NUTRITION , TAILORED FOR YOUR CHILD</div>
                            <h1 class="htitle">
                                Every Child Is Different. So Is
                                <span class="pops">Their Nutrition.</span>
                            </h1>
                            <p class="slide-desc">Start your child's wellness journey with an expert-designed nutrition plan tailored to
                                their unique growth, lifestyle, and nutritional needs.</p>
                            <div class="hero-btns">
                                <a href="diet-chart" class="hbtn hbtn-main">Get My Nutrition Plan &rarr;</a>
                                <a href="#products" class="hbtn hbtn-ghost">Shop Nutri Buddy &rarr;</a>
                            </div>
                            <div class="hero-trust">
                                <div class="htrust"><img src="{{ asset('img/act1.png') }}" alt=""> Balanced Nutrition</div>
                                <div class="htrust"><img src="{{ asset('img/act2.png') }}" alt=""> Growth Tracking</div>
                                <div class="htrust"><img src="{{ asset('img/act3.png') }}" alt=""> Daily Wellness Routine</div>
                                <div class="htrust"><img src="{{ asset('img/act4.png') }}" alt=""> Expert Nutritionist</div>
                            </div>
                        </div>
                        <div class="slide-visual">
                            <div class="gummy-showcase fourth-showcase">
                                <div class="benefit-card bb1">
                                    <div class="icon-circle"><img src="{{ asset('img/23.png') }}" alt=""></div>
                                    <div class="text-card">
                                        <div class="label">Personalized <br>Nutrition</div>
                                    </div>
                                </div>
                                <div class="benefit-card bb2">
                                    <div class="icon-circle"><img src="{{ asset('img/bread2.png') }}" alt=""></div>
                                    <div class="text-card">
                                        <div class="label">Custom <br>Diet Plan
            </div>
                                    </div>
                                </div>
                                <div class="benefit-card bb3">
                                    <div class="icon-circle"><img src="{{ asset('img/bb1.png') }}" alt=""></div>
                                    <div class="text-card">
                                        <div class="label">Growth <br> Tracking</div>
                                    </div>
                                </div>
                                <div class="benefit-card bb4">
                                    <div class="icon-circle"><img src="{{ asset('img/first-addcart.png') }}" alt=""></div>
                                    <div class="text-card">
                                        <div class="label">Expert <br>Guided</div>
                                    </div>
                                </div>
                                <div class="benefit-card bb5">
                                    <div class="icon-circle"><img src="{{ asset('img/btn-1.png') }}" alt=""></div>
                                    <div class="text-card">
                                        <div class="label">Balanced <br>Meals</div>
                                    </div>
                                </div>
                                <div class="jar-wrap fourth-jar-wrap">
                                    <div class="jar-body1 fourth-jar-body">
                                        <img src="{{ asset('img/04.png') }}"
                                            alt="NutriBuddy products with a personalised kids diet plan" loading="lazy"
                                            decoding="async">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
        @endunless

        @unless($onlyFirstBanner ?? false)
        <button class="sarrow sp" id="prevBtn">‹</button>
        <button class="sarrow sn" id="nextBtn">›</button>
        <div class="slide-dots">
            <button class="dot active" data-dot="0"></button>
            <button class="dot" data-dot="1"></button>
            <button class="dot" data-dot="2"></button>
            <button class="dot" data-dot="3"></button>
        </div>
        <div class="slide-counter"><span id="curSlide">1</span>/4</div>
        @endunless

        <!-- Trust Features Bar -->
        @if ($isBroadcastHero)
            <div class="hero-trust-bar broadcast-hero-trust-bar">
                <div class="trust-feature">
                    <div class="trust-icon broadcast-trust-icon--pink" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor"
                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                            <path d="M12 8v6M9 11h6" />
                        </svg>
                    </div>
                    <div class="trust-content">
                        <h4>Immunity</h4>
                    </div>
                </div>
                <div class="trust-feature">
                    <div class="trust-icon broadcast-trust-icon--purple" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor"
                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9.5 2A2.5 2.5 0 0 1 12 4.5v15a2.5 2.5 0 0 1-4.96.44 2.5 2.5 0 0 1-2.96-3.08 3 3 0 0 1-.34-5.58 2.5 2.5 0 0 1 1.32-4.24 2.5 2.5 0 0 1 4.44-5.04Z" />
                            <path d="M14.5 2A2.5 2.5 0 0 0 12 4.5v15a2.5 2.5 0 0 0 4.96.44 2.5 2.5 0 0 0 2.96-3.08 3 3 0 0 0 .34-5.58 2.5 2.5 0 0 0-1.32-4.24 2.5 2.5 0 0 0-4.44-5.04Z" />
                        </svg>
                    </div>
                    <div class="trust-content">
                        <h4>Brain &amp; Learning</h4>
                    </div>
                </div>
                <div class="trust-feature">
                    <div class="trust-icon broadcast-trust-icon--green" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor"
                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 12h16a8 8 0 0 1-16 0z" />
                            <path d="M8 12 6.5 7.5M12 12V6M16 12l1.5-4.5" />
                        </svg>
                    </div>
                    <div class="trust-content">
                        <h4>Nutrition &amp; Food Habits</h4>
                    </div>
                </div>
                <div class="trust-feature">
                    <div class="trust-icon broadcast-trust-icon--gold" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor"
                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 20v-4M10 20v-8M16 20v-12M20 4l-6 6-4-2-6 5" />
                        </svg>
                    </div>
                    <div class="trust-content">
                        <h4>Growth &amp; Development</h4>
                    </div>
                </div>
                <div class="trust-feature">
                    <div class="trust-icon broadcast-trust-icon--pink" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor"
                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z" />
                        </svg>
                    </div>
                    <div class="trust-content">
                        <h4>Parenting &amp; Behaviour</h4>
                    </div>
                </div>
                <div class="trust-feature">
                    <div class="trust-icon broadcast-trust-icon--purple" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor"
                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M2 17h20v2H2zM4 17v-5a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v5" />
                            <path d="M15 5h3l-3 3h3" />
                        </svg>
                    </div>
                    <div class="trust-content">
                        <h4>Sleep &amp; Daily Routine</h4>
                    </div>
                </div>
            </div>
        @else
            <div class="hero-trust-bar">
                <div class="trust-feature">
                    <div class="trust-icon">
                        <img src="{{ asset('img/act2.png') }}" alt="">
                    </div>
                    <div class="trust-content">
                        <h4>Ayurveda + Science</h4>
                        <p>Ancient wisdom meets modern nutrition</p>
                    </div>
                </div>
                <div class="trust-feature">
                    <div class="trust-icon">
                        <img src="{{ asset('img/bread1.png') }}" alt="">
                    </div>
                    <div class="trust-content">
                        <h4>Safe & Clean</h4>
                        <p>No added sugar, no artificial colours or flavours</p>
                    </div>
                </div>
                <div class="trust-feature">
                    <div class="trust-icon">
                        <img src="{{ asset('img/bread2.png') }}" alt="">
                    </div>
                    <div class="trust-content">
                        <h4>Loved by Kids</h4>
                        <p>Yummy taste kids love, parents trust</p>
                    </div>
                </div>
                <div class="trust-feature">
                    <div class="trust-icon">
                        <img src="{{ asset('img/bread3.png') }}" alt="">
                    </div>
                    <div class="trust-content">
                        <h4>Made with Care</h4>
                        <p>Trusted ingredients for your little ones</p>
                    </div>
                </div>
            </div>
        @endif
    </section>
