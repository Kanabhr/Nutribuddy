@php
    $formProduct = $product ?? null;
    $faqTitle = old('faq_title', $formProduct?->faq_title ?? 'Parents <span class="acc">Ask</span> Us');
    $savedFaqs = $formProduct?->faqs;
    $initialFaqs = old('faqs', is_array($savedFaqs) && count($savedFaqs) > 0 ? $savedFaqs : []);

    $standardDefaultFaqs = [
        [
            'question' => 'Are NutriBuddy gummies safe for children?',
            'answer' => 'ABSOLUTELY. Nutri Buddy gummies are made specifically for kids aged 4–15 years with age-appropriate dosages, third-party lab tested, and reviewed by certified pediatricians. No harmful preservatives, No refined sugar, No artificial colours.',
        ],
        [
            'question' => 'When will I start seeing results?',
            'answer' => 'Most parents notice small changes within 4-5 weeks, improved energy, or focus. For stronger immunity and long-term benefits, consistency for 3-4 months works best along with customized diet given by us.',
        ],
        [
            'question' => 'Can my child take multiple products together?',
            'answer' => "Many families use more than one Nutri Buddy product, since each is made for a different need. Start with our free Child Health Assessment to see where your child needs support most, then pick the products that fit. As some nutrients can overlap, check with your child's healthcare professional before combining.",
        ],
        [
            'question' => 'My child is a picky eater. Will they like it?',
            'answer' => 'This is something parents worry about a lot. The good part our gummies are naturally flavoured and taste like a treat, so kids usually enjoy them without any struggle.',
        ],
        [
            'question' => 'How do I get a personalized diet plan for my child?',
            'answer' => "Just answer a few simple questions about your child's age, height, weight and daily eating habits. Based on the information provided, we'll generate a personalized diet chart designed to support healthy growth and everyday nutrition.",
        ],
        [
            'question' => 'Is there a subscription option?',
            'answer' => 'Yes! Subscribe & Save gives you 20% off every order, free delivery, priority restocking during shortages, and exclusive member discounts. Cancel or pause anytime — no penalties whatsoever.',
        ],
        [
            'question' => "Why does Nutri Buddy use Ayurvedic herbs?",
            'answer' => "Because they're traditionally trusted for everyday wellness. Our Brain Gummies use Brahmi and Shankhpushpi, our Multivitamin Gummies use Turmeric, Amla and Ginger, and Tasty Kadha brings together 11 herbs including Tulsi, Mulethi, Ginger and Turmeric. We pair them with modern nutrition and a taste kids enjoy.",
        ],
    ];
@endphp

