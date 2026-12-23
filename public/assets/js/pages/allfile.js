/* ==========================================================================
   Product Detail Page: Gallery, Variants, Cart, Reviews
   ========================================================================== */
(() => {
    function readPdpConfig() {
        if (window.NB_PDP_CONFIG) {
            return window.NB_PDP_CONFIG;
        }

        const configEl = document.getElementById('nbPdpConfig');
        if (!configEl) {
            return {};
        }

        try {
            return JSON.parse(configEl.textContent || '{}');
        } catch (error) {
            console.warn('Unable to parse PDP config.', error);
            return {};
        }
    }

    const config = readPdpConfig();
    if (!config.enabled) return;

    let selectedVariantId = config.selectedVariantId || '';
    const pdpVariants = Array.isArray(config.variants) ? config.variants : [];
    const pdpSelectedAttributes = config.selectedAttributes || {};
    const pdpIsLoggedIn = Boolean(config.isLoggedIn);
    const pdpFallbackCartMeta = config.fallbackCartMeta || {};
    const pdpI18n = config.i18n || {};
    const currencySymbol = config.currencySymbol || '';
    const currencyLocale = config.currencyLocale || 'en-IN';
    const maxCartQty = Math.max(1, Number(config.maxCartQty || 99));
    const initialAvailable = config.initialAvailable !== undefined ? Boolean(config.initialAvailable) : true;
    const defaultProductImage = config.defaultProductImage || '';
    const checkoutUrl = config.checkoutUrl || '';

    function isSubscriptionPreviewSelected() {
        return document.querySelector('input[name="pdpPurchaseOption"]:checked')?.value === 'subscribe';
    }

    function changePdpImage(el, src, imageNumber = null) {
        const mainImage = document.getElementById('mainPdpImage');
        if (!mainImage || !src) return;

        mainImage.src = src;
        document.dispatchEvent(new CustomEvent('nb:pdp-image-changed', { detail: { src } }));
        const thumbs = Array.from(document.querySelectorAll('.pdp-gallery .thumb'));
        thumbs.forEach(t => t.classList.remove('active'));
        if (el) {
            el.classList.add('active');
            const thumbRow = el.closest('.thumb-row');
            if (thumbRow) {
                const rowRect = thumbRow.getBoundingClientRect();
                const thumbRect = el.getBoundingClientRect();

                if (window.matchMedia('(max-width: 900px)').matches) {
                    thumbRow.scrollTo({
                        left: thumbRow.scrollLeft + thumbRect.left - rowRect.left - (thumbRow.clientWidth - thumbRect.width) / 2,
                        behavior: 'smooth'
                    });
                } else {
                    thumbRow.scrollTo({
                        top: thumbRow.scrollTop + thumbRect.top - rowRect.top - (thumbRow.clientHeight - thumbRect.height) / 2,
                        behavior: 'smooth'
                    });
                }
            }
        }
        const index = imageNumber || thumbs.indexOf(el) + 1;
        const count = document.querySelector('[data-gallery-count]');
        if (count && index > 0) count.textContent = `${index} / ${thumbs.length}`;
    }

    function initPdpGallerySwipe() {
        const galleryTarget = document.querySelector('.pdp-gallery .main-img-wrap .p-image');
        const mainImage = document.getElementById('mainPdpImage');
        const thumbs = Array.from(document.querySelectorAll('.pdp-gallery .thumb'));
        if (!galleryTarget || !mainImage) return;

        const moveGallery = direction => {
            if (thumbs.length < 2) return;
            const current = Math.max(0, thumbs.findIndex(thumb => thumb.classList.contains('active')));
            const next = (current + direction + thumbs.length) % thumbs.length;
            const nextThumb = thumbs[next];
            changePdpImage(nextThumb, nextThumb.querySelector('img')?.src, next + 1);
        };

        document.querySelector('[data-gallery-prev]')?.addEventListener('click', () => moveGallery(-1));
        document.querySelector('[data-gallery-next]')?.addEventListener('click', () => moveGallery(1));

        const dialog = document.querySelector('[data-gallery-dialog]');
        const dialogImage = dialog?.querySelector('img');
        const dialogCount = dialog?.querySelector('[data-gallery-dialog-count]');
        const dialogPrev = dialog?.querySelector('[data-gallery-dialog-prev]');
        const dialogNext = dialog?.querySelector('[data-gallery-dialog-next]');
        let customCursorWasEnabled = false;

        const getActiveGalleryIndex = () => {
            const activeIndex = thumbs.findIndex(thumb => thumb.classList.contains('active'));
            if (activeIndex >= 0) return activeIndex;

            const currentSrc = mainImage.getAttribute('src') || '';
            const matchedIndex = thumbs.findIndex(thumb => thumb.querySelector('img')?.getAttribute('src') === currentSrc);
            return matchedIndex >= 0 ? matchedIndex : 0;
        };

        const syncGalleryDialog = () => {
            if (!dialogImage) return;

            const index = getActiveGalleryIndex();
            const total = Math.max(1, thumbs.length);
            dialogImage.src = mainImage.currentSrc || mainImage.src;
            if (dialogCount) dialogCount.textContent = `${index + 1} / ${total}`;
            if (dialogPrev) dialogPrev.disabled = total < 2;
            if (dialogNext) dialogNext.disabled = total < 2;
        };

        const restoreCustomCursor = () => {
            if (customCursorWasEnabled) {
                document.body.classList.add('has-custom-cursor');
            }
            customCursorWasEnabled = false;
        };

        const openGalleryDialog = () => {
            if (!dialog || !dialogImage) return;
            syncGalleryDialog();
            customCursorWasEnabled = document.body.classList.contains('has-custom-cursor');
            document.body.classList.remove('has-custom-cursor');

            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', '');
            }
        };

        document.querySelector('[data-gallery-zoom]')?.addEventListener('click', openGalleryDialog);
        document.querySelector('[data-gallery-close]')?.addEventListener('click', () => dialog?.close());
        dialogPrev?.addEventListener('click', () => {
            if (thumbs.length < 2) return;
            const nextIndex = (getActiveGalleryIndex() - 1 + thumbs.length) % thumbs.length;
            const nextThumb = thumbs[nextIndex];
            changePdpImage(nextThumb, nextThumb.querySelector('img')?.src, nextIndex + 1);
            syncGalleryDialog();
        });
        dialogNext?.addEventListener('click', () => {
            if (thumbs.length < 2) return;
            const nextIndex = (getActiveGalleryIndex() + 1) % thumbs.length;
            const nextThumb = thumbs[nextIndex];
            changePdpImage(nextThumb, nextThumb.querySelector('img')?.src, nextIndex + 1);
            syncGalleryDialog();
        });
        dialog?.addEventListener('close', restoreCustomCursor);
        dialog?.addEventListener('click', event => {
            if (event.target === dialog) dialog.close();
        });

        if (thumbs.length < 2) return;

        let startX = 0;
        let startY = 0;
        let isDragging = false;
        let hasSwiped = false;
        let dragMode = '';

        mainImage.draggable = false;
        mainImage.addEventListener('dragstart', event => event.preventDefault());

        function activeThumbIndex() {
            const activeIndex = thumbs.findIndex(thumb => thumb.classList.contains('active'));
            if (activeIndex >= 0) return activeIndex;

            const currentSrc = mainImage.getAttribute('src') || '';
            const matchedIndex = thumbs.findIndex(thumb => thumb.querySelector('img')?.getAttribute('src') === currentSrc);
            return matchedIndex >= 0 ? matchedIndex : 0;
        }

        function onStart(event, mode = '') {
            const point = event.touches?.[0] || event;
            startX = point.clientX;
            startY = point.clientY;
            isDragging = true;
            hasSwiped = false;
            dragMode = mode;
            galleryTarget.classList.add('is-swiping');
        }

        function onMove(event) {
            if (!isDragging || hasSwiped) return;

            const point = event.touches?.[0] || event;
            const deltaX = point.clientX - startX;
            const deltaY = point.clientY - startY;

            if (Math.abs(deltaX) < 54 || Math.abs(deltaX) < Math.abs(deltaY) * 1.25) return;

            if (dragMode === 'mouse') event.preventDefault();
            hasSwiped = true;
            moveGallery(deltaX < 0 ? 1 : -1);
        }

        function onEnd() {
            isDragging = false;
            hasSwiped = false;
            dragMode = '';
            galleryTarget.classList.remove('is-swiping');
        }

        galleryTarget.addEventListener('touchstart', onStart, { passive: true });
        galleryTarget.addEventListener('touchmove', onMove, { passive: true });
        galleryTarget.addEventListener('touchend', onEnd);
        galleryTarget.addEventListener('touchcancel', onEnd);

        galleryTarget.addEventListener('mousedown', event => {
            if (event.button !== 0) return;
            event.preventDefault();
            onStart(event, 'mouse');
        });
        window.addEventListener('mousemove', event => {
            if (dragMode !== 'mouse') return;
            onMove(event);
        });
        window.addEventListener('mouseup', () => {
            if (dragMode === 'mouse') onEnd();
        });
    }

    function formatMoney(value) {
        return currencySymbol + Number(value || 0).toLocaleString(currencyLocale, {
            maximumFractionDigits: 0
        });
    }

    function formatTemplate(template, replacements = {}) {
        return Object.entries(replacements).reduce(
            (str, [key, val]) => str.replace(new RegExp(`:${key}`, 'g'), String(val ?? '')),
            String(template || '')
        );
    }

    function pdpVariantLabel(variant) {
        const attributes = variant?.attributes || {};
        const parts = Array.isArray(attributes) ?
            attributes.filter(Boolean).map(value => String(value)) :
            Object.entries(attributes)
                .filter(([, value]) => value !== null && value !== undefined && String(value).trim() !== '')
                .map(([name, value]) => `${name}: ${value}`);

        return parts.join(' / ') || variant?.name || '';
    }

    function getAttrValue(obj, key) {
        if (!obj || typeof obj !== 'object') return undefined;
        if (obj[key] !== undefined) return obj[key];
        const lowerKey = String(key).toLowerCase().trim();
        for (const k of Object.keys(obj)) {
            if (k.toLowerCase().trim() === lowerKey) return obj[k];
        }
        return undefined;
    }

    function sameAttributes(variant, selected) {
        const vAttrs = variant?.attributes || {};
        const vKeys = Object.keys(vAttrs);
        if (!vKeys.length) return false;
        return vKeys.every(key => {
            const selVal = getAttrValue(selected, key);
            if (selVal === undefined) return false;
            return String(vAttrs[key] ?? '').toLowerCase().trim() === String(selVal).toLowerCase().trim();
        });
    }

    function findMatchingVariant() {
        return pdpVariants.find(variant => sameAttributes(variant, pdpSelectedAttributes)) || null;
    }

    function syncPdpOptionSelects() {
        document.querySelectorAll('[data-pdp-variant-select]').forEach(select => {
            const selectedValue = getAttrValue(pdpSelectedAttributes, select.dataset.attribute);
            if (selectedValue !== undefined) {
                select.value = String(selectedValue);
            }
        });
    }

    function updateVariantAvailability() {
        document.querySelectorAll('[data-pdp-variant-select]').forEach(select => {
            const attribute = select.dataset.attribute;

            Array.from(select.options).forEach(option => {
                const value = option.value;
                const possible = pdpVariants.some(variant => {
                    const vAttrs = variant.attributes || {};
                    const vVal = getAttrValue(vAttrs, attribute);
                    if (vVal === undefined) return false;

                    return Object.keys(vAttrs).every(key => {
                        if (key.toLowerCase().trim() === String(attribute).toLowerCase().trim()) {
                            return String(vAttrs[key] ?? '').toLowerCase().trim() === String(value).toLowerCase().trim();
                        }
                        const selVal = getAttrValue(pdpSelectedAttributes, key);
                        if (selVal === undefined) {
                            return true;
                        }
                        return String(vAttrs[key] ?? '').toLowerCase().trim() === String(selVal).toLowerCase().trim();
                    });
                });

                option.disabled = !possible;
            });
        });
    }

    function applyVariantToPage(variant) {
        const addBtn = document.getElementById('pdpAddToCartBtn');
        const buyBtn = document.getElementById('pdpBuyNowBtn');
        const stockEl = document.getElementById('pdpVariantStock');
        const selectedEl = document.getElementById('pdpVariantSelected');
        const skuEl = document.getElementById('pdpVariantSku');
        const priceNow = document.getElementById('pdpPriceNow');
        const oneTimePrice = document.getElementById('pdpOneTimePrice');
        const stickyPrice = document.getElementById('pdpStickyPrice');
        const priceOld = document.getElementById('pdpPriceOld');
        const priceSave = document.getElementById('pdpPriceSave');
        const discountBadge = document.getElementById('pdpDiscountBadge');
        const cashback = document.getElementById('pdpCashback');

        const stickyCartBtn = document.querySelector('[data-pdp-sticky-action="cart"]');
        const stickyBuyBtn = document.querySelector('[data-pdp-sticky-action="buy"]');

        if (!variant) {
            if (!pdpVariants.length) {
                selectedVariantId = config.selectedVariantId || '';
                const isSimpleAvailable = config.simpleAvailable !== false;
                const simpleStockQty = Number(config.simpleStock ?? 99);
                if (stockEl) {
                    stockEl.textContent = initialAvailable ? (pdpI18n.available || 'Available') : (pdpI18n.outOfStock || 'Out of stock');
                    stockEl.classList.toggle('out', !initialAvailable);
                }
                const qtyInput = document.getElementById('pdpQtyVal');
                if (qtyInput) {
                    qtyInput.max = initialAvailable ? maxCartQty : 1;
                    if (initialAvailable && parseInt(qtyInput.value, 10) > maxCartQty) {
                        qtyInput.value = maxCartQty;
                    }
                }
                if (addBtn) {
                    addBtn.disabled = !initialAvailable;
                    addBtn.textContent = initialAvailable ? (pdpI18n.addToCart || 'Add to Cart') : (pdpI18n.outOfStockTitle || 'Out of Stock');
                }
                if (buyBtn) buyBtn.disabled = !initialAvailable;
                if (stickyCartBtn) stickyCartBtn.disabled = !initialAvailable;
                if (stickyBuyBtn) stickyBuyBtn.disabled = !initialAvailable;
                return;
            }
            if (stockEl) {
                stockEl.textContent = pdpI18n.selectAvailableOptions || 'Select available options';
                stockEl.classList.add('out');
            }
            if (addBtn) {
                addBtn.disabled = true;
                addBtn.textContent = 'Add to Cart';
            }
            if (buyBtn) buyBtn.disabled = true;
            if (stickyCartBtn) stickyCartBtn.disabled = true;
            if (stickyBuyBtn) stickyBuyBtn.disabled = true;
            return;
        }

        selectedVariantId = variant.id;
        if (variant.image) {
            changePdpImage(variant.image, null);
        }
        if (priceNow) priceNow.textContent = formatMoney(variant.price);
        if (oneTimePrice) oneTimePrice.textContent = formatMoney(variant.price);
        if (stickyPrice) stickyPrice.textContent = formatMoney(variant.price);
        if (priceOld) {
            priceOld.textContent = variant.compare_price > variant.price ? formatMoney(variant.compare_price) : '';
            priceOld.classList.toggle('d-none', !(variant.compare_price > variant.price));
        }
        if (priceSave) {
            priceSave.textContent = variant.compare_price > variant.price ?
                formatTemplate(pdpI18n.saveLabelTemplate || 'Save :amount (:percent% Off)', {
                    amount: formatMoney(variant.save_amount),
                    percent: variant.discount_percent
                }) :
                '';
            priceSave.classList.toggle('d-none', !(variant.compare_price > variant.price));
        }
        if (discountBadge) {
            discountBadge.textContent = variant.discount_percent > 0
                ? formatTemplate(pdpI18n.discountBadgeTemplate || ':percent% OFF', { percent: variant.discount_percent })
                : '';
            discountBadge.classList.toggle('d-none', !(variant.discount_percent > 0));
        }
        if (cashback) cashback.textContent = formatTemplate(pdpI18n.earnCoinsTemplate || 'Earn :coins', { coins: variant.coins });
        const coinsModalAmount = document.getElementById('pdpCoinsModalAmount');
        const coinsModalPrice = document.getElementById('pdpCoinsModalPrice');
        if (coinsModalAmount) coinsModalAmount.textContent = String(variant.coins);
        if (coinsModalPrice) coinsModalPrice.textContent = formatMoney(variant.price);
        if (skuEl) skuEl.textContent = `SKU: ${variant.sku}`;
        if (selectedEl) selectedEl.textContent = pdpVariantLabel(variant);
        if (stockEl) {
            stockEl.classList.toggle('out', !variant.available);
            if (variant.available) {
                stockEl.textContent = pdpI18n.available || 'Available';

                // Update Quantity Input Max
                const qtyInput = document.getElementById('pdpQtyVal');
                if (qtyInput) {
                    const maxStock = variant.track_stock ? variant.stock_qty : maxCartQty;
                    qtyInput.max = maxStock;
                    if (parseInt(qtyInput.value) > maxStock) {
                        qtyInput.value = maxStock;
                    }
                }
            } else {
                stockEl.textContent = pdpI18n.outOfStock || 'Out of stock';
            }
        }
        if (addBtn) {
            addBtn.disabled = !variant.available;
            addBtn.textContent = variant.available ? (pdpI18n.addToCart || 'Add to Cart') : (pdpI18n.outOfStockTitle || 'Out of Stock');
        }
        if (buyBtn) buyBtn.disabled = !variant.available;
        if (stickyCartBtn) stickyCartBtn.disabled = !variant.available;
        if (stickyBuyBtn) stickyBuyBtn.disabled = !variant.available;
    }

    function addPdpGuestCartFallback(productId, quantity = 1, variantId = null) {
        const key = 'nb_pending_cart';
        const itemKey = String(Number(productId || 0));
        let items = [];

        try {
            const parsed = JSON.parse(localStorage.getItem(key) || '[]');
            items = Array.isArray(parsed) ? parsed : [];
        } catch (error) {
            items = [];
        }

        const activeVariant = pdpVariants.find(variant => String(variant.id) === String(variantId));
        const meta = {
            ...pdpFallbackCartMeta,
            variant_name: pdpVariantLabel(activeVariant),
            unit_price: Number(activeVariant?.price || pdpFallbackCartMeta.unit_price || 0),
        };
        const variantKey = String(Number(variantId || 0));
        const found = items.find(item =>
            String(Number(item.product_id || 0)) === itemKey &&
            String(Number(item.product_variant_id || 0)) === variantKey
        );

        if (found) {
            found.quantity = Number(found.quantity || 0) + Number(quantity || 1);
            found.product_variant_id = variantId ? Number(variantId) : null;
            found.product_name = meta.product_name;
            found.variant_name = meta.variant_name;
            found.image = meta.image;
            found.unit_price = meta.unit_price;
            found.product_url = meta.product_url;
        } else {
            items.push({
                product_id: Number(productId),
                product_variant_id: variantId ? Number(variantId) : null,
                quantity: Number(quantity || 1),
                ...meta,
            });
        }

        localStorage.setItem(key, JSON.stringify(items));

        const count = items.reduce((sum, item) => sum + Number(item.quantity || 0), 0);
        const cartCount = document.getElementById('cartCount');
        if (cartCount) cartCount.textContent = String(count);
        return true;
    }

    function selectPdpOption(attribute, value) {
        pdpSelectedAttributes[attribute] = value;

        const candidateVariants = pdpVariants.filter(variant => {
            const vVal = getAttrValue(variant.attributes, attribute);
            return vVal !== undefined && String(vVal).toLowerCase().trim() === String(value).toLowerCase().trim();
        });

        let bestVariant = null;
        if (candidateVariants.length > 0) {
            let maxMatches = -1;
            candidateVariants.forEach(variant => {
                let matches = 0;
                Object.keys(variant.attributes || {}).forEach(k => {
                    const selVal = getAttrValue(pdpSelectedAttributes, k);
                    if (selVal !== undefined && String(variant.attributes[k]).toLowerCase().trim() === String(selVal).toLowerCase().trim()) {
                        matches++;
                    }
                });
                if (matches > maxMatches) {
                    maxMatches = matches;
                    bestVariant = variant;
                }
            });
        }

        if (bestVariant) {
            Object.keys(pdpSelectedAttributes).forEach(key => delete pdpSelectedAttributes[key]);
            Object.assign(pdpSelectedAttributes, bestVariant.attributes);
        }

        syncPdpOptionSelects();
        updateVariantAvailability();
        applyVariantToPage(bestVariant || candidateVariants[0] || null);
    }

    async function handleAddToCart(productId, btn) {
        if (btn && btn.dataset.nbAdding === '1') {
            return;
        }

        const variantId = selectedVariantId || null;
        if (pdpVariants.length && !variantId) {
            if (typeof nbToast === 'function') nbToast(pdpI18n.chooseOptionFirst || 'Please choose a product option first.', 'error');
            return;
        }

        const qtyInput = document.getElementById('pdpQtyVal');
        const qty = qtyInput ? parseInt(qtyInput.value, 10) || 1 : 1;

        if (typeof window.addToCart === 'function') {
            if (btn) {
                btn.dataset.nbAdding = '1';
                btn.disabled = true;
            }
            try {
                const added = await window.addToCart(productId, qty, variantId, btn);
                if (added && typeof nbToast === 'function') {
                    nbToast(pdpI18n.addedToast || 'Product added to cart.', 'success');
                } else if (!added && !pdpIsLoggedIn && addPdpGuestCartFallback(productId, qty, variantId)) {
                    if (typeof nbToast === 'function') nbToast(pdpI18n.addedToast || 'Product added to cart.', 'success');
                }
            } finally {
                if (btn) {
                    delete btn.dataset.nbAdding;
                    btn.disabled = false;
                }
            }
        } else {
            if (!pdpIsLoggedIn && addPdpGuestCartFallback(productId, qty, variantId)) {
                if (typeof nbToast === 'function') nbToast(pdpI18n.addedToast || 'Product added to cart.', 'success');
            } else if (typeof nbToast === 'function') {
                nbToast(pdpI18n.cartLoading || 'Cart is still loading. Please try again.', 'warning');
            }
        }
    }

    async function handleBuyNow(productId, btn) {
        if (btn && btn.dataset.nbAdding === '1') {
            return;
        }

        const variantId = selectedVariantId || null;
        if (pdpVariants.length && !variantId) {
            if (typeof nbToast === 'function') nbToast(pdpI18n.chooseOptionFirst || 'Please choose a product option first.', 'error');
            return;
        }

        const qtyInput = document.getElementById('pdpQtyVal');
        const qty = qtyInput ? parseInt(qtyInput.value, 10) || 1 : 1;

        if (typeof window.addToCart === 'function') {
            if (btn) {
                btn.dataset.nbAdding = '1';
                btn.disabled = true;
            }
            try {
                const added = await window.addToCart(productId, qty, variantId, btn);
                if (added && checkoutUrl) {
                    window.location.href = checkoutUrl;
                } else if (!pdpIsLoggedIn && addPdpGuestCartFallback(productId, qty, variantId) && checkoutUrl) {
                    window.location.href = checkoutUrl;
                }
            } finally {
                if (btn) {
                    delete btn.dataset.nbAdding;
                    btn.disabled = false;
                }
            }
        } else {
            if (!pdpIsLoggedIn && addPdpGuestCartFallback(productId, qty, variantId) && checkoutUrl) {
                window.location.href = checkoutUrl;
            } else if (typeof nbToast === 'function') {
                nbToast(pdpI18n.cartLoading || 'Cart is still loading. Please try again.', 'warning');
            }
        }
    }

    window.changePdpImage = changePdpImage;
    window.handleAddToCart = handleAddToCart;
    window.handleBuyNow = handleBuyNow;

    // Star Rating Interaction
    document.querySelectorAll('.star-opt').forEach(star => {
        star.addEventListener('click', function () {
            const val = this.getAttribute('data-val');
            document.getElementById('ratingValue').value = val;

            // Color stars
            document.querySelectorAll('.star-opt').forEach(s => {
                if (s.getAttribute('data-val') <= val) {
                    s.style.color = '#FFD700'; // Gold
                } else {
                    s.style.color = '#ddd';
                }
            });
        });

        star.addEventListener('mouseover', function () {
            const val = this.getAttribute('data-val');
            document.querySelectorAll('.star-opt').forEach(s => {
                if (s.getAttribute('data-val') <= val) {
                    s.style.color = '#FFD700';
                } else {
                    s.style.color = '#ddd';
                }
            });
        });

        star.addEventListener('mouseout', function () {
            const val = document.getElementById('ratingValue').value;
            document.querySelectorAll('.star-opt').forEach(s => {
                if (s.getAttribute('data-val') <= val) {
                    s.style.color = '#FFD700';
                } else {
                    s.style.color = '#ddd';
                }
            });
        });
    });

    // Default set 5 stars
    window.addEventListener('DOMContentLoaded', () => {
        const coinsTrigger = document.getElementById('pdpCoinsTrigger');
        const coinsModal = document.getElementById('pdpCoinsModal');
        const coinsCloseButtons = coinsModal?.querySelectorAll('[data-close-coins-modal]') || [];
        const closeCoinsModal = () => {
            if (!coinsModal || coinsModal.hidden) return;
            coinsModal.hidden = true;
            coinsModal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            coinsTrigger?.focus();
        };

        if (coinsTrigger && coinsModal) {
            coinsTrigger.addEventListener('click', () => {
                coinsModal.hidden = false;
                coinsModal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
                coinsModal.querySelector('.pdp-coins-close')?.focus();
            });
            coinsCloseButtons.forEach(button => button.addEventListener('click', closeCoinsModal));
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') closeCoinsModal();
            });
        }

        const couponTrigger = document.getElementById('pdpCouponTrigger');
        const couponModal = document.getElementById('pdpCouponModal');
        const couponCloseButtons = couponModal?.querySelectorAll('[data-close-coupon-modal]') || [];
        const closeCouponModal = () => {
            if (!couponModal || couponModal.hidden) return;
            couponModal.hidden = true;
            couponModal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            couponTrigger?.focus();
        };

        if (couponTrigger && couponModal) {
            couponTrigger.addEventListener('click', () => {
                couponModal.hidden = false;
                couponModal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
                couponModal.querySelector('.pdp-coins-close')?.focus();
            });
            couponCloseButtons.forEach(button => button.addEventListener('click', () => {
                const couponCode = button.dataset.couponCode || '';
                if (button.classList.contains('pdp-coupon-apply') && couponCode && typeof nbToast === 'function') {
                    nbToast(formatTemplate(pdpI18n.couponAppliedTemplate || 'Use :code at checkout.', { code: couponCode }), 'info');
                }
                closeCouponModal();
            }));
            document.addEventListener('keydown', event => {
                if (event.key === 'Escape') closeCouponModal();
            });
        }

        const purchaseOptions = document.querySelectorAll('input[name="pdpPurchaseOption"]');
        const purchaseOptionLabels = document.querySelectorAll('[data-pdp-purchase-option]');
        const subscriptionPanel = document.getElementById('pdpSubscriptionPanel');
        const subscriptionPlanLabels = document.querySelectorAll('[data-pdp-subscription-plan]');
        const subscriptionSummary = document.getElementById('pdpSubscriptionSummary');
        const planDeliveries = subscriptionSummary?.querySelector('[data-plan-deliveries]');
        const planTotal = subscriptionSummary?.querySelector('[data-plan-total]');
        const planSaving = subscriptionSummary?.querySelector('[data-plan-saving]');
        const planRows = Array.from(subscriptionSummary?.querySelectorAll('[data-plan-row]') || []);
        const stickyPurchaseType = document.querySelector('[data-pdp-sticky-purchase-type]');
        const syncPurchaseOption = () => {
            const subscriptionSelected = isSubscriptionPreviewSelected();
            purchaseOptionLabels.forEach(label => {
                const input = label.querySelector('input[name="pdpPurchaseOption"]');
                label.classList.toggle('selected', Boolean(input?.checked));
            });
            if (subscriptionPanel) subscriptionPanel.hidden = !subscriptionSelected;
            if (stickyPurchaseType) {
                stickyPurchaseType.textContent = subscriptionSelected
                    ? (pdpI18n.subscriptionPreview || 'Subscription checkout')
                    : (pdpI18n.oneTimePurchase || 'One-time purchase');
            }
        };
        purchaseOptions.forEach(input => input.addEventListener('change', syncPurchaseOption));
        syncPurchaseOption();
        document.querySelector('[data-pdp-subscribe-cta]')?.addEventListener('click', event => {
            event.preventDefault();
            const subscribeOption = document.querySelector('input[name="pdpPurchaseOption"][value="subscribe"]');
            subscribeOption?.click();
            document.getElementById('pdp-purchase-options')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            subscribeOption?.focus({ preventScroll: true });
        });
        const syncSubscriptionPlan = () => {
            let selectedPlan = null;

            subscriptionPlanLabels.forEach(plan => {
                const input = plan.querySelector('input[name="pdpSubscriptionPlan"]');
                const selected = Boolean(input?.checked);
                plan.classList.toggle('selected', selected);
                if (selected) selectedPlan = plan;
            });

            const subscriptionCta = document.getElementById('pdpSubscriptionCta');
            if (subscriptionCta && selectedPlan) {
                const m1 = selectedPlan.dataset.planM1 || '0';
                subscriptionCta.textContent = formatTemplate(pdpI18n.startSubscriptionTemplate || 'Start subscription · Month 1 :amount', {
                    amount: formatMoney(m1)
                });
            }

            if (!subscriptionSummary) return;
            subscriptionSummary.hidden = !selectedPlan;
            if (!selectedPlan) return;

            const months = Math.max(1, Number(selectedPlan.dataset.planMonths || 0));
            const m1 = selectedPlan.dataset.planM1 || '';
            const monthly = selectedPlan.dataset.planMonthly || '';
            planDeliveries.textContent = formatTemplate(pdpI18n.monthlyDeliveriesTemplate || ':count monthly deliveries', { count: months });
            planTotal.textContent = formatMoney(selectedPlan.dataset.planTotal);
            planSaving.textContent = formatTemplate(pdpI18n.planSavingTemplate || 'You save :amount compared with MRP', {
                amount: formatMoney(selectedPlan.dataset.planSaving)
            });

            const rowsContainer = subscriptionSummary.querySelector('.pdp-subscription-summary-rows');
            if (rowsContainer) {
                rowsContainer.innerHTML = Array.from({ length: months }, (_, idx) => {
                    const monthNum = idx + 1;
                    const label = monthNum === 1
                        ? (pdpI18n.month1Today || 'Month 1 (starts next month)')
                        : formatTemplate(pdpI18n.monthNTemplate || 'Month :number', { number: monthNum });
                    const amount = monthNum === 1 ? m1 : monthly;
                    return `<div data-plan-row="${monthNum}"><span>${label}</span><strong>${formatMoney(amount)}</strong></div>`;
                }).join('');
            }
        };

        const subscriptionCtaBtn = document.getElementById('pdpSubscriptionCta');
        if (subscriptionCtaBtn) {
            subscriptionCtaBtn.addEventListener('click', function (e) {
                e.preventDefault();
                const selectedPlanInput = document.querySelector('input[name="pdpSubscriptionPlan"]:checked');
                if (!selectedPlanInput) {
                    if (typeof nbAlert === 'function') {
                        nbAlert(pdpI18n.selectPlan || 'Please select a subscription plan.', { title: pdpI18n.selectPlanTitle || 'Select Plan', type: 'warning' });
                    } else if (typeof nbToast === 'function') {
                        nbToast(pdpI18n.selectPlan || 'Please select a subscription plan.', 'error');
                    }
                    return;
                }
                const planId = selectedPlanInput.value;
                const months = selectedPlanInput.dataset.months || '';
                const variantId = selectedVariantId || (pdpVariants && pdpVariants[0] ? pdpVariants[0].id : '');
                if (!variantId) {
                    if (typeof nbToast === 'function') {
                        nbToast(pdpI18n.selectValidVariant || 'Please select a valid product variant.', 'error');
                    }
                    return;
                }
                const subscribeCheckoutUrl = config.subscribeCheckoutUrl || '';
                if (!subscribeCheckoutUrl) return;
                const params = new URLSearchParams({ variant_id: String(variantId) });
                if (planId) {
                    params.set('plan_id', String(planId));
                } else if (months) {
                    params.set('months', String(months));
                }
                window.location.href = `${subscribeCheckoutUrl}?${params.toString()}`;
            });
        }

        subscriptionPlanLabels.forEach(label => {
            label.querySelector('input[name="pdpSubscriptionPlan"]')?.addEventListener('change', () => {
                subscriptionPlanLabels.forEach(plan => {
                    const input = plan.querySelector('input[name="pdpSubscriptionPlan"]');
                    plan.classList.toggle('selected', Boolean(input?.checked));
                });
                syncSubscriptionPlan();
            });
        });
        syncSubscriptionPlan();

        const stickyPurchaseBar = document.querySelector('[data-pdp-sticky-purchase]');
        if (stickyPurchaseBar) {
            document.querySelectorAll('[data-pdp-sticky-action]').forEach(button => {
                button.addEventListener('click', () => {
                    if (isSubscriptionPreviewSelected()) {
                        const subCta = document.getElementById('pdpSubscriptionCta');
                        if (subCta) {
                            subCta.click();
                            return;
                        }
                    }
                    const targetId = button.dataset.pdpStickyAction === 'buy' ? 'pdpBuyNowBtn' : 'pdpAddToCartBtn';
                    document.getElementById(targetId)?.click();
                });
            });

            const productHero = document.querySelector('.pdp-hero');
            if (productHero && 'IntersectionObserver' in window) {
                const stickyObserver = new IntersectionObserver(([entry]) => {
                    const isVisible = window.scrollY > 120 && !entry.isIntersecting;
                    stickyPurchaseBar.classList.toggle('is-visible', isVisible);
                    stickyPurchaseBar.setAttribute('aria-hidden', String(!isVisible));
                }, { threshold: 0 });
                stickyObserver.observe(productHero);
            }
        }

        const familySection = document.querySelector('[data-pdp-family]');
        if (familySection) {
            const familyTabs = Array.from(familySection.querySelectorAll('[data-family-tab]'));
            const familyPanels = Array.from(familySection.querySelectorAll('[data-family-panel]'));
            const activeFamilyPanel = () => familyPanels.find(panel => !panel.hidden);
            const familyCards = panel => Array.from(panel.querySelectorAll('.pdp-family-card'));
            const familyCardPosition = (track, card) => card.getBoundingClientRect().left - track.getBoundingClientRect().left + track.scrollLeft;

            const updateFamilyPanel = panel => {
                const track = panel.querySelector('[data-family-track]');
                const cards = familyCards(panel);
                const dots = panel.querySelector('[data-family-dots]');
                if (!track || !cards.length || !dots) return;

                if (dots.children.length !== cards.length) {
                    dots.replaceChildren(...cards.map((card, index) => {
                        const dot = document.createElement('button');
                        dot.type = 'button';
                        dot.setAttribute('aria-label', `Show ${card.querySelector('h3')?.textContent.trim() || `item ${index + 1}`}`);
                        dot.addEventListener('click', () => track.scrollTo({
                            left: familyCardPosition(track, cards[index]),
                            behavior: 'smooth'
                        }));
                        return dot;
                    }));
                }

                const currentIndex = cards.reduce((closest, card, index) => {
                    const distance = Math.abs(familyCardPosition(track, card) - track.scrollLeft);
                    const closestDistance = Math.abs(familyCardPosition(track, cards[closest]) - track.scrollLeft);
                    return distance < closestDistance ? index : closest;
                }, 0);
                Array.from(dots.children).forEach((dot, index) => {
                    dot.classList.toggle('is-active', index === currentIndex);
                    dot.setAttribute('aria-current', String(index === currentIndex));
                });

                const canScroll = track.scrollWidth > track.clientWidth + 2;
                panel.querySelectorAll('[data-family-move]').forEach(button => {
                    const direction = Number(button.dataset.familyMove);
                    button.disabled = !canScroll || (direction < 0 ? currentIndex === 0 : currentIndex === cards.length - 1);
                });
            };

            const activateFamilyTab = tab => {
                const selectedType = tab.dataset.familyTab;
                familyTabs.forEach(item => {
                    const selected = item === tab;
                    item.setAttribute('aria-selected', String(selected));
                    item.tabIndex = selected ? 0 : -1;
                });
                familyPanels.forEach(panel => {
                    panel.hidden = panel.dataset.familyPanel !== selectedType;
                });
                const panel = activeFamilyPanel();
                const track = panel?.querySelector('[data-family-track]');
                if (track) track.scrollLeft = 0;
                if (panel) updateFamilyPanel(panel);
            };

            familyTabs.forEach((tab, index) => {
                tab.addEventListener('click', () => activateFamilyTab(tab));
                tab.addEventListener('keydown', event => {
                    if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
                    event.preventDefault();
                    const nextIndex = (index + (event.key === 'ArrowRight' ? 1 : -1) + familyTabs.length) % familyTabs.length;
                    activateFamilyTab(familyTabs[nextIndex]);
                    familyTabs[nextIndex].focus();
                });
            });

            familyPanels.forEach(panel => {
                panel.querySelectorAll('[data-family-move]').forEach(button => {
                    button.addEventListener('click', () => {
                        const track = panel.querySelector('[data-family-track]');
                        const cards = familyCards(panel);
                        if (!track || !cards.length) return;
                        const currentIndex = cards.reduce((closest, card, index) => {
                            const distance = Math.abs(familyCardPosition(track, card) - track.scrollLeft);
                            const closestDistance = Math.abs(familyCardPosition(track, cards[closest]) - track.scrollLeft);
                            return distance < closestDistance ? index : closest;
                        }, 0);
                        const nextIndex = Math.max(0, Math.min(cards.length - 1, currentIndex + Number(button.dataset.familyMove)));
                        track.scrollTo({ left: familyCardPosition(track, cards[nextIndex]), behavior: 'smooth' });
                    });
                });

                panel.querySelector('[data-family-track]')?.addEventListener('scroll', () => {
                    if (!panel.hidden) window.requestAnimationFrame(() => updateFamilyPanel(panel));
                }, { passive: true });
            });

            const initialFamilyPanel = activeFamilyPanel();
            if (initialFamilyPanel) updateFamilyPanel(initialFamilyPanel);

            const normalizeFamilyAttrMap = attrs => {
                if (!attrs || typeof attrs !== 'object' || Array.isArray(attrs)) return {};
                return Object.entries(attrs).reduce((acc, [key, value]) => {
                    const cleanKey = String(key ?? '').trim();
                    const cleanVal = String(value ?? '').trim();
                    if (cleanKey && cleanVal !== '') acc[cleanKey] = cleanVal;
                    return acc;
                }, {});
            };

            const formatFamilyVariantLabel = variant => {
                const attrs = normalizeFamilyAttrMap(variant?.attributes);
                const parts = Object.entries(attrs).map(([k, v]) => `${k}: ${v}`);
                return parts.join(' / ') || String(variant?.name || '').trim();
            };

            const addFamilyGuestCartFallback = (card, productId, variantId) => {
                const key = 'nb_pending_cart';
                let items = [];
                try {
                    const parsed = JSON.parse(localStorage.getItem(key) || '[]');
                    items = Array.isArray(parsed) ? parsed : [];
                } catch (_) {
                    items = [];
                }

                const productKey = String(Number(productId || 0));
                const variantKey = String(Number(variantId || 0));
                const meta = {
                    product_name: card.dataset.productName || pdpFallbackCartMeta.product_name || 'Product',
                    variant_name: variantId ? (card.dataset.selectedVariantLabel || '') : '',
                    image: card.dataset.productImage || defaultProductImage,
                    unit_price: Number(card.dataset.selectedVariantPrice || 0),
                    product_url: card.dataset.productUrl || window.location.pathname,
                };

                const found = items.find(it =>
                    String(Number(it.product_id || 0)) === productKey &&
                    String(Number(it.product_variant_id || 0)) === variantKey
                );
                if (found) {
                    found.quantity = Number(found.quantity || 0) + 1;
                    found.product_name = meta.product_name;
                    found.variant_name = meta.variant_name;
                    found.image = meta.image;
                    found.unit_price = meta.unit_price;
                    found.product_url = meta.product_url;
                } else {
                    items.push({
                        product_id: Number(productId),
                        product_variant_id: variantId ? Number(variantId) : null,
                        quantity: 1,
                        ...meta,
                    });
                }

                localStorage.setItem(key, JSON.stringify(items));
                const cartCountEl = document.getElementById('cartCount');
                if (cartCountEl) {
                    const totalCount = items.reduce((sum, it) => sum + Number(it.quantity || 0), 0);
                    cartCountEl.textContent = String(totalCount);
                }
                return true;
            };

            familySection.querySelectorAll('[data-family-card]').forEach(card => {
                const selects = Array.from(card.querySelectorAll('[data-family-select]'));
                const priceEl = card.querySelector('[data-family-price]');
                const addBtn = card.querySelector('[data-family-add-btn]');
                const variants = (() => {
                    try {
                        const parsed = JSON.parse(card.dataset.variants || '[]');
                        return Array.isArray(parsed) ? parsed : [];
                    } catch (_) {
                        return [];
                    }
                })();

                const syncCardWithVariant = variant => {
                    if (!variant) return;
                    const price = Number(variant.price || 0);
                    const comparePrice = Number(variant.compare_price || 0);
                    const isAvailable = !!variant.available;
                    const attrs = normalizeFamilyAttrMap(variant.attributes);

                    card.dataset.selectedVariantId = String(variant.id || '');
                    card.dataset.selectedVariantLabel = formatFamilyVariantLabel(variant);
                    card.dataset.selectedVariantPrice = String(price);

                    selects.forEach(select => {
                        const attrKey = String(select.dataset.attribute || '').trim();
                        if (!attrKey || attrKey.startsWith('__static_')) return;

                        const matchedKey = Object.keys(attrs).find(k => k.toLowerCase() === attrKey.toLowerCase());
                        if (matchedKey) {
                            const matchingOpt = Array.from(select.options).find(
                                opt => String(opt.value).trim().toLowerCase() === String(attrs[matchedKey]).trim().toLowerCase()
                            );
                            if (matchingOpt) select.value = matchingOpt.value;
                        }
                    });

                    if (priceEl) {
                        const formattedPrice = formatMoney(price);
                        const formattedCompare = comparePrice > price
                            ? ` <s>${formatMoney(comparePrice)}</s>`
                            : '';
                        priceEl.innerHTML = `<strong>${formattedPrice}</strong>${formattedCompare}`;
                    }

                    if (addBtn) {
                        addBtn.disabled = !isAvailable;
                        addBtn.textContent = isAvailable ? (pdpI18n.addToCartPlus || 'Add to cart +') : (pdpI18n.outOfStockTitle || 'Out of Stock');
                    }
                };

                card.addEventListener('nb:variant-added', event => {
                    if (event?.detail?.variant) {
                        syncCardWithVariant(event.detail.variant);
                    }
                });

                selects.forEach(select => {
                    select.addEventListener('change', () => {
                        if (!variants.length) return;
                        const attrKey = String(select.dataset.attribute || '').trim();
                        if (!attrKey || attrKey.startsWith('__static_')) return;

                        const desiredEntries = selects
                            .map(sel => [String(sel.dataset.attribute || '').trim(), String(sel.value || '').trim()])
                            .filter(([k, v]) => k && !k.startsWith('__static_') && v !== '');

                        const exactMatch = variants.find(v => {
                            const vAttrs = normalizeFamilyAttrMap(v.attributes);
                            return desiredEntries.every(([k, val]) => {
                                const foundKey = Object.keys(vAttrs).find(vk => vk.toLowerCase() === k.toLowerCase());
                                return foundKey && String(vAttrs[foundKey]).toLowerCase() === val.toLowerCase();
                            });
                        });

                        if (exactMatch) {
                            syncCardWithVariant(exactMatch);
                            return;
                        }

                        const changedVal = String(select.value || '').trim().toLowerCase();
                        const byChangedKey = variants.filter(v => {
                            const vAttrs = normalizeFamilyAttrMap(v.attributes);
                            const foundKey = Object.keys(vAttrs).find(vk => vk.toLowerCase() === attrKey.toLowerCase());
                            return foundKey && String(vAttrs[foundKey]).toLowerCase() === changedVal;
                        });
                        const fallbackMatch = byChangedKey.find(v => v.available) || byChangedKey[0] || null;
                        if (fallbackMatch) syncCardWithVariant(fallbackMatch);
                    });
                });

                if (addBtn) {
                    addBtn.addEventListener('click', async () => {
                        const productId = card.dataset.productId;
                        const variantId = card.dataset.selectedVariantId || null;
                        if (!productId || addBtn.disabled) return;

                        if (typeof window.openVariantModal === 'function' && window.openVariantModal(card, addBtn)) {
                            return;
                        }

                        const origText = addBtn.textContent;
                        addBtn.disabled = true;
                        addBtn.textContent = pdpI18n.adding || 'Adding...';

                        let added = false;
                        try {
                            if (typeof window.addToCart === 'function') {
                                added = await window.addToCart(productId, 1, variantId, addBtn);
                                if (!added && !pdpIsLoggedIn) {
                                    added = addFamilyGuestCartFallback(card, productId, variantId);
                                }
                            } else if (!pdpIsLoggedIn) {
                                added = addFamilyGuestCartFallback(card, productId, variantId);
                            }
                        } finally {
                            if (added) {
                                addBtn.textContent = pdpI18n.added || 'Added ✓';
                                if (typeof nbToast === 'function') nbToast(pdpI18n.addedShortToast || 'Added to cart!', 'success');
                                setTimeout(() => {
                                    addBtn.textContent = origText;
                                    addBtn.disabled = false;
                                }, 1200);
                            } else {
                                addBtn.textContent = origText;
                                addBtn.disabled = false;
                                if (typeof nbToast === 'function') nbToast(pdpI18n.unableToAdd || 'Unable to add item to cart.', 'warning');
                            }
                        }
                    });
                }
            });
        }

        const addToCartBtn = document.getElementById('pdpAddToCartBtn');
        if (addToCartBtn && !addToCartBtn.dataset.nbBound) {
            addToCartBtn.dataset.nbBound = '1';
            addToCartBtn.addEventListener('click', function(e) {
                e.preventDefault();
                if (isSubscriptionPreviewSelected()) {
                    const subCta = document.getElementById('pdpSubscriptionCta');
                    if (subCta) {
                        subCta.click();
                        return;
                    }
                }
                handleAddToCart(config.productId, this);
            });
        }

        const buyNowBtn = document.getElementById('pdpBuyNowBtn');
        if (buyNowBtn && !buyNowBtn.dataset.nbBound) {
            buyNowBtn.dataset.nbBound = '1';
            buyNowBtn.addEventListener('click', function(e) {
                e.preventDefault();
                if (isSubscriptionPreviewSelected()) {
                    const subCta = document.getElementById('pdpSubscriptionCta');
                    if (subCta) {
                        subCta.click();
                        return;
                    }
                }
                handleBuyNow(config.productId, this);
            });
        }

        document.querySelectorAll('[data-pdp-variant-select]').forEach(select => {
            select.addEventListener('change', () => selectPdpOption(select.dataset.attribute, select.value));
        });
        const initialVariant = findMatchingVariant() || pdpVariants[0] || null;
        if (initialVariant && initialVariant.attributes) {
            Object.assign(pdpSelectedAttributes, initialVariant.attributes);
        }
        syncPdpOptionSelects();
        updateVariantAvailability();
        if (pdpVariants.length) {
            applyVariantToPage(initialVariant);
        } else {
            applyVariantToPage(null);
        }
        initPdpGallerySwipe();

        const defaultVal = 5;
        document.querySelectorAll('.star-opt').forEach(s => {
            if (s.getAttribute('data-val') <= defaultVal) {
                s.style.color = '#FFD700';
            }
        });

        // PDP Quantity Logic
        const qtyVal = document.getElementById('pdpQtyVal');
        const qtyPlus = document.getElementById('pdpQtyPlus');
        const qtyMinus = document.getElementById('pdpQtyMinus');

        if (qtyVal && qtyPlus && qtyMinus) {
            qtyPlus.addEventListener('click', () => {
                const max = parseInt(qtyVal.max, 10) || maxCartQty;
                const current = parseInt(qtyVal.value, 10) || 1;
                if (current < max) {
                    qtyVal.value = current + 1;
                } else if (typeof nbToast === 'function') {
                    nbToast(formatTemplate(pdpI18n.stockLimitWarning || 'Only :max units available in stock.', { max }), 'warning');
                }
            });

            qtyMinus.addEventListener('click', () => {
                const current = parseInt(qtyVal.value) || 1;
                if (current > 1) {
                    qtyVal.value = current - 1;
                }
            });
        }

        const featureSlider = document.getElementById('flavorRow');
        const sliderShell = featureSlider?.closest('.feature-slider-shell');
        if (featureSlider && sliderShell) {
            const scrollByCard = direction => {
                const firstCard = featureSlider.querySelector('.flavor-opt');
                const distance = firstCard ? firstCard.getBoundingClientRect().width + 10 : 142;
                featureSlider.scrollBy({
                    left: direction * distance,
                    behavior: 'smooth',
                });
            };

            sliderShell.querySelector('.feature-slider-prev')?.addEventListener('click', () => scrollByCard(-
                1));
            sliderShell.querySelector('.feature-slider-next')?.addEventListener('click', () => scrollByCard(1));
        }
    });
})();

