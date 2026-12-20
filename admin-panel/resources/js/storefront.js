let deferredPrompt = null;
const SEARCH_HISTORY_KEY = 'hyperlocal:recent-searches';

const isStorefrontShell = () => document.body.classList.contains('storefront-shell');

const storefrontRuntime = () => {
    if (!isStorefrontShell()) {
        return {};
    }

    try {
        return JSON.parse(document.body.getAttribute('data-storefront') || '{}');
    } catch {
        return {};
    }
};

const sfT = (key, replacements = {}) => {
    const runtime = storefrontRuntime();
    let value = runtime.translations?.[key] || key;
    if (value.includes('|') && Object.prototype.hasOwnProperty.call(replacements, 'count')) {
        const [singular, plural] = value.split('|');
        value = Number(replacements.count) === 1 ? singular : (plural || singular);
    }
    Object.entries(replacements).forEach(([name, replacement]) => {
        value = value.replaceAll(`:${name}`, String(replacement));
        value = value.replaceAll(`{${name}}`, String(replacement));
    });
    return value;
};

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || storefrontRuntime().csrf_token || '';

const setInstallVisibility = (visible) => {
    document.querySelectorAll('[data-install-trigger]').forEach((button) => {
        button.hidden = !visible;
    });

    const banner = document.querySelector('[data-install-banner]');
    if (banner) {
        banner.hidden = !visible;
    }
};

const openLocationModal = () => {
    const modal = document.querySelector('[data-location-modal]');
    if (modal) {
        modal.hidden = false;
    }
};

const closeLocationModal = () => {
    const modal = document.querySelector('[data-location-modal]');
    if (modal) {
        modal.hidden = true;
    }
};

const setLocationFeedback = (message, state = 'neutral') => {
    const feedback = document.querySelector('[data-location-feedback]');
    if (!feedback) {
        return;
    }

    if (!message) {
        feedback.hidden = true;
        feedback.textContent = '';
        feedback.dataset.state = 'neutral';
        return;
    }

    feedback.hidden = false;
    feedback.textContent = message;
    feedback.dataset.state = state;
};

const openSideMenu = () => {
    const menu = document.querySelector('[data-side-menu]');
    if (menu) {
        menu.hidden = false;
    }
};

const closeSideMenu = () => {
    const menu = document.querySelector('[data-side-menu]');
    if (menu) {
        menu.hidden = true;
    }
};

const readSearchHistory = () => {
    try {
        return JSON.parse(localStorage.getItem(SEARCH_HISTORY_KEY) || '[]');
    } catch {
        return [];
    }
};

const writeSearchHistory = (query) => {
    const value = query.trim();
    if (!value) {
        return;
    }

    const next = [value, ...readSearchHistory().filter((entry) => entry.toLowerCase() !== value.toLowerCase())]
        .slice(0, 6);

    localStorage.setItem(SEARCH_HISTORY_KEY, JSON.stringify(next));
};

const renderSearchHistory = (searchForm) => {
    const row = document.querySelector('[data-search-history-row]');
    if (!row || !searchForm) {
        return;
    }

    const items = readSearchHistory();
    if (!items.length) {
        row.hidden = true;
        row.innerHTML = '';
        return;
    }

    row.innerHTML = items.map((item) => `
        <button type="button" class="sf-search-history-chip" data-search-history-item="${item.replace(/"/g, '&quot;')}">${item}</button>
    `).join('');
    row.hidden = false;
};

const showNetworkPill = () => {};

const moneyFormatter = new Intl.NumberFormat(undefined, {
    style: 'currency',
    currency: 'INR',
    maximumFractionDigits: 2,
});

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;',
})[char]);

const debounce = (fn, delay = 300) => {
    let timer = null;
    return (...args) => {
        if (timer) {
            clearTimeout(timer);
        }
        timer = window.setTimeout(() => fn(...args), delay);
    };
};

const updateCartChrome = (payload) => {
    const count = Number(payload?.cart_count || 0);
    const total = Number(payload?.cart_total || 0);
    const formattedTotal = payload?.cart_total_label || moneyFormatter.format(total);

    window.HyperLocal = window.HyperLocal || {};
    window.HyperLocal.cartPayload = {
        ...(window.HyperLocal.cartPayload || {}),
        ...(payload || {}),
        cart: payload?.cart || window.HyperLocal.cartPayload?.cart || {},
    };

    const homeCart = document.querySelector('[data-home-cart]');
    const homeShell = document.querySelector('[data-home-shell]');
    if (homeShell instanceof HTMLElement) {
        homeShell.classList.toggle('has-cart', count > 0);
        homeShell.classList.toggle('is-cart-empty', count <= 0);
    }
    if (homeCart instanceof HTMLElement) {
        if (count > 0 && homeCart.hidden) {
            homeCart.classList.add('is-entering');
            homeCart.hidden = false;
            requestAnimationFrame(() => homeCart.classList.remove('is-entering'));
        }
        if (count <= 0) {
            homeCart.hidden = true;
        }
        homeCart.classList.toggle('has-items', count > 0);
        homeCart.classList.toggle('is-empty', count <= 0);
    }

    const homeCartCountLabel = document.getElementById('homeCartCountLabel');
    if (homeCartCountLabel instanceof HTMLElement) {
        homeCartCountLabel.textContent = `(${count} ${count === 1 ? 'Item' : 'Items'})`;
    }
    document.querySelectorAll('[data-home-cart-toggle]').forEach((button) => {
        if (button instanceof HTMLElement) {
            button.hidden = count <= 0;
        }
    });
    if (count <= 0) {
        document.body.classList.remove('sf-home-cart-hidden');
        localStorage.setItem('hyperlocal:home-cart-hidden', '0');
    }

    const desktopCartTotal = document.getElementById('desktopCartTotal');
    const desktopCartBadge = document.getElementById('desktopCartBadge');
    const mobileCartBadge = document.getElementById('mobileCartBadge');
    const bottomCartBadge = document.getElementById('bottomCartBadge');

    if (desktopCartTotal instanceof HTMLElement) {
        desktopCartTotal.textContent = formattedTotal;
    }
    if (desktopCartBadge instanceof HTMLElement) {
        desktopCartBadge.textContent = String(count);
    }
    if (mobileCartBadge instanceof HTMLElement) {
        mobileCartBadge.textContent = String(count);
    }
    if (bottomCartBadge instanceof HTMLElement) {
        bottomCartBadge.textContent = String(count);
    }

    renderCartSidebar(payload);

    const floatingBar = document.querySelector('.sf-floating-cart-bar');
    if (floatingBar instanceof HTMLElement) {
        if (count > 0) {
            floatingBar.hidden = false;
            const strong = floatingBar.querySelector('strong');
            const amount = floatingBar.querySelector('.sf-floating-cart-bar__inner div span');
            if (strong) {
                strong.textContent = sfT('cartItems', { count });
            }
            if (amount) {
                amount.textContent = formattedTotal;
            }
            const mobileCartBadge = floatingBar.querySelector('.sf-floating-cart-bar__icon');
            if (mobileCartBadge) {
                mobileCartBadge.setAttribute('data-count', String(count));
            }
        } else {
            floatingBar.hidden = true;
        }
    }
};

