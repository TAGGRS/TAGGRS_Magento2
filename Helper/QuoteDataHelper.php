<?php

namespace Taggrs\DataLayer\Helper;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Checkout\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Quote\Model\Quote;
use Magento\SalesRule\Api\Data\CouponInterface;
use Magento\SalesRule\Model\CouponFactory;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Taggrs\DataLayer\Model\PriceCalculator;

/**
 * To retrieve data from current customer quote
 */
class QuoteDataHelper extends AbstractHelper
{
    private Session $checkoutSession;
    private CouponFactory $couponFactory;
    private ProductRepositoryInterface $productRepository;

    private CategoryCollectionFactory $categoryCollectionFactory;
    private StoreManagerInterface $storeManager;
    private PriceCalculator $priceCalculator;

    public function __construct(
        Session $checkoutSession,
        CouponFactory $couponFactory,
        CategoryRepositoryInterface $categoryRepository,
        ProductRepositoryInterface $productRepository,
        CategoryCollectionFactory $categoryCollectionFactory,
        StoreManagerInterface $storeManager,
        ?PriceCalculator $priceCalculator = null
    ) {
        $this->checkoutSession = $checkoutSession;
        $this->couponFactory = $couponFactory;
        $this->productRepository = $productRepository;

        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->storeManager = $storeManager;
        $this->priceCalculator = $priceCalculator ?? ObjectManager::getInstance()->get(PriceCalculator::class);

        parent::__construct($categoryRepository);
    }

    /**
     * Bulk-load category name + level for all categories used in the quote.
     *
     * @return array<int, array{name:string, level:int}>
     */
    private function preloadCategoryMapFromQuote(Quote $quote): array
    {
        $ids = [];

        foreach ($quote->getAllVisibleItems() as $item) {
            $p = $item->getProduct();
            if (!$p) {
                continue;
            }

            foreach (($p->getCategoryIds() ?: []) as $cid) {
                $cid = (int) $cid;
                if ($cid > 0) {
                    $ids[$cid] = true;
                }
            }
        }

        $ids = array_keys($ids);
        if (!$ids) {
            return [];
        }

        $storeId = (int) $this->storeManager->getStore()->getId();

        $collection = $this->categoryCollectionFactory->create();
        $collection->setStoreId($storeId);
        $collection->addAttributeToSelect(['name', 'level']);
        $collection->addAttributeToFilter('entity_id', ['in' => $ids]);

        $map = [];
        foreach ($collection as $cat) {
            $id = (int) $cat->getId();
            $name = (string) $cat->getName();
            if ($id && $name !== '') {
                $map[$id] = [
                    'name' => $name,
                    'level' => (int) $cat->getLevel(),
                ];
            }
        }

        return $map;
    }

    /**
     * Resolve parent/variant skus without productRepository calls.
     *
     * @return array{item_id:string, item_variant?:string}
     */
    private function resolveItemIdsFromQuoteItem($quoteItem): array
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

    public function getItemByProduct(ProductInterface $product): array
    {
        $item = [
            'item_id' => $product->getSku(),
            'item_name' => $product->getName(),
            'price' => $this->priceCalculator->getProductPrice($product),
        ];

        // No bulk map here (single product context), fallback path is cached anyway
        return array_merge($item, $this->getCategoryNamesByProduct($product, 5, null));
    }

