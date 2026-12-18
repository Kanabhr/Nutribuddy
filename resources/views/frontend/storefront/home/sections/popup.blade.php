@if(!empty($homePopup['should_display']) && !empty($homePopup['image_url']))
    <div id="homePromoPopup" class="nb-home-popup-overlay" role="dialog" aria-modal="true" aria-hidden="true" aria-label="Featured Offer Popup">
        <div class="nb-home-popup-dialog">
            <button type="button" id="homePromoPopupClose" class="nb-home-popup-close" aria-label="Close popup">&times;</button>
            <img src="{{ $homePopup['image_url'] }}" alt="NutriBuddy Featured Offer" class="nb-home-popup-img" decoding="async">
        </div>
    </div>

    <style>
        .nb-home-popup-overlay {
            position: fixed;
            inset: 0;
            z-index: 10050;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(13, 0, 32, 0.62);
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
            opacity: 0;
            transition: opacity 0.25s ease;
        }
        .nb-home-popup-overlay.is-open {
            display: flex;
            opacity: 1;
        }
        .nb-home-popup-dialog {
            position: relative;
            width: min(92vw, 575px);
            max-height: 85vh;
            border-radius: 20px;
            overflow: hidden;
            background: #ffffff;
            box-shadow: 0 24px 70px rgba(13, 0, 32, 0.35);
            transform: scale(0.95);
            transition: transform 0.25s ease;
        }
        .nb-home-popup-overlay.is-open .nb-home-popup-dialog {
            transform: scale(1);
        }
        .nb-home-popup-img {
            display: block;
            width: 100%;
            height: auto;
            max-height: 85vh;
            object-fit: contain;
        }
        .nb-home-popup-close {
            position: absolute;
            top: 10px;
            right: 10px;
            z-index: 2;
            width: 36px;
            height: 36px;
            border: 0;
            border-radius: 50%;
            background: rgba(13, 0, 32, 0.78);
            color: #ffffff;
            font-size: 22px;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.24);
            transition: background-color 0.2s ease, transform 0.2s ease;
        }
        .nb-home-popup-close:hover,
        .nb-home-popup-close:focus-visible {
            background: var(--pk, #FF4D8F);
            transform: scale(1.06);
        }
        @media (max-width: 640px) {
            .nb-home-popup-overlay {
                padding: 14px;
            }
            .nb-home-popup-dialog {
                width: min(94vw, 400px);
                border-radius: 16px;
            }
            .nb-home-popup-close {
                top: 8px;
                right: 8px;
                width: 34px;
                height: 34px;
                font-size: 20px;
            }
        }
    </style>

    <script>
        (function () {
            const popup = document.getElementById('homePromoPopup');
            const closeBtn = document.getElementById('homePromoPopupClose');
            if (!popup) return;

            const STORAGE_KEY = 'nb_home_popup_last_shown_at';
            const COOLDOWN_MS = 24 * 60 * 60 * 1000;
            let previousOverflow = '';

            const getLastShownAt = function () {
                try {
                    const raw = window.localStorage.getItem(STORAGE_KEY);
                    if (!raw) return null;
                    const timestamp = Number(raw);
                    return Number.isFinite(timestamp) && timestamp > 0 ? timestamp : null;
                } catch (_) {
                    return null;
                }
            };

            const recordPopupShown = function () {
                try {
                    window.localStorage.setItem(STORAGE_KEY, String(Date.now()));
                } catch (_) {}
            };

            const hasCooldownElapsed = function () {
                const lastShownAt = getLastShownAt();
                return lastShownAt === null || (Date.now() - lastShownAt) >= COOLDOWN_MS;
            };

            const closePopup = function () {
                popup.classList.remove('is-open');
                popup.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = previousOverflow;
            };

            const openPopup = function () {
                if (!hasCooldownElapsed()) return;
                recordPopupShown();
                previousOverflow = document.body.style.overflow;
                popup.classList.add('is-open');
                popup.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            };

            if (closeBtn) {
                closeBtn.addEventListener('click', closePopup);
            }
            popup.addEventListener('click', function (event) {
                if (event.target === popup) {
                    closePopup();
                }
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && popup.classList.contains('is-open')) {
                    closePopup();
                }
            });

            if (hasCooldownElapsed()) {
                window.setTimeout(openPopup, 2500);
            }
        })();
    </script>
@endif