const optimisticCartChrome = (delta) => {
    const desktopCartBadge = document.getElementById('desktopCartBadge');
    const current = Number(desktopCartBadge?.textContent || storefrontRuntime().cart_count || 0);
    const next = Math.max(0, current + Number(delta || 0));
    updateCartChrome({
        cart_count: next,
        cart_total_label: document.getElementById('desktopCartTotal')?.textContent || undefined,
        cart: window.HyperLocal?.cartPayload?.cart || {},
    });
};

const renderCartSidebar = (payload) => {
    const cartItemsContainer = document.getElementById('cartItemsContainer');
    const cartFooter = document.getElementById('cartFooter');
    const cartTotalDisplay = document.getElementById('cartTotalDisplay');
    const cartSubtotalDisplay = document.getElementById('cartSubtotalDisplay');
    const cartDeliveryFeeDisplay = document.getElementById('cartDeliveryFeeDisplay');
    const cartPlatformFeeDisplay = document.getElementById('cartPlatformFeeDisplay');
    const cartSavingsDisplay = document.getElementById('cartSavingsDisplay');
    const cartSavingsLine = document.getElementById('cartSavingsLine');
    const savingBanner = document.querySelector('[data-cart-saving-banner]');
    const count = Number(payload?.cart_count || 0);
    const summary = payload?.summary || {};
    const subtotal = Number(summary.subtotal ?? payload?.cart_subtotal ?? 0);
    const deliveryFee = Number(summary.delivery_fee ?? 0);
    const platformFee = Number(summary.platform_fee ?? 0);
    const savings = Number(summary.discount_total ?? summary.coupon_discount_total ?? 0);
    const formattedTotal = payload?.cart_total_label || moneyFormatter.format(Number(payload?.cart_total || summary.payable_amount || 0));

    if (!(cartItemsContainer instanceof HTMLElement) || !(cartFooter instanceof HTMLElement) || !(cartTotalDisplay instanceof HTMLElement)) {
        return;
    }

    if (count > 0) {
        const items = Array.isArray(payload?.cart?.items) ? payload.cart.items : [];
        if (items.length > 0) {
            cartItemsContainer.innerHTML = items.map((item) => {
                const product = item?.product || {};
                const productName = product?.name || item?.meta?.product_name || item?.name || 'Item';
                const cartItemId = item?.cart_item_id || item?.id || item?.row?.id || '';
                const productId = product?.id || item?.product_id || '';
                const variantId = item?.product_variant_id || item?.variant_id || '';
                const image = product?.image || item?.image || '';
                const quantity = Number(item?.quantity || 0);
                const lineTotal = typeof item?.line_total === 'number' ? item.line_total : Number(item?.line_total || 0);
                const unit = product?.sku || item?.unit || item?.variant_name || '1 unit';
                const imageHtml = image
                    ? `<img src="${escapeHtml(image)}" alt="${escapeHtml(productName)}" loading="lazy" width="56" height="56">`
                    : escapeHtml(productName.trim().charAt(0).toUpperCase() || 'I');

                return `
                    <div class="fm-home-cart-row">
                        <span class="fm-home-cart-row__image">${imageHtml}</span>
                        <div>
                            <strong>${escapeHtml(productName)}</strong>
                            <small>${escapeHtml(unit)}</small>
                            <div class="fm-home-cart-row__price">${moneyFormatter.format(lineTotal)}</div>
                        </div>
                        <div class="fm-product-stepper" data-cart-stepper>
                            <button type="button" class="fm-stepper-btn" data-cart-decrement data-cart-item-id="${escapeHtml(cartItemId)}" data-product-id="${escapeHtml(productId)}" data-variant-id="${escapeHtml(variantId)}" aria-label="Decrease quantity">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            </button>
                            <strong data-cart-quantity>${quantity}</strong>
                            <button type="button" class="fm-stepper-btn" data-cart-increment data-cart-item-id="${escapeHtml(cartItemId)}" data-product-id="${escapeHtml(productId)}" data-variant-id="${escapeHtml(variantId)}" aria-label="Increase quantity">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            </button>
                        </div>
                    </div>
                `;
            }).join('');
        } else {
            cartItemsContainer.innerHTML = `
                <div style="padding: 24px; color: #374151; text-align: center;">
                    <p style="font-weight: 700; margin-bottom: 8px;">${sfT('cartItemsInCart', { count })}</p>
                    <p style="font-size: .9rem; color: #6b7280;">Review your cart total and proceed to checkout.</p>
                </div>
            `;
        }

        if (cartSubtotalDisplay) cartSubtotalDisplay.textContent = moneyFormatter.format(subtotal);
        if (cartDeliveryFeeDisplay) cartDeliveryFeeDisplay.textContent = moneyFormatter.format(deliveryFee);
        if (cartPlatformFeeDisplay) cartPlatformFeeDisplay.textContent = moneyFormatter.format(platformFee);
        if (cartSavingsDisplay) cartSavingsDisplay.textContent = `-${moneyFormatter.format(savings)}`;
        if (cartSavingsLine) cartSavingsLine.hidden = savings <= 0;
        if (savingBanner instanceof HTMLElement) {
            savingBanner.hidden = savings <= 0;
            const message = savingBanner.querySelector('span');
            if (message) message.textContent = `You saved ${moneyFormatter.format(savings)} on this order`;
        }
        cartTotalDisplay.textContent = formattedTotal;
        cartFooter.style.display = 'block';
        return;
    }

    cartItemsContainer.innerHTML = '';
    cartFooter.style.display = 'none';
};

