<?php

declare(strict_types=1);

namespace Taggrs\DataLayer\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Decides which amounts go into the data layer.
 *
 * Default (legacy): prices as Magento shows them to the customer (incl. tax for quote items) and the
 * grand total (incl. tax and shipping) as `value`.
 *
 * With "Send prices excluding tax" enabled (GA4 recommendation): item prices excl. tax and `value` =
 * sum of the items excl. tax, after discount, without shipping.
 */
class PriceCalculator
{
    public const XML_PATH_EXCLUDE_TAX = 'taggrs_datalayer/prices/exclude_tax';

    private ScopeConfigInterface $scopeConfig;

    private CatalogHelper $catalogHelper;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        CatalogHelper $catalogHelper
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->catalogHelper = $catalogHelper;
    }

    public function isExcludeTax(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_EXCLUDE_TAX, ScopeInterface::SCOPE_STORE);
    }

    /**
     * Unit price of a catalog product (view_item, view_item_list): the final price, so special prices and
     * catalog price rules are included.
     */
    public function getProductPrice(ProductInterface $product): float
    {
        $price = $this->getFinalPriceValue($product);

        if (!$this->isExcludeTax()) {
            return $price;
        }

        return (float) $this->catalogHelper->getTaxPrice($product, $price, false);
    }

    /**
     * Final price as entered in the catalog (no tax added or removed).
     *
     * First choice is the price model Magento itself uses to render the price on the page
     * (min of regular, special and catalog rule price; for configurables the cheapest child), so the
     * data layer shows the price the customer sees. getFinalPrice() alone is not enough in product
     * collections (category / search): special_price may not be loaded there. The price index value
     * ("final_price" in the collection) and getFinalPrice() are fallbacks.
     */
    private function getFinalPriceValue(ProductInterface $product): float
    {
        if (method_exists($product, 'getPriceInfo')) {
            try {
                $value = $product->getPriceInfo()->getPrice('final_price')->getValue();
                if ($value !== false && $value !== null && (float) $value > 0) {
                    return (float) $value;
                }
            } catch (\Throwable $e) {
                // fall through to the index / product value
            }
        }

        $indexedFinalPrice = $product->getData('final_price');
        if ($indexedFinalPrice !== null && $indexedFinalPrice !== '') {
            return (float) $indexedFinalPrice;
        }

        return (float) $product->getFinalPrice();
    }

    /**
     * Unit price of a quote item (cart and checkout events).
     */
    public function getQuoteItemPrice(AbstractItem $item): float
    {
        if (!$this->isExcludeTax()) {
            return (float) $item->getPriceInclTax();
        }

        $qty = (float) $item->getQty();
        if ($qty > 0 && $item->getRowTotal() !== null) {
            return round((float) $item->getRowTotal() / $qty, 4);
        }

        return (float) $item->getConvertedPrice();
    }

    /**
     * `value` of a quote-based event (view_cart, begin_checkout, add_shipping_info, add_payment_info).
     */
    public function getQuoteValue(CartInterface $quote): float
    {
        if (!$this->isExcludeTax()) {
            return (float) $quote->getGrandTotal();
        }

        $value = 0.0;
        foreach ($quote->getAllVisibleItems() as $item) {
            $value += (float) $item->getRowTotal() - abs((float) $item->getDiscountAmount());
        }

        return max(0.0, round($value, 4));
    }

    /**
     * `value` of the purchase event.
     */
    public function getOrderValue(OrderInterface $order): float
    {
        if (!$this->isExcludeTax()) {
            return (float) $order->getGrandTotal();
        }

        $value = 0.0;
        foreach ($order->getItems() as $item) {
            if ($item->getParentItemId()) {
                continue;
            }
            $value += (float) $item->getRowTotal() - abs((float) $item->getDiscountAmount());
        }

        return max(0.0, round($value, 4));
    }
}