    /**
     * GA4 item for one (visible) quote item: parent sku as item_id, child sku as item_variant.
     *
     * @param array<int, array{name:string, level:int}>|null $categoryMap
     */
    public function getItemFromQuoteItem(
        AbstractItem $quoteItem,
        ?array $categoryMap = null,
        bool $includeDiscount = false,
        bool $includeCouponCode = false
    ): array {
        $ids = $this->resolveItemIdsFromQuoteItem($quoteItem);

        $item = ['item_id' => $ids['item_id']];
        if (!empty($ids['item_variant'])) {
            $item['item_variant'] = $ids['item_variant'];
        }

        $item['item_name'] = $quoteItem->getName();
        $item['price'] = $this->priceCalculator->getQuoteItemPrice($quoteItem);
        $item['quantity'] = (float) $quoteItem->getQty();

        if ($includeDiscount) {
            $item['discount'] = (float) $quoteItem->getDiscountAmount();
        }

        $couponCode = $quoteItem->getQuote() ? $quoteItem->getQuote()->getCouponCode() : null;
        if ($includeCouponCode && $couponCode) {
            $item['coupon'] = $couponCode;
        }

        // Bulk categories + max 5 + deepest first
        return array_merge($item, $this->getCategoryNamesByProduct($quoteItem->getProduct(), 5, $categoryMap));
    }

    public function getItemsFromQuote(bool $includeDiscount = false, bool $includeCouponCode = false): array
    {
        if (!$this->checkoutSession->getQuoteId()) {
            return [];
        }
        $quote = $this->checkoutSession->getQuote();
        $categoryMap = $this->preloadCategoryMapFromQuote($quote);

        $items = [];
        foreach ($quote->getAllVisibleItems() as $quoteItem) {
            $items[] = $this->getItemFromQuoteItem($quoteItem, $categoryMap, $includeDiscount, $includeCouponCode);
        }

        return $items;
    }

    /**
     * `value` for quote-based events (grand total, or items excl. tax: see PriceCalculator)
     */
    public function getQuoteValue(): float
    {
        try {
            return $this->priceCalculator->getQuoteValue($this->checkoutSession->getQuote());
        } catch (NoSuchEntityException|LocalizedException $e) {
            return 0.0;
        }
    }

    /**
     * items + value for add_to_cart: the most recently added quote item.
     *
     * @return array{value?: float, items?: array}
     */
    public function getAddToCartEcommerce(): array
    {
        try {
            $quote = $this->checkoutSession->getQuote();
        } catch (NoSuchEntityException|LocalizedException $e) {
            return [];
        }

        $lastItem = null;
        foreach ($quote->getAllVisibleItems() as $quoteItem) {
            if ($lastItem === null || (int) $quoteItem->getId() > (int) $lastItem->getId()) {
                $lastItem = $quoteItem;
            }
        }

        if ($lastItem === null) {
            return [];
        }

        $item = $this->getItemFromQuoteItem($lastItem, null, false, true);
        if ((float) $lastItem->getDiscountAmount() > 0) {
            $item['discount'] = (float) $lastItem->getDiscountAmount();
        }

        return [
            // value of the added item(s), not of the whole cart
            'value' => round($item['price'] * $item['quantity'], 4),
            'items' => [$item],
        ];
    }

    public function getQuoteData(): array
    {
        if (!$this->checkoutSession->getQuoteId()) {
            return [];
        }
        try {
            $quote = $this->checkoutSession->getQuote();
            $categoryMap = $this->preloadCategoryMapFromQuote($quote);

            $data = [];
            foreach ($quote->getAllVisibleItems() as $quoteItem) {
                $data[$quoteItem->getItemId()] = $this->getItemFromQuoteItem($quoteItem, $categoryMap);
            }

            return $data;
        } catch (NoSuchEntityException|LocalizedException $e) {
            return [];
        }
    }

    public function getQuote(): CartInterface
    {
        return $this->checkoutSession->getQuote();
    }

    public function getCouponFromQuote(): ?CouponInterface
    {
        try {
            $quote = $this->checkoutSession->getQuote();
            $couponCode = $quote->getCouponCode();

            if ($couponCode === null) {
                return null;
            }

            $coupon = $this->getCouponByCode($couponCode);

            if ($coupon instanceof CouponInterface) {
                return $coupon;
            }
        } catch (NoSuchEntityException|LocalizedException $e) {
        }

        return null;
    }

    public function getCouponByCode(string $couponCode)
    {
        return $this->couponFactory->create()->loadByCode($couponCode);
    }
}