document.addEventListener('storefront:cart-updated', (event) => {
    updateCartChrome(event.detail || {});
});
const renderProductCardQuantity = (card, quantity, cartItemId) => {
    const form = card?.querySelector('[data-cart-form]');
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const productId = form.getAttribute('data-product-id') || '';
    const variantId = form.getAttribute('data-variant-id') || '';
    form.setAttribute('data-cart-item-id', cartItemId ? String(cartItemId) : '');

    if (quantity > 0 && cartItemId) {
        form.innerHTML = `
            <input type="hidden" name="_token" value="${csrfToken()}">
            <input type="hidden" name="product_id" value="${productId}">
            <input type="hidden" name="product_variant_id" value="${variantId}">
            <input type="hidden" name="quantity" value="${quantity}" data-cart-quantity-input>
            <div class="sf-product-card__stepper" data-cart-stepper>
                <button type="button" class="sf-product-card__stepper-btn" data-cart-decrement aria-label="Decrease quantity">&minus;</button>
                <strong data-cart-quantity>${quantity}</strong>
                <button type="button" class="sf-product-card__stepper-btn" data-cart-increment aria-label="Increase quantity">+</button>
            </div>
        `;
        return;
    }

    form.innerHTML = `
        <input type="hidden" name="_token" value="${csrfToken()}">
        <input type="hidden" name="product_id" value="${productId}">
        <input type="hidden" name="product_variant_id" value="${variantId}">
        <input type="hidden" name="quantity" value="1" data-cart-quantity-input>
        <button type="submit" class="sf-product-card__action" data-cart-submit aria-label="Add product">
            <span class="sf-product-card__action-label">ADD</span>
        </button>
    `;
};

const syncAllProductCards = (lookup = {}) => {
    document.querySelectorAll('[data-product-card]').forEach((card) => {
        const key = card.getAttribute('data-cart-key') || '';
        const entry = lookup[key] || null;
        renderProductCardQuantity(card, Number(entry?.quantity || 0), entry?.cart_item_id || null);
    });
};

const setCartFormPending = (form, pending, label = 'Adding') => {
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    form.classList.toggle('is-cart-pending', pending);
    form.querySelectorAll('button').forEach((button) => {
        button.disabled = pending;
    });

    const submit = form.querySelector('[data-cart-submit]');
    if (!(submit instanceof HTMLButtonElement)) {
        return;
    }

    if (pending) {
        submit.dataset.originalLabel = submit.textContent.trim();
        const labelNode = submit.querySelector('.sf-product-card__action-label');
        if (labelNode) {
            labelNode.textContent = label;
        } else {
            submit.textContent = label;
        }
        return;
    }

    const original = submit.dataset.originalLabel;
    if (!original) return;
    const labelNode = submit.querySelector('.sf-product-card__action-label');
    if (labelNode) {
        labelNode.textContent = original;
    } else {
        submit.textContent = original;
    }
    delete submit.dataset.originalLabel;
};

const markStandaloneCartFormUpdated = (form, lookup = {}) => {
    if (!(form instanceof HTMLFormElement) || form.closest('[data-product-card]')) {
        return;
    }

    const productId = form.getAttribute('data-product-id') || '';
    const variantId = form.getAttribute('data-variant-id') || '0';
    const entry = lookup[`${productId}:${variantId || 0}`] || null;
    const submit = form.querySelector('[data-cart-submit]');
    if (submit instanceof HTMLButtonElement && entry?.quantity) {
        submit.textContent = sfT('addedQuantity', { quantity: entry.quantity });
    }

    if (entry?.cart_item_id) {
        form.setAttribute('data-cart-item-id', String(entry.cart_item_id));
    }

    const quantityNode = form.querySelector('[data-cart-quantity]');
    if (quantityNode && entry?.quantity) {
        quantityNode.textContent = String(entry.quantity);
    }

    const quantityInput = form.querySelector('[data-cart-quantity-input]');
    if (quantityInput instanceof HTMLInputElement && entry?.quantity) {
        quantityInput.value = String(entry.quantity);
    }
};

const initProductImageCarousels = () => {
    document.querySelectorAll('[data-product-image-carousel]').forEach((carousel) => {
        if (carousel.dataset.carouselReady === 'true') {
            return;
        }

        const slides = [...carousel.querySelectorAll('[data-product-image-slide]')];
        const dots = [...carousel.querySelectorAll('[data-product-image-dot]')];
        if (slides.length <= 1) {
            return;
        }

        carousel.dataset.carouselReady = 'true';
        let index = 0;

        const activate = (nextIndex) => {
            index = nextIndex % slides.length;
            slides.forEach((slide, slideIndex) => {
                slide.classList.toggle('is-active', slideIndex === index);
            });
            dots.forEach((dot, dotIndex) => {
                dot.classList.toggle('is-active', dotIndex === index);
            });
        };

        window.setInterval(() => {
            if (!document.body.contains(carousel)) {
                return;
            }
            activate(index + 1);
        }, 4500);
    });
};

const initPremiumBannerCarousels = () => {
    document.querySelectorAll('[data-premium-banner-shell]').forEach((shell) => {
        if (shell.dataset.carouselReady === 'true') {
            return;
        }

        const track = shell.querySelector('[data-premium-banner-carousel="true"]');
        if (!(track instanceof HTMLElement)) {
            return;
        }

        const cards = [...track.querySelectorAll('[data-premium-banner-card]')];
        const prev = shell.querySelector('[data-premium-banner-prev]');
        const next = shell.querySelector('[data-premium-banner-next]');
        const dots = [...shell.querySelectorAll('[data-premium-banner-dot]')];
        if (cards.length <= 1) {
            return;
        }

        shell.dataset.carouselReady = 'true';
        let index = 0;
        let timer = null;

        const activate = (nextIndex, smooth = true) => {
            index = (nextIndex + cards.length) % cards.length;
            const card = cards[index];
            track.scrollTo({ left: card.offsetLeft, behavior: smooth ? 'smooth' : 'auto' });
            dots.forEach((dot, dotIndex) => dot.classList.toggle('is-active', dotIndex === index));
        };

        const restart = () => {
            if (timer) {
                window.clearInterval(timer);
            }
            timer = window.setInterval(() => {
                if (document.body.contains(shell)) {
                    activate(index + 1);
                }
            }, 4500);
        };

        prev?.addEventListener('click', () => {
            activate(index - 1);
            restart();
        });
        next?.addEventListener('click', () => {
            activate(index + 1);
            restart();
        });
        dots.forEach((dot, dotIndex) => {
            dot.addEventListener('click', () => {
                activate(dotIndex);
                restart();
            });
        });
        track.addEventListener('scroll', debounce(() => {
            const nextIndex = cards.reduce((closest, card, cardIndex) => {
                const distance = Math.abs(card.offsetLeft - track.scrollLeft);
                return distance < closest.distance ? { index: cardIndex, distance } : closest;
            }, { index: 0, distance: Number.POSITIVE_INFINITY }).index;
            index = nextIndex;
            dots.forEach((dot, dotIndex) => dot.classList.toggle('is-active', dotIndex === index));
        }, 120), { passive: true });
        activate(0, false);
        restart();
    });
};

