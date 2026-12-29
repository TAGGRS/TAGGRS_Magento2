<?php

declare(strict_types=1);

namespace Taggrs\DataLayer\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Decides which identifier goes into items[].item_id, to match the id in the Google Merchant Center feed.
 *
 * SKU (default): the product SKU. Product ID: the Magento product ID (entity_id).
 *
 * All events get their item IDs from this class.
 */
class ItemIdResolver
{
    public const XML_PATH_ITEM_ID = 'taggrs_datalayer/items/item_id';

    public const ITEM_ID_SKU = 'sku';
    public const ITEM_ID_PRODUCT_ID = 'product_id';

    private ScopeConfigInterface $scopeConfig;

    private ProductRepositoryInterface $productRepository;

    public function __construct(
        ScopeConfigInterface $scopeConfig,
        ProductRepositoryInterface $productRepository
    ) {
        $this->scopeConfig = $scopeConfig;
        $this->productRepository = $productRepository;
    }

    public function isProductId(): bool
    {
        return $this->scopeConfig->getValue(self::XML_PATH_ITEM_ID, ScopeInterface::SCOPE_STORE)
            === self::ITEM_ID_PRODUCT_ID;
    }

    /**
     * item_id of a catalog product (view_item, view_item_list).
     */
    public function getProductItemId(ProductInterface $product): string
    {
        return $this->isProductId() ? (string) $product->getId() : (string) $product->getSku();
    }

    /**
     * IDs of a (visible) quote item (cart and checkout events).
     *
     * @return array{item_id:string, item_variant?:string}
     */
    public function getQuoteItemIds(AbstractItem $quoteItem): array
    {
        return $this->isProductId() ? $this->getQuoteItemProductIds($quoteItem) : $this->getQuoteItemSkus($quoteItem);
    }

    /**
     * IDs of a (parent) order item (purchase). $product is the product of the order item, for a configurable the parent.
     *
     * @return array{item_id:string, item_variant?:string}
     */
    public function getOrderItemIds(OrderItemInterface $orderItem, ProductInterface $product): array
    {
        if (!$this->isProductId()) {
            $out = ['item_id' => (string) $product->getSku()];
            if ($product->getSku() !== $orderItem->getSku()) {
                $out['item_variant'] = (string) $orderItem->getSku();
            }
            return $out;
        }

        $out = ['item_id' => (string) $product->getId()];
        if ($orderItem->getProductType() !== 'configurable') {
            return $out;
        }

        $variantId = $this->getOrderItemChildProductId($orderItem);
        if ($variantId !== '' && $variantId !== $out['item_id']) {
            $out['item_variant'] = $variantId;
        }

        return $out;
    }

    /**
     * Resolve parent/variant product IDs: the quote item product is the parent, the "simple_product" option the child.
     *
     * @return array{item_id:string, item_variant?:string}
     */
    private function getQuoteItemProductIds(AbstractItem $quoteItem): array
    {
        $product = $quoteItem->getProduct();
        $out = ['item_id' => (string) ($product ? $product->getId() : $quoteItem->getProductId())];

        if (!$product || $product->getTypeId() !== 'configurable') {
            return $out;
        }

        $simpleOption = $quoteItem->getOptionByCode('simple_product');
        $variantId = $simpleOption ? (string) $simpleOption->getProductId() : '';
        if ($variantId !== '' && $variantId !== $out['item_id']) {
            $out['item_variant'] = $variantId;
        }

        return $out;
    }

    /**
     * Resolve parent/variant skus without productRepository calls.
     *
     * @return array{item_id:string, item_variant?:string}
     */
    private function getQuoteItemSkus(AbstractItem $quoteItem): array
    {
        // Default: simple / non-configurable
        $itemId = (string) $quoteItem->getSku();
        $out = ['item_id' => $itemId];

        $product = $quoteItem->getProduct();
        if (!$product) {
            return $out;
        }

        if ($product->getTypeId() !== 'configurable') {
            return $out;
        }

        // Configurable: the quote item sku is the child sku, and Product::getSku() of a configurable with a
        // selected child also returns the child sku. The raw "sku" attribute is the parent sku.
        $parentSku = (string) $product->getData('sku');
        if ($parentSku !== '') {
            $simpleOption = $quoteItem->getOptionByCode('simple_product');
            $variantSku = ($simpleOption && $simpleOption->getProduct())
                ? (string) $simpleOption->getProduct()->getSku()
                : (string) $quoteItem->getSku();

            $out['item_id'] = $parentSku;
            if ($variantSku !== '' && $variantSku !== $parentSku) {
                $out['item_variant'] = $variantSku;
            }
            return $out;
        }

        // Fallbacks: try to get the selected simple sku from options
        $simpleSku = $quoteItem->getProductOptionByCode('simple_sku');

        // Many setups: quoteItem sku = parent sku, simple_sku = variant
        if (is_string($simpleSku) && $simpleSku !== '') {
            $out['item_variant'] = $simpleSku;
            // keep item_id as parent sku (quoteItem sku)
            return $out;
        }

        // Fallback: sometimes quoteItem sku is simple sku; try to infer parent from "super_product_config"
        $cfg = $quoteItem->getProductOptionByCode('super_product_config');
        if (is_array($cfg) && !empty($cfg['product_id'])) {
            try {
                $parent = $this->productRepository->getById((int)$cfg['product_id']);
                $out['item_id'] = (string) $parent->getSku();
                $out['item_variant'] = (string) $quoteItem->getSku();
            } catch (\Throwable $e) {
                // keep defaults
            }
        }

        return $out;
    }

    /**
     * Product ID of the child of a configurable order item. The order item sku is the child sku, which is the fallback
     * when the child items are not loaded.
     */
    private function getOrderItemChildProductId(OrderItemInterface $orderItem): string
    {
        $children = method_exists($orderItem, 'getChildrenItems') ? $orderItem->getChildrenItems() : [];
        foreach ($children ?: [] as $child) {
            if ($child->getProductId()) {
                return (string) $child->getProductId();
            }
        }

        try {
            return (string) $this->productRepository->get((string) $orderItem->getSku())->getId();
        } catch (\Throwable $e) {
            return '';
        }
    }
}
