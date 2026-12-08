define([
    'mage/utils/wrapper'
], function (wrapper) {
    'use strict';

    /**
     * Logged-in customers with a saved address get their shipping rates through the
     * customer-address processor instead of new-address, so add_shipping_info needs
     * a hook here as well. The persisted limit keeps it at one event per checkout.
     */
    return function (customerAddress) {
        customerAddress.getRates = wrapper.wrapSuper(customerAddress.getRates, function (address) {
            this._super(address);

            if (address && address.postcode) {
                taggrsAjaxEvent('addshippinginfo', () => {}, 1, true);
            }
        });

        return customerAddress;
    };
});