const initDesktopPageMotion = () => {
    if (!window.matchMedia('(min-width: 1024px)').matches) {
        return;
    }

    const items = [...document.querySelectorAll(`
        .fm-catalog-hero,
        .fm-catalog-section,
        .fm-catalog-products,
        .fm-store-header,
        .fm-store-section,
        .fm-store-card,
        .fm-product-hero,
        .fm-product-panel,
        .fm-cart-store-card,
        .fm-cart-item,
        .fm-cart-bill-card,
        .fm-checkout-card,
        .fm-order-card,
        .fm-order-panel,
        .fm-wallet-balance,
        .fm-wallet-transaction,
        .fm-support-card,
        .fm-notification,
        .fm-seller-card,
        .fm-parcel-form,
        .fm-parcel-sidebar-card,
        .fm-tracking-map-wrapper,
        .fm-tracking-timeline,
        .fm-tracking-details,
        .fm-store-review
    `)].filter((item) => item instanceof HTMLElement);

    if (!items.length) {
        return;
    }

    document.body.classList.add('sf-desktop-motion-ready');
    items.forEach((item, index) => {
        item.classList.add('sf-desktop-motion-item');
        item.style.setProperty('--sf-motion-delay', `${Math.min(index, 8) * 35}ms`);
    });

    if (!('IntersectionObserver' in window)) {
        items.forEach((item) => item.classList.add('is-visible'));
        return;
    }

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) {
                return;
            }

            entry.target.classList.add('is-visible');
            observer.unobserve(entry.target);
        });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });

    items.forEach((item) => observer.observe(item));
};
const initParcelBooking = () => {
    const form = document.querySelector('[data-parcel-form]');
    const runtime = window.StorefrontParcel || {};
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const feedback = form.querySelector('[data-parcel-feedback]');
    const quoteBox = form.querySelector('[data-parcel-quote]');
    const totalNode = form.querySelector('[data-parcel-total]');
    const distanceNode = form.querySelector('[data-parcel-distance]');
    const driverNode = form.querySelector('[data-parcel-driver]');
    const quoteButton = form.querySelector('[data-parcel-quote-button]');
    const bookButton = form.querySelector('[data-parcel-book-button]');
    const ordersContainer = document.querySelector('[data-parcel-orders]');
    const picker = document.querySelector('[data-parcel-picker]');
    const pickerPanel = picker?.querySelector('.sf-parcel-picker__panel');
    const pickerTitle = picker?.querySelector('[data-parcel-picker-title]');
    const pickerSearch = picker?.querySelector('[data-parcel-picker-search]');
    const pickerMapElement = picker?.querySelector('[data-parcel-picker-map]');
    const pickerSelected = picker?.querySelector('[data-parcel-picker-selected]');
    let lastQuote = null;
    let pickerTarget = 'pickup_address';
    let pickerMap = null;
    let pickerMarker = null;
    let pickerAddress = null;
    let pickerAutocomplete = null;
    let addressAutocompleteReady = false;

    const setFeedback = (message, state = 'neutral') => {
        if (!(feedback instanceof HTMLElement)) {
            return;
        }
        feedback.textContent = message || '';
        feedback.dataset.state = state;
    };

    const moneyLabel = (quote) => `${quote?.currency_code || 'INR'} ${Number(quote?.grand_total || 0).toFixed(2)}`;

    const setBusy = (busy) => {
        [quoteButton, bookButton].forEach((button) => {
            if (button instanceof HTMLButtonElement) {
                button.disabled = busy;
            }
        });
    };

    const field = (name, key) => form.querySelector(`[name="${name}[${key}]"]`);

    const addressPayload = (name) => {
        const address = field(name, 'address')?.value?.trim() || '';
        const latitude = field(name, 'latitude')?.value?.trim() || '';
        const longitude = field(name, 'longitude')?.value?.trim() || '';
        return {
            address,
            ...(latitude ? { latitude: Number(latitude) } : {}),
            ...(longitude ? { longitude: Number(longitude) } : {}),
        };
    };

    const setAddress = (name, address) => {
        const addressInput = field(name, 'address');
        const latInput = field(name, 'latitude');
        const lngInput = field(name, 'longitude');
        if (addressInput instanceof HTMLInputElement || addressInput instanceof HTMLTextAreaElement) {
            addressInput.value = address.address || '';
        }
        if (latInput instanceof HTMLInputElement) {
            latInput.value = address.latitude != null ? String(address.latitude) : '';
        }
        if (lngInput instanceof HTMLInputElement) {
            lngInput.value = address.longitude != null ? String(address.longitude) : '';
        }
        lastQuote = null;
        if (quoteBox instanceof HTMLElement) {
            quoteBox.hidden = true;
        }
    };

    const reverseGeocodePoint = async (latitude, longitude) => {
        if (!window.google?.maps?.Geocoder) {
            return {
                address: `${Number(latitude).toFixed(6)}, ${Number(longitude).toFixed(6)}`,
                latitude,
                longitude,
            };
        }

        const geocoder = new window.google.maps.Geocoder();
        const result = await geocoder.geocode({ location: { lat: latitude, lng: longitude } }).catch(() => null);
        return {
            address: result?.results?.[0]?.formatted_address || `${Number(latitude).toFixed(6)}, ${Number(longitude).toFixed(6)}`,
            latitude,
            longitude,
        };
    };

    const addressFromPlace = (place, fallbackText = '') => {
        const location = place?.geometry?.location;
        return {
            address: place?.formatted_address || place?.name || fallbackText,
            latitude: location ? location.lat() : null,
            longitude: location ? location.lng() : null,
        };
    };

    const geocodeAddress = async (name) => {
        const address = addressPayload(name).address;
        if (!address || !window.google?.maps?.Geocoder) {
            return;
        }

        const latInput = field(name, 'latitude');
        const lngInput = field(name, 'longitude');
        if (latInput?.value && lngInput?.value) {
            return;
        }

        const geocoder = new window.google.maps.Geocoder();
        const result = await geocoder.geocode({ address }).catch(() => null);
        const location = result?.results?.[0]?.geometry?.location;
        if (location && latInput instanceof HTMLInputElement && lngInput instanceof HTMLInputElement) {
            latInput.value = String(location.lat());
            lngInput.value = String(location.lng());
        }
    };

    const setupAddressAutocomplete = () => {
        if (addressAutocompleteReady || !window.google?.maps?.places) {
            return;
        }

        form.querySelectorAll('[data-parcel-address-input]').forEach((input) => {
            const name = input.getAttribute('data-parcel-address-input');
            if (!name) return;
            input.addEventListener('input', () => {
                const latInput = field(name, 'latitude');
                const lngInput = field(name, 'longitude');
                if (latInput instanceof HTMLInputElement) latInput.value = '';
                if (lngInput instanceof HTMLInputElement) lngInput.value = '';
                lastQuote = null;
                if (quoteBox instanceof HTMLElement) {
                    quoteBox.hidden = true;
                }
            });
            const autocomplete = new window.google.maps.places.Autocomplete(input, {
                fields: ['formatted_address', 'geometry', 'name'],
            });
            autocomplete.addListener('place_changed', () => {
                const place = autocomplete.getPlace();
                const address = addressFromPlace(place, input.value.trim());
                if (address.latitude != null && address.longitude != null) {
                    setAddress(name, address);
                }
            });
        });

        addressAutocompleteReady = true;
    };

    const waitForGooglePlaces = (attempt = 0) => {
        if (window.google?.maps?.places) {
            setupAddressAutocomplete();
            setupPickerAutocomplete();
            return;
        }
        if (attempt === 0 && typeof window.ensureStorefrontPlacesLoaded === 'function') {
            window.ensureStorefrontPlacesLoaded().then(() => waitForGooglePlaces(40)).catch(() => {});
            return;
        }
        if (attempt < 40) {
            window.setTimeout(() => waitForGooglePlaces(attempt + 1), 250);
        }
    };

    const updatePickerSelected = (address) => {
        pickerAddress = address;
        if (pickerSelected) {
            pickerSelected.textContent = address?.address || sfT('movePinOrSearch');
        }
        if (pickerSearch instanceof HTMLInputElement && address?.address) {
            pickerSearch.value = address.address;
        }
    };

    const setPickerPoint = async (latitude, longitude, addressText = '') => {
        const point = { lat: Number(latitude), lng: Number(longitude) };
        if (pickerMap) {
            pickerMap.setCenter(point);
        }
        if (pickerMarker) {
            pickerMarker.setPosition(point);
        }
        const address = addressText
            ? { address: addressText, latitude: point.lat, longitude: point.lng }
            : await reverseGeocodePoint(point.lat, point.lng);
        updatePickerSelected(address);
    };

    const setupPickerAutocomplete = () => {
        if (!(pickerSearch instanceof HTMLInputElement) || pickerAutocomplete || !window.google?.maps?.places) {
            return;
        }
        pickerAutocomplete = new window.google.maps.places.Autocomplete(pickerSearch, {
            fields: ['formatted_address', 'geometry', 'name'],
        });
        pickerAutocomplete.addListener('place_changed', () => {
            const place = pickerAutocomplete.getPlace();
            const address = addressFromPlace(place, pickerSearch.value.trim());
            if (address.latitude != null && address.longitude != null) {
                setPickerPoint(address.latitude, address.longitude, address.address);
            }
        });
    };

    const openPicker = async (name) => {
        if (!(picker instanceof HTMLElement)) {
            return;
        }
        pickerTarget = name;
        const current = addressPayload(name);
        picker.hidden = false;
        document.body.classList.add('sf-modal-open');
        document.body.classList.add('sf-parcel-picker-open');
        if (pickerTitle) {
            pickerTitle.textContent = name === 'pickup_address' ? sfT('pickupLocation') : sfT('dropLocation');
        }
        if (pickerSearch instanceof HTMLInputElement) {
            pickerSearch.value = current.address || '';
        }

        if (!window.google?.maps && typeof window.ensureStorefrontPlacesLoaded === 'function') {
            await window.ensureStorefrontPlacesLoaded().catch(() => {});
        }

        if (!window.google?.maps || !(pickerMapElement instanceof HTMLElement)) {
            updatePickerSelected({ address: current.address || sfT('googleMapsUnavailable'), latitude: current.latitude, longitude: current.longitude });
            return;
        }

        const center = {
            lat: Number(current.latitude || 12.9716),
            lng: Number(current.longitude || 77.5946),
        };

        if (!pickerMap) {
            pickerMap = new window.google.maps.Map(pickerMapElement, {
                center,
                zoom: 16,
                mapTypeControl: false,
                streetViewControl: false,
                fullscreenControl: false,
            });
            pickerMarker = new window.google.maps.Marker({
                position: center,
                map: pickerMap,
                draggable: true,
            });
            pickerMap.addListener('click', (event) => {
                if (event.latLng) {
                    setPickerPoint(event.latLng.lat(), event.latLng.lng());
                }
            });
            pickerMarker.addListener('dragend', () => {
                const position = pickerMarker.getPosition();
                if (position) {
                    setPickerPoint(position.lat(), position.lng());
                }
            });
        }

        window.setTimeout(() => {
            window.google.maps.event.trigger(pickerMap, 'resize');
            setPickerPoint(center.lat, center.lng, current.address || '');
            setupPickerAutocomplete();
            pickerSearch?.focus();
        }, 80);
    };

    const closePicker = () => {
        if (picker instanceof HTMLElement) {
            picker.hidden = true;
        }
        document.body.classList.remove('sf-parcel-picker-open');
        document.body.classList.remove('sf-modal-open');
    };

    const payload = async (includePayment = false) => {
        await Promise.all([geocodeAddress('pickup_address'), geocodeAddress('delivery_address')]);
        const data = new FormData(form);
        const deliveryTypeControl = form.querySelector('[name="delivery_type"]:checked') || form.querySelector('[name="delivery_type"]');
        const selectedDeliveryType = deliveryTypeControl?.value || 'instant';
        return {
            pickup_address: addressPayload('pickup_address'),
            delivery_address: addressPayload('delivery_address'),
            sender_name: String(data.get('sender_name') || '').trim(),
            sender_phone: String(data.get('sender_phone') || '').trim(),
            receiver_name: String(data.get('receiver_name') || '').trim(),
            receiver_phone: String(data.get('receiver_phone') || '').trim(),
            parcel_type: String(data.get('parcel_type') || '').trim(),
            weight_kg: Number(data.get('weight_kg') || 1),
            delivery_type: selectedDeliveryType,
            ...(includePayment ? { payment_method: String(data.get('payment_method') || 'cod') } : {}),
        };
    };

    const postJson = async (url, body) => {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(body),
        });
        const json = await response.json().catch(() => ({}));
        if (!response.ok) {
            const errors = json.errors || {};
            const firstError = Object.values(errors).flat()[0];
            throw new Error(firstError || json.message || sfT('parcelRequestFailed'));
        }
        return json;
    };

    const renderQuote = (quote) => {
        lastQuote = quote;
        if (quoteBox instanceof HTMLElement) {
            quoteBox.hidden = false;
        }
        if (totalNode) totalNode.textContent = moneyLabel(quote);
        if (distanceNode) distanceNode.textContent = `${Number(quote?.distance_km || 0).toFixed(2)} km`;
        if (driverNode) driverNode.textContent = `${quote?.currency_code || 'INR'} ${Number(quote?.driver_earning || 0).toFixed(2)}`;
    };

    const renderOrder = (order) => {
        const pickup = order?.pickup_address || {};
        const drop = order?.delivery_address || {};
        const status = String(order?.status || 'created').replace(/_/g, ' ');
        return `
            <article class="sf-parcel-order-card" data-parcel-order-id="${escapeHtml(order?.id || '')}">
                <div class="sf-parcel-order-card__head">
                    <div>
                        <strong>${escapeHtml(order?.parcel_number || `#${order?.id || ''}`)}</strong>
                        <small>${escapeHtml(order?.parcel_type || 'Package')} · ${escapeHtml(order?.weight_kg || '1')} kg</small>
                    </div>
                    <span>${escapeHtml(status.charAt(0).toUpperCase() + status.slice(1))}</span>
                </div>
                <div class="sf-parcel-order-card__route">
                    <p><i class="fas fa-dot-circle"></i><span>${escapeHtml(pickup.address || 'Pickup address pending')}</span></p>
                    <p><i class="fas fa-map-marker-alt"></i><span>${escapeHtml(drop.address || 'Drop address pending')}</span></p>
                </div>
                <div class="sf-parcel-order-card__meta">
                    <span>${escapeHtml(order?.currency_code || 'INR')} ${Number(order?.grand_total || 0).toFixed(2)}</span>
                    <span>Pickup OTP ${escapeHtml(order?.pickup_otp || '-')}</span>
                    <span>Delivery OTP ${escapeHtml(order?.delivery_otp || '-')}</span>
                </div>
            </article>
        `;
    };

    const refreshOrders = async () => {
        if (!(ordersContainer instanceof HTMLElement) || !runtime.ordersUrl) {
            return;
        }
        const response = await fetch(runtime.ordersUrl, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const json = await response.json().catch(() => ({}));
        const orders = Array.isArray(json.data) ? json.data : [];
        ordersContainer.innerHTML = orders.length
            ? orders.map(renderOrder).join('')
            : `<div class="sf-parcel-empty">${sfT('noParcelBookings')}</div>`;
    };

    const quoteFare = async () => {
        if (!runtime.quoteUrl) {
            setFeedback(sfT('signInParcelFare'), 'error');
            return null;
        }
        if (!form.reportValidity()) {
            return null;
        }
        setBusy(true);
        setFeedback(sfT('gettingLiveFare'), 'loading');
        try {
            const json = await postJson(runtime.quoteUrl, await payload(false));
            renderQuote(json.data || {});
            setFeedback(sfT('fareEstimateReady'), 'success');
            return json.data || null;
        } catch (error) {
            setFeedback(error.message || sfT('unableToGetFare'), 'error');
            return null;
        } finally {
            setBusy(false);
        }
    };

    quoteButton?.addEventListener('click', quoteFare);

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!runtime.storeUrl) {
            setFeedback(sfT('signInBookParcel'), 'error');
            return;
        }
        if (!form.reportValidity()) {
            return;
        }
        setBusy(true);
        setFeedback(sfT('bookingParcel'), 'loading');
        try {
            if (!lastQuote) {
                const quote = await quoteFare();
                if (!quote) return;
            }
            const json = await postJson(runtime.storeUrl, await payload(true));
            setFeedback(json.message || sfT('parcelBookedSuccessfully'), 'success');
            if (typeof window.showToast === 'function') {
                window.showToast(sfT('parcelBookedSuccessfully'), 'success');
            }
            await refreshOrders();
            lastQuote = null;
            setAddress('delivery_address', { address: '', latitude: null, longitude: null });
            form.querySelector('[name="receiver_name"]').value = '';
            form.querySelector('[name="receiver_phone"]').value = '';
        } catch (error) {
            setFeedback(error.message || sfT('unableToBookParcel'), 'error');
        } finally {
            setBusy(false);
        }
    });

    form.querySelector('[data-parcel-use-current]')?.addEventListener('click', () => {
        if (!navigator.geolocation) {
            setFeedback(sfT('geolocationNotSupportedBrowser'), 'error');
            return;
        }
        setFeedback(sfT('detectingPickupLocation'), 'loading');
        navigator.geolocation.getCurrentPosition(
            async (position) => {
                const address = await reverseGeocodePoint(position.coords.latitude, position.coords.longitude);
                setAddress('pickup_address', address);
                setFeedback(sfT('pickupLocationUpdated'), 'success');
            },
            () => setFeedback(sfT('unableAccessCurrentLocation'), 'error'),
        );
    });

    form.querySelectorAll('[data-parcel-open-picker]').forEach((button) => {
        button.addEventListener('click', () => {
            openPicker(button.getAttribute('data-parcel-open-picker') || 'pickup_address');
        });
    });

    picker?.querySelectorAll('[data-parcel-picker-close]').forEach((button) => {
        button.addEventListener('click', closePicker);
    });

    picker?.querySelector('[data-parcel-picker-confirm]')?.addEventListener('click', () => {
        if (pickerAddress?.address) {
            setAddress(pickerTarget, pickerAddress);
        } else if (pickerSearch instanceof HTMLInputElement && pickerSearch.value.trim()) {
            setAddress(pickerTarget, { address: pickerSearch.value.trim(), latitude: null, longitude: null });
        }
        closePicker();
    });

    picker?.querySelector('[data-parcel-picker-current]')?.addEventListener('click', () => {
        if (!navigator.geolocation) {
            updatePickerSelected({ address: sfT('geolocationNotSupportedBrowser') });
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (position) => setPickerPoint(position.coords.latitude, position.coords.longitude),
            () => updatePickerSelected({ address: sfT('unableAccessCurrentLocation') }),
        );
    });

    pickerSearch?.addEventListener('keydown', async (event) => {
        if (event.key !== 'Enter') {
            return;
        }
        event.preventDefault();
        const text = pickerSearch.value.trim();
        if (!text || !window.google?.maps?.Geocoder) {
            return;
        }
        const geocoder = new window.google.maps.Geocoder();
        const result = await geocoder.geocode({ address: text }).catch(() => null);
        const location = result?.results?.[0]?.geometry?.location;
        if (location) {
            setPickerPoint(location.lat(), location.lng(), result.results[0].formatted_address || text);
        }
    });

    waitForGooglePlaces();
};

const sendCartRequest = async ({ url, method = 'POST', data, form = null, optimisticDelta = 0 }) => {
    setCartFormPending(form, true);
    if (optimisticDelta) {
        optimisticCartChrome(optimisticDelta);
    }
    try {
        const response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: data,
        });

        const json = await response.json().catch(() => ({}));

        if (!response.ok) {
            const message = json.message || sfT('cartUpdateFailed');
            if (typeof window.showToast === 'function') {
                window.showToast(message, 'error');
            }
            setCartFormPending(form, false);
            return null;
        }

        updateCartChrome(json.data || {});
        syncAllProductCards(json.data?.cart_lookup || {});
        document.dispatchEvent(new CustomEvent('storefront:cart-updated', { detail: json.data || {} }));
        setCartFormPending(form, false);
        markStandaloneCartFormUpdated(form, json.data?.cart_lookup || {});
        if (typeof window.showToast === 'function') {
            window.showToast(json.message || sfT('cartUpdated'), 'success', 1800);
        }
        return json;
    } catch (error) {
        setCartFormPending(form, false);
        if (typeof window.showToast === 'function') {
            window.showToast(sfT('cartNetworkError'), 'error');
        }
        return null;
    }
};

const lookupLocation = async (payload) => {
    const runtime = storefrontRuntime();
    if (!runtime.location_lookup_url) {
        throw new Error(sfT('locationLookupUnavailable'));
    }

    const response = await fetch(runtime.location_lookup_url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(payload),
    });

    const json = await response.json().catch(() => ({}));
    if (!response.ok) {
        throw new Error(json.message || sfT('deliveryZoneUnavailable'));
    }

    return json.data;
};

const locationRedirectForZone = (zoneSlug) => {
    const url = new URL(window.location.href);
    url.searchParams.set('zone', zoneSlug);
    window.location.replace(url.toString());
};

window.addEventListener('beforeinstallprompt', (event) => {
    if (!document.querySelector('[data-install-trigger], [data-install-banner]')) {
        return;
    }

    event.preventDefault();
    deferredPrompt = event;
    setInstallVisibility(true);
});

window.addEventListener('appinstalled', () => {
    deferredPrompt = null;
    setInstallVisibility(false);
});

document.addEventListener('click', async (event) => {
    if (!isStorefrontShell()) {
        return;
    }

    const installTrigger = event.target.closest('[data-install-trigger]');
    const openLocation = event.target.closest('[data-open-location]');
    const closeLocation = event.target.closest('[data-close-location]');
    const openMenu = event.target.closest('[data-open-menu]');
    const closeMenu = event.target.closest('[data-close-menu]');
    const zoneOption = event.target.closest('[data-zone-option]');
    const heroDot = event.target.closest('[data-hero-dot]');
    const searchHistoryItem = event.target.closest('[data-search-history-item]');
    const cartSubmit = event.target.closest('[data-cart-submit]');
    const cartIncrement = event.target.closest('[data-cart-increment]');
    const cartDecrement = event.target.closest('[data-cart-decrement]');
    const manualLocationSubmit = event.target.closest('[data-manual-location-submit]');
    const detectLocation = event.target.closest('[data-detect-location]');
    const categoryToggle = event.target.closest('[data-global-category-toggle]');
    const homeCartToggle = event.target.closest('[data-home-cart-toggle]');

    if (categoryToggle) {
        event.preventDefault();
        const collapsed = !document.body.classList.contains('sf-category-sidebar-hidden');
        document.body.classList.toggle('sf-category-sidebar-hidden', collapsed);
        localStorage.setItem('hyperlocal:category-sidebar-hidden', collapsed ? '1' : '0');
        document.querySelectorAll('[data-global-category-toggle]').forEach((button) => {
            button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        });
    }

    if (homeCartToggle) {
        event.preventDefault();
        const collapsed = !document.body.classList.contains('sf-home-cart-hidden');
        document.body.classList.toggle('sf-home-cart-hidden', collapsed);
        localStorage.setItem('hyperlocal:home-cart-hidden', collapsed ? '1' : '0');
        document.querySelectorAll('[data-home-cart-toggle]').forEach((button) => {
            button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        });
    }

    if (installTrigger && deferredPrompt) {
        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
    }

    if (openLocation) {
        openLocationModal();
    }

    if (closeLocation) {
        closeLocationModal();
        setLocationFeedback('');
    }

    if (openMenu) {
        openSideMenu();
    }

    if (closeMenu) {
        closeSideMenu();
    }

    if (zoneOption) {
        localStorage.setItem('hyperlocal:selected-zone', zoneOption.getAttribute('data-zone-option') || '');
    }

    if (heroDot) {
        const track = document.querySelector('[data-hero-carousel] .sf-mobile-hero__track');
        const index = Number(heroDot.getAttribute('data-hero-dot') || 0);
        const slide = track?.children?.[index];
        if (track && slide instanceof HTMLElement) {
            track.scrollTo({
                left: slide.offsetLeft,
                behavior: 'smooth',
            });
        }
    }

    if (searchHistoryItem) {
        const searchForm = document.querySelector('.sf-searchbar');
        const searchInput = searchForm?.querySelector('input[name="q"]');
        if (searchForm && searchInput instanceof HTMLInputElement) {
            searchInput.value = searchHistoryItem.getAttribute('data-search-history-item') || '';
            searchForm.submit();
        }
    }

    if (cartSubmit) {
        event.preventDefault();
        const form = cartSubmit.closest('[data-cart-form]');
        if (form instanceof HTMLFormElement) {
            await sendCartRequest({
                url: form.action,
                method: form.method || 'POST',
                data: new FormData(form),
                form,
                optimisticDelta: Number(form.querySelector('[data-cart-quantity-input]')?.value || 1),
            });
        }
    }

    if (cartIncrement || cartDecrement) {
        event.preventDefault();
        const button = cartIncrement || cartDecrement;
        const form = event.target.closest('[data-cart-form]');
        const stepper = button.closest('[data-cart-stepper]');
        const cartItemId = (form instanceof HTMLFormElement ? form.getAttribute('data-cart-item-id') : null) || button.getAttribute('data-cart-item-id');
        const currentQuantity = Number(stepper?.querySelector('[data-cart-quantity]')?.textContent || form?.querySelector('[data-cart-quantity]')?.textContent || form?.querySelector('[data-cart-quantity-input]')?.value || 0);
        const nextQuantity = cartIncrement ? currentQuantity + 1 : currentQuantity - 1;

        if (cartItemId && nextQuantity <= 0) {
            await sendCartRequest({
                url: `/cart/items/${cartItemId}`,
                method: 'DELETE',
                data: new FormData(),
                form,
                optimisticDelta: -Math.max(1, currentQuantity),
            });
            return;
        }

        if (cartItemId) {
            const formData = new FormData();
            formData.set('quantity', String(nextQuantity));
            formData.set('_method', 'PUT');
            await sendCartRequest({
                url: `/cart/items/${cartItemId}`,
                method: 'POST',
                data: formData,
                form,
                optimisticDelta: cartIncrement ? 1 : -1,
            });
            return;
        }

        if (form instanceof HTMLFormElement) {
            const formData = new FormData(form);
            formData.set('quantity', '1');
            await sendCartRequest({
                url: form.action,
                method: form.method || 'POST',
                data: formData,
                form,
                optimisticDelta: 1,
            });
        }
    }

    if (manualLocationSubmit) {
        event.preventDefault();
        const input = document.querySelector('[data-manual-location-query]');
        if (!(input instanceof HTMLInputElement)) {
            return;
        }

        const query = input.value.trim();
        if (!query) {
            setLocationFeedback(sfT('enterAddressSearch'), 'error');
            return;
        }

        setLocationFeedback(sfT('checkingCoverage'), 'loading');
        try {
            const result = await lookupLocation({ query });
            setLocationFeedback(sfT('deliveryZoneMatched'), 'success');
            localStorage.setItem('hyperlocal:selected-zone', result.zone.slug);
            locationRedirectForZone(result.zone.slug);
        } catch (error) {
            setLocationFeedback(error.message || sfT('deliveryZoneFindFailed'), 'error');
        }
    }

    if (detectLocation) {
        event.preventDefault();
        setLocationFeedback(sfT('detectingLocation'), 'loading');

        try {
            const position = await new Promise((resolve, reject) => {
                navigator.geolocation.getCurrentPosition(resolve, reject, {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 0,
                });
            });

            const result = await lookupLocation({
                latitude: position.coords.latitude,
                longitude: position.coords.longitude,
            });

            setLocationFeedback(sfT('deliveryZoneMatched'), 'success');
            localStorage.setItem('hyperlocal:selected-zone', result.zone.slug);
            locationRedirectForZone(result.zone.slug);
        } catch (error) {
            setLocationFeedback(error.message || 'Unable to detect a supported delivery area.', 'error');
        }
    }
});

document.addEventListener('DOMContentLoaded', () => {
    if (!isStorefrontShell()) {
        return;
    }

    const body = document.body;
    const selectedZone = body.getAttribute('data-selected-zone');
    const storedZone = localStorage.getItem('hyperlocal:selected-zone');

    if (!selectedZone && storedZone) {
        const url = new URL(window.location.href);
        url.searchParams.set('zone', storedZone);
        window.location.replace(url.toString());
        return;
    }

    if (!selectedZone && !storedZone) {
        setTimeout(openLocationModal, 250);
    }

    const renderSuggestions = (suggestions, suggestionsContainer) => {
        if (!suggestionsContainer) {
            return;
        }

        const items = [...(suggestions.products ?? []), ...(suggestions.stores ?? []), ...(suggestions.categories ?? [])];
        if (!items.length) {
            suggestionsContainer.hidden = true;
            suggestionsContainer.innerHTML = '';
            return;
        }

        suggestionsContainer.innerHTML = `
            <ul class="sf-search-suggestions__list">
                ${items.map((item) => `
                    <li>
                        <a href="${escapeHtml(item.href)}" class="sf-search-suggestions__item">
                            <span class="sf-search-suggestions__media">
                                ${item.image ? `<img src="${escapeHtml(item.image)}" alt="">` : '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2"/></svg>'}
                            </span>
                            <span class="sf-search-suggestions__copy">
                                <span class="sf-search-suggestions__title">${escapeHtml(item.title)}</span>
                                <span class="sf-search-suggestions__meta">${escapeHtml(item.type)}${item.subtitle ? ' · ' + escapeHtml(item.subtitle) : ''}</span>
                            </span>
                            ${item.amount ? `
                                <span class="sf-search-suggestions__price">
                                    <strong>${escapeHtml(item.amount)}</strong>
                                    ${item.compare_price_label ? `<s>${escapeHtml(item.compare_price_label)}</s>` : ''}
                                    ${item.discount_label ? `<b>${escapeHtml(item.discount_label)}</b>` : ''}
                                    ${item.saving_label ? `<small>${escapeHtml(item.saving_label)}</small>` : ''}
                                </span>
                            ` : ''}
                        </a>
                    </li>
                `).join('')}
            </ul>
        `;
        suggestionsContainer.hidden = false;
    };

    document.querySelectorAll('.sf-searchbar').forEach((searchForm) => {
        const searchInput = searchForm.querySelector('input[name="q"]');
        const suggestionsContainer = searchForm.querySelector('.sf-search-suggestions');

        if (!(searchForm instanceof HTMLFormElement) || !searchInput || !suggestionsContainer) {
            return;
        }

        const fetchSuggestions = debounce(async () => {
            const query = searchInput.value.trim();
            if (!query) {
                suggestionsContainer.hidden = true;
                suggestionsContainer.innerHTML = '';
                return;
            }

            const params = new URLSearchParams(new FormData(searchForm));
            params.set('q', query);
            const url = `${searchForm.action}?${params.toString()}`;

            try {
                const response = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                    },
                });

                if (!response.ok) {
                    throw new Error('Request failed');
                }

                const json = await response.json();
                renderSuggestions(json.suggestions ?? {}, suggestionsContainer);
            } catch {
                suggestionsContainer.hidden = true;
                suggestionsContainer.innerHTML = '';
            }
        }, 300);

        searchInput.addEventListener('input', () => {
            fetchSuggestions();
        });

        searchForm.addEventListener('submit', () => {
            writeSearchHistory(searchInput.value || '');
        });

        document.addEventListener('click', (event) => {
            if (!searchForm.contains(event.target)) {
                suggestionsContainer.hidden = true;
            }
        });
        renderSearchHistory(searchForm);
    });

    if (localStorage.getItem('hyperlocal:category-sidebar-hidden') === '1') {
        document.body.classList.add('sf-category-sidebar-hidden');
        document.querySelectorAll('[data-global-category-toggle]').forEach((button) => button.setAttribute('aria-expanded', 'false'));
    }
    if (localStorage.getItem('hyperlocal:home-cart-hidden') === '1') {
        document.body.classList.add('sf-home-cart-hidden');
        document.querySelectorAll('[data-home-cart-toggle]').forEach((button) => button.setAttribute('aria-expanded', 'false'));
    }

    updateCartChrome(window.HyperLocal?.cartPayload || storefrontRuntime());
    initProductImageCarousels();
    initPremiumBannerCarousels();
    initParcelBooking();
    initDesktopPageMotion();

    const heroCarousel = document.querySelector('[data-hero-carousel]');
    const heroTrack = heroCarousel?.querySelector('.sf-mobile-hero__track');
    const heroDots = [...(heroCarousel?.querySelectorAll('[data-hero-dot]') ?? [])];

    if (heroTrack && heroDots.length > 1) {
        const syncHeroDots = () => {
            const index = Math.round(heroTrack.scrollLeft / Math.max(heroTrack.clientWidth, 1));
            heroDots.forEach((dot, dotIndex) => {
                dot.classList.toggle('is-active', dotIndex === index);
            });
        };

        heroTrack.addEventListener('scroll', syncHeroDots, { passive: true });
        syncHeroDots();
    }

});

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        if (!isStorefrontShell()) {
            return;
        }

        navigator.serviceWorker.register('/service-worker.js').catch(() => {
            // The storefront should still work if SW registration fails.
        });
    });
}





