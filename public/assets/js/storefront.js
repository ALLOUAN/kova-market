/*
 * KOVA MARKET storefront behaviour written for the shop (the template's own code is main.min.js).
 */
(() => {
    const money = (amount) => new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(amount).replace(/\s/g, ' ') + ' FCFA';

    /**
     * Keeps a purchase block (x-product.purchase) in step with the chosen attribute values: price, stock,
     * reference, variant sent to the cart. The selected variant carries exactly the chosen values.
     */
    const initPurchase = (root) => {
        const variants = JSON.parse(root.dataset.variants || '[]');
        const limited = Number(root.dataset.limitedStock || 0);
        const find = (selector) => root.querySelector(selector);

        const render = () => {
            const chosen = [...root.querySelectorAll('[data-variant-option]:checked')].map((input) => Number(input.value));
            const variant = variants.find((item) => item.values.length === chosen.length && chosen.every((id) => item.values.includes(id)));
            const buy = root.querySelectorAll('[data-buy]');

            const alert = find('[data-stock-alert]');

            if (!variant) {
                find('[data-stock]').textContent = 'Cette combinaison n’est pas disponible.';
                buy.forEach((button) => button.disabled = true);
                if (alert) {
                    alert.hidden = true;
                }
                return;
            }

            buy.forEach((button) => button.disabled = variant.stock === 0);

            // A sold-out variant offers the back-in-stock alert for that very variant (EX-17).
            if (alert) {
                alert.hidden = variant.stock !== 0;
                alert.querySelector('[data-stock-alert-variant]').value = variant.id;
            }
            find('[data-price]').textContent = money(variant.price);
            find('[data-compare]').hidden = !variant.compare_at_price;
            find('[data-compare]').textContent = variant.compare_at_price ? money(variant.compare_at_price) : '';
            find('[data-sku]').textContent = variant.sku;
            find('[data-variant-id]').value = variant.id;
            find('[data-quantity]').max = Math.max(1, variant.stock);
            find('[data-stock]').textContent = variant.stock === 0
                ? 'Épuisé'
                : (variant.stock <= limited ? `Plus que ${variant.stock} en stock` : 'En stock');
        };

        // Quantity offer: a choice sets the quantity; the prices follow the selected variant; a quantity typed by
        // hand selects the tier it reaches.
        const offer = find('[data-quantity-offer]');
        const quantity = find('[data-quantity]');
        if (offer && quantity) {
            const tiers = JSON.parse(offer.dataset.tiers || '[]');
            const choices = [...offer.querySelectorAll('[data-offer-quantity]')];
            // Same as App\Services\Catalog\QuantityOffers::totalFor: "amount_total" comes off the whole line once,
            // "amount" off each article, "percent" off each article.
            const lineTotal = (price, qty) => {
                const tier = tiers.filter((item) => qty >= item.quantity).pop();
                if (!tier) return price * qty;
                if (tier.type === 'amount_total') return Math.max(0, price * qty - tier.value);
                if (tier.type === 'amount') return Math.max(0, price - tier.value) * qty;
                return Math.round(price * (100 - Math.min(100, tier.value)) / 100) * qty;
            };
            const reprice = () => {
                const variant = variants.find((item) => String(item.id) === String(find('[data-variant-id]').value));
                if (!variant) return;
                choices.forEach((input) => {
                    const qty = Number(input.value);
                    const label = input.closest('label');
                    const total = lineTotal(variant.price, qty);
                    label.querySelector('[data-offer-total]').textContent = money(total);
                    // Crossed out: the normal price ("Prix barré" of a promotion, else the price) times the quantity.
                    const regular = label.querySelector('[data-offer-regular]');
                    const normal = Math.max(variant.price, variant.compare_at_price || 0) * qty;
                    if (regular) { regular.textContent = money(normal); regular.hidden = normal <= total; }
                });
            };
            choices.forEach((input) => input.addEventListener('change', () => {
                quantity.value = input.value;
                quantity.dispatchEvent(new Event('change', { bubbles: true }));
            }));
            quantity.addEventListener('input', () => {
                const qty = Number(quantity.value);
                const reached = choices.filter((input) => qty >= Number(input.value)).pop();
                if (reached) reached.checked = true;
            });
            root.querySelectorAll('[data-variant-option]').forEach((input) => input.addEventListener('change', reprice));
            reprice();
        }

        // Bundles: with a bundle chosen, the cart buttons add the whole bundle; the quantity field and the quantity
        // offer only make sense for the product alone, and only the chosen bundle's variant choices are sent.
        const bundleChoice = find('[data-bundle-choice]');
        if (bundleChoice) {
            const syncBundle = () => {
                const chosen = bundleChoice.querySelector('[data-bundle-radio]:checked')?.value || '';
                const quantityField = find('[data-quantity]');
                if (quantityField) quantityField.hidden = chosen !== '';
                if (offer) offer.hidden = chosen !== '';
                bundleChoice.querySelectorAll('[data-bundle-of]').forEach((select) => { select.disabled = select.dataset.bundleOf !== chosen; });
                bundleChoice.querySelectorAll('.kbd__option').forEach((option) => option.classList.toggle('is-chosen', option.querySelector('[data-bundle-radio]')?.checked));
            };
            bundleChoice.addEventListener('change', syncBundle);
            syncBundle();
        }

        root.querySelectorAll('[data-variant-option]').forEach((input) => input.addEventListener('change', render));
        render();
    };

    /**
     * "Offres et bundles" carousel of the home page: one offer at a time, turning every 6 seconds (paused on hover,
     * still for visitors who limit motion), with arrows and dots.
     */
    const initOffersCarousel = (root) => {
        const container = root.querySelector('.swiper');
        if (!container || typeof window.Swiper === 'undefined' || container.querySelectorAll('.swiper-slide').length < 2) return;
        const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        new window.Swiper(container, {
            slidesPerView: 1,
            spaceBetween: 24,
            loop: true,
            speed: 700,
            autoHeight: false,
            autoplay: still ? false : { delay: 6000, disableOnInteraction: false, pauseOnMouseEnter: true },
            navigation: { prevEl: root.querySelector('[data-offers-prev]'), nextEl: root.querySelector('[data-offers-next]') },
            pagination: { el: root.querySelector('[data-offers-dots]'), clickable: true, bulletClass: 'kova-offers-carousel__dot', bulletActiveClass: 'is-active' },
        });
    };

    /**
     * Quick view (EX-18): the button of a product card carries the URL of the product's fragment, loaded into
     * the modal or side panel it opens (whichever holds a [data-quick-view-body]).
     */
    const loadQuickView = async (button) => {
        const body = document.querySelector('[data-quick-view-body]');

        if (!body) {
            return;
        }

        body.innerHTML = '<p class="text-center py-5 mb-0">Chargement…</p>';

        try {
            const response = await fetch(button.dataset.quickViewUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });

            if (!response.ok) {
                throw new Error(response.statusText);
            }

            body.innerHTML = await response.text();
            body.querySelectorAll('[data-purchase]').forEach(initPurchase);
            body.querySelectorAll('[data-gallery-thumb]').forEach((thumb) => thumb.addEventListener('click', () => {
                body.querySelector('[data-gallery-main]').src = thumb.dataset.galleryThumb;
            }));
        } catch (error) {
            body.innerHTML = `<p class="text-center py-5 mb-0">L’aperçu n’a pas pu être chargé. <a href="${button.dataset.productUrl}">Voir la fiche du produit</a></p>`;
        }
    };

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-quick-view-url]');

        if (button) {
            loadQuickView(button);
        }
    });

    // "Me prévenir" on a sold-out product card: the alert window is shared, the button tells which product.
    document.getElementById('notifyModal')?.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        const modal = event.currentTarget;

        modal.querySelector('[data-stock-alert-product]').value = button?.dataset.productId || '';
        modal.querySelector('[data-stock-alert-variant]').value = '';
        modal.querySelector('[data-stock-alert-name]').textContent = button?.dataset.productName ? `« ${button.dataset.productName} »` : 'ce produit';
    });

    /**
     * "Payez en ligne" band (order form and product pages): the reasons follow one another every 2.5 seconds; on the
     * order form a click chooses online payment.
     */
    const initPayPerks = (perks) => {
        const items = [...perks.querySelectorAll('.kova-pay-perks__item')];
        let current = 0;
        if (perks.dataset.choose) {
            perks.addEventListener('click', () => {
                const radio = document.getElementById(perks.dataset.choose);
                if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); radio.closest('label')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
            });
        }
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || items.length < 2) return;
        setInterval(() => {
            const leaving = items[current];
            leaving.classList.remove('is-active');
            leaving.classList.add('is-leaving');
            setTimeout(() => leaving.classList.remove('is-leaving'), 600);
            current = (current + 1) % items.length;
            items[current].classList.add('is-active');
        }, 2500);
    };
    document.querySelectorAll('[data-pay-perks]').forEach(initPayPerks);

    document.querySelectorAll('[data-purchase]').forEach(initPurchase);
    document.querySelectorAll('[data-offers-carousel]').forEach(initOffersCarousel);

    /**
     * Home hero banners: the theme builds the slider without autoplay; it moves on every 3 seconds, pauses while
     * the pointer is over it and stays still for visitors who ask for reduced motion.
     */
    const autoplayHero = () => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        document.querySelectorAll('.rbt-hero-banner-activation-1').forEach((element) => {
            const slider = element.swiper;

            if (!slider || !slider.autoplay) {
                return;
            }

            slider.params.autoplay = { delay: 3000, disableOnInteraction: false, pauseOnMouseEnter: true };
            slider.autoplay.start();
            element.addEventListener('mouseenter', () => slider.autoplay.stop());
            element.addEventListener('mouseleave', () => slider.autoplay.start());
        });
    };

    if (document.readyState === 'complete') {
        autoplayHero();
    } else {
        window.addEventListener('load', autoplayHero);
    }

    /**
     * Colour swatches of the product cards: the card shows the colour's own picture. The theme (main.min.js) marks
     * the swatch active but looks for the image as a direct child of the card, which our cards wrap: the picture is
     * swapped here, src and srcset (the two sizes the browser actually follows), or the srcset removed when the
     * colour has no smaller copy.
     */
    document.addEventListener('click', (event) => {
        const swatch = event.target.closest('.product-switcher-activation li a[data-src]');
        const image = swatch?.closest('.rbt-card')?.querySelector('.rbt-card-img .rbt-prd-img');

        if (!image) {
            return;
        }

        image.src = swatch.dataset.src;

        if (swatch.dataset.srcset) {
            image.srcset = swatch.dataset.srcset;
        } else {
            image.removeAttribute('srcset');
        }
    });

    /**
     * Banners with several images ([data-banner-slides]): one image after the other, every 4 seconds, cross-faded;
     * paused while the pointer is over it or the tab is hidden, still for visitors who ask for reduced motion.
     */
    document.querySelectorAll('[data-banner-slides]').forEach((slides) => {
        const images = [...slides.querySelectorAll('.kova-banner-slides__img')];

        if (images.length < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        let current = 0;
        let paused = false;
        slides.addEventListener('mouseenter', () => { paused = true; });
        slides.addEventListener('mouseleave', () => { paused = false; });

        window.setInterval(() => {
            if (paused || document.hidden) {
                return;
            }

            images[current].classList.remove('is-active');
            current = (current + 1) % images.length;
            images[current].classList.add('is-active');
        }, 4000);
    });
})();
