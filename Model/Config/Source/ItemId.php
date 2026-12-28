<?php

declare(strict_types=1);

namespace Taggrs\DataLayer\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Taggrs\DataLayer\Model\ItemIdResolver;

/**
 * Options for "Items > Item ID".
 */
class ItemId implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => ItemIdResolver::ITEM_ID_SKU, 'label' => __('SKU')],
            ['value' => ItemIdResolver::ITEM_ID_PRODUCT_ID, 'label' => __('Product ID')],
        ];
    }
}
