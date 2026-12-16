function initHomeDietQuestionnaire() {
    const form = document.getElementById('homeDietQuestionnaire');
    if (!form) return;

    // Questionnaire answers are submitted only from the authenticated checkout
    // action below. Never let Enter or another submit trigger post to a URL.
    form.addEventListener('submit', (event) => event.preventDefault());

    const questionStep = document.getElementById('homeDietQuestionStep');
    const plansStep = document.getElementById('homeDietPlansStep');
    const message = document.getElementById('homeDietMessage');
    const checkoutMessage = document.getElementById('homeDietCheckoutMessage');
    const detailsToggle = form.querySelector('[data-home-diet-details-toggle]');
    const continueNav = document.getElementById('homeDietContinueNav');
    const foodFrame = document.getElementById('homeDietFoodFrame');
    const consentSection = document.getElementById('homeDietConsentSection');
    const finalNav = document.getElementById('homeDietNav');
    let childId = null;
    const heightStates = new Map();

    function validateDietFields(fields) {
        let firstInvalid = null;
        fields.forEach((field) => {
            if (field.hidden || field === consentSection) return;
            const group = field.querySelector('[data-answer-group]');
            const valid = group
                ? group.dataset.required !== 'true' || group.querySelector('input:checked') !== null
                : [...field.querySelectorAll('input[required], textarea[required]')].every((input) => input.value.trim() !== '');
            field.classList.toggle('has-error', !valid);
            const error = field.querySelector('.home-diet-field-error');
            if (error) error.textContent = valid ? '' : 'Please answer this question to continue.';
            if (!valid && !firstInvalid) firstInvalid = field;
        });
        return firstInvalid;
    }

    function setFoodFrameExpanded(expanded) {
        if (!foodFrame) return;
        foodFrame.hidden = !expanded;
        if (consentSection) consentSection.hidden = !expanded;
        if (finalNav) finalNav.hidden = !expanded;
        if (continueNav) continueNav.hidden = expanded;
        if (detailsToggle) {
            detailsToggle.hidden = expanded;
            detailsToggle.setAttribute('aria-expanded', String(expanded));
        }
    }

    if (detailsToggle && foodFrame) {
        detailsToggle.addEventListener('click', () => {
            if (promptHomeDietLogin()) return;
            updateConditionalQuestions();
            const initialFields = [...form.querySelectorAll('.home-diet-question')].filter(
                (field) => !foodFrame.contains(field) && field !== consentSection
            );
            const firstInvalid = validateDietFields(initialFields);
            if (firstInvalid) {
                firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                firstInvalid.querySelector('input:not(:disabled), textarea:not(:disabled)')?.focus({ preventScroll: true });
                return;
            }
            setFoodFrameExpanded(true);
            foodFrame.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    function promptHomeDietLogin(onSuccess = null) {
        if (window.homeDietIsLoggedIn) return false;
        if (typeof window.openLoginModal === 'function') {
            const titleEl = document.getElementById('loginModalTitle');
            const subEl = document.getElementById('loginModalSub');
            if (titleEl) titleEl.textContent = 'Account Required';
            if (subEl) subEl.textContent = 'Please log in or sign up before filling out the diet chart form.';
            window.openLoginModal((loginData) => {
                window.homeDietIsLoggedIn = true;
                window.nutribuddyConfig.csrfToken = loginData?.csrf_token
                    || document.querySelector('meta[name="csrf-token"]')?.content
                    || window.nutribuddyConfig.csrfToken;
                if (typeof onSuccess === 'function') onSuccess(loginData);
            }, { googleRedirect: window.location.origin + '/#diet-chart' });
        } else if (checkoutMessage) {
            checkoutMessage.textContent = 'Please log in before filling out the diet chart form.';
            checkoutMessage.hidden = false;
        }
        return true;
    }

    const guardHomeDietBeforeFill = (event) => {
        if (window.homeDietIsLoggedIn) return;
        event.preventDefault();
        event.stopPropagation();
        if (event.target && typeof event.target.blur === 'function') {
            event.target.blur();
        }
        promptHomeDietLogin();
    };
    form.addEventListener('click', guardHomeDietBeforeFill, true);
    form.addEventListener('focusin', guardHomeDietBeforeFill, true);

    function heightLabel(cm, mode) {
        if (mode === 'cm') return `${cm} cm`;
        const totalInches = Math.round(cm / 2.54);
        return `${Math.floor(totalInches / 12)}'${totalInches % 12}"`;
    }

    function writeHeightAnswer(control, cm) {
        const state = heightStates.get(control.dataset.homeHeightControl);
        if (!state) return;
        state.cm = cm;
        const answer = control.querySelector('[data-home-height-answer]');
        if (!answer) return;
        const totalInches = Math.round(cm / 2.54);
        const feet = Math.floor(totalInches / 12);
        const inches = totalInches % 12;
        answer.value = state.mode === 'cm'
            ? `${cm} cm`
            : `${feet}ft ${inches}in (${cm}cm)`;
        updateHeightSuggestion();
    }

    function renderHeightOptions(control) {
        const state = heightStates.get(control.dataset.homeHeightControl);
        const select = control.querySelector('[data-home-height-select]');
        if (!state || !select) return;
        select.replaceChildren(new Option(state.mode === 'cm' ? 'Select height (cm)' : 'Select height (ft / in)', ''));
        if (state.mode === 'cm') {
            for (let cm = 91; cm <= 213; cm++) {
                select.add(new Option(heightLabel(cm, state.mode), String(cm), false, state.cm === cm));
            }
        } else {
            // C7-FIX-3: iterate by total inches so each (ft, in) label appears
            // exactly once.  Deriving cm from the inch value avoids the rounding
            // duplicates that happen when iterating cm and converting to inches.
            const minInches = Math.ceil(91 / 2.54);
            const maxInches = Math.floor(213 / 2.54);
            for (let totalIn = minInches; totalIn <= maxInches; totalIn++) {
                const cm = Math.round(totalIn * 2.54);
                select.add(new Option(heightLabel(cm, state.mode), String(cm), false, state.cm === cm));
            }
        }
        select.add(new Option('Enter manually…', '__custom__'));
    }

    function updateHeightSuggestion() {
        const weight = Number(form.querySelector('[data-home-height-weight]')?.value);
        form.querySelectorAll('[data-home-height-suggestion]').forEach((suggestion) => {
            if (!Number.isFinite(weight) || weight <= 0) {
                suggestion.hidden = true;
                return;
            }
            const min = Math.max(91, Math.round(Math.sqrt(weight / 24) * 100) - 3);
            const max = Math.min(213, Math.round(Math.sqrt(weight / 13.5) * 100) + 3);
            suggestion.textContent = `Suggested height range: ${min}–${max} cm`;
            suggestion.hidden = false;
        });
    }

    form.querySelectorAll('[data-home-height-control]').forEach((control) => {
        try {
        const state = { mode: 'ft', cm: null };
        heightStates.set(control.dataset.homeHeightControl, state);
        renderHeightOptions(control);

        control.querySelector('[data-home-height-unit]').addEventListener('change', (event) => {
            state.mode = event.target.value;
            renderHeightOptions(control);
            const custom = control.querySelector('[data-home-height-custom]');
            if (custom) custom.hidden = true;
        });
        control.querySelector('[data-home-height-select]').addEventListener('change', (event) => {
            const custom = event.target.value === '__custom__';
            const customWrap = control.querySelector('[data-home-height-custom]');
            if (customWrap) {
                customWrap.hidden = !custom;
                customWrap.classList.remove('has-error');
            }
            if (custom) {
                const cmWrap = control.querySelector('[data-home-height-custom-cm]');
                const ftinWrap = control.querySelector('[data-home-height-custom-ftin]');
                if (cmWrap) cmWrap.hidden = state.mode !== 'cm';
                if (ftinWrap) ftinWrap.hidden = state.mode === 'cm';
                return;
            }
            if (event.target.value) writeHeightAnswer(control, Number(event.target.value));
        });
        control.querySelector('[data-home-height-apply]').addEventListener('click', () => {
            let cm;
            const customWrap = control.querySelector('[data-home-height-custom]');
            if (state.mode === 'cm') {
                const cmInput = control.querySelector('[data-home-height-cm]');
                const value = Number(cmInput?.value);
                if (cmInput && value >= 30 && value <= 250) cm = Math.round(value);
            } else {
                const feetInput = control.querySelector('[data-home-height-ft]');
                const inchesInput = control.querySelector('[data-home-height-in]');
                if (!feetInput || !inchesInput) return;
                const feet = feetInput.value === '' ? 0 : Number(feetInput.value);
                const inches = inchesInput.value === '' ? 0 : Number(inchesInput.value);
                if ((feetInput.value !== '' || inchesInput.value !== '') && feet >= 0 && feet <= 8 && inches >= 0 && inches <= 11) {
                    const cmValue = Math.round((feet * 12 + inches) * 2.54);
                    if (cmValue >= 86 && cmValue <= 218) cm = cmValue;
                }
            }
            if (cm == null) {
                customWrap?.classList.add('has-error');
                return;
            }
            customWrap?.classList.remove('has-error');
            writeHeightAnswer(control, cm);
            if (customWrap) customWrap.hidden = true;
            renderHeightOptions(control);
        });
        } catch (error) {
            console.error('Unable to initialize the optional height picker.', error);
        }
    });
    form.querySelector('[data-home-height-weight]')?.addEventListener('input', updateHeightSuggestion);

    function showStep(step) {
        const showPlans = step === 'plans';
        questionStep.hidden = showPlans;
        plansStep.hidden = !showPlans;
        document.querySelectorAll('[data-home-diet-step]').forEach((item) => {
            const active = Number(item.dataset.homeDietStep) === (showPlans ? 2 : 1);
            item.classList.toggle('active', active);
            item.classList.toggle('done', showPlans && Number(item.dataset.homeDietStep) === 1);
        });
        if (showPlans) {
            document.getElementById('homeDietBack')?.focus();
        } else {
            questionStep.querySelector('input:not(:disabled), textarea:not(:disabled)')?.focus({ preventScroll: true });
        }
        (showPlans ? plansStep : questionStep).scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function updateConditionalQuestions() {
        const diet = form.querySelector('input[name="q_6"]:checked')?.value?.toLowerCase();
        form.querySelectorAll('[data-hide-for-vegan]').forEach((field) => {
            const hidden = diet === 'vegan';
            field.hidden = hidden;
            field.querySelectorAll('input, textarea, select').forEach((input) => {
                input.disabled = hidden;
                if (hidden) input.required = false;
            });
        });
    }

    form.addEventListener('change', (event) => {
        if (event.target.matches('input[name="q_6"]')) updateConditionalQuestions();
        const group = event.target.closest('[data-answer-group]');
        if (group && group.dataset.multiple === 'true' && event.target.checked) {
            const exclusiveVals = ['none', 'none of the above', 'not sure', 'no preference'];
            const checkboxes = [...group.querySelectorAll('input[type="checkbox"]')];
            if (exclusiveVals.includes(event.target.value.trim().toLowerCase())) {
                checkboxes.forEach((input) => { if (input !== event.target) input.checked = false; });
            } else {
                checkboxes.forEach((input) => {
                    if (exclusiveVals.includes(input.value.trim().toLowerCase())) input.checked = false;
                });
            }
        }
        const field = event.target.closest('.home-diet-question');
        if (field) {
            field.classList.remove('has-error');
            const error = field.querySelector('.home-diet-field-error');
            if (error) error.textContent = '';
        }
    });

    document.getElementById('homeDietShowPlans')?.addEventListener('click', () => {
        if (promptHomeDietLogin()) return;
        updateConditionalQuestions();
        let firstInvalid = validateDietFields(form.querySelectorAll('.home-diet-question'));

        const consentBox = document.getElementById('homeDietParentalConsent');
        const consentErr = document.getElementById('homeDietConsentError');
        if (consentBox) {
            const consentField = consentBox.closest('.home-diet-question');
            if (!consentBox.checked) {
                consentField?.classList.add('has-error');
                if (consentErr) consentErr.textContent = 'Please confirm parental consent to continue.';
                if (!firstInvalid) firstInvalid = consentField || consentBox;
            } else {
                consentField?.classList.remove('has-error');
                if (consentErr) consentErr.textContent = '';
            }
        }

        message.hidden = true;
        if (firstInvalid) {
            if (firstInvalid.closest('#homeDietFoodFrame[hidden]')) {
                setFoodFrameExpanded(true);
            }
            firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
            firstInvalid.querySelector('input:not(:disabled), textarea:not(:disabled)')?.focus({ preventScroll: true });
            return;
        }
        showStep('plans');
    });

    document.getElementById('homeDietBack')?.addEventListener('click', () => {
        if (checkoutMessage) {
            checkoutMessage.hidden = true;
            checkoutMessage.textContent = '';
        }
        showStep('questions');
    });

    let selectedCycle = 'monthly';
    const cycleLabels = { monthly: 'Per month', quarterly: 'Every 3 months', annually: 'Per year' };
    document.querySelectorAll('[data-home-billing-cycle]').forEach((toggle) => {
        toggle.addEventListener('click', () => {
            selectedCycle = toggle.dataset.homeBillingCycle;
            document.querySelectorAll('[data-home-billing-cycle]').forEach((item) => {
                const selected = item === toggle;
                item.classList.toggle('is-selected', selected);
                item.setAttribute('aria-pressed', String(selected));
            });

            document.querySelectorAll('.home-diet-plan-card').forEach((card) => {
                const rawPrice = card.dataset[`${selectedCycle}Price`];
                const price = rawPrice === '' ? null : Number(rawPrice);
                const priceElement = card.querySelector('[data-plan-price]');
                const periodElement = card.querySelector('[data-plan-period]');
                const buyButton = card.querySelector('.home-diet-buy');
                const available = price !== null && Number.isFinite(price);

                if (priceElement) {
                    priceElement.textContent = available
                        ? `₹${new Intl.NumberFormat('en-IN', { maximumFractionDigits: 0 }).format(price)}`
                        : 'Not available';
                }
                if (periodElement) periodElement.textContent = cycleLabels[selectedCycle];
                if (buyButton) buyButton.disabled = !available;
            });
        });
    });

    document.querySelectorAll('.home-diet-buy').forEach((button) => {
        button.addEventListener('click', () => {
            const planSlug = button.dataset.plan;
            const cycle = selectedCycle;

            const beginPurchase = () => {
                window.nutribuddyConfig.csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || window.nutribuddyConfig.csrfToken;
                saveAnswersAndCheckout(planSlug, cycle, button);
            };
            if (window.homeDietIsLoggedIn) {
                beginPurchase();
            } else if (typeof window.openLoginModal === 'function') {
                window.openLoginModal(() => {
                    window.homeDietIsLoggedIn = true;
                    beginPurchase();
                });
            } else if (checkoutMessage) {
                checkoutMessage.textContent = 'Please log in to save your answers and continue to checkout.';
                checkoutMessage.hidden = false;
            }
        });
    });

    // Mark enhancement only after every interactive handler is attached. The
    // template's no-JS fallback can then safely distinguish an initialized form.
    form.dataset.enhanced = 'true';

    // Show server-side validation errors next to the relevant fields (e.g. the
    // height or weight control) instead of only a generic banner.  Each error
    // key is "q_<id>"; the matching field container has data-home-diet-question.
    function showFieldErrors(errors) {
        for (const [key, messages] of Object.entries(errors || {})) {
            const match = key.match(/^q_(\d+)$/);
            if (!match) continue;
            const field = form.querySelector(`[data-home-diet-question="${match[1]}"]`);
            if (!field) continue;
            field.classList.add('has-error');
            const errorEl = field.querySelector('.home-diet-field-error');
            if (errorEl) errorEl.textContent = Array.isArray(messages) ? messages[0] : (messages || '');
        }
    }

    async function saveAnswersAndCheckout(planSlug, cycle, button) {
        if (checkoutMessage) checkoutMessage.hidden = true;
        button.disabled = true;
        const originalText = button.textContent;
        button.textContent = childId ? 'Opening checkout…' : 'Saving answers…';

        try {
            if (!childId) {
                const answers = {};
                for (const [name, value] of new FormData(form)) {
                    const key = name.match(/^q_(\d+)\[\]$/)?.[1];
                    if (key) {
                        (answers[`q_${key}`] ??= []).push(value);
                    } else if (/^q_\d+$/.test(name)) {
                        answers[name] = value;
                    }
                }
                const consentBox = document.getElementById('homeDietParentalConsent');
                const consentPayload = consentBox
                    ? {
                        consent_form_rendered: 1,
                        parental_consent: consentBox.checked ? 1 : 0,
                        consent_version: consentBox.dataset.consentVersion || '1.0',
                    }
                    : {};
                const response = await fetch('/api/nutrition/questionnaire/submit', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': window.nutribuddyConfig.csrfToken,
                    },
                    body: JSON.stringify({ ...answers, ...consentPayload, plan_slug: 'basic', cycle }),
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok || !result.success || !result.child_id) {
                    if (response.status === 422 && result.errors) {
                        showFieldErrors(result.errors);
                    }
                    const validation = result.errors ? Object.values(result.errors).flat()[0] : null;
                    throw new Error(validation || result.message || 'We could not save the answers. Please try again.');
                }
                childId = result.child_id;
            }

            if (typeof window.startDietCheckout !== 'function') {
                throw new Error('Checkout is temporarily unavailable. Please try again later.');
            }
            button.textContent = originalText;
            button.disabled = false;
            await window.startDietCheckout(planSlug, button, childId, cycle);
        } catch (error) {
            if (checkoutMessage) {
                checkoutMessage.textContent = error.message || 'Unable to continue. Please try again.';
                checkoutMessage.hidden = false;
            }
            button.textContent = originalText;
            button.disabled = false;
        }
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initHomeDietQuestionnaire, { once: true });
} else {
    initHomeDietQuestionnaire();
}