// --- Return Modal Logic ---
window.initNbReturnModal = function (config) {
    const overlay = document.getElementById("nbRetModalOverlay");
    const openBtn = document.getElementById("nbRetModalOpenBtn");
    const closeBtn = document.getElementById("nbRetModalCloseBtn");
    const form = document.getElementById("returnRequestForm");
    const orderSelect = document.getElementById("returnOrderSelect");

    if (!overlay || !openBtn || !closeBtn || !form || !orderSelect) return;

    let deliveredReturnOrders = [];

    function openModal() {
        overlay.style.display = "flex";
        setTimeout(() => overlay.classList.add("show"), 10);
    }

    function closeModal() {
        overlay.classList.remove("show");
        setTimeout(() => overlay.style.display = "none", 300);
    }

    openBtn.addEventListener("click", openModal);
    closeBtn.addEventListener("click", closeModal);
    overlay.addEventListener("click", (e) => {
        if (e.target === overlay) closeModal();
    });

    function renderReturns(returns) {
        const container = document.getElementById("myReturnsContainer");
        if (!container) return;
        if (!returns.length) {
            container.innerHTML = "<p>No return requests found.</p>";
            return;
        }

        container.innerHTML = returns.map(function (item) {
            const orderNumber = item.order ? item.order.order_number : "-";
            const qty = (item.items || []).reduce(function (sum, line) { return sum + Number(line.quantity || 0); }, 0);
            return `<div style="padding:10px 0;border-bottom:1px solid var(--line,#eee);">
            <p><strong>${item.return_number}</strong> - ${String(item.status || "").toUpperCase()}</p>
            <p style="font-size:.82rem;color:var(--mu,#666)">Order: ${orderNumber}${qty ? ` - Qty: ${qty}` : ""}</p>
            </div>`;
        }).join("");
    }

    function renderDeliveredOrders(orders) {
        const delivered = orders.filter(function (order) {
            return order.status === "delivered" && (order.items || []).some(function (item) {
                return Number(item.returnable_quantity || 0) > 0;
            });
        });
        deliveredReturnOrders = delivered;
        orderSelect.innerHTML = "<option value=\"\">Select Delivered Order</option>";
        delivered.forEach(function (order) {
            const option = document.createElement("option");
            option.value = order.id;
            option.textContent = `${order.order_number} - \u20B9${Number(order.grand_total || 0).toFixed(2)}`;
            orderSelect.appendChild(option);
        });
        renderReturnItemsForOrder("");
    }

    function renderReturnItemsForOrder(orderId) {
        const wrap = document.getElementById("returnItemsContainer");
        if (!wrap) return;

        const order = deliveredReturnOrders.find(function (item) {
            return String(item.id) === String(orderId);
        });

        if (!order) {
            wrap.innerHTML = "";
            return;
        }

        const items = (order.items || []).filter(function (item) {
            return Number(item.returnable_quantity || 0) > 0;
        });

        if (!items.length) {
            wrap.innerHTML = "<p style=\"font-size:.85rem;color:var(--mu,#666);\">No returnable quantity left for this order.</p>";
            return;
        }

        wrap.innerHTML = `
            <div style="font-size:.86rem;font-weight:900;color:var(--dk);margin-bottom:8px;">Select quantity to return</div>
            ${items.map(function (item) {
            const maxQty = Number(item.returnable_quantity || 0);
            const returnedQty = Number(item.returned_quantity || 0);
            return `<div class="nb-ret-item-row">
                <div class="nb-ret-item-details">
                <div class="nb-ret-item-title">${item.product_name || "Product"}</div>
                <div class="nb-ret-item-meta">Purchased: ${item.quantity || 0}${returnedQty ? ` - Already requested: ${returnedQty}` : ""}</div>
                </div>
                <input type="number" class="nb-ret-qty-input" data-order-item-id="${item.id}" min="0" max="${maxQty}" value="0" aria-label="Return quantity for ${item.product_name || "product"}">
            </div>`;
        }).join("")}
        `;
    }

    async function loadReturnData() {
        const [ordersResponse, returnsResponse] = await Promise.all([
            fetch(config.ordersUrl, { headers: { "Accept": "application/json" } }),
            fetch(config.returnsUrl, { headers: { "Accept": "application/json" } })
        ]);

        if (ordersResponse.ok) {
            const ordersPayload = await ordersResponse.json();
            renderDeliveredOrders(ordersPayload.data || []);
        }

        if (returnsResponse.ok) {
            const returnsPayload = await returnsResponse.json();
            renderReturns(returnsPayload.data || []);
        }
    }

    async function submitReturnRequest(event) {
        event.preventDefault();
        const orderId = orderSelect.value;
        const reason = document.getElementById("returnReasonSelect").value;
        const comments = document.getElementById("returnCommentsInput").value.trim();
        const attachments = document.getElementById("returnAttachmentsInput").files;
        const message = document.getElementById("returnFormMessage");
        const selectedItems = Array.from(document.querySelectorAll(".nb-ret-qty-input"))
            .map(function (input) {
                return {
                    order_item_id: input.getAttribute("data-order-item-id"),
                    quantity: Number(input.value || 0),
                    max: Number(input.max || 0)
                };
            })
            .filter(function (item) {
                return item.order_item_id && item.quantity > 0;
            });

        if (!orderId || !reason) {
            message.textContent = "Please select an order and a return reason.";
            return;
        }
        if (!selectedItems.length) {
            message.textContent = "Please enter return quantity for at least one product.";
            return;
        }
        const invalidQty = selectedItems.find(function (item) {
            return item.quantity > item.max;
        });
        if (invalidQty) {
            message.textContent = "Return quantity cannot be greater than purchased quantity left.";
            return;
        }

        const formData = new FormData();
        formData.append("reason", reason);
        if (comments) formData.append("comments", comments);
        selectedItems.forEach(function (item, index) {
            formData.append(`items[${index}][order_item_id]`, item.order_item_id);
            formData.append(`items[${index}][quantity]`, item.quantity);
        });

        for (let i = 0; i < attachments.length; i++) {
            formData.append("attachments[]", attachments[i]);
        }

        message.textContent = "Submitting...";

        const response = await fetch(config.createReturnUrlTemplate.replace("__ORDER_ID__", orderId), {
            method: "POST",
            headers: {
                "Accept": "application/json",
                "X-CSRF-TOKEN": config.csrfToken
            },
            body: formData
        });

        if (!response.ok) {
            const payload = await response.json().catch(function () { return {}; });
            message.textContent = payload.message || "Unable to submit return request.";
            return;
        }

        message.textContent = "Return request submitted successfully.";
        setTimeout(() => {
            closeModal();
            message.textContent = "";
            document.getElementById("returnReasonSelect").value = "";
            document.getElementById("returnCommentsInput").value = "";
            document.getElementById("returnAttachmentsInput").value = "";
            orderSelect.value = "";
            renderReturnItemsForOrder("");
        }, 1500);

        await loadReturnData();
    }

    form.addEventListener("submit", submitReturnRequest);
    orderSelect.addEventListener("change", function () {
        renderReturnItemsForOrder(this.value);
    });

    loadReturnData();
};


