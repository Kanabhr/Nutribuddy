@php
    $nbBrand = \App\Support\StorefrontSettings::resolve();
    $nbPushedMeta = trim($__env->yieldPushContent('meta'));
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', $nbBrand['siteName'])</title>
    @if(!str_contains($nbPushedMeta, 'name="description"'))
        <meta name="description" content="@yield('meta_description', $nbBrand['metaDescription'])">
    @endif
    @if(!str_contains($nbPushedMeta, 'name="keywords"') && ($__env->hasSection('meta_keywords') || $nbBrand['metaKeywords'] !== ''))
        <meta name="keywords" content="@yield('meta_keywords', $nbBrand['metaKeywords'])">
    @endif
    {!! $nbPushedMeta !!}

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Fredoka:wght@400;500;600;700&family=Fredoka+One&family=Nunito:wght@400;600;700;800;900&display=swap"
        rel="stylesheet">
    <link rel="stylesheet"
        href="{{ asset('assets/css/frontendstyle.css') }}?v={{ filemtime(public_path('assets/css/frontendstyle.css')) }}">
    <link rel="stylesheet"
        href="{{ asset('assets/css/frontendresponsive.css') }}?v={{ filemtime(public_path('assets/css/frontendresponsive.css')) }}">
    @stack('styles')
    @include('partials.custom-head-code')
</head>

