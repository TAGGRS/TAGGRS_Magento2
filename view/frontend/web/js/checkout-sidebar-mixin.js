define([
    'jquery'
], function ($) {
    'use strict';

    // Never hold up the removal longer than this when the quote data is slow or fails to load
    const QUOTE_DATA_TIMEOUT = 3000;

    return function () {
        return $.widget('mage.sidebar', $.mage.sidebar, {
            _removeItem: function (elem) {
                if (!window.taggersEventsConfig || window.taggersEventsConfig.remove_from_cart !== true) {
                    return this._super(elem);
                }

                const self = this;
                // jQuery UI's _super is a fixed wrapper per method, so it can be called later with the widget as `this`
                const parentRemoveItem = this._super;
                const quoteItemId = $(elem).data('cart-item');

                const pushRemoveFromCart = function () {
                    if (!window.taggrsQuoteData || !window.taggrsQuoteData.hasOwnProperty(quoteItemId)) {
                        return;
                    }

                    const quoteItem = window.taggrsQuoteData[quoteItemId];
                    taggrsPush({
                        event: 'remove_from_cart',
                        ecommerce: {
                            currency: window.taggrsCurrency,
                            value: Math.round(quoteItem.price * (quoteItem.quantity || 1) * 10000) / 10000,
                            items: [quoteItem]
                        }
                    }, true);
                };

                if (window.taggrsQuoteData && window.taggrsQuoteData.hasOwnProperty(quoteItemId)) {
                    pushRemoveFromCart();
                    return parentRemoveItem.call(self, elem);
                }

                if (typeof taggrsWaitForQuoteData !== 'function' && typeof taggrsReloadQuoteData !== 'function') {
                    return parentRemoveItem.call(self, elem);
                }

                // The quote data (loaded when the minicart opens) is not there yet. Wait for it before removing:
                // once the item is removed it is no longer in the quote, and the event could not be built.
                let removed = false;
                const removeOnce = function () {
                    if (removed) {
                        return;
                    }
                    removed = true;
                    parentRemoveItem.call(self, elem);
                };
                const timer = setTimeout(removeOnce, QUOTE_DATA_TIMEOUT);
                const load = typeof taggrsWaitForQuoteData === 'function' ? taggrsWaitForQuoteData : taggrsReloadQuoteData;

                Promise.resolve(load())
                    .then(function () {
                        if (!removed) {
                            pushRemoveFromCart();
                        }
                    })
                    .catch(function (e) {
                        console.warn(e);
                    })
                    .finally(function () {
                        clearTimeout(timer);
                        removeOnce();
                    });
            }
        });
    };
});