window.addEventListener("DOMContentLoaded", () => {
    // --- Order Details Return Modal ---
    const orderRetOverlay = document.getElementById("orderDetailReturnModalOverlay");
    const orderRetForm = document.getElementById("orderDetailReturnForm");
    const orderRetErrorEl = document.getElementById("returnQuantityError");

    // We bind open/close globally if there are triggers.
    window.openOrderDetailReturnModal = function () {
        if (orderRetOverlay) {
            orderRetOverlay.classList.remove("d-none");
            orderRetOverlay.style.display = "flex";
            setTimeout(() => orderRetOverlay.classList.add("show"), 10);
        }
    };

    window.closeOrderDetailReturnModal = function () {
        if (orderRetOverlay) {
            orderRetOverlay.classList.remove("show");
            setTimeout(() => {
                orderRetOverlay.style.display = "none";
                orderRetOverlay.classList.add("d-none");
            }, 300);
        }
    };

    if (orderRetOverlay) {
        orderRetOverlay.addEventListener("click", (e) => {
            if (e.target === orderRetOverlay) window.closeOrderDetailReturnModal();
        });
    }

    if (orderRetForm) {
        orderRetForm.addEventListener("submit", function (event) {
            let hasQuantity = false;

            this.querySelectorAll("[data-return-line]").forEach((line) => {
                const hiddenInput = line.querySelector("[data-return-hidden]");
                const qtyInput = line.querySelector("[data-return-qty]");
                const qty = Number(qtyInput.value || 0);
                const max = Number(qtyInput.max || 0);

                qtyInput.value = Math.max(0, Math.min(qty, max));

                if (Number(qtyInput.value) > 0) {
                    hasQuantity = true;
                    hiddenInput.disabled = false;
                    qtyInput.disabled = false;
                } else {
                    hiddenInput.disabled = true;
                    qtyInput.disabled = true;
                }
            });

            if (!hasQuantity) {
                event.preventDefault();
                this.querySelectorAll("[data-return-hidden], [data-return-qty]").forEach((input) => {
                    input.disabled = false;
                });
                if (orderRetErrorEl) {
                    orderRetErrorEl.style.display = "block";
                }
            }
        });
    }
});



/* --- ABOUT US JS --- */
(function () {
    // Scroll Reveal
    const revObs = new IntersectionObserver(entries => {
        entries.forEach(e => {
            if (e.isIntersecting) {
                e.target.classList.add('visible');
                revObs.unobserve(e.target);
            }
        });
    }, {
        threshold: 0.1
    });
    document.querySelectorAll('.about-reveal').forEach(r => revObs.observe(r));

    // Counter animation
    const countObs = new IntersectionObserver(entries => {
        entries.forEach(e => {
            if (!e.isIntersecting) return;
            const el = e.target;
            const raw = el.textContent;
            const hasK = raw.includes('K');
            const hasStar = raw.includes('★');
            const hasPct = raw.includes('%');
            const num = parseFloat(raw.replace(/[^0-9.]/g, ''));
            let start = 0;
            const dur = 1600,
                steps = 60,
                inc = num / steps;
            const iv = setInterval(() => {
                start = Math.min(start + inc, num);
                let display = Number.isInteger(num) ? Math.round(start) : start.toFixed(1);
                if (hasK) display += 'K+';
                else if (hasStar) display += '★';
                else if (hasPct) display += '%';
                else display += '+';
                el.textContent = display;
                if (start >= num) clearInterval(iv);
            }, dur / steps);
            countObs.unobserve(el);
        });
    }, {
        threshold: 0.5
    });
    document.querySelectorAll('.hstat-num').forEach(el => countObs.observe(el));

    // Accordion toggle function

    function toggleAboutUsAccordion(header) {
        const item = header.closest('.acc-item');
        const isOpen = item.classList.contains('open');
        document.querySelectorAll('.acc-item.open').forEach(el => el.classList.remove('open'));
        if (!isOpen) item.classList.add('open');
    }

    window.toggleAboutUsAccordion = toggleAboutUsAccordion;
})();


/* ==========================================================================
   Cart Page: Items, Quantity Updates, Guest Cart Rendering
   ========================================================================== */
