@php
    $recaptchaSiteKey = (string) config('services.recaptcha.site_key', '');
    $recaptchaEnabled = app(\App\Services\Security\RecaptchaService::class)->isEnabled();
@endphp
@if ($recaptchaEnabled && $recaptchaSiteKey !== '')
    <script src="https://www.google.com/recaptcha/api.js?render={{ urlencode($recaptchaSiteKey) }}" async defer></script>
    <script>
        (function () {
            const siteKey = @json($recaptchaSiteKey);

            function waitForGrecaptcha(timeoutMs = 6000) {
                if (typeof window.grecaptcha !== 'undefined' && typeof window.grecaptcha.ready === 'function') {
                    return Promise.resolve(window.grecaptcha);
                }
                return new Promise((resolve, reject) => {
                    const started = Date.now();
                    const timer = setInterval(() => {
                        if (typeof window.grecaptcha !== 'undefined' && typeof window.grecaptcha.ready === 'function') {
                            clearInterval(timer);
                            resolve(window.grecaptcha);
                        } else if (Date.now() - started >= timeoutMs) {
                            clearInterval(timer);
                            reject(new Error('reCAPTCHA failed to load.'));
                        }
                    }, 50);
                });
            }

            window.nbRecaptcha = {
                enabled: true,
                siteKey,
                async getToken(action) {
                    const grecaptcha = await waitForGrecaptcha();
                    return new Promise((resolve, reject) => {
                        grecaptcha.ready(() => {
                            grecaptcha.execute(siteKey, { action }).then(resolve).catch(reject);
                        });
                    });
                },
                attachTokenInput(form, token) {
                    let input = form.querySelector('input[name="recaptcha_token"]');
                    if (!input) {
                        input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'recaptcha_token';
                        form.appendChild(input);
                    }
                    input.value = token;
                }
            };

            document.addEventListener('submit', async function (event) {
                const form = event.target;
                if (!(form instanceof HTMLFormElement)) return;

                const action = form.getAttribute('data-recaptcha-action');
                if (!action || form.getAttribute('data-recaptcha-ajax') === '1' || form.dataset.recaptchaSubmitted === '1') {
                    return;
                }

                event.preventDefault();
                const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
                if (submitBtn) submitBtn.disabled = true;

                try {
                    const token = await window.nbRecaptcha.getToken(action);
                    window.nbRecaptcha.attachTokenInput(form, token);
                    form.dataset.recaptchaSubmitted = '1';
                    form.submit();
                } catch (err) {
                    if (submitBtn) submitBtn.disabled = false;
                    if (typeof window.nbToast === 'function') {
                        window.nbToast('Security verification failed. Please refresh and try again.', 'error');
                    } else {
                        alert('Security verification failed. Please refresh and try again.');
                    }
                }
            });
        })();
    </script>
@endif