<style>
    .nb-faq-card {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #ffffff;
        transition: border-color 0.16s ease, box-shadow 0.16s ease;
        overflow: hidden;
    }

    .nb-faq-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
    }

    .nb-faq-head {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 12px 14px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }

    .nb-faq-card.is-collapsed .nb-faq-head {
        border-bottom-color: transparent;
        background: #ffffff;
    }

    .nb-faq-card.is-collapsed .nb-faq-body {
        display: none;
    }

    .nb-faq-num {
        width: 28px;
        height: 28px;
        border-radius: 8px;
        background: #ecfdf5;
        color: #065f46;
        font-size: 12px;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .nb-faq-body {
        padding: 14px;
    }

    .nb-faq-body textarea {
        font-size: 13.5px;
        line-height: 1.55;
        min-height: 82px;
        resize: vertical;
    }

    .nb-faq-chevron {
        transition: transform 0.2s ease;
    }

    .nb-faq-card:not(.is-collapsed) .nb-faq-chevron {
        transform: rotate(180deg);
    }
</style>

<div class="card border-0 radius-12 mb-24 shadow-sm">
    <div class="card-header bg-base border-bottom d-flex justify-content-between align-items-center py-16 px-24 flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-warning-50 text-warning-600 p-2 rounded-2 d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                <iconify-icon icon="lucide:help-circle" class="fs-5"></iconify-icon>
            </span>
            <div>
                <div class="d-flex align-items-center gap-2">
                    <h5 class="card-title mb-0">Product FAQs</h5>
                    <span class="badge bg-light text-secondary border rounded-pill" id="faqCountBadge">0 custom</span>
                </div>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="toggleAllFaqsBtn" style="display:none;">
                Expand All
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1" id="loadDefaultFaqsBtn">
                <iconify-icon icon="lucide:sparkles" style="font-size: 14px;"></iconify-icon> Load Defaults
            </button>
            <button type="button" class="btn btn-primary-600 btn-sm d-inline-flex align-items-center gap-1" id="addFaqBtn">
                <iconify-icon icon="lucide:plus" style="font-size: 15px;"></iconify-icon> Add Question
            </button>
        </div>
    </div>

    <div class="card-body p-24">
        <div class="mb-20">
            <label class="form-label fw-bold d-flex align-items-center gap-1">
                <span>FAQ Section Heading</span>
                <iconify-icon icon="lucide:info" class="text-secondary" data-bs-toggle="tooltip" title='Optional: wrap highlighted word in <span class="acc">...</span>'></iconify-icon>
            </label>
            <input type="text" name="faq_title" value="{{ $faqTitle }}" class="form-control" placeholder='Parents <span class="acc">Ask</span> Us'>
        </div>

        <div id="faqItemsContainer" class="d-flex flex-column gap-2"></div>

        <div id="noFaqItemsMsg" class="text-center py-4 text-muted bg-light-soft rounded-12 border border-dashed" style="display: none;">
            <iconify-icon icon="lucide:help-circle" class="fs-2 opacity-25"></iconify-icon>
            <p class="mt-2 mb-3 small">Using the 7 default store FAQs. Add custom questions or load defaults to customize for this product.</p>
            <div class="d-flex justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="document.getElementById('loadDefaultFaqsBtn').click()">
                    Load Default 7 FAQs
                </button>
                <button type="button" class="btn btn-primary-600 btn-sm" onclick="document.getElementById('addFaqBtn').click()">
                    + Add Custom Question
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const faqContainer = document.getElementById('faqItemsContainer');
    const noFaqMsg = document.getElementById('noFaqItemsMsg');
    const addFaqBtn = document.getElementById('addFaqBtn');
    const loadDefaultBtn = document.getElementById('loadDefaultFaqsBtn');
    const toggleAllBtn = document.getElementById('toggleAllFaqsBtn');
    const countBadge = document.getElementById('faqCountBadge');

    if (!faqContainer) return;

    let faqIndex = 0;
    const defaultFaqsList = @json($standardDefaultFaqs);
    const initialFaqsList = @json($initialFaqs);

    function syncFaqState() {
        const count = faqContainer.children.length;
        if (noFaqMsg) {
            noFaqMsg.style.display = count > 0 ? 'none' : 'block';
        }
        if (toggleAllBtn) {
            toggleAllBtn.style.display = count > 1 ? 'inline-flex' : 'none';
            const anyCollapsed = !!faqContainer.querySelector('.nb-faq-card.is-collapsed');
            toggleAllBtn.textContent = anyCollapsed ? 'Expand All' : 'Collapse All';
        }
        if (countBadge) {
            countBadge.textContent = count > 0 ? `${count} question${count === 1 ? '' : 's'}` : 'Using defaults';
        }
        faqContainer.querySelectorAll('.nb-faq-card').forEach((card, idx) => {
            const badge = card.querySelector('.nb-faq-num');
            if (badge) badge.textContent = String(idx + 1).padStart(2, '0');
        });
    }

    function addFaqItem(question = '', answer = '', startExpanded = false) {
        const index = faqIndex++;
        const card = document.createElement('div');
        card.className = 'nb-faq-card' + (startExpanded ? '' : ' is-collapsed');

        card.innerHTML = `
            <div class="nb-faq-head">
                <span class="nb-faq-num">01</span>
                <input type="text" name="faqs[${index}][question]" class="form-control form-control-sm fw-semibold bg-white faq-question-input" placeholder="Enter question..." required>
                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                    <button type="button" class="btn btn-light btn-sm px-2 toggle-faq-btn" title="Expand / Collapse">
                        <iconify-icon icon="lucide:chevron-down" class="nb-faq-chevron" style="font-size: 14px;"></iconify-icon>
                    </button>
                    <button type="button" class="btn btn-light btn-sm px-2 move-faq-up-btn" title="Move Up">
                        <iconify-icon icon="lucide:arrow-up" style="font-size: 14px;"></iconify-icon>
                    </button>
                    <button type="button" class="btn btn-light btn-sm px-2 move-faq-down-btn" title="Move Down">
                        <iconify-icon icon="lucide:arrow-down" style="font-size: 14px;"></iconify-icon>
                    </button>
                    <button type="button" class="btn btn-soft-danger btn-sm px-2 delete-faq-btn" title="Delete">
                        <iconify-icon icon="lucide:trash-2" style="font-size: 14px;"></iconify-icon>
                    </button>
                </div>
            </div>
            <div class="nb-faq-body">
                <label class="form-label small text-secondary fw-semibold mb-1">Answer</label>
                <textarea name="faqs[${index}][answer]" class="form-control faq-answer-input" rows="2" placeholder="Write clear, helpful answer..."></textarea>
            </div>
        `;

        const qInput = card.querySelector('.faq-question-input');
        const aInput = card.querySelector('.faq-answer-input');
        qInput.value = question;
        aInput.value = answer;

        qInput.addEventListener('focus', () => {
            if (card.classList.contains('is-collapsed')) {
                card.classList.remove('is-collapsed');
                syncFaqState();
            }
        });

        card.querySelector('.toggle-faq-btn').addEventListener('click', () => {
            card.classList.toggle('is-collapsed');
            syncFaqState();
        });

        card.querySelector('.delete-faq-btn').addEventListener('click', () => {
            card.remove();
            syncFaqState();
        });

        card.querySelector('.move-faq-up-btn').addEventListener('click', () => {
            const prev = card.previousElementSibling;
            if (prev) {
                faqContainer.insertBefore(card, prev);
                syncFaqState();
            }
        });

        card.querySelector('.move-faq-down-btn').addEventListener('click', () => {
            const next = card.nextElementSibling;
            if (next) {
                faqContainer.insertBefore(next, card);
                syncFaqState();
            }
        });

        faqContainer.appendChild(card);
        syncFaqState();
        return card;
    }

    if (addFaqBtn) {
        addFaqBtn.addEventListener('click', () => {
            const card = addFaqItem('', '', true);
            const qInput = card.querySelector('.faq-question-input');
            if (qInput) qInput.focus();
        });
    }

    if (loadDefaultBtn) {
        loadDefaultBtn.addEventListener('click', () => {
            if (faqContainer.children.length > 0 && !confirm('Append the 7 standard NutriBuddy FAQs?')) {
                return;
            }
            defaultFaqsList.forEach((item, idx) => {
                const cleanAnswer = String(item.answer || '').replace(/<\/?p>/gi, '').trim();
                addFaqItem(item.question, cleanAnswer, faqContainer.children.length === 0 && idx === 0);
            });
        });
    }

    if (toggleAllBtn) {
        toggleAllBtn.addEventListener('click', () => {
            const shouldExpand = !!faqContainer.querySelector('.nb-faq-card.is-collapsed');
            faqContainer.querySelectorAll('.nb-faq-card').forEach((card) => {
                card.classList.toggle('is-collapsed', !shouldExpand);
            });
            syncFaqState();
        });
    }

    if (Array.isArray(initialFaqsList) && initialFaqsList.length > 0) {
        initialFaqsList.forEach((item, idx) => {
            const q = typeof item === 'object' && item !== null ? (item.question || '') : '';
            const a = typeof item === 'object' && item !== null ? (item.answer || '') : '';
            const cleanA = String(a).replace(/<\/?p>/gi, '').trim();
            addFaqItem(q, cleanA, idx === 0);
        });
    } else {
        syncFaqState();
    }
});
</script>
