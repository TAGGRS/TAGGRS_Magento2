<?php

namespace Taggrs\DataLayer\Helper;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Block\Product\ListProduct;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Eav\Model\Entity\Collection\AbstractCollection;
use Magento\Framework\App\ObjectManager;
use Magento\Sales\Api\Data\OrderInterface;
use Taggrs\DataLayer\Model\ItemIdResolver;
use Taggrs\DataLayer\Model\PriceCalculator;

class ProductViewDataHelper extends AbstractHelper
{

    private ListProduct $listProduct;

    private ProductRepositoryInterface $productRepository;

    private PriceCalculator $priceCalculator;

    private ItemIdResolver $itemIdResolver;

    public function __construct(
        ListProduct $listProduct,
        CheckoutSession $checkoutSession,
        ProductRepositoryInterface $productRepository,
        CategoryRepositoryInterface $categoryRepository,
        ?PriceCalculator $priceCalculator = null,
        ?ItemIdResolver $itemIdResolver = null
    ) {
        $this->listProduct = $listProduct;
        $this->productRepository = $productRepository;
        $this->priceCalculator = $priceCalculator ?? ObjectManager::getInstance()->get(PriceCalculator::class);
        $this->itemIdResolver = $itemIdResolver ?? ObjectManager::getInstance()->get(ItemIdResolver::class);

        parent::__construct($categoryRepository);
    }

    public function getCurrentProductCollection(): AbstractCollection
    {
        return $this->listProduct->getLoadedProductCollection();
    }

    public function getItemsByCollection(AbstractCollection $collection): array
    {
        $items = [];

        /** @var ProductInterface $product */
        foreach ($collection->getItems() as $product) {
            $items[] = $this->getItemByProduct($product);
        }

        return $items;
    }

    public function getItemByProduct(ProductInterface $product): array
    {
        $item = [
            'item_id' => $this->itemIdResolver->getProductItemId($product),
            'item_name' => $product->getName(),
            'price' => $this->priceCalculator->getProductPrice($product),
        ];

        return array_merge($item, $this->getCategoryNamesByProduct($product));
    }

    public function getProductPrice(ProductInterface $product): float
    {
        return $this->priceCalculator->getProductPrice($product);
    }

    public function getOrderValue(OrderInterface $order): float
    {
        return $this->priceCalculator->getOrderValue($order);
    }



    public function getItemsFromOrder(OrderInterface $order): array
    {
        $items = [];
        foreach ($order->getItems() as $orderItem) {
            if ($orderItem->getParentItemId() !== null) {
                continue;
            }
            $product = $this->productRepository->getById($orderItem->getProductId());


            $item = $this->itemIdResolver->getOrderItemIds($orderItem, $product);

            $item['item_name'] = $orderItem->getName();
            $item['price'] = (float)$orderItem->getPrice();
            $item['quantity'] = (int)$orderItem->getQtyOrdered();
            if ($order->getCouponCode()) {
                $item['coupon'] = $order->getCouponCode();
            }

            $item = array_merge($item, $this->getCategoryNamesByProduct($product));

            $items[] = $item;
        }

        return $items;
    }
}