<body>
    <!-- ══ GLOBAL TOAST SYSTEM ══ -->
    <div id="nb-toast-wrap"
        style="position:fixed;top:22px;right:22px;z-index:99999;display:flex;flex-direction:column;gap:12px;pointer-events:none;">
    </div>
    <style>
        .nb-toast {
            --toast-accent: var(--pk);
            --toast-soft: var(--pkl);
            pointer-events: all;
            display: flex;
            align-items: flex-start;
            gap: 13px;
            background: linear-gradient(135deg, rgba(255, 255, 255, .98), rgba(255, 248, 252, .96));
            border: 1px solid rgba(255, 77, 143, .14);
            border-radius: 18px;
            padding: 15px 16px 15px 15px;
            min-width: 300px;
            max-width: 390px;
            box-shadow: 0 18px 44px rgba(30, 24, 64, .14);
            font-family: 'Nunito', sans-serif;
            animation: nbSlideIn .35s cubic-bezier(.34, 1.56, .64, 1) forwards;
            transition: opacity .3s, transform .3s;
            position: relative;
            overflow: hidden
        }

        .nb-toast::before {
            content: '';
            position: absolute;
            inset: 0 auto 0 0;
            width: 5px;
            background: linear-gradient(180deg, var(--toast-accent), var(--ye))
        }

        .nb-toast::after {
            content: '';
            position: absolute;
            right: -34px;
            top: -38px;
            width: 96px;
            height: 96px;
            border-radius: 50%;
            background: var(--toast-soft);
            opacity: .55;
            pointer-events: none
        }

        .nb-toast.hiding {
            opacity: 0;
            transform: translateX(22px) scale(.98)
        }

        .nb-toast-icon {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 12px;
            background: var(--toast-soft);
            color: var(--toast-accent);
            font-size: 1rem;
            font-weight: 900;
            flex-shrink: 0
        }

        .nb-toast-body {
            position: relative;
            z-index: 1;
            flex: 1;
            padding-top: 1px
        }

        .nb-toast-title {
            font-weight: 900;
            font-size: .9rem;
            color: var(--dk);
            margin-bottom: 3px;
            letter-spacing: 0
        }

        .nb-toast-msg {
            font-size: .82rem;
            color: #625b76;
            line-height: 1.45;
            font-weight: 700
        }

        .nb-toast-close {
            position: relative;
            z-index: 1;
            background: rgba(30, 24, 64, .05);
            border: none;
            border-radius: 999px;
            cursor: pointer;
            font-size: .9rem;
            color: #8b829b;
            padding: 0;
            line-height: 1;
            flex-shrink: 0;
            width: 25px;
            height: 25px;
            font-weight: 900
        }

        .nb-toast-close:hover {
            background: var(--toast-soft);
            color: var(--toast-accent)
        }

        .nb-toast.success {
            --toast-accent: var(--mn);
            --toast-soft: var(--mnl);
            border-color: rgba(0, 214, 143, .2)
        }

        .nb-toast.error {
            --toast-accent: #f04438;
            --toast-soft: #fff0ee;
            border-color: rgba(240, 68, 56, .18)
        }

        .nb-toast.warning {
            --toast-accent: var(--or);
            --toast-soft: var(--orl);
            border-color: rgba(255, 107, 53, .2)
        }

        .nb-toast.info {
            --toast-accent: var(--pu);
            --toast-soft: var(--pul);
            border-color: rgba(124, 58, 237, .18)
        }

        @media(max-width:560px) {
            #nb-toast-wrap {
                left: 14px !important;
                right: 14px !important;
                top: 14px !important
            }

            .nb-toast {
                min-width: 0;
                max-width: none;
                width: 100%
            }
        }

        @keyframes nbSlideIn {
            from {
                opacity: 0;
                transform: translateX(60px)
            }

            to {
                opacity: 1;
                transform: translateX(0)
            }
        }

        /* Confirm & Alert Modals */
        .nb-confirm-overlay {
            position: fixed;
            inset: 0;
            z-index: 99998;
            background: rgba(13, 0, 32, .56);
            backdrop-filter: blur(6px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            animation: nbFadeIn .2s ease
        }

        .nb-confirm-box {
            position: relative;
            background: #fff;
            border-radius: 24px;
            padding: 28px 26px 24px;
            max-width: 410px;
            width: 100%;
            box-shadow: 0 24px 64px rgba(26, 10, 62, .22);
            border: 1.5px solid #ebe4f7;
            animation: nbPopUp .28s cubic-bezier(.34, 1.56, .64, 1)
        }

        .nb-confirm-close {
            position: absolute;
            top: 16px;
            right: 16px;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            border: 1.5px solid #ebe4f7;
            background: #faf8ff;
            color: #6b6b80;
            font-size: 1.1rem;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all .18s ease
        }

        .nb-confirm-close:hover {
            background: #efe7ff;
            color: #1A0A3E
        }

        .nb-confirm-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 14px;
            font-size: 1.4rem;
            background: #efe7ff;
            color: #7C3AED
        }

        .nb-confirm-icon.nb-modal-info {
            background: #efe7ff;
            color: #7C3AED
        }

        .nb-confirm-icon.nb-modal-success {
            background: #e7f8ef;
            color: #15803d
        }

        .nb-confirm-icon.nb-modal-warning {
            background: #fef3c7;
            color: #b45309
        }

        .nb-confirm-icon.nb-modal-error,
        .nb-confirm-icon.nb-modal-danger {
            background: #ffe4ef;
            color: #be185d
        }

        .nb-confirm-title {
            font-family: 'Fredoka One', cursive;
            font-weight: 400;
            font-size: 1.24rem;
            color: #1A0A3E;
            margin-bottom: 8px;
            padding-right: 28px;
            line-height: 1.25
        }

        .nb-confirm-msg {
            font-family: 'Nunito', sans-serif;
            font-size: .92rem;
            font-weight: 600;
            color: #6b6b80;
            margin-bottom: 22px;
            line-height: 1.55;
            white-space: pre-line
        }

        .nb-confirm-copy {
            width: 100%;
            min-height: 110px;
            padding: 12px 14px;
            margin-bottom: 18px;
            border: 1.5px solid #ebe4f7;
            border-radius: 14px;
            background: #faf8ff;
            color: #1A0A3E;
            font-family: 'Nunito', sans-serif;
            font-size: .85rem;
            font-weight: 700;
            line-height: 1.5;
            resize: vertical;
            outline: none
        }

        .nb-confirm-btns {
            display: flex;
            gap: 10px;
            justify-content: flex-end
        }

        .nb-confirm-cancel {
            border: 1.5px solid #ebe4f7;
            background: #fff;
            border-radius: 999px;
            padding: 10px 20px;
            font-family: 'Nunito', sans-serif;
            font-weight: 800;
            font-size: .86rem;
            cursor: pointer;
            color: #6b6b80;
            transition: all .18s ease
        }

        .nb-confirm-cancel:hover {
            border-color: #d6c8f5;
            background: #faf8ff;
            color: #1A0A3E
        }

        .nb-confirm-ok {
            border: none;
            background: linear-gradient(135deg, #ef4444, #dc2626);
            border-radius: 999px;
            padding: 10px 22px;
            font-family: 'Nunito', sans-serif;
            font-weight: 800;
            font-size: .86rem;
            cursor: pointer;
            color: #fff;
            transition: all .18s ease;
            box-shadow: 0 6px 16px rgba(220, 38, 38, .26)
        }

        .nb-confirm-ok:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(220, 38, 38, .34)
        }

        .nb-confirm-ok.nb-confirm-ok--primary {
            background: linear-gradient(135deg, #FF4D8F, #7C3AED);
            box-shadow: 0 8px 18px rgba(124, 58, 237, .28)
        }

        .nb-confirm-ok.nb-confirm-ok--primary:hover {
            box-shadow: 0 10px 22px rgba(255, 77, 143, .34)
        }

        @keyframes nbFadeIn {
            from {
                opacity: 0
            }

            to {
                opacity: 1
            }
        }

        @keyframes nbPopUp {
            from {
                opacity: 0;
                transform: scale(.8)
            }

            to {
                opacity: 1;
                transform: scale(1)
            }
        }
    </style>
    <script>
        function nbToast(msg, type = 'success', title = '') {
            const icons = {
                success: '✓',
                error: '!',
                warning: '!',
                info: 'i'
            };
            const titles = {
                success: 'Success',
                error: 'Error',
                warning: 'Warning',
                info: 'Info'
            };
            const wrap = document.getElementById('nb-toast-wrap');
            const t = document.createElement('div');
            t.className = `nb-toast ${type}`;
            t.innerHTML =
                `<div class="nb-toast-icon">${icons[type]||'i'}</div><div class="nb-toast-body"><div class="nb-toast-title">${title||titles[type]||'Notice'}</div><div class="nb-toast-msg">${msg}</div></div><button class="nb-toast-close" onclick="this.closest('.nb-toast').remove()">x</button>`;
            wrap.appendChild(t);
            setTimeout(() => {
                t.classList.add('hiding');
                setTimeout(() => t.remove(), 350);
            }, 3500);
        }
        @if (session('success'))
            nbToast(@json(session('success')), 'success');
        @endif
        @if (session('error'))
            nbToast(@json(session('error')), 'error');
        @endif
        @if (session('warning'))
            nbToast(@json(session('warning')), 'warning');
        @endif
        @if (session('info'))
            nbToast(@json(session('info')), 'info');
        @endif
        function nbModalSvg(type) {
            if (type === 'success') {
                return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>';
            }
            if (type === 'warning') {
                return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>';
            }
            if (type === 'error' || type === 'danger') {
                return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/></svg>';
            }
            return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>';
        }

        function nbAlert(msg, opts = {}) {
            const type = opts.type || 'info';
            const defaultTitles = {
                info: 'Notice',
                success: 'Done!',
                warning: 'Please Check',
                error: 'Something Went Wrong'
            };
            const overlay = document.createElement('div');
            overlay.className = 'nb-confirm-overlay';
            overlay.innerHTML =
                `<div class="nb-confirm-box" role="dialog" aria-modal="true">` +
                    `<button type="button" class="nb-confirm-close" aria-label="Close">&times;</button>` +
                    `<div class="nb-confirm-icon nb-modal-${type}"></div>` +
                    `<div class="nb-confirm-title"></div>` +
                    `<div class="nb-confirm-msg"></div>` +
                    `<div class="nb-confirm-btns"><button type="button" class="nb-confirm-ok nb-confirm-ok--primary"></button></div>` +
                `</div>`;

            const iconEl = overlay.querySelector('.nb-confirm-icon');
            if (opts.icon) {
                iconEl.textContent = opts.icon;
            } else {
                iconEl.innerHTML = nbModalSvg(type);
            }
            overlay.querySelector('.nb-confirm-title').textContent = opts.title || defaultTitles[type] || 'Notice';
            overlay.querySelector('.nb-confirm-msg').textContent = msg || '';

            const box = overlay.querySelector('.nb-confirm-box');
            const btns = overlay.querySelector('.nb-confirm-btns');
            if (opts.copyText) {
                const ta = document.createElement('textarea');
                ta.className = 'nb-confirm-copy';
                ta.readOnly = true;
                ta.value = opts.copyText;
                box.insertBefore(ta, btns);
                setTimeout(() => { ta.focus(); ta.select(); }, 30);
            }

            const okBtn = overlay.querySelector('.nb-confirm-ok');
            okBtn.textContent = opts.okText || 'Got it';

            function close() {
                document.removeEventListener('keydown', onKey);
                overlay.remove();
                if (typeof opts.onClose === 'function') opts.onClose();
            }
            function onKey(e) {
                if (e.key === 'Escape') close();
            }

            overlay.querySelector('.nb-confirm-close').onclick = close;
            okBtn.onclick = close;
            overlay.addEventListener('click', e => {
                if (e.target === overlay) close();
            });
            document.addEventListener('keydown', onKey);
            document.body.appendChild(overlay);
            if (!opts.copyText) okBtn.focus();
        }

        function nbConfirm(msg, onOk, opts = {}) {
            const tone = opts.tone || 'danger';
            const overlay = document.createElement('div');
            overlay.className = 'nb-confirm-overlay';
            overlay.innerHTML =
                `<div class="nb-confirm-box" role="dialog" aria-modal="true">` +
                    `<button type="button" class="nb-confirm-close" aria-label="Close">&times;</button>` +
                    `<div class="nb-confirm-icon nb-modal-${tone}"></div>` +
                    `<div class="nb-confirm-title"></div>` +
                    `<div class="nb-confirm-msg"></div>` +
                    `<div class="nb-confirm-btns"><button type="button" class="nb-confirm-cancel"></button><button type="button" class="nb-confirm-ok"></button></div>` +
                `</div>`;

            const iconEl = overlay.querySelector('.nb-confirm-icon');
            if (opts.icon) {
                iconEl.textContent = opts.icon;
            } else {
                iconEl.innerHTML = nbModalSvg(tone === 'primary' ? 'info' : 'warning');
            }
            overlay.querySelector('.nb-confirm-title').textContent = opts.title || 'Are you sure?';
            overlay.querySelector('.nb-confirm-msg').textContent = msg || '';
            overlay.querySelector('.nb-confirm-cancel').textContent = opts.cancelText || 'Cancel';

            const okBtn = overlay.querySelector('.nb-confirm-ok');
            okBtn.textContent = opts.okText || 'Yes, Delete';
            if (tone === 'primary') {
                okBtn.classList.add('nb-confirm-ok--primary');
            }

            function close() {
                document.removeEventListener('keydown', onKey);
                overlay.remove();
            }
            function onKey(e) {
                if (e.key === 'Escape') {
                    close();
                    if (typeof opts.onCancel === 'function') opts.onCancel();
                }
            }

            overlay.querySelector('.nb-confirm-close').onclick = () => {
                close();
                if (typeof opts.onCancel === 'function') opts.onCancel();
            };
            overlay.querySelector('.nb-confirm-cancel').onclick = () => {
                close();
                if (typeof opts.onCancel === 'function') opts.onCancel();
            };
            okBtn.onclick = () => {
                close();
                if (typeof onOk === 'function') onOk();
            };
            overlay.addEventListener('click', e => {
                if (e.target === overlay) {
                    close();
                    if (typeof opts.onCancel === 'function') opts.onCancel();
                }
            });
            document.addEventListener('keydown', onKey);
            document.body.appendChild(overlay);
        }

        function nbConfirmSubmit(form, msg, opts = {}) {
            if (!form) return false;
            nbConfirm(msg, () => form.submit(), opts);
            return false;
        }
    </script>
    <div id="cur"></div>
    <div id="cur-ring"></div>

    @include('partials.header')

    <main>
        @yield('content')
    </main>

    <div class="nb-variant-modal" id="nbVariantModal" aria-hidden="true">
        <div class="nb-variant-modal__backdrop" data-nb-variant-close></div>
        <div class="nb-variant-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="nbVariantModalTitle">
            <button type="button" class="nb-variant-modal__close" data-nb-variant-close aria-label="Close">&times;</button>
            <div class="nb-variant-modal__grid">
                <div class="nb-variant-modal__options">
                    <div class="nb-variant-modal__top-row">
                        <span class="nb-variant-modal__eyebrow">Choose Option</span>
                        <div class="nb-variant-modal__stock" id="nbVariantModalStock">Available</div>
                    </div>
                    <h3 id="nbVariantModalTitle">Select your pack</h3>
                    <div class="nb-variant-modal__groups" id="nbVariantModalGroups"></div>
                    <div class="nb-variant-modal__more-wrap">
                        <a href="{{ route('product') }}" class="nb-variant-modal__more-btn" id="nbVariantModalDetailsLink">
                            More Details <span aria-hidden="true">&rarr;</span>
                        </a>
                        <button type="button" class="nb-variant-modal__add" id="nbVariantModalAdd">Add to Cart</button>
                    </div>
                </div>
                <div class="nb-variant-modal__summary">
                    <div class="nb-variant-modal__image">
                        <img src="{{ asset('img/product2.png') }}" alt="" id="nbVariantModalImage">
                    </div>
                    <div class="nb-variant-modal__name" id="nbVariantModalName">Product</div>
                    <div class="nb-variant-modal__price-qty-row">
                        <div class="nb-variant-modal__price" id="nbVariantModalPrice">Rs. 0</div>
                        <div class="nb-variant-modal__qty" id="nbVariantModalQtyWrap" aria-label="Quantity selector">
                            <button type="button" class="nb-variant-modal__qty-btn" data-nb-variant-qty-dec aria-label="Decrease quantity">&minus;</button>
                            <input type="number" class="nb-variant-modal__qty-val" id="nbVariantModalQty" value="1" min="1" inputmode="numeric" aria-label="Quantity">
                            <button type="button" class="nb-variant-modal__qty-btn" data-nb-variant-qty-inc aria-label="Increase quantity">+</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @include('partials.footer')

    @guest
        @include('components.login-modal')
    @endguest

    @php
        $nbStorefrontConfig = [
            'cartUrl' => route('user.cart.store'),
            'cartIndexUrl' => route('user.cart.index'),
            'cartItemBaseUrl' => url('/user/cart/items'),
            'checkoutUrl' => route('checkout.index'),
            'productListUrl' => route('product'),
            'pincodeCheckUrl' => route('storefront.pincode.check'),
            'defaultProductImage' => \App\Models\Product::resolveImageUrl(null, (string) config('storefront.default_product_image', 'img/product2.png')) ?: asset((string) config('storefront.default_product_image', 'img/product2.png')),
            'currencySymbol' => (string) config('storefront.currency_symbol', '₹'),
            'currencyLocale' => (string) config('storefront.currency_locale', 'en-IN'),
            'pincodeInvalid' => __('product.offers.pincode_invalid'),
            'cartLoadFailed' => __('product.purchase.cart_load_failed'),
        ];
    @endphp
    <script id="nbStorefrontConfig" type="application/json">@json($nbStorefrontConfig)</script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js" integrity="sha512-7eHRwcbYkK4d9g/6tD/mhkf++eoTHwpNM9woBxtPUBWm67zeAfFC+HrdoE2GanKeocly/VxeLvIqwvCdk7qScg==" crossorigin="anonymous" referrerpolicy="no-referrer" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/ScrollTrigger.min.js" integrity="sha512-onMTRKJBKz8M1TnqqDuGBlowlH0ohFzMXYRNebz+yOcc5TQr/zAKsthzhuv0hiyUKEiQEQXEynnXCvNTOk50dg==" crossorigin="anonymous" referrerpolicy="no-referrer" defer></script>
    <script src="{{ asset('assets/js/frontendscript.js') }}?v={{ filemtime(public_path('assets/js/frontendscript.js')) }}"
        defer></script>
    <script src="{{ asset('assets/js/pages/allfile.js') }}?v={{ filemtime(public_path('assets/js/pages/allfile.js')) }}"
        defer></script>
    @stack('scripts')

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            if (urlParams.has('login')) {
                if (typeof openLoginModal === 'function') {
                    openLoginModal();
                }
            }
        });
    </script>
    @include('partials.recaptcha-v3')
    @include('partials.custom-body-code')
</body>

</html>