(function () {
    function readCartPageConfig() {
        if (window.cartPageConfig) {
            return window.cartPageConfig;
        }

        const configEl = document.getElementById('nbCartPageConfig');
        if (!configEl) {
            return {};
        }

        try {
            return JSON.parse(configEl.textContent || '{}');
        } catch (error) {
            console.warn('Unable to parse cart page config.', error);
            return {};
        }
    }

    const cartPageConfig = readCartPageConfig();
    if (!cartPageConfig.enabled) return;
    const { cartUrl, deleteTemplate, updateTemplate, csrf } = cartPageConfig;

    /* ── helpers ── */
    function money(v) {
        return `Rs. ${Number(v || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
    }

    function clampQty(v, maxStock) {
        let qty = Math.max(1, parseInt(v, 10) || 1);
        if (maxStock != null && Number.isFinite(maxStock) && maxStock > 0) {
            qty = Math.min(qty, maxStock);
        }
        return qty;
    }

    function normalizeImage(src) {
        if (!src) return '/img/product2.png';
        if (src.startsWith('http://') || src.startsWith('https://') || src.startsWith('/')) return src;
        return `/${src.replace(/^\/+/, '')}`;
    }

    function storageImageUrl(path) {
        if (!path) return '';
        const value = String(path);
        if (value.startsWith('http://') || value.startsWith('https://') || value.startsWith('/')) return value;
        return `/storage/${value.replace(/^\/+/, '')}`;
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char]));
    }

    function cartItemImage(item) {
        return normalizeImage(
            storageImageUrl(item?.product?.card_image_path) ||
            storageImageUrl(item?.product_variant?.image_path) ||
            storageImageUrl(item?.product?.primary_image?.image_path) ||
            storageImageUrl(item?.product?.images?.[0]?.image_path) ||
            '/img/product2.png'
        );
    }

    function cartVariantLabel(item) {
        const variant = item?.product_variant || item?.productVariant || null;
        let attributes = variant?.attributes || {};
        if (typeof attributes === 'string') {
            try {
                attributes = JSON.parse(attributes);
            } catch (_) {
                attributes = attributes.trim() ? { Option: attributes } : {};
            }
        }

        const attributeParts = Array.isArray(attributes)
            ? attributes.filter(Boolean).map(value => String(value))
            : Object.entries(attributes)
                .filter(([, value]) => value !== null && value !== undefined && String(value).trim() !== '')
                .map(([name, value]) => `${name}: ${value}`);

        if (attributeParts.length) return attributeParts.join(' / ');

        const variantName = String(variant?.name || item?.variant_name || '').trim();
        if (variantName) return variantName;

        if (item?.product_variant_id) return `Option #${item.product_variant_id}`;

        return [
            item?.product?.flavor ? `Flavour: ${item.product.flavor}` : '',
            item?.product?.pack_size ? `Pack Size: ${item.product.pack_size}` : '',
            item?.product?.age_group ? `Age Group: ${item.product.age_group}` : '',
            item?.product?.dosage ? `Dosage: ${item.product.dosage}` : ''
        ].filter(Boolean).join(' / ');
    }

    /* ── pending (guest) cart helpers ── */
    function getPendingItems() {
        try {
            const raw = localStorage.getItem('nb_pending_cart');
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch (_) { return []; }
    }

    function savePendingItems(items) {
        localStorage.setItem('nb_pending_cart', JSON.stringify(items || []));
    }

    function pendingKey(productId, variantId = null) {
        return `${Number(productId || 0)}::${Number(variantId || 0)}`;
    }

    function removePendingItem(productId, variantId = null) {
        const key = pendingKey(productId, variantId);
        savePendingItems(getPendingItems().filter(it => pendingKey(it.product_id, it.product_variant_id) !== key));
    }

    function updatePendingQty(productId, variantId = null, qty = 1) {
        const key = pendingKey(productId, variantId);
        savePendingItems(getPendingItems().map(it =>
            pendingKey(it.product_id, it.product_variant_id) === key
                ? { ...it, quantity: clampQty(qty) }
                : it
        ));
    }

    /* ── summary ── */
    function setCartSummary(count, total) {
        document.getElementById('cartPageCount').textContent = count;
        document.getElementById('cartPageSubtotal').textContent = money(total);

        const checkoutBtn = document.getElementById('cartCheckoutBtn');
        if (checkoutBtn) {
            const hasItems = Number(count || 0) > 0;
            checkoutBtn.style.opacity = hasItems ? '' : '0.55';
            checkoutBtn.style.pointerEvents = hasItems ? '' : 'none';
            checkoutBtn.setAttribute('aria-disabled', hasItems ? 'false' : 'true');
        }
    }

    /* ── build a cart row DOM element ── */
    function createCartRow(image, name, price, qty, variantLabel = '', maxStock) {
        const effectiveMax = (maxStock != null && Number.isFinite(maxStock) && maxStock > 0) ? maxStock : 999;
        const row = document.createElement('div');
        row.className = 'cart-page-item';
        row.innerHTML = `
                    <div class="cart-page-item-image">
                        <img src="${escapeHtml(image)}" alt="${escapeHtml(name)}" loading="lazy">
                    </div>
                    <div class="cart-page-item-content">
                        <h5>${escapeHtml(name)}</h5>
                        ${variantLabel ? `<div class="cart-page-variant">${escapeHtml(variantLabel)}</div>` : ''}
                        <p class="cart-page-item-price">${money(price)}</p>
                        <div class="cart-page-qty-row">
                            <button type="button" class="cart-page-qty-btn" data-qty-delta="-1" aria-label="Decrease quantity">-</button>
                            <input type="number" min="1" max="${effectiveMax}" class="cart-page-qty-val" value="${clampQty(qty, effectiveMax)}" aria-label="Quantity">
                            <button type="button" class="cart-page-qty-btn" data-qty-delta="1" aria-label="Increase quantity">+</button>
                        </div>
                    </div>
                    <button type="button" class="cart-page-remove-btn" aria-label="Remove item">&times;</button>
                `;
        return row;
    }

    /* ── bind +/- controls on a row ── */
    function bindQtyControls(row, initialQty, onCommit, maxStock) {
        const effectiveMax = (maxStock != null && Number.isFinite(maxStock) && maxStock > 0) ? maxStock : null;
        const qtyRow = row.querySelector('.cart-page-qty-row');
        const input = qtyRow.querySelector('.cart-page-qty-val');
        let currentQty = clampQty(initialQty, effectiveMax);
        let pendingQty = currentQty;
        let saveTimer = null;

        function setSaving(isSaving) {
            qtyRow.classList.toggle('is-updating', isSaving);
            qtyRow.querySelectorAll('.cart-page-qty-btn, .cart-page-qty-val').forEach(el => el.disabled = isSaving);
        }

        async function submit(nextVal, options = {}) {
            const next = clampQty(nextVal, effectiveMax);
            pendingQty = next;
            input.value = next;

            if (saveTimer) {
                clearTimeout(saveTimer);
                saveTimer = null;
            }

            if (next === currentQty) return;

            if (!options.immediate) {
                saveTimer = setTimeout(() => submit(pendingQty, { immediate: true }), 550);
                return;
            }

            setSaving(true);

            try {
                await onCommit(next);
                currentQty = next;
                input.value = next;
            } catch (err) {
                input.value = currentQty;
                pendingQty = currentQty;
                if (typeof nbAlert === 'function') {
                    nbAlert(err.message || 'Unable to update quantity.', { title: 'Update Failed', type: 'error' });
                } else if (typeof nbToast === 'function') {
                    nbToast(err.message || 'Unable to update quantity.', 'error');
                }
            } finally {
                setSaving(false);
            }
        }

        qtyRow.querySelectorAll('.cart-page-qty-btn').forEach(btn => {
            btn.addEventListener('click', e => {
                e.preventDefault();
                submit(clampQty(input.value, effectiveMax) + Number(btn.dataset.qtyDelta || 0));
            });
        });

        input.addEventListener('change', () => submit(input.value));
        input.addEventListener('blur', () => submit(input.value, { immediate: true }));
        input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); submit(input.value, { immediate: true }); } });
    }

    /* ── render guest/pending cart ── */
    function renderPendingCart() {
        const items = getPendingItems();
        const subtotal = items.reduce((s, it) => s + Number(it.unit_price || 0) * Number(it.quantity || 0), 0);
        const totalQty = items.reduce((s, it) => s + Number(it.quantity || 0), 0);

        setCartSummary(totalQty, subtotal);

        const list = document.getElementById('cartPageItems');
        const empty = document.getElementById('cartPageEmpty');
        list.innerHTML = '';

        if (!items.length) { empty.style.display = 'block'; return; }
        empty.style.display = 'none';

        items.forEach(it => {
            const qty = Number(it.quantity || 1);
            const variantLabel = cartVariantLabel(it);
            const row = createCartRow(
                it.image || '/img/product2.png',
                it.product_name || 'Product',
                it.unit_price,
                qty,
                variantLabel
            );

            const maxStock = it.max_stock !== undefined ? it.max_stock : 999;
            bindQtyControls(row, qty, async value => {
                updatePendingQty(it.product_id, it.product_variant_id, value);
                renderPendingCart();
                window.nbSyncHeaderCartFromPage?.();
            }, maxStock);

            row.querySelector('.cart-page-remove-btn').addEventListener('click', () => {
                removePendingItem(it.product_id, it.product_variant_id);
                renderPendingCart();
                window.nbSyncHeaderCartFromPage?.();
            });

            list.appendChild(row);
        });
    }

    /* ── API calls ── */
    async function apiUpdateQty(itemId, qty) {
        const res = await fetch(updateTemplate.replace('__ITEM__', itemId), {
            method: 'PATCH',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {})
            },
            body: JSON.stringify({ quantity: clampQty(qty) })
        });
        if (!res.ok) {
            const p = await res.json().catch(() => ({}));
            throw new Error(p.message || 'Unable to update quantity.');
        }
        return res.json().catch(() => ({}));
    }

    async function apiRemoveItem(itemId) {
        const res = await fetch(deleteTemplate.replace('__ITEM__', itemId), {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {})
            }
        });
        if (!res.ok) {
            const p = await res.json().catch(() => ({}));
            throw new Error(p.message || 'Unable to remove item.');
        }
        return res.json().catch(() => ({}));
    }

    /* ── render authenticated cart ── */
    async function loadCart() {
        const res = await fetch(cartUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' });
        const isGuest = res.status === 401 || res.status === 419 || (res.redirected && /\/login(?:[/?#]|$)/i.test(res.url));

        if (isGuest) { renderPendingCart(); return; }
        if (!res.ok) return;

        const payload = await res.json().catch(() => ({}));
        const items = payload.cart?.items || [];
        const total = payload.pricing?.display_subtotal || 0;
        const totalQty = items.reduce((s, it) => s + Number(it.quantity || 0), 0);

        setCartSummary(totalQty, total);

        const list = document.getElementById('cartPageItems');
        const empty = document.getElementById('cartPageEmpty');
        list.innerHTML = '';

        if (!items.length) { empty.style.display = 'block'; return; }
        empty.style.display = 'none';

        items.forEach(it => {
            const qty = Number(it.quantity || 1);
            const price = it.product_variant ? it.product_variant.display_price : it.product?.display_price;
            const image = cartItemImage(it);
            const variantLabel = cartVariantLabel(it);
            const itemMaxStock = it.available_stock != null ? Number(it.available_stock) : null;

            const row = createCartRow(image, it.product?.name || 'Product', price, qty, variantLabel, itemMaxStock);

            bindQtyControls(row, qty, async value => {
                row.classList.add('is-updating');
                try {
                    await apiUpdateQty(it.id, value);
                    await loadCart();
                    window.nbSyncHeaderCartFromPage?.();
                } finally {
                    row.classList.remove('is-updating');
                }
            }, itemMaxStock);

            row.querySelector('.cart-page-remove-btn').addEventListener('click', async () => {
                row.classList.add('is-updating');
                try {
                    await apiRemoveItem(it.id);
                    await loadCart();
                    window.nbSyncHeaderCartFromPage?.();
                } catch (err) {
                    if (typeof nbAlert === 'function') {
                        nbAlert(err.message || 'Unable to remove item.', { title: 'Remove Failed', type: 'error' });
                    } else if (typeof nbToast === 'function') {
                        nbToast(err.message || 'Unable to remove item.', 'error');
                    }
                    row.classList.remove('is-updating');
                }
            });

            list.appendChild(row);
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const notice = sessionStorage.getItem('nb_cart_notice');
        if (notice) {
            sessionStorage.removeItem('nb_cart_notice');
            if (typeof nbToast === 'function') nbToast(notice, 'warning');
        }
        loadCart();
    });

    document.addEventListener('nb:cart-updated', () => {
        loadCart();
    });
})();

/* --- CHECKOUT PAGE JS --- */
(function () {
    const config = window.NB_CHECKOUT_CONFIG || {};
    if (!config.enabled) return;

    /* ══ STEP NAVIGATION ══ */
    function goToPayment() {
        const addrCard = document.getElementById('addressCard');
        const payCard = document.getElementById('paymentCard');
        const addrBadge = document.getElementById('addrBadge');
        const step2 = document.getElementById('step-addr');
        const step3 = document.getElementById('step-pay');

        addrCard.classList.remove('active-card');
        addrBadge.textContent = '✓';
        addrBadge.classList.add('done-badge');
        step2.classList.remove('active');
        step2.classList.add('done');
        step2.querySelector('.ts-num').textContent = '✓';

        payCard.style.opacity = '1';
        payCard.style.pointerEvents = 'all';
        payCard.classList.add('active-card');
        step3.classList.add('active');

        document.getElementById('progressFill').style.width = '100%';
        document.getElementById('placeOrderWrap').style.display = 'block';

        payCard.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });
    }

    function editSection(sec) {
        if (sec === 'login') {
            if (typeof nbAlert === 'function') {
                nbAlert('Redirecting to login page…', { title: 'Sign In', type: 'info' });
            } else if (typeof nbToast === 'function') {
                nbToast('Redirecting to login page…', 'info');
            }
        }
    }

    /* ══ ADDRESS (BILLING & SHIPPING) ══ */
    const checkoutCitiesUrlTemplate = config.citiesUrlTemplate || '';
    const checkoutStateOptions = Array.isArray(config.states) ? config.states : [];
    const checkoutCitiesCache = new Map();
    const checkoutCityOptionsMap = { billing: [], shipping: [] };
    const checkoutCitiesRequestIdMap = { billing: 0, shipping: 0 };

    const ADDR_SCOPE_FIELDS = {
        billing: {
            firstName: 'firstName',
            lastName: 'lastName',
            phone: 'addressPhone',
            line1: 'addressLine1',
            line2: 'addressLine2',
            pincode: 'newPincode',
            state: 'stateField',
            stateCode: 'stateCodeField',
            stateDropdown: 'stateDropdown',
            city: 'cityField',
            cityDropdown: 'cityDropdown',
            citySpinner: 'citySpinner',
            typeBtnClass: 'addr-type-btn:not(.ship-addr-type-btn)',
            savedList: 'savedAddressList',
        },
        shipping: {
            firstName: 'shipFirstName',
            lastName: 'shipLastName',
            phone: 'shipAddressPhone',
            line1: 'shipAddressLine1',
            line2: 'shipAddressLine2',
            pincode: 'shipNewPincode',
            state: 'shipStateField',
            stateCode: 'shipStateCodeField',
            stateDropdown: 'shipStateDropdown',
            city: 'shipCityField',
            cityDropdown: 'shipCityDropdown',
            citySpinner: 'shipCitySpinner',
            typeBtnClass: 'ship-addr-type-btn',
            savedList: 'savedShippingAddressList',
        },
    };

    function addrField(scope, key) {
        const id = ADDR_SCOPE_FIELDS[scope]?.[key];
        return id ? document.getElementById(id) : null;
    }

    function isShippingSameAsBilling() {
        const el = document.getElementById('shippingSameAsBilling');
        return el ? !!el.checked : true;
    }

    function syncResolvedSelectedAddresses() {
        window.__selectedBillingAddressId = window.__selectedBillingAddressId || '';
        window.__selectedShippingAddressId = window.__selectedShippingAddressId || '';
        window.__selectedAddressId = isShippingSameAsBilling()
            ? window.__selectedBillingAddressId
            : window.__selectedShippingAddressId;
    }

    function toggleShippingSameAsBilling(sameChecked) {
        const section = document.getElementById('shippingAddressSection');
        if (section) {
            section.style.display = sameChecked ? 'none' : 'block';
        }
        syncResolvedSelectedAddresses();
        if (typeof refreshCheckoutSummary === 'function' && isLoggedIn) {
            refreshCheckoutSummary();
        }
    }

    function normalizeLookup(value = '') {
        return String(value || '').trim().toLowerCase();
    }

    function closeCheckoutDropdown(id) {
        const menu = document.getElementById(id);
        if (menu) menu.hidden = true;
    }

    function closeAllCheckoutDropdowns(exceptId = null) {
        ['stateDropdown', 'cityDropdown', 'shipStateDropdown', 'shipCityDropdown'].forEach(id => {
            if (id !== exceptId) closeCheckoutDropdown(id);
        });
    }

    function renderCheckoutDropdown(menuId, options = [], onSelect, searchPlaceholder = 'Search...', selectedValue = '') {
        const menu = document.getElementById(menuId);
        if (!menu) return;

        closeAllCheckoutDropdowns(menuId);
        menu.innerHTML = '';

        const searchWrap = document.createElement('div');
        searchWrap.className = 'checkout-combobox-search-wrap';
        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'checkout-combobox-search';
        searchInput.placeholder = searchPlaceholder;
        searchInput.autocomplete = 'off';
        searchWrap.appendChild(searchInput);
        menu.appendChild(searchWrap);

        const listWrap = document.createElement('div');
        listWrap.className = 'checkout-combobox-list';
        menu.appendChild(listWrap);

        let visibleOptions = [];
        let activeIndex = -1;

        const updateActiveOption = (nextIndex, scrollIntoView = false) => {
            const buttons = listWrap.querySelectorAll('.checkout-combobox-option');
            if (!buttons.length) {
                activeIndex = -1;
                return;
            }
            activeIndex = Math.max(0, Math.min(nextIndex, buttons.length - 1));
            buttons.forEach((b, idx) => b.classList.toggle('active', idx === activeIndex));
            if (scrollIntoView && buttons[activeIndex]) {
                buttons[activeIndex].scrollIntoView({ block: 'nearest' });
            }
        };

        const drawList = (filterText = '') => {
            listWrap.innerHTML = '';
            const target = normalizeLookup(filterText);
            const normalizedSelected = normalizeLookup(selectedValue);
            visibleOptions = !target
                ? options
                : options.filter(opt => normalizeLookup(opt.name || opt).includes(target));

            if (!visibleOptions.length) {
                activeIndex = -1;
                const empty = document.createElement('div');
                empty.className = 'checkout-combobox-empty';
                empty.textContent = 'No matches found';
                listWrap.appendChild(empty);
                return;
            }

            const matchedSelectedIdx = normalizedSelected
                ? visibleOptions.findIndex(opt => normalizeLookup(opt.name || opt) === normalizedSelected)
                : -1;
            activeIndex = matchedSelectedIdx >= 0 ? matchedSelectedIdx : 0;

            visibleOptions.forEach((option, index) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `checkout-combobox-option${index === activeIndex ? ' active' : ''}`;
                btn.textContent = option.name || option;
                btn.addEventListener('mousedown', event => {
                    event.preventDefault();
                    onSelect(option);
                });
                listWrap.appendChild(btn);
            });

            const activeBtn = listWrap.querySelector('.checkout-combobox-option.active');
            if (activeBtn && matchedSelectedIdx >= 0) {
                setTimeout(() => activeBtn.scrollIntoView({ block: 'nearest' }), 0);
            }
        };

        searchInput.addEventListener('input', () => drawList(searchInput.value));
        searchInput.addEventListener('mousedown', event => event.stopPropagation());
        searchInput.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                updateActiveOption(activeIndex + 1, true);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                updateActiveOption(activeIndex - 1, true);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                if (activeIndex >= 0 && visibleOptions[activeIndex]) {
                    onSelect(visibleOptions[activeIndex]);
                }
            } else if (event.key === 'Escape') {
                event.preventDefault();
                closeCheckoutDropdown(menuId);
            }
        });
        drawList('');

        menu.hidden = false;
        setTimeout(() => searchInput.focus(), 10);
    }

    function matchingStates(query = '') {
        const target = normalizeLookup(query);
        const states = checkoutStateOptions || [];

        if (!target) return states;

        return states.filter(state => normalizeLookup(state.name).includes(target));
    }

    function matchingCities(query = '', scope = 'billing') {
        const target = normalizeLookup(query);
        const options = checkoutCityOptionsMap[scope] || [];
        if (!target) return options;

        return options.filter(city => normalizeLookup(city).includes(target));
    }

    async function selectStateOption(state, scope = 'billing') {
        const stateEl = addrField(scope, 'state');
        const stateCodeEl = addrField(scope, 'stateCode');
        const cityEl = addrField(scope, 'city');
        const fields = ADDR_SCOPE_FIELDS[scope];

        if (stateEl) stateEl.value = state.name || '';
        if (stateCodeEl) stateCodeEl.value = state.code || '';
        closeCheckoutDropdown(fields.stateDropdown);
        await loadCitiesForState(state.code || '', '', scope);

        if (cityEl && !cityEl.disabled) {
            cityEl.focus();
            renderCheckoutDropdown(fields.cityDropdown, matchingCities(cityEl.value, scope), city => selectCityOption(city, scope));
        }
    }

    function selectCityOption(city, scope = 'billing') {
        const cityEl = addrField(scope, 'city');
        const fields = ADDR_SCOPE_FIELDS[scope];

        if (cityEl) cityEl.value = city || '';
        closeCheckoutDropdown(fields.cityDropdown);
    }

    function getNewAddressPayload(scope = 'billing') {
        const fields = ADDR_SCOPE_FIELDS[scope];
        const firstName = addrField(scope, 'firstName')?.value?.trim() || '';
        const lastName = addrField(scope, 'lastName')?.value?.trim() || '';
        const phoneRaw = addrField(scope, 'phone')?.value?.trim() || '';
        const line1 = addrField(scope, 'line1')?.value?.trim() || '';
        const line2 = addrField(scope, 'line2')?.value?.trim() || '';
        const postalCode = addrField(scope, 'pincode')?.value?.trim() || '';
        const city = addrField(scope, 'city')?.value?.trim() || '';
        const state = addrField(scope, 'state')?.value?.trim() || '';
        const activeTypeBtn = document.querySelector(`.${fields.typeBtnClass}.active`);
        const label = activeTypeBtn ? activeTypeBtn.getAttribute('data-type') : 'Home';
        const phone = typeof window.nbNormalizeIndianPhone91 === 'function'
            ? window.nbNormalizeIndianPhone91(phoneRaw)
            : (() => {
                const d = phoneRaw.replace(/\D/g, '');
                if (d.length === 10) return '91' + d;
                if (d.length === 12 && d.startsWith('91')) return d;
                return d;
            })();
        const email = document.getElementById('customerEmailInput')?.value?.trim() || config.email || '';

        return {
            label: label || 'Home',
            full_name: `${firstName} ${lastName}`.trim(),
            phone,
            email,
            address_line_1: line1,
            address_line_2: line2,
            city,
            state,
            postal_code: postalCode,
            country: 'India'
        };
    }

    function populateAddressFormFields(addressObj = {}, scope = 'billing') {
        if (!addressObj || typeof addressObj !== 'object') return;
        const names = String(addressObj.full_name || '').trim().split(/\s+/);
        if (addrField(scope, 'firstName')) addrField(scope, 'firstName').value = names[0] || '';
        if (addrField(scope, 'lastName')) addrField(scope, 'lastName').value = names.slice(1).join(' ') || '';
        if (addrField(scope, 'phone')) {
            addrField(scope, 'phone').value = typeof window.nbToTenDigitPhone === 'function'
                ? window.nbToTenDigitPhone(addressObj.phone || '')
                : String(addressObj.phone || '').replace(/\D/g, '').slice(-10);
        }
        const emailEl = document.getElementById('customerEmailInput');
        if (emailEl && !emailEl.value && addressObj.email) emailEl.value = addressObj.email;
        if (addrField(scope, 'line1')) addrField(scope, 'line1').value = addressObj.address_line_1 || '';
        if (addrField(scope, 'line2')) addrField(scope, 'line2').value = addressObj.address_line_2 || '';
        if (addrField(scope, 'pincode')) addrField(scope, 'pincode').value = addressObj.postal_code || '';
        hydrateLocationFields(addressObj.state || '', addressObj.city || '', scope);

        const fields = ADDR_SCOPE_FIELDS[scope];
        if (addressObj.label) {
            const btn = document.querySelector(`.${fields.typeBtnClass}[data-type="${addressObj.label}"]`);
            if (btn) {
                if (scope === 'shipping') toggleShipAddrType(btn);
                else toggleAddrType(btn);
            }
        }
    }

    /* ══ SAVED ADDRESS HELPERS ══ */
    function switchAddrTab(tab) {
        const savedPanel = document.getElementById('savedAddrPanel');
        const newPanel = document.getElementById('newAddrPanel');
        const tabSaved = document.getElementById('tabSaved');
        const tabNew = document.getElementById('tabNew');

        if (tab === 'saved') {
            if (savedPanel) savedPanel.style.display = 'block';
            if (newPanel) newPanel.style.display = 'none';
            tabSaved?.classList.add('active');
            tabNew?.classList.remove('active');
            const sel = document.querySelector('#savedAddressList .addr-item.selected');
            if (sel) window.__selectedBillingAddressId = sel.dataset.addressId || '';
        } else {
            if (savedPanel) savedPanel.style.display = 'none';
            if (newPanel) newPanel.style.display = 'block';
            tabSaved?.classList.remove('active');
            tabNew?.classList.add('active');
            window.__selectedBillingAddressId = '';
        }
        syncResolvedSelectedAddresses();
    }

    function switchShipAddrTab(tab) {
        const savedPanel = document.getElementById('savedShipAddrPanel');
        const newPanel = document.getElementById('newShipAddrPanel');
        const tabSaved = document.getElementById('tabShipSaved');
        const tabNew = document.getElementById('tabShipNew');

        if (tab === 'saved') {
            if (savedPanel) savedPanel.style.display = 'block';
            if (newPanel) newPanel.style.display = 'none';
            tabSaved?.classList.add('active');
            tabNew?.classList.remove('active');
            const sel = document.querySelector('#savedShippingAddressList .addr-item.selected');
            if (sel) window.__selectedShippingAddressId = sel.dataset.addressId || '';
        } else {
            if (savedPanel) savedPanel.style.display = 'none';
            if (newPanel) newPanel.style.display = 'block';
            tabSaved?.classList.remove('active');
            tabNew?.classList.add('active');
            window.__selectedShippingAddressId = '';
        }
        syncResolvedSelectedAddresses();
    }

    function selectSavedAddress(el, addressId) {
        document.querySelectorAll('#savedAddressList .addr-item')
            .forEach(a => a.classList.remove('selected'));
        el.classList.add('selected');
        window.__selectedBillingAddressId = String(addressId);
        syncResolvedSelectedAddresses();
        if (isShippingSameAsBilling() && isLoggedIn) {
            refreshCheckoutSummary();
        }
    }

    function selectSavedShippingAddress(el, addressId) {
        document.querySelectorAll('#savedShippingAddressList .addr-item')
            .forEach(a => a.classList.remove('selected'));
        el.classList.add('selected');
        window.__selectedShippingAddressId = String(addressId);
        syncResolvedSelectedAddresses();
        if (!isShippingSameAsBilling() && isLoggedIn) {
            refreshCheckoutSummary();
        }
    }

    async function deleteAddress(e, addressId, btn) {
        e.stopPropagation();
        nbConfirm('This address will be permanently removed.', async () => {

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetchWithCsrfRetry('/user/addresses/' + addressId, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            });

            if (!res.ok) {
                const errPayload = await res.json().catch(() => ({}));
                nbToast(errPayload.message || 'Could not delete address. Please try again.', 'error');
                return;
            }

            const item = btn.closest('.addr-item');
            const wasSelected = item.classList.contains('selected');
            item.remove();

            const remaining = document.querySelectorAll('#savedAddressList .addr-item');

            if (wasSelected && remaining.length) {
                remaining[0].classList.add('selected');
                window.__selectedAddressId = remaining[0].dataset.addressId || '';
            }

            // Update count badge
            const countEl = document.getElementById('savedAddrCount');
            if (countEl) {
                const n = remaining.length;
                countEl.textContent = `${n} saved ${n === 1 ? 'address' : 'addresses'}`;
            }

            // No saved addresses left — hide tabs and show new form
            if (!remaining.length) {
                const tabsEl = document.querySelector('.addr-tabs');
                if (tabsEl) tabsEl.style.display = 'none';
                const savedP = document.getElementById('savedAddrPanel');
                if (savedP) savedP.style.display = 'none';
                const newPanel = document.getElementById('newAddrPanel');
                if (newPanel) newPanel.style.display = 'block';
                window.__selectedAddressId = '';
                if (countEl) countEl.textContent = '0 saved addresses';
            }

            nbToast('Address deleted successfully.', 'success');
        }, { title: 'Delete Address?', okText: 'Yes, Delete' });
    }

    function appendAddressToSavedList(address) {
        let listEl = document.getElementById('savedAddressList');
        const tabsEl = document.querySelector('.addr-tabs');
        const savedPanel = document.getElementById('savedAddrPanel');
        const newPanel = document.getElementById('newAddrPanel');

        // If no saved list exists yet, create the tabs and panel structure
        if (!listEl) {
            const cardBody = document.querySelector('#addressCard .card-body');
            if (!cardBody) return;

            // Create tabs
            let tabs = tabsEl;
            if (!tabs) {
                tabs = document.createElement('div');
                tabs.className = 'addr-tabs';
                tabs.innerHTML = `
                <button class="addr-tab active" id="tabSaved" onclick="switchAddrTab('saved')">📍 Saved Addresses</button>
                <button class="addr-tab" id="tabNew" onclick="switchAddrTab('new')">➕ Add New</button>
            `;
                cardBody.insertBefore(tabs, cardBody.firstChild);
            }

            // Create saved panel
            let sp = savedPanel;
            if (!sp) {
                sp = document.createElement('div');
                sp.id = 'savedAddrPanel';
                sp.innerHTML = `
                <div class="saved-addresses" id="savedAddressList"></div>
                <button class="add-addr-btn" onclick="switchAddrTab('new')" style="margin-top:8px">
                    <span>➕</span> Add a New Address
                </button>
            `;
                tabs.insertAdjacentElement('afterend', sp);
            }

            listEl = document.getElementById('savedAddressList');
        } else if (tabsEl) {
            tabsEl.style.display = 'flex';
        }

        // Deselect all existing
        listEl.querySelectorAll('.addr-item').forEach(a => a.classList.remove('selected'));

        // Build new card
        const card = document.createElement('div');
        card.className = 'addr-item selected';
        card.dataset.addressId = address.id;
        card.setAttribute('onclick', `selectSavedAddress(this, '${address.id}')`);
        card.innerHTML = `
        <div class="addr-radio"></div>
        <div class="addr-info" style="flex:1">
            <div class="addr-name">
                ${address.full_name || ''}
                <span class="addr-type-tag">${address.label || 'Home'}</span>
            </div>
            <div class="addr-line">
                ${address.address_line_1 || ''}${address.address_line_2 ? ', ' + address.address_line_2 : ''}${address.landmark ? ', Near ' + address.landmark : ''}
            </div>
            <div class="addr-line">
                ${address.city || ''}, ${address.state || ''} — ${address.postal_code || ''}
            </div>
            <div class="addr-phone">📱 ${address.phone || ''}</div>
        </div>
        <button class="addr-del-btn" title="Delete" onclick="deleteAddress(event, ${address.id}, this)">🗑</button>
    `;
        listEl.prepend(card);

        // Update count and restore billing/shipping tabs cleanly
        const countEl = document.getElementById('savedAddrCount');
        if (countEl) {
            const n = listEl.querySelectorAll('.addr-item').length;
            countEl.textContent = `${n} saved ${n === 1 ? 'address' : 'addresses'}`;
        }

        // Also mirror into savedShippingAddressList if it exists in DOM
        const shipListEl = document.getElementById('savedShippingAddressList');
        if (shipListEl && !shipListEl.querySelector(`.addr-item[data-address-id="${address.id}"]`)) {
            const clone = card.cloneNode(true);
            clone.classList.remove('selected');
            clone.setAttribute('onclick', `selectSavedShippingAddress(this, '${address.id}')`);
            const delBtn = clone.querySelector('.addr-del-btn');
            if (delBtn) delBtn.remove();
            shipListEl.prepend(clone);
        }

        window.__selectedBillingAddressId = String(address.id);
        syncResolvedSelectedAddresses();
        switchAddrTab('saved');
    }

    function clearNewAddressForm(scope = 'billing') {
        ['firstName', 'lastName', 'phone', 'line1', 'line2', 'pincode'].forEach(key => {
            const el = addrField(scope, key);
            if (el) el.value = '';
        });
        const stateEl = addrField(scope, 'state');
        if (stateEl) {
            stateEl.selectedIndex = 0;
            stateEl.value = '';
        }
        const stateCodeEl = addrField(scope, 'stateCode');
        if (stateCodeEl) stateCodeEl.value = '';
        resetCityDropdown('Select State First', scope);
        const typeClass = ADDR_SCOPE_FIELDS[scope].typeBtnClass;
        document.querySelectorAll(`.${typeClass}`).forEach(b => b.classList.remove('active'));
        const homeBtn = document.querySelector(`.${typeClass}[data-type="Home"]`);
        if (homeBtn) homeBtn.classList.add('active');
    }

    function isValidOptionalEmail(email = '') {
        const trimmed = String(email || '').trim();
        return !trimmed || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed);
    }

    function validateNewAddressPayload(payload, labelName, scope = 'billing') {
        if (!hasRequiredNewAddressFields(payload)) {
            nbToast(`Please fill all required ${labelName.toLowerCase()} fields.`, 'warning');
            return false;
        }
        if (!isValidCheckoutPhone(payload.phone)) {
            nbToast(`Please enter a valid 10-digit ${labelName.toLowerCase()} mobile number (numbers only).`, 'warning');
            addrField(scope, 'phone')?.focus();
            return false;
        }
        if (!/^[0-9]{6}$/.test(String(payload.postal_code || '').trim())) {
            nbToast(`Please enter a valid 6-digit pincode for ${labelName.toLowerCase()} (numbers only).`, 'warning');
            addrField(scope, 'pincode')?.focus();
            return false;
        }
        if (!findStateOption(payload.state)) {
            nbToast(`Please select a valid state for ${labelName.toLowerCase()}.`, 'warning');
            return false;
        }
        if (!cityExistsInOptions(payload.city, scope)) {
            nbToast(`Please select a valid city for ${labelName.toLowerCase()}.`, 'warning');
            return false;
        }
        return true;
    }

    async function saveAndGoToPayment() {
        const checkoutEmail = document.getElementById('customerEmailInput')?.value?.trim() || '';
        if (!isValidOptionalEmail(checkoutEmail)) {
            nbToast('Please enter a valid email address.', 'warning');
            document.getElementById('customerEmailInput')?.focus();
            return;
        }

        const sameAsBilling = isShippingSameAsBilling();
        let billingId = window.__selectedBillingAddressId || '';
        let shippingId = sameAsBilling ? billingId : (window.__selectedShippingAddressId || '');

        let billingPayload = null;
        if (!billingId) {
            billingPayload = getNewAddressPayload('billing');
            if (!validateNewAddressPayload(billingPayload, 'Billing Address', 'billing')) {
                return;
            }
        }

        let shippingPayload = null;
        if (!sameAsBilling && !shippingId) {
            shippingPayload = getNewAddressPayload('shipping');
            if (!validateNewAddressPayload(shippingPayload, 'Shipping Address', 'shipping')) {
                return;
            }
        }

        if (!isLoggedIn) {
            if (billingPayload) sessionStorage.setItem('nb_pending_address', JSON.stringify(billingPayload));
            if (shippingPayload) sessionStorage.setItem('nb_pending_shipping_address', JSON.stringify(shippingPayload));
            sessionStorage.setItem('nb_pending_shipping_same', sameAsBilling ? '1' : '0');
            goToPayment();
            return;
        }

        const btn = document.getElementById('addressContinueBtn');
        if (btn) { btn.disabled = true; btn.textContent = 'Saving address…'; }

        try {
            if (!billingId && billingPayload) {
                const address = await persistNewAddress(billingPayload);
                if (!address?.id) return;
                appendAddressToSavedList(address);
                clearNewAddressForm('billing');
                billingId = String(address.id);
                window.__selectedBillingAddressId = billingId;
            }

            if (sameAsBilling) {
                shippingId = billingId;
                window.__selectedShippingAddressId = billingId;
            } else if (!shippingId && shippingPayload) {
                const shipAddress = await persistNewAddress(shippingPayload);
                if (!shipAddress?.id) return;
                window.__selectedShippingAddressId = String(shipAddress.id);
                shippingId = String(shipAddress.id);

                const shipList = document.getElementById('savedShippingAddressList');
                if (shipList) {
                    const shipCard = document.createElement('div');
                    shipCard.className = 'addr-item selected';
                    shipCard.dataset.addressId = shipAddress.id;
                    shipCard.setAttribute('onclick', `selectSavedShippingAddress(this, '${shipAddress.id}')`);
                    shipCard.innerHTML = `<div class="addr-radio"></div><div class="addr-info" style="flex:1"><div class="addr-name">${escapeCheckoutText(shipAddress.full_name || '')} <span class="addr-type-tag">${escapeCheckoutText(shipAddress.label || 'Home')}</span></div><div class="addr-line">${escapeCheckoutText(shipAddress.address_line_1 || '')}</div><div class="addr-line">${escapeCheckoutText(shipAddress.city || '')}, ${escapeCheckoutText(shipAddress.state || '')} — ${escapeCheckoutText(shipAddress.postal_code || '')}</div><div class="addr-phone">📱 ${escapeCheckoutText(shipAddress.phone || '')}</div></div>`;
                    shipList.querySelectorAll('.addr-item').forEach(a => a.classList.remove('selected'));
                    shipList.prepend(shipCard);
                    switchShipAddrTab('saved');
                }
                clearNewAddressForm('shipping');
            }

            syncResolvedSelectedAddresses();
            await refreshCheckoutSummary();
            goToPayment();
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Continue to Payment'; }
        }
    }

    function isValidCheckoutPhone(phone = '') {
        const clean = String(phone || '').trim();
        return /^([0-9]{10}|91[0-9]{10})$/.test(clean);
    }

    function hasRequiredNewAddressFields(payload = {}) {
        return !!(payload.full_name && payload.phone && payload.address_line_1 && payload.postal_code && payload.city &&
            payload.state);
    }

    async function persistNewAddress(payload, options = {}) {
        const res = await fetchWithCsrfRetry(api.addressesUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                ...(api.csrf ? {
                    'X-CSRF-TOKEN': api.csrf
                } : {})
            },
            body: JSON.stringify({
                ...payload,
                checkout_phone: true
            })
        });

        const responsePayload = await res.json().catch(() => ({}));
        if (!res.ok) {
            if (!options.silent) {
                nbToast(responsePayload.message || 'Unable to save address.', 'error');
            }
            return null;
        }

        return responsePayload.data || null;
    }



    async function ensureCheckoutAddressReady() {
        syncResolvedSelectedAddresses();

        if (!window.__selectedBillingAddressId) {
            const pendingBilling = getNewAddressPayload('billing');
            if (hasRequiredNewAddressFields(pendingBilling) && isValidCheckoutPhone(pendingBilling.phone)) {
                const created = await persistNewAddress(pendingBilling, { silent: true });
                if (created?.id) {
                    window.__selectedBillingAddressId = String(created.id);
                }
            }
        }

        if (!isShippingSameAsBilling() && !window.__selectedShippingAddressId) {
            const pendingShipping = getNewAddressPayload('shipping');
            if (hasRequiredNewAddressFields(pendingShipping) && isValidCheckoutPhone(pendingShipping.phone)) {
                const createdShip = await persistNewAddress(pendingShipping, { silent: true });
                if (createdShip?.id) {
                    window.__selectedShippingAddressId = String(createdShip.id);
                }
            }
        }

        if (!window.__selectedBillingAddressId) {
            await loadAddresses();
        }
        syncResolvedSelectedAddresses();
        return !!(window.__selectedBillingAddressId && (isShippingSameAsBilling() || window.__selectedShippingAddressId));
    }

    function toggleAddrType(el) {
        document.querySelectorAll('.addr-type-btn:not(.ship-addr-type-btn)').forEach(b => b.classList.remove('active'));
        el.classList.add('active');
    }

    function toggleShipAddrType(el) {
        document.querySelectorAll('.ship-addr-type-btn').forEach(b => b.classList.remove('active'));
        el.classList.add('active');
    }

    function resetCityDropdown(message = 'Select State First', scope = 'billing') {
        const cityEl = addrField(scope, 'city');
        const fields = ADDR_SCOPE_FIELDS[scope];
        if (!cityEl) return;

        checkoutCityOptionsMap[scope] = [];
        cityEl.value = '';
        cityEl.placeholder = message;
        cityEl.disabled = true;
        closeCheckoutDropdown(fields.cityDropdown);
    }

    function setCityDropdownOptions(cities = [], selectedCity = '', scope = 'billing') {
        const cityEl = addrField(scope, 'city');
        const fields = ADDR_SCOPE_FIELDS[scope];
        if (!cityEl) return;

        checkoutCityOptionsMap[scope] = cities;
        cityEl.value = selectedCity || '';
        cityEl.placeholder = cities.length ? 'Select City / District' : 'No cities found';
        cityEl.disabled = cities.length === 0;
        closeCheckoutDropdown(fields.cityDropdown);
    }

    function findStateOption(value = '') {
        const target = normalizeLookup(value);
        if (!target) return null;

        return (checkoutStateOptions || []).find(state => {
            return normalizeLookup(state.name) === target ||
                normalizeLookup(state.code) === target;
        }) || null;
    }

    function cityExistsInOptions(city = '', scope = 'billing') {
        const target = normalizeLookup(city);
        if (!target) return false;

        return (checkoutCityOptionsMap[scope] || []).some(option => normalizeLookup(option) === target);
    }

    async function loadCitiesForState(stateCode, selectedCity = '', scope = 'billing') {
        const spinner = addrField(scope, 'citySpinner');
        const requestId = ++checkoutCitiesRequestIdMap[scope];

        if (!stateCode) {
            resetCityDropdown('Select State First', scope);
            return;
        }

        if (checkoutCitiesCache.has(stateCode)) {
            setCityDropdownOptions(checkoutCitiesCache.get(stateCode), selectedCity, scope);
            return;
        }

        resetCityDropdown('Loading cities...', scope);
        spinner?.classList.add('show');

        try {
            const res = await fetch(checkoutCitiesUrlTemplate.replace('__STATE__', encodeURIComponent(stateCode)), {
                headers: {
                    'Accept': 'application/json'
                }
            });
            const payload = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error('Unable to load cities');

            const cities = Array.isArray(payload.cities) ? payload.cities : [];
            checkoutCitiesCache.set(stateCode, cities);

            if (requestId === checkoutCitiesRequestIdMap[scope]) {
                setCityDropdownOptions(cities, selectedCity, scope);
            }
        } catch (error) {
            if (requestId === checkoutCitiesRequestIdMap[scope]) {
                resetCityDropdown('Unable to load cities', scope);
            }
        } finally {
            if (requestId === checkoutCitiesRequestIdMap[scope]) {
                spinner?.classList.remove('show');
            }
        }
    }

    function hydrateLocationFields(stateValue = '', cityValue = '', scope = 'billing') {
        const stateOption = findStateOption(stateValue);
        const stateEl = addrField(scope, 'state');
        const stateCodeEl = addrField(scope, 'stateCode');

        if (stateEl && stateOption) {
            stateEl.value = stateOption.name || '';
            if (stateCodeEl) stateCodeEl.value = stateOption.code || '';
            loadCitiesForState(stateOption.code || '', cityValue || '', scope);
        } else {
            if (stateCodeEl) stateCodeEl.value = '';
            resetCityDropdown('Select State First', scope);
        }
    }

    function handleStateTyping(scope = 'billing') {
        const stateEl = addrField(scope, 'state');
        const stateCodeEl = addrField(scope, 'stateCode');
        const fields = ADDR_SCOPE_FIELDS[scope];
        const option = findStateOption(stateEl?.value || '');

        renderCheckoutDropdown(fields.stateDropdown, matchingStates(stateEl?.value || ''), st => selectStateOption(st, scope));

        if (!option) {
            if (stateCodeEl) stateCodeEl.value = '';
            resetCityDropdown('Type and select a valid state', scope);
            return;
        }

        const code = option.code || '';
        if (stateCodeEl?.value === code) return;

        if (stateCodeEl) stateCodeEl.value = code;
        loadCitiesForState(code, '', scope);
    }

    async function autoFillCity(scope = 'billing') {
        const pinInput = addrField(scope, 'pincode');
        if (!pinInput) return;

        const pin = pinInput.value.trim();
        if (!/^\d{6}$/.test(pin)) return;

        try {
            const res = await fetch(`https://api.postalpincode.in/pincode/${encodeURIComponent(pin)}`);
            if (!res.ok) return;

            const data = await res.json();
            const offices = data?.[0]?.Status === 'Success' ? data[0].PostOffice : null;
            if (!Array.isArray(offices) || !offices.length) return;

            const po = offices[0];
            const matchedState = findStateOption(po.State || '');
            if (!matchedState) return;

            await selectStateOption(matchedState, scope);

            const candidates = [po.District, po.Block, po.Name].filter(Boolean);
            const match = (checkoutCityOptionsMap[scope] || []).find(c =>
                candidates.some(n => normalizeLookup(n) === normalizeLookup(c))
            );

            const cityEl = addrField(scope, 'city');
            if (match && cityEl) {
                cityEl.value = match;
                closeCheckoutDropdown(ADDR_SCOPE_FIELDS[scope].cityDropdown);
            }
        } catch (_) {
            // ignore postal lookup failures
        }
    }

    /* ══ PAYMENT ══ */
    const api = {
        ...(config.api || {}),
        csrf: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || config.api?.csrf || ''
    };

    // Pre-select first saved address if available
    window.__selectedBillingAddressId = String(config.selectedAddressId || '');
    window.__selectedShippingAddressId = String(config.selectedAddressId || '');
    window.__selectedAddressId = String(config.selectedAddressId || '');
    window.__checkoutToken = '';
    window.__couponCode = '';
    window.__latestCheckoutPricing = null;
    window.__codSwitchNudgeHandled = false;
    window.__prepaidSwitchAccepted = Boolean(config.prepaidSwitchAccepted);
    let isLoggedIn = Boolean(config.isLoggedIn);
    let isApplyingCoupon = false;
    let isVerifyingOtp = false;
    let isPlacingOrder = false;
    const pendingCartKey = 'nb_pending_cart';
    const cartPageUrl = config.cartPageUrl || '/cart';
    let currentTotal = 0;

    if (config.isGuest) {
        try {
            const raw = localStorage.getItem(pendingCartKey);
            const items = raw ? JSON.parse(raw) : [];
            const count = Array.isArray(items)
                ? items.reduce((sum, item) => sum + Number(item && item.quantity || 0), 0)
                : 0;

            if (count < 1) {
                sessionStorage.setItem('nb_cart_notice', 'Please add at least one item to your cart before checkout.');
                window.location.replace(cartPageUrl);
            }
        } catch (error) {
            sessionStorage.setItem('nb_cart_notice', 'Please add at least one item to your cart before checkout.');
            window.location.replace(cartPageUrl);
        }
    }

    function markLoginStepDone() {
        const addressStep = document.getElementById('step-addr');
        if (addressStep && !addressStep.classList.contains('done')) {
            addressStep.classList.add('active');
        }
        const progress = document.getElementById('progressFill');
        if (progress && progress.style.width === '') {
            progress.style.width = '50%';
        }
    }

    function redirectEmptyCheckout() {
        sessionStorage.setItem('nb_cart_notice', 'Please add at least one item to your cart before checkout.');
        window.location.replace(cartPageUrl);
    }

    function updateCsrfToken(token) {
        if (!token) {
            return;
        }

        api.csrf = token;
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        if (csrfMeta) {
            csrfMeta.setAttribute('content', token);
        }
    }

    async function refreshCsrfToken() {
        const res = await fetch(api.csrfTokenUrl, {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        });
        const payload = await res.json().catch(() => ({}));
        updateCsrfToken(payload.csrf_token || '');
        return api.csrf;
    }

    async function fetchWithCsrfRetry(url, options = {}) {
        const buildOptions = () => ({
            ...options,
            credentials: 'same-origin',
            headers: {
                ...(options.headers || {}),
                ...(api.csrf ? { 'X-CSRF-TOKEN': api.csrf } : {})
            }
        });

        let response = await fetch(url, buildOptions());
        if (response.status === 419) {
            await refreshCsrfToken();
            response = await fetch(url, buildOptions());
        }

        return response;
    }

    function getPendingCartItems() {
        try {
            const raw = localStorage.getItem(pendingCartKey);
            const parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed : [];
        } catch (_) {
            return [];
        }
    }

    function savePendingCartItems(items) {
        localStorage.setItem(pendingCartKey, JSON.stringify(items || []));
    }

    function normalizeCheckoutQuantity(quantity, maxStock) {
        let qty = Math.max(1, Number(quantity || 1));
        if (maxStock != null && Number.isFinite(maxStock) && maxStock > 0) {
            qty = Math.min(qty, maxStock);
        }
        return qty;
    }

    function checkoutStorageImageUrl(path) {
        if (!path) return '';
        const value = String(path);
        if (value.startsWith('http://') || value.startsWith('https://') || value.startsWith('/')) {
            return value;
        }
        return `/storage/${value.replace(/^\/+/, '')}`;
    }

    function checkoutCartItemImage(item) {
        return checkoutStorageImageUrl(item?.product?.card_image_path) ||
            checkoutStorageImageUrl(item?.product_variant?.image_path) ||
            checkoutStorageImageUrl(item?.product?.primary_image?.image_path) ||
            checkoutStorageImageUrl(item?.product?.images?.[0]?.image_path) ||
            item?.fallback_image ||
            '/img/product2.png';
    }

    function escapeCheckoutText(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        }[char]));
    }

    function checkoutVariantLabel(item) {
        const variant = item?.product_variant || item?.productVariant || null;
        let attributes = variant?.attributes || {};
        if (typeof attributes === 'string') {
            try {
                attributes = JSON.parse(attributes);
            } catch (_) {
                attributes = attributes.trim() ? { Option: attributes } : {};
            }
        }
        const attributeParts = Array.isArray(attributes)
            ? attributes.filter(Boolean).map(value => String(value))
            : Object.entries(attributes)
                .filter(([, value]) => value !== null && value !== undefined && String(value).trim() !== '')
                .map(([name, value]) => `${name}: ${value}`);

        if (attributeParts.length) {
            return attributeParts.join(' / ');
        }

        const variantName = String(variant?.name || item?.variant_name || '').trim();
        if (variantName) return variantName;

        if (item?.product_variant_id) return `Option #${item.product_variant_id}`;

        return [
            item?.product?.flavor ? `Flavour: ${item.product.flavor}` : '',
            item?.product?.pack_size ? `Pack Size: ${item.product.pack_size}` : '',
            item?.product?.age_group ? `Age Group: ${item.product.age_group}` : '',
            item?.product?.dosage ? `Dosage: ${item.product.dosage}` : ''
        ].filter(Boolean).join(' / ');
    }

    function updatePendingCartItemQuantity(productId, productVariantId = null, quantity = 1) {
        const targetKey = `${Number(productId || 0)}::${Number(productVariantId || 0)}`;
        const nextItems = getPendingCartItems().map(it => {
            const itemKey = `${Number(it.product_id || 0)}::${Number(it.product_variant_id || 0)}`;
            if (itemKey !== targetKey) return it;

            return {
                ...it,
                quantity: normalizeCheckoutQuantity(quantity)
            };
        });

        savePendingCartItems(nextItems);
    }

    function createCheckoutQtyControls(quantity, maxStock) {
        const effectiveMax = (maxStock != null && Number.isFinite(maxStock) && maxStock > 0) ? maxStock : 999;
        const qty = normalizeCheckoutQuantity(quantity, effectiveMax);
        return `
                        <button type="button" class="qty-btn" data-qty-delta="-1" aria-label="Decrease quantity">−</button>
                        <input type="number" min="1" max="${effectiveMax}" class="qty-val" value="${qty}" aria-label="Quantity">
                        <button type="button" class="qty-btn" data-qty-delta="1" aria-label="Increase quantity">+</button>
                    `;
    }

    function bindCheckoutQtyControls(row, quantity, onChange, maxStock) {
        const effectiveMax = (maxStock != null && Number.isFinite(maxStock) && maxStock > 0) ? maxStock : null;
        const qtyRow = row.querySelector('.ci-qty-row');
        if (!qtyRow) return;
        const input = qtyRow.querySelector('.qty-val');
        let currentQty = normalizeCheckoutQuantity(quantity, effectiveMax);
        let pendingQty = currentQty;
        let saveTimer = null;

        function setSaving(isSaving) {
            qtyRow.classList.toggle('is-updating', isSaving);
            qtyRow.querySelectorAll('.qty-btn, .qty-val').forEach(control => {
                control.disabled = isSaving;
            });
        }

        async function submitQuantity(nextQty, options = {}) {
            const normalizedQty = normalizeCheckoutQuantity(nextQty, effectiveMax);
            pendingQty = normalizedQty;
            if (input) input.value = String(normalizedQty);

            if (saveTimer) {
                clearTimeout(saveTimer);
                saveTimer = null;
            }

            if (normalizedQty === currentQty) {
                return;
            }

            if (!options.immediate) {
                saveTimer = setTimeout(() => submitQuantity(pendingQty, { immediate: true }), 550);
                return;
            }

            setSaving(true);

            try {
                await onChange(normalizedQty);
                currentQty = normalizedQty;
            } catch (error) {
                pendingQty = currentQty;
                if (input) input.value = String(currentQty);
                nbToast(error.message || 'Unable to update cart quantity.', 'error');
            } finally {
                setSaving(false);
            }
        }

        qtyRow.querySelectorAll('.qty-btn').forEach(btn => {
            btn.addEventListener('click', event => {
                event.preventDefault();
                const delta = Number(btn.dataset.qtyDelta || 0);
                const baseQty = input ? normalizeCheckoutQuantity(input.value, effectiveMax) :
                    normalizeCheckoutQuantity(quantity, effectiveMax);
                submitQuantity(baseQty + delta);
            });
        });

        if (input) {
            input.addEventListener('change', () => {
                submitQuantity(input.value);
            });
            input.addEventListener('blur', () => {
                input.value = String(normalizeCheckoutQuantity(input.value, effectiveMax));
                submitQuantity(input.value, { immediate: true });
            });
            input.addEventListener('keydown', event => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    submitQuantity(input.value, { immediate: true });
                }
            });
        }
    }

    async function updateServerCartQuantity(itemId, quantity) {
        const res = await fetch(api.cartUpdateTemplate.replace('__ITEM__', itemId), {
            method: 'PATCH',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                ...(api.csrf ? {
                    'X-CSRF-TOKEN': api.csrf
                } : {})
            },
            body: JSON.stringify({
                quantity: normalizeCheckoutQuantity(quantity)
            })
        });

        if (!res.ok) {
            const errorPayload = await res.json().catch(() => ({}));
            throw new Error(errorPayload.message || 'Unable to update cart quantity.');
        }

        return res.json().catch(() => ({}));
    }

    async function syncPendingCartToServer() {
        const items = getPendingCartItems();
        if (!items.length) return;
        for (const item of items) {
            await fetch(api.cartUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(api.csrf ? {
                        'X-CSRF-TOKEN': api.csrf
                    } : {})
                },
                body: JSON.stringify({
                    product_id: item.product_id,
                    product_variant_id: item.product_variant_id,
                    quantity: item.quantity || 1
                })
            }).catch(() => null);
        }
        localStorage.removeItem(pendingCartKey);
    }

    // Coins are always auto-applied at max redeemable amount — no toggle/slider needed
    function getCoinsToRedeem() {
        // Returns the stored max redeemable coins from the last server response
        return Number(window.__maxRedeemableCoins || 0);
    }

    function updatePriceUI(pricing, itemsCount) {
        const mrp = Number(pricing.display_subtotal !== undefined ? pricing.display_subtotal : (pricing.subtotal || 0));
        const totalDiscount = Number(pricing.display_discount_total !== undefined ? pricing.display_discount_total : (pricing.discount_total || 0));

        const couponDiscount = Number(pricing.display_coupon_discount !== undefined ? pricing.display_coupon_discount : (pricing.discount_total || 0));
        const coinDiscount = Number(pricing.display_coin_discount !== undefined ? pricing.display_coin_discount : (pricing.coin_discount || 0));

        // Generic discount is any savings NOT coming from coupon or coins (e.g. built-in item discounts)
        const genericDiscount = Math.max(0, totalDiscount - couponDiscount - coinDiscount);

        const shipping = Number(pricing.shipping_total || 0);
        const gst = Number(pricing.display_tax_total !== undefined ? pricing.display_tax_total : (pricing.tax_total || 0));
        const total = Number(pricing.grand_total || 0);

        const mrpLabel = document.getElementById('pbMrpLabel');
        const mrpValue = document.getElementById('pbMrpValue');
        const productDiscount = document.getElementById('pbProductDiscount');
        const delivery = document.getElementById('pbDelivery');
        const gstEl = document.getElementById('pbGst');
        const totalEl = document.getElementById('totalDisplay');
        const savingsEl = document.getElementById('savingsAmt');
        const loyaltyEl = document.getElementById('loyaltyPoints');

        if (mrpLabel) mrpLabel.textContent = `Price (${itemsCount} items)`;
        if (mrpValue) mrpValue.textContent = `₹${mrp.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
        if (productDiscount) {
            const pdRow = productDiscount.closest('.pb-row');
            if (pdRow) pdRow.style.display = genericDiscount > 0 ? 'flex' : 'none';
            productDiscount.textContent = `− ₹${genericDiscount.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
        }
        const codFee = Number(pricing.cod_fee || 0);
        const deliveryRow = document.getElementById('pbDeliveryRow') || delivery?.closest('.pb-row');
        if (deliveryRow) {
            if (shipping > 0) {
                deliveryRow.style.display = 'flex';
                if (delivery) {
                    delivery.textContent = `₹${shipping.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
                    delivery.classList.remove('green');
                }
            } else if (codFee > 0) {
                // Do not show "Delivery Charges: FREE 🎉" alongside an applicable COD fee
                deliveryRow.style.display = 'none';
            } else {
                deliveryRow.style.display = 'flex';
                if (delivery) {
                    delivery.textContent = 'FREE 🎉';
                    delivery.classList.add('green');
                }
            }
        } else if (delivery) {
            delivery.textContent = shipping > 0
                ? `₹${shipping.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`
                : 'FREE 🎉';
        }

        // Coupon Discount Display
        const cRow2 = document.getElementById('couponRow2');
        if (cRow2) {
            cRow2.style.display = couponDiscount > 0 ? 'flex' : 'none';
            document.getElementById('couponDiscount').textContent = `− ₹${couponDiscount.toLocaleString('en-IN')}`;
        }

        // Coin Discount Display
        const coinRow = document.getElementById('coinDiscountRow');
        if (coinRow) {
            coinRow.style.display = coinDiscount > 0 ? 'flex' : 'none';
            document.getElementById('coinDiscountVal').textContent = `− ₹${coinDiscount.toLocaleString('en-IN')}`;
        }

        // R9: COD fee row (only when charged, non-taxable)
        const codFeeRow = document.getElementById('codFeeRow');
        if (codFeeRow) {
            codFeeRow.style.display = codFee > 0 ? 'flex' : 'none';
            document.getElementById('codFeeVal').textContent = `+ ₹${codFee.toLocaleString('en-IN')}`;
            const codFeeLabel = codFeeRow.querySelector('.pb-label');
            if (codFeeLabel) codFeeLabel.textContent = 'COD Fee';
        }

        // R10: online payment discount row (only when applied)
        const switchDiscount = Number(pricing.online_switch_discount || 0);
        const switchRow = document.getElementById('onlineSwitchRow');
        if (switchRow) {
            switchRow.style.display = switchDiscount > 0 ? 'flex' : 'none';
            document.getElementById('onlineSwitchVal').textContent = `− ₹${switchDiscount.toLocaleString('en-IN')}`;
        }

        const roundOff = Number(pricing.round_off || 0);
        const roundOffRow = document.getElementById('roundOffRow');
        const roundOffValue = document.getElementById('roundOffVal');
        if (roundOffRow) roundOffRow.style.display = Math.abs(roundOff) >= 0.005 ? 'flex' : 'none';
        if (roundOffValue) {
            const sign = roundOff > 0 ? '+' : '−';
            roundOffValue.textContent = `${sign} ₹${Math.abs(roundOff).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        }

        const bottomPriceCapNote = document.getElementById('bottomPriceCapNote');
        if (bottomPriceCapNote) {
            bottomPriceCapNote.style.display = pricing.bottom_price_cap_applied ? 'block' : 'none';
        }

        // R8: hide COD when the order is above the admin COD limit (server also refuses it)
        const codOption = document.getElementById('payMethodCod');
        if (codOption && pricing.cod_limit_exceeded !== undefined) {
            const hideCod = !!pricing.cod_limit_exceeded;
            codOption.style.display = hideCod ? 'none' : '';
            if (hideCod && codOption.classList.contains('selected')) {
                const other = document.querySelector('.pay-method:not(#payMethodCod)');
                if (other) selectPayMethod(other, other.getAttribute('data-method') || 'cashfree', true);
            }
        }

        // Update the auto-apply coin info card
        if (pricing.max_redeemable_coins !== undefined) {
            window.__maxRedeemableCoins = Number(pricing.max_redeemable_coins || 0);
        }
        const coinsLabel = document.getElementById('coinsToRedeemValue');
        const coinDiscountText = document.getElementById('coinDiscountText');
        const coinCapRuleNote = document.getElementById('coinCapRuleNote');
        const redeemedCoins = Number(pricing.coins_redeemed || 0);
        const coinDiscountAmt = Number(pricing.display_coin_discount ?? pricing.coin_discount ?? 0);
        if (coinsLabel) {
            coinsLabel.textContent = redeemedCoins > 0
                ? `${redeemedCoins} Coins applied`
                : (window.__maxRedeemableCoins > 0 ? `${window.__maxRedeemableCoins} Coins` : 'No coins to apply');
        }
        if (coinCapRuleNote && pricing.coin_max_redemption_percent !== undefined) {
            const pctCap = Number(pricing.coin_max_redemption_percent || 0);
            const absCap = Number(pricing.coin_cap || 0);
            const convRate = Math.max(1, Number(pricing.coin_conversion_rate || 10));
            const capSuffix = absCap > 0 ? ` (max ${absCap.toLocaleString('en-IN')} coins/order)` : '';
            coinCapRuleNote.textContent = `Applied automatically · Up to ${pctCap}%${capSuffix} · ${convRate} coins = ₹1`;
        }
        if (coinDiscountText) {
            coinDiscountText.textContent = coinDiscountAmt > 0 ? `−₹${coinDiscountAmt.toLocaleString('en-IN')}` : '−₹0';
        }

        if (gstEl) {
            const gstRow = document.getElementById('pbGstRow') || gstEl.closest('.pb-row');
            const gstLabelEl = document.getElementById('pbGstLabel');
            const taxType = pricing.tax_type || 'GST';

            if (gstRow) {
                // Included GST is only shown on the tax invoice; checkout shows the GST row only when added on top (exclusive).
                if (gst > 0) {
                    gstRow.style.display = 'flex';
                    if (gstLabelEl) {
                        gstLabelEl.textContent = `GST included (${taxType})`;
                    }
                    const gstAmount = gst.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    gstEl.textContent = Number(pricing.included_gst_total || 0) > 0
                        ? `₹${gstAmount}`
                        : `+ ₹${gstAmount}`;
                } else {
                    gstRow.style.display = 'none';
                }
            }
        }
        if (totalEl) totalEl.textContent = `₹${total.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
        if (savingsEl) savingsEl.textContent = `₹${(totalDiscount + switchDiscount).toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;

        // Earned Coins Display
        if (loyaltyEl) {
            const earned = pricing.total_coins_earned || Math.round(total / 20);
            loyaltyEl.textContent = `${earned} NutriBuddy Coins`;
        }
    }

    async function renderPendingCheckoutCart() {
        const pending = getPendingCartItems();
        const totalQuantity = pending.reduce((sum, it) => sum + Number(it.quantity || 0), 0);
        if (totalQuantity < 1) {
            redirectEmptyCheckout();
            return;
        }

        let lineItemsToRender = [];

        try {
            const res = await fetch('/guest/checkout/summary', {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(api.csrf ? { 'X-CSRF-TOKEN': api.csrf } : {})
                },
                body: JSON.stringify({ items: pending })
            });

            if (res.ok) {
                const payload = await res.json();
                const pricing = payload.pricing || {};
                currentTotal = Number(pricing.grand_total || 0);
                updatePriceUI(pricing, totalQuantity);

                // Use server-calculated line items
                lineItemsToRender = pricing.line_items || [];

                const totalWithCod = currentTotal;
                const payBtn = document.getElementById('paymentPlaceBtn');
                if (payBtn) payBtn.innerHTML = `Pay Securely — ₹${totalWithCod.toLocaleString('en-IN')}`;
                const pob = document.querySelector('.place-order-btn');
                if (pob) pob.innerHTML = `Pay Securely — ₹${totalWithCod.toLocaleString('en-IN')}`;
                syncPlaceBtn();
            } else {
                throw new Error('Fallback to local calculation');
            }
        } catch (e) {
            const subtotal = pending.reduce((sum, it) => sum + (Number(it.unit_price || 0) * Number(it.quantity || 0)), 0);
            const localGst = subtotal * 0.18;
            const localGrandTotal = subtotal + localGst;
            currentTotal = localGrandTotal;

            updatePriceUI({
                display_subtotal: subtotal,
                discount_total: 0,
                shipping_total: 0,
                display_tax_total: localGst,
                grand_total: localGrandTotal
            }, totalQuantity);

            // Fallback: use pending items and map to standard structure
            lineItemsToRender = pending.map(it => ({
                cart_item: {
                    product: { name: it.product_name },
                    product_variant: { name: it.variant_name },
                    fallback_image: it.image || '/img/product2.png',
                    id: null,
                    product_id: it.product_id,
                    product_variant_id: it.product_variant_id
                },
                quantity: Number(it.quantity || 0),
                display_line_total: Number(it.unit_price || 0) * Number(it.quantity || 0)
            }));
        }

        const itemsCount = document.querySelector('.item-count');
        if (itemsCount) itemsCount.textContent = `${totalQuantity} Items`;

        const cartWrap = document.getElementById('checkoutCartItems');
        if (!cartWrap) return;

        cartWrap.innerHTML = '';
        if (!lineItemsToRender.length) {
            cartWrap.innerHTML = `<div style="padding:10px;color:var(--text-light)">Your cart is empty.</div>`;
            return;
        }

        lineItemsToRender.forEach(li => {
            const it = li.cart_item;
            const name = it.product?.name || 'Product';
            const qty = li.quantity || 1;
            const linePrice = li.display_line_total || 0;
            const variantLabel = checkoutVariantLabel(it);

            const img = checkoutCartItemImage(it);

            const row = document.createElement('div');
            row.className = 'ci';
            row.innerHTML = `
                          <div class="ci-img"><img src="${img}" alt=""></div>
                          <div class="ci-info">
                            <div class="ci-name">${escapeCheckoutText(name)}</div>
                            ${variantLabel ? `<div class="ci-variant">${escapeCheckoutText(variantLabel)}</div>` : ''}
                            <div class="ci-qty-row">
                              ${createCheckoutQtyControls(qty)}
                            </div>
                          </div>
                          <div>
                          <div class="ci-price">₹${Math.round(linePrice).toLocaleString('en-IN')}</div>
                          </div>
                        `;
            cartWrap.appendChild(row);
            bindCheckoutQtyControls(row, qty, async nextQty => {
                updatePendingCartItemQuantity(it.product_id, it.product_variant_id, nextQty);
                await renderPendingCheckoutCart();
                window.nbSyncHeaderCartFromPage?.();
            });
        });
    }

    function selectPayMethod(el, type, userClick = false, fromSwitchModal = false) {
        const methodChanged = window.__nbPayMethod !== type;
        window.__nbPayMethod = type;
        if (userClick) {
            window.__codSwitchNudgeHandled = false;
            if (!fromSwitchModal) {
                window.__prepaidSwitchAccepted = false;
            }
        }
        document.querySelectorAll('.pay-method').forEach(m => m.classList.remove('selected'));
        el.classList.add('selected');

        const total = currentTotal;
        const formattedTotal = `₹${total.toLocaleString('en-IN')}`;
        const btnText = type === 'cod' ? `Confirm COD Order — ${formattedTotal}` : `Pay Securely — ${formattedTotal}`;

        const payBtn = document.getElementById('paymentPlaceBtn');
        if (payBtn) payBtn.innerHTML = btnText;

        const placeBtn = document.querySelector('.place-order-btn');
        if (placeBtn) placeBtn.innerHTML = btnText;

        // R9/R10: only a real click (or confirmed prepaid switch) re-prices the order.
        if (userClick && (methodChanged || fromSwitchModal)) {
            return refreshCheckoutSummary();
        }
    }

    function syncPlaceBtn() {
        const sel = document.querySelector('.pay-method.selected');
        if (sel) {
            selectPayMethod(sel, sel.getAttribute('data-method') || 'cashfree');
        } else {
            const formattedTotal = `₹${currentTotal.toLocaleString('en-IN')}`;
            const payBtn = document.getElementById('paymentPlaceBtn');
            if (payBtn) payBtn.innerHTML = `Pay Securely — ${formattedTotal}`;
            const pob = document.querySelector('.place-order-btn');
            if (pob) pob.innerHTML = `Pay Securely — ${formattedTotal}`;
        }
    }



    async function ensureCheckoutToken(couponCode = null, options = {}) {
        const normalizedCode = typeof couponCode === 'string' ? couponCode.trim().toUpperCase() : '';
        const forceRefresh = !!options.forceRefresh;

        if (!forceRefresh && window.__checkoutToken) {
            return {
                success: true,
                token: window.__checkoutToken,
                payload: null
            };
        }

        const res = await fetchWithCsrfRetry(api.checkoutSummaryUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                ...(api.csrf ? {
                    'X-CSRF-TOKEN': api.csrf
                } : {})
            },
            body: JSON.stringify({
                coupon_code: normalizedCode || null,
                // Always send the full balance; server caps it to the allowed % automatically
                coins_to_redeem: window.NB_CHECKOUT_CONFIG?.userCoinsBalance || 0,
                billing_address_id: window.__selectedBillingAddressId ? Number(window.__selectedBillingAddressId) : null,
                shipping_same_as_billing: isShippingSameAsBilling(),
                address_id: window.__selectedAddressId ? Number(window.__selectedAddressId) : null,
                // R9/R10: the server prices COD fee / online-switch discount for the selected method
                payment_method: window.__nbPayMethod || null,
                switched_from_cod: !!window.__prepaidSwitchAccepted
            })
        });

        const wasRedirectedToLogin = res.redirected && /\/login(?:[/?#]|$)/i.test(res.url || '');
        if (res.status === 401 || wasRedirectedToLogin) {
            return { success: false, requiresLogin: true, message: 'Login at checkout to continue.' };
        }
        if (res.status === 419) {
            // 419 = CSRF mismatch, NOT an auth failure.
            // If user is already logged in, don't open the OTP modal — ask them to refresh.
            if (isLoggedIn) {
                return { success: false, requiresLogin: false, message: 'Your session has expired. Please refresh the page and try again.' };
            }
            return { success: false, requiresLogin: true, message: 'Login at checkout to continue.' };
        }

        const payload = await res.json().catch(() => ({}));
        if (!res.ok || !payload.checkout_token) {
            return {
                success: false,
                payload,
                message: payload.message || 'Unable to prepare checkout. Please try again.'
            };
        }

        window.__checkoutToken = payload.checkout_token;

        return {
            success: true,
            token: window.__checkoutToken,
            payload
        };
    }

    function syncCouponUiState(appliedCode = '') {
        const cleanCode = String(appliedCode || '').trim().toUpperCase();
        const isApplied = cleanCode !== '';
        const couponRowEl = document.getElementById('couponRow');
        const couponInput = document.getElementById('couponInput');
        const applyBtn = document.getElementById('couponApplyBtn');
        const removeBtn = document.getElementById('couponRemoveBtn');

        couponRowEl?.classList.toggle('applied', isApplied);
        if (couponInput) {
            couponInput.readOnly = isApplied;
            couponInput.setAttribute('aria-readonly', String(isApplied));
            if (isApplied) {
                couponInput.value = cleanCode;
            }
        }
        if (applyBtn) applyBtn.hidden = isApplied;
        if (removeBtn) removeBtn.hidden = !isApplied;
    }

    /* ══ REFRESH SUMMARY ══ */
    async function refreshCheckoutSummary(options = {}) {
        const couponInput = document.getElementById('couponInput');
        const hasOverride = Object.prototype.hasOwnProperty.call(options, 'couponCode');
        const code = String(hasOverride ? (options.couponCode || '') : (window.__couponCode || '')).trim().toUpperCase();
        const msg = document.getElementById('couponMsg');

        if (msg) {
            msg.classList.add('show');
            msg.style.color = 'var(--text-light)';
            msg.textContent = 'Updating totals...';
        }

        const tokenState = await ensureCheckoutToken(code, {
            forceRefresh: true
        });

        if (tokenState.requiresLogin) {
            if (msg) {
                msg.style.color = 'var(--or)';
                msg.textContent = 'Login at checkout to apply discounts.';
            }
            openOtpModal();
            return;
        }

        if (!tokenState.success) {
            if (hasOverride) {
                window.__couponCode = '';
                syncCouponUiState('');
            }
            if (msg) {
                msg.style.color = 'var(--or)';
                msg.textContent = tokenState.message || 'Error updating totals.';
            }
            return;
        }

        const payload = tokenState.payload || {};
        const pricing = payload.pricing || {};
        window.__latestCheckoutPricing = pricing;
        window.__checkoutToken = payload.checkout_token;

        const appliedDiscount = Number(pricing.display_coupon_discount || 0);
        const appliedCode = (code && appliedDiscount > 0) ? code : '';
        window.__couponCode = appliedCode;
        syncCouponUiState(appliedCode);

        // Update UI
        const totalQuantity = (payload.cart?.items || []).reduce((sum, it) => sum + Number(it.quantity || 0), 0);
        updatePriceUI(pricing, totalQuantity);

        if (msg) {
            if (appliedCode) {
                msg.style.color = '#00a870';
                msg.textContent = `✅ Coupon "${appliedCode}" applied!`;
            } else if (code) {
                msg.style.color = 'var(--or)';
                msg.textContent = 'Coupon code not applicable.';
            } else {
                msg.textContent = '';
                msg.classList.remove('show');
            }
        }

        currentTotal = Number(pricing.grand_total || 0);
        const totalWithCod = currentTotal;
        const payBtn = document.getElementById('paymentPlaceBtn');
        if (payBtn) payBtn.innerHTML = `Pay Securely — ₹${totalWithCod.toLocaleString('en-IN')}`;
        const pob = document.querySelector('.place-order-btn');
        if (pob) pob.innerHTML = `Pay Securely — ₹${totalWithCod.toLocaleString('en-IN')}`;
        syncPlaceBtn();
    }

    /* ══ COUPON ══ */
    async function applyCoupon() {
        const couponInput = document.getElementById('couponInput');
        const msg = document.getElementById('couponMsg');
        if (window.__couponCode) {
            syncCouponUiState(window.__couponCode);
            return;
        }
        const enteredCode = couponInput ? couponInput.value.trim().toUpperCase() : '';
        if (!enteredCode) {
            syncCouponUiState('');
            if (msg) {
                msg.classList.add('show');
                msg.style.color = 'var(--or)';
                msg.textContent = 'Please enter a coupon code.';
            }
            couponInput?.focus();
            return;
        }
        if (couponInput) couponInput.value = enteredCode;
        await refreshCheckoutSummary({ couponCode: enteredCode });
    }

    async function removeCoupon() {
        const couponInput = document.getElementById('couponInput');
        window.__couponCode = '';
        window.__checkoutToken = '';
        if (couponInput) couponInput.value = '';
        syncCouponUiState('');
        await refreshCheckoutSummary({ couponCode: '' });
        couponInput?.focus();
    }

    document.getElementById('couponInput')?.addEventListener('keydown', e => {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (!window.__couponCode) {
                applyCoupon();
            }
        }
    });

    /* ════════════════════════════════════════
       COD OTP MODAL & VERIFICATION LOGIC
    ════════════════════════════════════════ */
    let codResendInterval = null;
    let codWebOtpAbortController = null;

    function stopCodWebOtp() {
        if (codWebOtpAbortController) {
            codWebOtpAbortController.abort();
            codWebOtpAbortController = null;
        }
    }

    function startCodWebOtp() {
        stopCodWebOtp();
        if (!('OTPCredential' in window) || !navigator.credentials || typeof navigator.credentials.get !== 'function') {
            return;
        }

        codWebOtpAbortController = new AbortController();
        navigator.credentials.get({
            otp: { transport: ['sms'] },
            signal: codWebOtpAbortController.signal
        }).then(otp => {
            const code = String(otp?.code || '').replace(/\D/g, '').slice(0, 6);
            const input = document.getElementById('codOtpInput');
            if (input && code) {
                input.value = code;
                if (code.length === 6) {
                    submitCodOtp();
                }
            }
        }).catch(() => {});
    }

    function closeCodOtpModal() {
        stopCodWebOtp();
        const overlay = document.getElementById('codOtpOverlay');
        if (overlay) overlay.style.display = 'none';
        if (codResendInterval) {
            clearInterval(codResendInterval);
            codResendInterval = null;
        }
        const btn = document.querySelector('.place-order-btn');
        if (btn && btn.dataset.originalHtml) {
            btn.disabled = false;
            btn.innerHTML = btn.dataset.originalHtml;
        }
    }

    function startCodResendTimer(seconds = 30) {
        if (codResendInterval) clearInterval(codResendInterval);
        const timerWrap = document.getElementById('codOtpResendTimer');
        const countEl = document.getElementById('codOtpCountdown');
        const resendBtn = document.getElementById('codOtpResendBtn');

        if (timerWrap) timerWrap.style.display = 'inline';
        if (resendBtn) resendBtn.style.display = 'none';
        if (countEl) countEl.textContent = seconds;

        codResendInterval = setInterval(() => {
            seconds--;
            if (countEl) countEl.textContent = seconds;
            if (seconds <= 0) {
                clearInterval(codResendInterval);
                codResendInterval = null;
                if (timerWrap) timerWrap.style.display = 'none';
                if (resendBtn) resendBtn.style.display = 'inline';
            }
        }, 1000);
    }

    async function sendCodOtpRequest(addressId) {
        const errEl = document.getElementById('codOtpError');
        if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }

        try {
            const url = api.sendCodOtpUrl || '/user/checkout/cod/send-otp';
            const res = await fetchWithCsrfRetry(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(api.csrf ? { 'X-CSRF-TOKEN': api.csrf } : {})
                },
                body: JSON.stringify({ address_id: Number(addressId) })
            });

            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg = data.message || (data.errors ? Object.values(data.errors).flat()[0] : 'Unable to send verification code.');
                if (errEl) { errEl.textContent = msg; errEl.style.display = 'block'; }
                if (typeof nbToast === 'function') nbToast(msg, 'error');
                return false;
            }

            if (data.phone_masked) {
                const phoneEl = document.getElementById('codOtpMaskedPhone');
                if (phoneEl) phoneEl.textContent = data.phone_masked;
            }

            startCodResendTimer(data.resend_after || 30);
            startCodWebOtp();
            if (typeof nbToast === 'function') nbToast(data.message || 'Verification code sent!', 'success');
            return true;
        } catch (e) {
            const msg = 'Network error while sending OTP. Please try again.';
            if (errEl) { errEl.textContent = msg; errEl.style.display = 'block'; }
            return false;
        }
    }

    async function resendCodOtp() {
        const addressId = window.__selectedAddressId;
        const resendBtn = document.getElementById('codOtpResendBtn');
        if (resendBtn) { resendBtn.disabled = true; resendBtn.textContent = 'Sending...'; }
        await sendCodOtpRequest(addressId);
        if (resendBtn) { resendBtn.disabled = false; resendBtn.textContent = 'Resend Code'; }
    }

    async function submitCodOtp() {
        const input = document.getElementById('codOtpInput');
        const errEl = document.getElementById('codOtpError');
        const submitBtn = document.getElementById('codOtpSubmitBtn');
        const otpVal = input ? input.value.trim() : '';

        if (!otpVal || otpVal.length < 6) {
            if (errEl) {
                errEl.textContent = 'Please enter the complete 6-digit verification code.';
                errEl.style.display = 'block';
            }
            if (input) input.focus();
            return;
        }

        if (errEl) { errEl.style.display = 'none'; errEl.textContent = ''; }
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Verifying...';
        }

        await placeOrder({ codOtp: otpVal });

        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = 'Verify & Place Order';
        }
    }

    /* ════════════════════════════════════════
       LOGIN & ORDER PLACEMENT LOGIC
    ════════════════════════════════════════ */
    function openOtpModal() {
        if (isLoggedIn) {
            placeOrder();
            return;
        }

        openLoginModal(async (data) => {
            isLoggedIn = true;
            markLoginStepDone();
            updateCsrfToken(data.csrf_token || '');
            await syncPendingCartToServer();

            const hasAddressReady = await ensureCheckoutAddressReady();
            const couponInput = document.getElementById('couponInput');
            if (couponInput && couponInput.value.trim()) {
                window.__checkoutToken = '';
                await applyCoupon();
            } else {
                await loadCartSummary();
            }

            if (!hasAddressReady) {
                nbToast('Login successful! Please add or select a delivery address to place your order.', 'warning', 'Address Required');
                return;
            }

            await placeOrder();
        }, { googleRedirect: window.location.href });
    }
    function findPreferredOnlinePayMethodEl() {
        return document.getElementById('payMethodCashfree')
            || document.getElementById('payMethodRazorpay')
            || document.querySelector('.pay-method[data-method="cashfree"], .pay-method[data-method="razorpay"]');
    }

    function openCodSwitchModal(offer) {
        const overlay = document.getElementById('codSwitchOverlay');
        if (!overlay || !offer) return false;

        const totalSaved = Number(offer.total_savings || 0);
        const discountAmt = Number(offer.estimated_discount || 0);
        const codFeeSaved = Number(offer.cod_fee_saved || 0);
        const codTotal = Number(offer.cod_total || currentTotal || 0);
        const prepaidTotal = Number(offer.prepaid_total || 0);

        const titleEl = document.getElementById('codSwitchTitle');
        const subEl = document.getElementById('codSwitchSubtitle');
        const codEl = document.getElementById('codSwitchCodTotal');
        const onlineEl = document.getElementById('codSwitchOnlineTotal');
        const acceptBtn = document.getElementById('codSwitchAcceptBtn');

        if (titleEl) {
            titleEl.textContent = `Switch to Prepaid & Save ₹${totalSaved.toLocaleString('en-IN', { maximumFractionDigits: 0 })}!`;
        }
        if (subEl) {
            const parts = [];
            if (discountAmt > 0) parts.push(`₹${discountAmt.toLocaleString('en-IN', { maximumFractionDigits: 0 })} online payment discount`);
            if (codFeeSaved > 0) parts.push(`₹${codFeeSaved.toLocaleString('en-IN', { maximumFractionDigits: 0 })} COD fee waived`);
            subEl.textContent = parts.length
                ? `Pay online and unlock ${parts.join(' + ')} immediately.`
                : 'Pay online via UPI, Cards, or NetBanking to save on this order.';
        }
        if (codEl) codEl.textContent = `₹${codTotal.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
        if (onlineEl) onlineEl.textContent = `₹${prepaidTotal.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
        if (acceptBtn) {
            acceptBtn.textContent = `⚡ Switch to Prepaid & Save ₹${totalSaved.toLocaleString('en-IN', { maximumFractionDigits: 0 })}`;
        }

        overlay.style.display = 'flex';
        return true;
    }

    function closeCodSwitchModal() {
        const overlay = document.getElementById('codSwitchOverlay');
        if (overlay) overlay.style.display = 'none';
    }

    async function acceptCodPrepaidSwitch() {
        closeCodSwitchModal();
        const onlineEl = findPreferredOnlinePayMethodEl();
        if (!onlineEl) return;

        window.__prepaidSwitchAccepted = true;
        const method = onlineEl.getAttribute('data-method') || 'cashfree';
        await selectPayMethod(onlineEl, method, true, true);

        const switchRow = document.getElementById('onlineSwitchRow');
        if (switchRow) {
            switchRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    function continueWithCodAfterNudge() {
        window.__codSwitchNudgeHandled = true;
        closeCodSwitchModal();
        placeOrder({ codNudgeAccepted: true });
    }

    async function placeOrder(options = {}) {
        if (!isLoggedIn) {
            openOtpModal();
            return;
        }
        syncResolvedSelectedAddresses();
        const addressId = window.__selectedAddressId;
        const billingAddressId = window.__selectedBillingAddressId || addressId;
        if (!addressId || !billingAddressId) {
            nbToast('Please select a billing and shipping address to continue.', 'warning', 'Address Required');
            return;
        }

        if (!window.__checkoutToken) {
            const tokenState = await ensureCheckoutToken(window.__couponCode || null, {
                forceRefresh: true
            });
            if (tokenState.requiresLogin) {
                openOtpModal();
                return;
            }
            if (!tokenState.success) {
                if (typeof nbAlert === 'function') {
                    nbAlert(tokenState.message || 'Unable to prepare checkout. Please try again.', { title: 'Checkout Notice', type: 'error' });
                } else if (typeof nbToast === 'function') {
                    nbToast(tokenState.message || 'Unable to prepare checkout. Please try again.', 'error');
                }
                return;
            }
        }

        const btn = document.querySelector('.place-order-btn');
        if (btn) {
            if (btn.disabled && !options?.codOtp) return;
            if (!btn.dataset.originalHtml) btn.dataset.originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '⏳ Processing...';
        }

        const resetBtn = () => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = btn.dataset.originalHtml || 'Pay Securely';
            }
        };

        const paymentMethod = document.querySelector('.pay-method.selected')?.getAttribute('data-method') || 'cashfree';
        const isCod = paymentMethod === 'cod';
        const codOtpEnabled = window.NB_CHECKOUT_CONFIG?.codOtpEnabled !== false;

        // Prepaid switch nudge modal on "Confirm COD Order" BEFORE sending any COD OTP
        const switchOffer = window.__latestCheckoutPricing?.online_switch_offer;
        const onlineGatewayEl = findPreferredOnlinePayMethodEl();
        if (isCod
            && !options?.codOtp
            && !options?.codNudgeAccepted
            && !window.__codSwitchNudgeHandled
            && switchOffer?.enabled
            && Number(switchOffer.total_savings || 0) > 0
            && onlineGatewayEl
            && onlineGatewayEl.style.display !== 'none') {
            resetBtn();
            if (openCodSwitchModal(switchOffer)) {
                return;
            }
        }

        // COD OTP verification gate: ONLY triggered if user continues with COD
        if (isCod && codOtpEnabled && !options?.codOtp) {
            resetBtn();
            const overlay = document.getElementById('codOtpOverlay');
            if (overlay) {
                overlay.style.display = 'flex';
                const input = document.getElementById('codOtpInput');
                if (input) {
                    input.value = '';
                    setTimeout(() => input.focus(), 120);
                }
            }
            const sent = await sendCodOtpRequest(addressId);
            if (!sent) {
                closeCodOtpModal();
            }
            return;
        }

        if (paymentMethod === 'razorpay' && typeof Razorpay !== 'function') {
            if (typeof nbToast === 'function') {
                nbToast('Razorpay checkout is loading. Please wait a moment or refresh the page.', 'warning');
            }
            resetBtn();
            return;
        }

        if (paymentMethod === 'cashfree' && typeof Cashfree !== 'function') {
            if (typeof nbToast === 'function') {
                nbToast('Cashfree checkout is loading. Please wait a moment or refresh the page.', 'warning');
            }
            resetBtn();
            return;
        }

        const customerGstin = document.getElementById('customerGstinInput')?.value?.trim().toUpperCase() || '';
        const customerEmail = document.getElementById('customerEmailInput')?.value?.trim() || '';
        if (!isValidOptionalEmail(customerEmail)) {
            if (typeof nbToast === 'function') {
                nbToast('Please enter a valid email address.', 'warning');
            }
            document.getElementById('customerEmailInput')?.focus();
            resetBtn();
            return;
        }

        const requestBody = {
            billing_address_id: Number(billingAddressId),
            shipping_same_as_billing: isShippingSameAsBilling(),
            address_id: Number(addressId),
            coupon_code: window.__couponCode || null,
            // Always send full balance; server caps to allowed % automatically
            coins_to_redeem: window.NB_CHECKOUT_CONFIG?.userCoinsBalance || 0,
            customer_email: customerEmail || null,
            customer_gstin: customerGstin || null,
            payment_method: paymentMethod,
            checkout_token: window.__checkoutToken || ''
        };

        if (options?.codOtp) {
            requestBody.cod_otp = options.codOtp;
        }

        const res = await fetchWithCsrfRetry(api.placeOrderUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                ...(api.csrf ? {
                    'X-CSRF-TOKEN': api.csrf
                } : {})
            },
            body: JSON.stringify(requestBody)
        });

        if (res.status === 401 || res.status === 419) {
            resetBtn();
            openOtpModal();
            return;
        }

        const payload = await res.json().catch(() => ({}));
        if (!res.ok) {
            const errorMsg = payload.message || (payload.errors ? Object.values(payload.errors).flat()[0] : 'Unable to place order.');
            const codErrEl = document.getElementById('codOtpError');

            // If server rejected because COD OTP is required, ensure the modal is displayed and OTP is sent
            const isCodOtpError = isCod && (payload.errors?.cod_otp || errorMsg.toLowerCase().includes('verification code'));
            if (isCodOtpError && !options?.codOtp) {
                resetBtn();
                const overlay = document.getElementById('codOtpOverlay');
                if (overlay) {
                    overlay.style.display = 'flex';
                    const input = document.getElementById('codOtpInput');
                    if (input) {
                        input.value = '';
                        setTimeout(() => input.focus(), 120);
                    }
                }
                await sendCodOtpRequest(addressId);
                return;
            }

            if (options?.codOtp && codErrEl) {
                codErrEl.textContent = errorMsg;
                codErrEl.style.display = 'block';
                const input = document.getElementById('codOtpInput');
                if (input) {
                    input.select();
                    input.focus();
                }
            } else {
                if (typeof nbToast === 'function') nbToast(errorMsg, 'error');
            }
            resetBtn();
            return;
        }

        // On successful placement, close any open COD OTP modal
        closeCodOtpModal();

        if (payload.order && !payload.payment) {
            updateCsrfToken(payload.csrf_token || '');
        }

        const orderNumber = payload.order?.order_number || '';
        const orderId = payload.order?.id || '';
        const intentUuid = payload.payment?.intent_uuid || payload.intent_uuid || '';
        const paymentSessionId = payload.payment?.payment_session_id || '';

        const reportPaymentFailure = async (failedIntentUuid, reason) => {
            if (!failedIntentUuid || !api.paymentFailedUrl) return;
            try {
                await fetchWithCsrfRetry(api.paymentFailedUrl, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        ...(api.csrf ? { 'X-CSRF-TOKEN': api.csrf } : {})
                    },
                    body: JSON.stringify({
                        intent_uuid: failedIntentUuid,
                        reason: String(reason || 'Payment cancelled or failed.').slice(0, 450)
                    })
                });
            } catch (_) {}
        };

        if (payload.payment?.provider === 'razorpay') {
            const razorpayKeyId = payload.payment.razorpay_key_id;
            const razorpayOrderId = payload.payment.razorpay_order_id;

            if (typeof Razorpay !== 'function') {
                if (typeof nbToast === 'function') {
                    nbToast('Razorpay checkout could not load. Please refresh and try again.', 'error');
                }
                resetBtn();
                return;
            }

            const btn = document.querySelector('.place-order-btn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = 'Opening Razorpay...';
            }

            let razorpayHandledFailure = false;
            const options = {
                key: razorpayKeyId,
                amount: Math.round(Number(payload.amount || payload.order?.grand_total || 0) * 100),
                currency: 'INR',
                name: 'NutriBuddy',
                description: intentUuid ? `Checkout #${payload.gateway_order_ref || ''}` : `Order #${orderNumber}`,
                order_id: razorpayOrderId,
                handler: async function (response) {
                    if (btn) btn.innerHTML = 'Verifying...';
                    try {
                        const verifyRes = await fetch('/payment/razorpay/verify', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                ...(api.csrf ? { 'X-CSRF-TOKEN': api.csrf } : {})
                            },
                            body: JSON.stringify({
                                ...(intentUuid ? { intent_uuid: intentUuid } : { order_id: orderId }),
                                razorpay_order_id: response.razorpay_order_id,
                                razorpay_payment_id: response.razorpay_payment_id,
                                razorpay_signature: response.razorpay_signature
                            })
                        });

                        const verifyPayload = await verifyRes.json().catch(() => ({}));
                        if (verifyRes.ok && verifyPayload.success) {
                            window.location.href = verifyPayload.redirect_url || `/user/orders/${verifyPayload.order_id || orderId}/detail`;
                        } else if (verifyRes.status >= 500 && intentUuid) {
                            window.location.href = `/user/checkout/intent/${encodeURIComponent(intentUuid)}/processing`;
                        } else {
                            resetBtn();
                            await reportPaymentFailure(intentUuid, verifyPayload.message || 'Payment verification failed.');
                            if (typeof window.openPaymentFailedModal === 'function') {
                                window.openPaymentFailedModal(verifyPayload.message || 'Payment verification failed. Your cart is preserved — please retry.', Boolean(verifyPayload.stock_conflict));
                            } else if (typeof nbToast === 'function') {
                                nbToast(verifyPayload.message || 'Payment verification failed.', 'error');
                            }
                        }
                    } catch (e) {
                        if (intentUuid) {
                            window.location.href = `/user/checkout/intent/${encodeURIComponent(intentUuid)}/processing`;
                            return;
                        }
                        resetBtn();
                        if (typeof window.openPaymentFailedModal === 'function') {
                            window.openPaymentFailedModal('Payment verification could not complete. Please check My Orders before retrying.');
                        } else if (typeof nbToast === 'function') {
                            nbToast('Payment verification check failed.', 'error');
                        }
                    }
                },
                modal: {
                    ondismiss: async function () {
                        resetBtn();
                        if (!razorpayHandledFailure) {
                            await reportPaymentFailure(intentUuid, 'Payment popup closed before completion.');
                            if (typeof window.openPaymentFailedModal === 'function') {
                                window.openPaymentFailedModal('Payment was cancelled before completion. No order was placed and your cart is saved.');
                            }
                        }
                    }
                },
                prefill: {
                    name: (document.getElementById('firstName')?.value || '') + ' ' + (document.getElementById('lastName')?.value || ''),
                    email: document.getElementById('customerEmailInput')?.value?.trim() || config.email || '',
                    contact: document.getElementById('addressPhone')?.value || ''
                },
                theme: {
                    color: '#063c36'
                }
            };

            const rzp = new Razorpay(options);
            if (typeof rzp.on === 'function') {
                rzp.on('payment.failed', async function (failResp) {
                    razorpayHandledFailure = true;
                    resetBtn();
                    const reason = failResp?.error?.description || failResp?.error?.reason || 'Payment failed.';
                    await reportPaymentFailure(intentUuid, reason);
                    if (typeof window.openPaymentFailedModal === 'function') {
                        window.openPaymentFailedModal(`${reason} No order was placed and your cart items are still saved.`);
                    }
                });
            }
            rzp.open();
            return;
        }

        if (paymentSessionId) {
            if (typeof Cashfree !== 'function') {
                if (typeof nbToast === 'function') {
                    nbToast('Cashfree checkout could not load. Please refresh and try again.', 'error');
                }
                resetBtn();
                return;
            }

            const btn = document.querySelector('.place-order-btn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = 'Opening Cashfree...';
            }

            const cashfree = Cashfree({
                mode: payload.payment?.mode || 'sandbox'
            });

            cashfree.checkout({
                paymentSessionId,
                redirectTarget: '_self'
            });
            return;
        }

        const numEl = document.getElementById('successOrderNumber');
        if (numEl && orderNumber) numEl.textContent = `Order ID: ${orderNumber}`;

        // Wire the "View Order Details" link
        const detailBtn = document.getElementById('orderDetailBtn');
        if (detailBtn && orderId) detailBtn.href = `/user/orders/${orderId}/detail`;

        // Start countdown then redirect
        let countdown = 5;
        const countEl = document.getElementById('redirectCountdown');
        const countTimer = setInterval(() => {
            countdown--;
            if (countEl) countEl.textContent = countdown;
            if (countdown <= 0) {
                clearInterval(countTimer);
                if (orderId) window.location.href = `/user/orders/${orderId}/detail`;
            }
        }, 1000);

        document.getElementById('progressFill').style.width = '100%';
        setTimeout(() => document.getElementById('successOverlay').classList.add('show'), 400);
    }

    async function loadAddresses() {
        const res = await fetchWithCsrfRetry(api.addressesUrl, {
            headers: {
                'Accept': 'application/json'
            }
        });
        const isGuest = res.status === 401 || res.status === 419 || (res.redirected && /\/login(?:[/?#]|$)/i.test(res.url));
        if (isGuest) {
            const panel = document.getElementById('savedAddrPanel');
            if (panel) panel.innerHTML =
                `<div style="padding:14px;color:var(--text-light)">Login at checkout to load saved addresses.</div>`;
            window.__selectedAddressId = '';
            return;
        }
        if (!res.ok) return;

        const payload = await res.json().catch(() => ({}));
        const addresses = payload.data || [];

        if (!addresses.length) {
            window.__selectedAddressId = '';
            return;
        }

        // Pre-fill the form with the most recent address
        const a = addresses[0];
        populateAddressFormFields(a, 'billing');

        window.__selectedBillingAddressId = String(a.id);
        window.__selectedShippingAddressId = String(a.id);
        syncResolvedSelectedAddresses();
    }

    async function loadCartSummary() {
        const res = await fetch(api.cartUrl, {
            headers: {
                'Accept': 'application/json'
            },
            cache: 'no-store'
        });
        const isGuest = res.status === 401 || res.status === 419 || (res.redirected && /\/login(?:[/?#]|$)/i.test(res.url));
        if (isGuest) {
            renderPendingCheckoutCart();
            return;
        }
        if (!res.ok) return;

        const payload = await res.json().catch(() => ({}));
        const items = payload.cart?.items || [];
        const pricing = payload.pricing || {};
        window.__latestCheckoutPricing = pricing;
        const totalQuantity = items.reduce((sum, it) => sum + Number(it.quantity || 0), 0);
        if (totalQuantity < 1) {
            redirectEmptyCheckout();
            return;
        }

        currentTotal = Number(pricing.grand_total || 0);
        updatePriceUI(pricing, totalQuantity);

        const itemsCount = document.querySelector('.item-count');
        if (itemsCount) itemsCount.textContent = `${totalQuantity} Items`;

        const cartWrap = document.getElementById('checkoutCartItems');
        if (cartWrap) {
            cartWrap.innerHTML = '';
            const lineItems = pricing.line_items || [];
            if (!lineItems.length) {
                cartWrap.innerHTML = `<div style="padding:10px;color:var(--text-light)">Your cart is empty.</div>`;
            } else {
                lineItems.forEach(li => {
                    const it = li.cart_item;
                    const name = it.product?.name || 'Product';
                    const qty = li.quantity || 1;
                    const linePrice = li.display_line_total || 0;
                    const variantLabel = checkoutVariantLabel(it);
                    const img = checkoutCartItemImage(it);

                    const row = document.createElement('div');
                    row.className = 'ci';
                    row.innerHTML = `
                                  <div class="ci-img"><img src="${img}" alt=""></div>
                                  <div class="ci-info">
                                    <div class="ci-name">${escapeCheckoutText(name)}</div>
                                    ${variantLabel ? `<div class="ci-variant">${escapeCheckoutText(variantLabel)}</div>` : ''}
                                    <div class="ci-qty-row">
                                      ${createCheckoutQtyControls(qty)}
                                    </div>
                                  </div>
                                  <div>
                                    <div class="ci-price">₹${linePrice.toLocaleString('en-IN', { maximumFractionDigits: 2 })}</div>
                                  </div>
                                `;
                    cartWrap.appendChild(row);
                    bindCheckoutQtyControls(row, qty, async nextQty => {
                        await updateServerCartQuantity(it.id, nextQty);
                        await loadCartSummary();
                        await refreshCheckoutSummary();
                        window.nbSyncHeaderCartFromPage?.();
                    });
                });
            }
        }

        // generate a token for idempotency
        window.__checkoutToken = window.__checkoutToken || '';
        if (!window.__checkoutToken) {
            const tokenState = await ensureCheckoutToken(window.__couponCode || null);
            if (tokenState.requiresLogin) {
                return;
            }
        }

        // Cashfree: update payment button with current total
        const totalWithCod = currentTotal;
        const payBtn = document.getElementById('paymentPlaceBtn');
        if (payBtn) payBtn.innerHTML = `Pay Securely — ₹${totalWithCod.toLocaleString('en-IN')}`;
        const pob = document.querySelector('.place-order-btn');
        if (pob) pob.innerHTML = `Pay Securely — ₹${totalWithCod.toLocaleString('en-IN')}`;
        // update payment button with current total matching selected method
        syncPlaceBtn();
    }


    Object.assign(window, {
        goToPayment,
        editSection,
        switchAddrTab,
        switchShipAddrTab,
        selectSavedAddress,
        selectSavedShippingAddress,
        toggleShippingSameAsBilling,
        deleteAddress,
        saveAndGoToPayment,
        toggleAddrType,
        toggleShipAddrType,
        autoFillCity,
        selectPayMethod,
        applyCoupon,
        removeCoupon,
        openOtpModal,
        placeOrder,
        closeCodOtpModal,
        resendCodOtp,
        submitCodOtp,
        closeCodSwitchModal,
        acceptCodPrepaidSwitch,
        continueWithCodAfterNudge
    });

    function openPaymentFailedModal(message, isConflict = false) {
        const overlay = document.getElementById('paymentFailedOverlay');
        if (!overlay) return;

        const titleEl = document.getElementById('paymentFailedTitle');
        const msgEl = document.getElementById('paymentFailedMessage');
        const retryBtn = document.getElementById('retryPaymentBtn');

        if (titleEl) {
            titleEl.textContent = isConflict ? 'Stock Changed During Payment' : 'Payment Not Completed';
        }
        if (msgEl && message) {
            msgEl.textContent = message;
        }
        if (retryBtn) {
            retryBtn.style.display = isConflict ? 'none' : 'block';
        }

        overlay.style.display = 'flex';
    }

    function closePaymentFailedModal() {
        const overlay = document.getElementById('paymentFailedOverlay');
        if (overlay) overlay.style.display = 'none';
    }

    async function retryCheckoutPayment() {
        closePaymentFailedModal();
        window.__checkoutToken = (window.crypto && typeof window.crypto.randomUUID === 'function')
            ? window.crypto.randomUUID()
            : `retry-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
        try {
            await refreshCheckoutSummary();
        } catch (_) {}
        await placeOrder();
    }

    function switchPaymentMethodFromFailure() {
        closePaymentFailedModal();
        const paySection = document.querySelector('.pay-methods') || document.querySelector('.place-order-btn');
        if (paySection) {
            paySection.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    Object.assign(window, {
        openPaymentFailedModal,
        closePaymentFailedModal,
        retryCheckoutPayment,
        switchPaymentMethodFromFailure
    });

    function bindScopeLocationInputs(scope) {
        const fields = ADDR_SCOPE_FIELDS[scope];
        const phoneEl = addrField(scope, 'phone');
        if (phoneEl) {
            phoneEl.addEventListener('input', function () {
                const digits = this.value.replace(/\D/g, '');
                this.value = (digits.length > 10 && digits.startsWith('91')) ? digits.slice(2, 12) : digits.slice(0, 10);
                this.setCustomValidity(
                    this.value.length > 0 && !/^[0-9]{10}$/.test(this.value)
                        ? 'Please enter a valid 10-digit mobile number (numbers only).'
                        : ''
                );
            });
        }
        const pinEl = addrField(scope, 'pincode');
        if (pinEl) {
            pinEl.addEventListener('input', function () {
                this.value = this.value.replace(/\D/g, '').slice(0, 6);
                this.setCustomValidity(
                    this.value.length > 0 && !/^[0-9]{6}$/.test(this.value)
                        ? 'Please enter a valid 6-digit pincode (numbers only).'
                        : ''
                );
            });
        }
        const stateEl = addrField(scope, 'state');
        const cityEl = addrField(scope, 'city');
        if (stateEl) {
            const toggleStateDropdown = () => {
                const menu = document.getElementById(fields.stateDropdown);
                if (menu && !menu.hidden) {
                    closeCheckoutDropdown(fields.stateDropdown);
                    return;
                }
                renderCheckoutDropdown(fields.stateDropdown, checkoutStateOptions || [], st => selectStateOption(st, scope), 'Search state...', stateEl.value);
            };
            stateEl.addEventListener('click', toggleStateDropdown);
            stateEl.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    toggleStateDropdown();
                }
            });

            if (stateEl.value) {
                hydrateLocationFields(stateEl.value, cityEl?.dataset.oldCity || '', scope);
            }
        }
        if (cityEl) {
            const toggleCityDropdown = () => {
                if (cityEl.disabled) return;
                const menu = document.getElementById(fields.cityDropdown);
                if (menu && !menu.hidden) {
                    closeCheckoutDropdown(fields.cityDropdown);
                    return;
                }
                renderCheckoutDropdown(fields.cityDropdown, checkoutCityOptionsMap[scope] || [], city => selectCityOption(city, scope), 'Search city / district...', cityEl.value);
            };
            cityEl.addEventListener('click', toggleCityDropdown);
            cityEl.addEventListener('keydown', function (e) {
                if (!this.disabled && (e.key === 'Enter' || e.key === ' ')) {
                    e.preventDefault();
                    toggleCityDropdown();
                }
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const codOtpInputEl = document.getElementById('codOtpInput');
        if (codOtpInputEl) {
            codOtpInputEl.addEventListener('input', function () {
                this.value = this.value.replace(/\D/g, '').slice(0, 6);
            });
            codOtpInputEl.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    submitCodOtp();
                }
            });
        }
        bindScopeLocationInputs('billing');
        bindScopeLocationInputs('shipping');

        document.addEventListener('mousedown', function (event) {
            if (!event.target.closest('.checkout-combobox')) {
                closeCheckoutDropdown('stateDropdown');
                closeCheckoutDropdown('cityDropdown');
                closeCheckoutDropdown('shipStateDropdown');
                closeCheckoutDropdown('shipCityDropdown');
            }
        });

        // Only call loadAddresses() if no saved addresses were rendered server-side
        const hasSavedCards = document.querySelectorAll('#savedAddressList .addr-item').length > 0;
        if (!hasSavedCards) {
            loadAddresses();
        }
        loadCartSummary();

        // Restore pending billing & shipping addresses if user logged in midway
        const pending = sessionStorage.getItem('nb_pending_address');
        if (pending) {
            try {
                populateAddressFormFields(JSON.parse(pending), 'billing');
                sessionStorage.removeItem('nb_pending_address');
            } catch (e) { }
        }
        const pendingShip = sessionStorage.getItem('nb_pending_shipping_address');
        const pendingSame = sessionStorage.getItem('nb_pending_shipping_same');
        if (pendingSame === '0') {
            const sameCheckbox = document.getElementById('shippingSameAsBilling');
            if (sameCheckbox) {
                sameCheckbox.checked = false;
                toggleShippingSameAsBilling(false);
            }
            if (pendingShip) {
                try {
                    populateAddressFormFields(JSON.parse(pendingShip), 'shipping');
                    sessionStorage.removeItem('nb_pending_shipping_address');
                } catch (e) { }
            }
            sessionStorage.removeItem('nb_pending_shipping_same');
        }

        const initialPayMethod = document.querySelector('.pay-method.selected') || document.querySelector('.pay-method');
        if (initialPayMethod) {
            selectPayMethod(initialPayMethod, initialPayMethod.getAttribute('data-method'));
        }

        // Refresh checkout summary to get final pricing including auto-applied coins
        refreshCheckoutSummary();
    });

    document.addEventListener('nb:cart-updated', async () => {
        window.__checkoutToken = '';
        await loadCartSummary();
        if (isLoggedIn && document.querySelectorAll('#checkoutCartItems .ci').length > 0) {
            await refreshCheckoutSummary();
        }
    });

    document.getElementById('successOverlay').addEventListener('click', function (e) {
        if (e.target === this) this.classList.remove('show');
    });
})();

