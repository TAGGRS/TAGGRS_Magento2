<?php

namespace Taggrs\DataLayer\Plugin;

use Magento\Checkout\Controller\Cart\Delete;

/**
 * remove_from_cart for the delete button on the cart page.
 */
class RemoveFromCart extends AbstractRemoveFromCart
{
    public function beforeExecute(Delete $subject)
    {
        $this->storeRemovedItem($subject->getRequest()->getParam('id'));
    }
}
