# Taggrs GTM DataLayer for Magento 2
This extension collect eccommerce data from Magento 2 and pushes it to the Google Tag Manager DataLayer.

## Requirements
- Magento Open Source / Adobe Commerce 2.4.7, 2.4.8 or 2.4.9
- PHP 8.1 or higher (as supported by your Magento version)
- For the Hyvä theme: also install [taggrs/magento2-hyva-data-layer](https://github.com/TAGGRS/TAGGRS_Magento2_Hyva)

## Installation
Set your Magento store to maintenance mode.
```bash
bin/magento maintenance:enable
```
Install the extension via composer.
```bash
composer require taggrs/magento2-data-layer
```
Enable module and perform database upgrade.
```bash
bin/magento setup:upgrade
```
Perform dependency-injection compilation.
```bash
bin/magento setup:di:compile
```
Deploy static content.
```bash
bin/magento setup:static-content:deploy
```
Disable maintenance mode.
```bash
bin/magento maintenance:disable
```

## Configuration
The configuration for this extension is located at 

**Stores > Configuration > TAGGRS > Data Layer**

### Google Tag Manager Settings
This tab is to configure GTM. 
1. **Google Tag Manager Code** enter your GTM- tracking code. Not needed when a Container Identifier is used.
2. **Google Tag Manager URL** optional, default `www.googletagmanager.com` (without `https://`). For TAGGRS server side
   tracking, enter your TAGGRS subdomain. The configured host is automatically allowed in Magento's Content Security Policy.
3. **Container Identifier** optional, TAGGRS enhanced tracking. When filled in together with the Google Tag Manager URL,
   `https://{subdomain}/{identifier}.js` (and the `.html` noscript variant) is loaded instead of the GTM snippet, and no
   GTM container ID is printed in the page. Leave empty to keep the classic GTM snippet.
4. **Measurements API secret** / **Measurement ID** enter your GA4 Measurement Protocol credentials, used by the
   server side `purchase` event (Events > *Purchase via Measurement API*). Failures of this request are logged and never
   block placing an order.

### Prices
**Send prices excluding tax (GA4)**
- *No* (default): prices as before. `items[].price` includes tax in cart and checkout events, and `value` is the grand
  total including tax and shipping.
- *Yes*: as recommended by GA4. `items[].price` excludes tax, and `value` is the sum of the items excluding tax, after
  discount, without shipping. Changing this setting changes the revenue reported in GA4.

### Items
**Item ID**

The identifier sent as `items[].item_id`. Choose the one that matches the `id` in your Google Merchant Center feed.
- *SKU* (default): the product SKU.
- *Product ID*: the Magento product ID (`entity_id`).

### Events
Per-event settings to enable or disable measuring

## Events

The events that are currently captured are:

- view_item_list
- view_item
- add_to_cart
- remove_from_cart
- view_cart
- select_promotion
- begin_checkout
- purchase

### view_item_list
This event is triggered on the Catalog Category pages and the Catalog Search Result page. In both cases the DataLayer is rendered in the backend.

Because of the Full Page Cache (FPC) it is necessary to retrieve the user_data part via AJAX before pushing it to the DataLayer global. 

The block for rendering the Catalog Category Datalayer is [Taggrs\DataLayer\Block\Event\CategoryViewItemList](Block/Event/CategoryViewItemList.php). 

The block for rendering the Catalog Search Results DataLayer is [Taggrs\DataLayer\Block\Event\SearchResultsViewItemList](Block/Event/SearchResultsViewItemList.php).

### view_item
This event is triggered on the Catalog Product Page. This DataLayer is rendered in the backend. 

Because of the FPC it is necessary to retrieve the user_data part via AJAX before pushing it to the DataLayer global. 

The block for rendering the DataLayer is [Taggrs\DataLayer\Block\Event\ViewItem](Block/Event/ViewItem.php).

### add_to_cart
This event is triggered when a product is added to the cart. Because adding a product to the cart is an AJAX event in Magento 2, it is necessary to render the DataLayer via an AJAX event.

The DataLayer is rendered in the following frontend controller: [Taggrs\DataLayer\Controller\AddToCart\Index](Controller/AddToCart/Index.php).

### remove_from_cart
This event is triggered when a product is removed from the cart. It can happen from the Minicart, or from the Checkout Cart page.

#### Minicart
Because removing a product from the cart is an AJAX event in Magento 2, it is necessary to render the DataLayer via AJAX.

Because it's impossible to retrieve information about a product that is removed from the cart, it is necessary to have the information about the cart readily available in the frontend.

This data is rendered in [Taggrs\DataLayer\Controller\GetQuoteData\Index](Controller/GetQuoteData/Index.php).

The DataLayer is built and pushed to the DataLayer global in [Taggrs/DataLayer/view/frontend/web/js/checkout-sidebar-mixin.js](view/frontend/web/js/checkout-sidebar-mixin.js).

#### Checkout Cart
Because there's a redirect after removing a product from the cart it's needed to render the DataLayer in the backend and store it in the session to show it in the frontend. 

The DataLayer is built in [Taggrs\DataLayer\Plugin\RemoveFromCart](Plugin/RemoveFromCart.php). Which is registered as a plugin for `Magento\Checkout\Controller\Cart\Delete::beforeExecute()`.

It's then stored in the session and after the redirect it's retrieved from the session and rendered by [Taggrs\DataLayer\Block\SessionDataLayer](Block/SessionDataLayer.php). 

### view_cart
This event is triggered on the Checkout Cart page. Because the checkout pages aren't cached in the FPC it's not necessary to load the user data via AJAX.

The DataLayer is rendered in [Taggrs\DataLayer\Block\Event\ViewCart](Block/Event/ViewCart.php).

view_cart is also triggered via AJAX if the header mini cart is opened. The AJAX DataLayer is rendered in [Taggrs\DataLayer\Controller\ViewCart\Index](Controller/ViewCart/Index.php).

### select_promotion
This event is triggered when a customer applies a discount code. This can be on the Checkout Cart page or on the Checkout Payment page.

#### Checkout Cart page
Because there's a redirect after applying a coupon, it's needed to render the DataLayer in the backend and store it in the session to show it in the frontend, just like the `remove_from_cart` event on the Checkout Cart page.

The DataLayer is built in [Taggrs\DataLayer\Plugin\SelectPromotion](Plugin/SelectPromotion.php).

#### Checkout Payment page
Because applying a coupon on the Checkout Payment page is an AJAX event, the DataLayer needs to be rendered via AJAX too.

The DataLayer is built in [Taggrs\DataLayer\Controller\SelectPromotion\Index](Controller/SelectPromotion/Index.php).

### begin_checkout
This event is triggered on the Checkout Index page. This DataLayer is rendered in the backend in [Taggrs\DataLayer\Block\Event\BeginCheckout](Block/Event/BeginCheckout.php).

### add_shipping_info
This event is triggered on the Checkout Index page when a logged in customer selects his shipping address, or when a guest customer enters the postcode.

The DataLayer is rendered in [Taggrs\Datalayer\Controller\AddShippingInfo\Index](Controller/AddShippingInfo/Index.php).

### add_payment_info
This event is triggered on the Checkout Index page when a customer selects a payment method.


The DataLayer is rendered in [Taggrs\Datalayer\Controller\AddPaymentInfo\Index](Controller/AddPaymentInfo/Index.php).

### purchase
This event is triggered on the Checkout Thank You page. Because in some cases customers will not see the Checkout Thank You page, it's also needed to push the DataLayer from the backend using the Google Measurements API.

#### Checkout Thank You page
This DataLayer is rendered in the backend using [Taggrs\DataLayer\Block\Event\Purchase](Block/Event/Purchase.php).

## Changelog

### Unreleased
New
- New setting *Items > Item ID*: send the product ID instead of the SKU as `item_id` (default *SKU*, so existing shops
  are unchanged).
- Item IDs of all events are resolved in one class, `Model/ItemIdResolver`.

### 1.1.0 (2026-12-08)
Compatibility
- Compatible with Magento 2.4.9 / PHP 8.4, still compatible with Magento 2.4.7 and 2.4.8.
- `composer.json` now declares its requirements (PHP >= 8.1 and the Magento modules it uses).
- `module.xml` uses the URN schema location (the relative path broke installations in `vendor/`) and declares its
  module sequence; the unused `setup_version` was removed.
- Removed the unused `Plugin/ApiDataLayer` class, which depended on a package that is not installed.

New
- TAGGRS enhanced tracking script: new setting *Container Identifier*. The configured tracking host is added to the
  Content Security Policy automatically.
- New setting *Prices > Send prices excluding tax (GA4)* (default *No*, so existing shops are unchanged).

Fixes
- `purchase` via the Measurement API can no longer break placing an order: errors are caught and logged, with a
  3 second timeout. Uses Magento's HTTP client instead of Guzzle. The `client_id` is now taken from the `_ga` cookie in
  the format GA expects (`<random>.<timestamp>`), with a generated id as fallback, and the `coupon` is sent.
  In debug mode the payload (without API secret) is logged to `system.log`.
- `add_shipping_info` and `add_payment_info` fire once per checkout, also after reloading the page; `add_shipping_info`
  now also fires for logged-in customers with a saved address.
- `remove_from_cart` from the Luma minicart no longer gets lost when an item is removed right after opening the minicart.
- `add_to_cart.value` is the value of the added product, not of the whole cart.
- Configurable products use the parent SKU as `item_id` and the child SKU as `item_variant` in all quote based events.
- `view_item_list` uses the final price (special price, catalog price rules), also on search results.
- `currency` added to `view_item_list` and to `select_promotion` on the cart page; `coupon` added to `purchase`.
- JSON in inline scripts is escaped, so product names containing `</script>` no longer break the page.
- Inline scripts are registered with Hyvä's CSP (`$hyvaCsp`) when available.

Upgrade notes
- Run `bin/magento setup:upgrade && bin/magento setup:di:compile && bin/magento setup:static-content:deploy`:
  constructors of several classes changed.
- When using the Hyvä module, update `taggrs/magento2-hyva-data-layer` to 1.1.0 as well.

### 1.0.13 (2026-06-23)
- Bulk-load categories and resolve configurable SKUs without extra queries.
- Non-AJAX `add_to_cart` delivered through the session and the `taggrs_dl_pending` cookie (moved from the Hyvä module).
- Only load quote data when `remove_from_cart` tracking is enabled; fetch it before pushing `remove_from_cart`.
- Prefer the `FPID` cookie over `_ga` as Measurement API `client_id`.
- Skip loading the quote when there is no active cart; fixed the escaped GTM URL and wrong `item_id` values.

### 1.0.0 – 1.0.12 (2024-05 – 2025-03)
Initial releases. See the [git history](https://github.com/TAGGRS/TAGGRS_Magento2/commits/main) for details.
