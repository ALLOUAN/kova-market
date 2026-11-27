/**
 * Audience measurement and consent (F-155, F-156).
 *
 * The page carries window.kovaAnalytics = { ga4, meta, tiktok, snapchat, pinterest, google_ads, events }: Meta,
 * TikTok, Snapchat and Pinterest as lists of pixels (each one gets every event), Google Ads as accounts with the
 * label of their purchase conversion. Nothing is requested from Google, Meta, TikTok, Snapchat or Pinterest until the visitor clicks "Accepter" on the cookie banner; the choice is kept six
 * months in the first-party "kova_consent" cookie ("granted" or "denied") and can be changed with any
 * [data-cookie-settings] link. E-commerce events of the page (view_item, add_to_cart, begin_checkout, purchase, search,
 * sign_up, contact, and on the home page view_item_list and view_promotion) are sent once the trackers are loaded;
 * background answers (add to cart, favourites, newsletter) hand theirs to window.kovaTrack. Clicks on home banners
 * and on the products of its selections give select_promotion and select_item (Google Analytics only), clicks on the
 * store's WhatsApp give contact. Each event's id is given to Meta, which merges it with the copy sent by the server
 * (Conversions API).
 */
(function () {
    'use strict';

    var config = window.kovaAnalytics;

    if (!config) {
        return;
    }

    var COOKIE = 'kova_consent';
    var SIX_MONTHS = 60 * 60 * 24 * 182;
    var banner = document.querySelector('[data-cookie-banner]');
    var loaded = false;

    function readConsent() {
        var match = document.cookie.match(/(?:^|; )kova_consent=(granted|denied)/);

        return match ? match[1] : null;
    }

    function saveConsent(value) {
        document.cookie = COOKIE + '=' + value + '; path=/; max-age=' + SIX_MONTHS + '; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    }

    function inject(src) {
        var script = document.createElement('script');
        script.async = true;
        script.src = src;
        document.head.appendChild(script);
    }

    function loadTrackers() {
        if (loaded) {
            return;
        }

        loaded = true;

        // Google Analytics and Google Ads share gtag: loaded once, each account configured.
        var googleIds = (config.ga4 ? [config.ga4] : []).concat(ads.map(function (account) { return account.id; }));

        if (googleIds.length) {
            window.dataLayer = window.dataLayer || [];
            window.gtag = function () { window.dataLayer.push(arguments); };
            window.gtag('js', new Date());
            googleIds.forEach(function (id) { window.gtag('config', id); });
            inject('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(googleIds[0]));
        }

        // Each pixel initialised: Meta then sends every event to all of them.
        if (meta.length) {
            var fbq = window.fbq = function () {
                fbq.callMethod ? fbq.callMethod.apply(fbq, arguments) : fbq.queue.push(arguments);
            };
            window._fbq = fbq;
            fbq.push = fbq;
            fbq.loaded = true;
            fbq.version = '2.0';
            fbq.queue = [];
            meta.forEach(function (id) { fbq('init', id); });
            // The same id as the server's copy (Conversions API): Meta counts the page view once.
            fbq('track', 'PageView', {}, config.page_view_id ? { eventID: config.page_view_id } : undefined);
            inject('https://connect.facebook.net/fr_FR/fbevents.js');
        }

        // TikTok's own loader, which keeps several pixels: ttq.track then reaches all of them.
        if (tiktok.length) {
            var ttq = window.ttq = window.ttq || [];
            window.TiktokAnalyticsObject = 'ttq';
            ttq.methods = ['page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie'];
            ttq.setAndDefer = function (target, method) {
                target[method] = function () { target.push([method].concat(Array.prototype.slice.call(arguments, 0))); };
            };
            ttq.methods.forEach(function (method) { ttq.setAndDefer(ttq, method); });
            ttq.instance = function (id) {
                var instance = ttq._i[id] || [];
                ttq.methods.forEach(function (method) { ttq.setAndDefer(instance, method); });

                return instance;
            };
            ttq.load = function (id, options) {
                var src = 'https://analytics.tiktok.com/i18n/pixel/events.js';
                ttq._i = ttq._i || {};
                ttq._i[id] = [];
                ttq._i[id]._u = src;
                ttq._t = ttq._t || {};
                ttq._t[id] = +new Date();
                ttq._o = ttq._o || {};
                ttq._o[id] = options || {};
                inject(src + '?sdkid=' + encodeURIComponent(id) + '&lib=ttq');
            };
            tiktok.forEach(function (id) { ttq.load(id); });
            ttq.page();
        }

        if (snapchat.length) {
            var snaptr = window.snaptr = function () {
                snaptr.handleRequest ? snaptr.handleRequest.apply(snaptr, arguments) : snaptr.queue.push(arguments);
            };
            snaptr.queue = [];
            snapchat.forEach(function (id) { snaptr('init', id, {}); });
            snaptr('track', 'PAGE_VIEW');
            inject('https://sc-static.net/scevent.min.js');
        }

        if (pinterest.length) {
            var pintrk = window.pintrk = function () { pintrk.queue.push(Array.prototype.slice.call(arguments)); };
            pintrk.queue = [];
            pintrk.version = '3.0';
            pinterest.forEach(function (id) { pintrk('load', id); });
            pintrk('page');
            inject('https://s.pinimg.com/ct/core.js');
        }

        (config.events || []).forEach(send);
    }

    function list(value) {
        if (!value) {
            return [];
        }

        return Array.isArray(value) ? value : [value];
    }

    var meta = list(config.meta);
    var tiktok = list(config.tiktok);
    var snapchat = list(config.snapchat);
    var pinterest = list(config.pinterest);
    var ads = list(config.google_ads);

    /** Snapchat's and Pinterest's names for the store's events (none for the others). */
    var OTHER_NAMES = {
        view_item: ['VIEW_CONTENT', 'pagevisit'],
        add_to_cart: ['ADD_CART', 'addtocart'],
        begin_checkout: ['START_CHECKOUT', null],
        purchase: ['PURCHASE', 'checkout'],
        search: ['SEARCH', 'search'],
        add_to_wishlist: ['ADD_TO_WISHLIST', null],
        generate_lead: ['SUBSCRIBE', 'lead'],
        sign_up: ['SIGN_UP', 'signup']
    };

    /** The store's events (GA4 names) for Meta and TikTok; the same list as App\Services\Storefront\MetaConversions. */
    var NAMES = {
        view_item: ['ViewContent', 'ViewContent'],
        add_to_cart: ['AddToCart', 'AddToCart'],
        begin_checkout: ['InitiateCheckout', 'InitiateCheckout'],
        purchase: ['Purchase', 'PlaceAnOrder'],
        search: ['Search', 'Search'],
        add_to_wishlist: ['AddToWishlist', 'AddToWishlist'],
        generate_lead: ['Lead', 'SubmitForm'],
        sign_up: ['CompleteRegistration', 'CompleteRegistration'],
        contact: ['Contact', 'Contact']
    };

    /** Meta's parameters, as MetaConversions::customData() sends them from the server. */
    function metaData(params) {
        var items = params.items || [];
        var data = { currency: params.currency, value: params.value, order_id: params.transaction_id, search_string: params.search_term, content_category: params.method };

        if (items.length) {
            data.content_type = 'product';
            data.content_ids = items.map(function (item) { return item.item_id; });
            data.contents = items.map(function (item) { return { id: item.item_id, quantity: item.quantity || 1, item_price: item.price }; });
            data.num_items = items.reduce(function (sum, item) { return sum + (item.quantity || 1); }, 0);
            if (items.length === 1) { data.content_name = items[0].item_name; }
        }

        Object.keys(data).forEach(function (key) { if (data[key] === undefined || data[key] === null) { delete data[key]; } });

        return data;
    }

    function clean(data) {
        Object.keys(data).forEach(function (key) { if (data[key] === undefined || data[key] === null) { delete data[key]; } });

        return data;
    }

    /** One event, in each tracker's own vocabulary. Its id lets Meta merge it with the server's copy. */
    function send(event) {
        var params = event.params;
        var items = params.items || [];
        var names = NAMES[event.name];

        if (config.ga4 || ads.length) {
            window.gtag('event', event.name, params);
        }

        // Google Ads: the sale, counted on each account's "Achat" conversion.
        if (event.name === 'purchase') {
            ads.forEach(function (account) {
                if (account.label) {
                    window.gtag('event', 'conversion', { send_to: account.id + '/' + account.label, value: params.value, currency: params.currency, transaction_id: params.transaction_id });
                }
            });
        }

        var other = OTHER_NAMES[event.name];

        if (other && other[0] && snapchat.length) {
            window.snaptr('track', other[0], clean({
                price: params.value,
                currency: params.currency,
                transaction_id: params.transaction_id,
                item_ids: items.length ? items.map(function (item) { return item.item_id; }) : undefined,
                number_items: items.length ? items.reduce(function (sum, item) { return sum + (item.quantity || 1); }, 0) : undefined,
                search_string: params.search_term,
                client_dedup_id: event.id
            }));
        }

        if (other && other[1] && pinterest.length) {
            window.pintrk('track', other[1], clean({
                event_id: event.id,
                value: params.value,
                currency: params.currency,
                order_id: params.transaction_id,
                search_query: params.search_term,
                order_quantity: items.length ? items.reduce(function (sum, item) { return sum + (item.quantity || 1); }, 0) : undefined,
                line_items: items.length ? items.map(function (item) { return { product_id: item.item_id, product_name: item.item_name, product_price: item.price, product_quantity: item.quantity || 1 }; }) : undefined
            }));
        }

        if (!names) {
            return;
        }

        if (meta.length) {
            window.fbq('track', names[0], metaData(params), event.id ? { eventID: event.id } : undefined);
        }

        if (tiktok.length) {
            window.ttq.track(names[1], {
                contents: items.map(function (item) { return { content_id: item.item_id, content_name: item.item_name, quantity: item.quantity, price: item.price }; }),
                content_type: items.length ? 'product' : undefined,
                value: params.value,
                currency: params.currency,
                query: params.search_term
            }, event.id ? { event_id: event.id } : undefined);
        }
    }

    /**
     * Events given by a background answer (add to cart, favourites, newsletter): sent at once, or kept for the
     * moment the visitor accepts.
     */
    window.kovaTrack = function (events) {
        (events || []).forEach(function (event) {
            if (loaded) {
                send(event);
            } else {
                config.events = (config.events || []).concat([event]);
            }
        });
    };

    /** A click to write to the store on WhatsApp ("Contact"); sharing a product on WhatsApp does not count. */
    document.addEventListener('click', function (event) {
        var link = loaded && event.target.closest('a[href*="wa.me/"], a[href*="api.whatsapp.com/send"]');

        if (link && !/wa\.me\/\?/.test(link.getAttribute('href'))) {
            send({ name: 'contact', id: 'contact-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10), params: { method: 'whatsapp' } });
        }
    });

    function showBanner() {
        if (banner) {
            banner.classList.add('isVisible');
        }
    }

    function hideBanner() {
        if (banner) {
            banner.classList.remove('isVisible');
        }
    }

    function readJson(element, attribute) {
        try {
            return JSON.parse(element.getAttribute(attribute));
        } catch (error) {
            return null;
        }
    }

    /**
     * Home page clicks (GA4 only), once the trackers run: a banner ("select_promotion") or a product of a
     * selection ("select_item", with its list and its position in it).
     */
    document.addEventListener('click', function (event) {
        if (!loaded || !config.ga4) {
            return;
        }

        var link = event.target.closest('a[href]');

        if (!link || link.getAttribute('href') === '#') {
            return;
        }

        var banner = link.closest('[data-analytics-promotion]');

        if (banner) {
            var promotion = readJson(banner, 'data-analytics-promotion');

            if (promotion) {
                send({ name: 'select_promotion', params: { items: [promotion] } });
            }

            return;
        }

        var card = link.closest('[data-analytics-item]');
        var list = card && card.closest('[data-analytics-list]');

        if (!card || !list) {
            return;
        }

        var item = readJson(card, 'data-analytics-item');
        var listInfo = readJson(list, 'data-analytics-list');

        if (item && listInfo) {
            var cards = Array.prototype.slice.call(list.querySelectorAll('[data-analytics-item]'));
            item.index = cards.indexOf(card);
            item.item_list_id = listInfo.item_list_id;
            item.item_list_name = listInfo.item_list_name;
            send({ name: 'select_item', params: { item_list_id: listInfo.item_list_id, item_list_name: listInfo.item_list_name, items: [item] } });
        }
    });

    document.addEventListener('click', function (event) {
        var target = event.target.closest('[data-cookie-accept], [data-cookie-decline], [data-cookie-settings]');

        if (!target) {
            return;
        }

        if (target.hasAttribute('data-cookie-settings')) {
            event.preventDefault();
            showBanner();

            return;
        }

        var granted = target.hasAttribute('data-cookie-accept');
        saveConsent(granted ? 'granted' : 'denied');
        hideBanner();

        if (granted) {
            loadTrackers();
        } else if (loaded) {
            // Trackers already running on this page stop at the next page.
            location.reload();
        }
    });

    var consent = readConsent();

    if (consent === 'granted') {
        loadTrackers();
    } else if (consent === null) {
        setTimeout(showBanner, 1500);
    }
})();
