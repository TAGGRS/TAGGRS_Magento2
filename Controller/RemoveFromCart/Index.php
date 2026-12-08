<?php

namespace Taggrs\DataLayer\Controller\RemoveFromCart;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Taggrs\DataLayer\Controller\AbstractDataLayerController;
use Taggrs\DataLayer\Helper\QuoteDataHelper;
use Taggrs\DataLayer\Helper\UserDataHelper;

class Index extends AbstractDataLayerController
{
    private Session $checkoutSession;

    private QuoteDataHelper $quoteDataHelper;

    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        Session $checkoutSession,
        StoreManagerInterface $storeManager,
        UserDataHelper $userDataHelper,
        QuoteDataHelper $quoteDataHelper
    ) {
        parent::__construct($context, $resultJsonFactory, $userDataHelper, $storeManager);

        $this->checkoutSession = $checkoutSession;
        $this->storeManager = $storeManager;
        $this->quoteDataHelper = $quoteDataHelper;
    }

    public function getEvent(): string
    {
        return 'remove_from_cart';
    }

    public function getEcommerce(): array
    {
        $quoteItemId = $this->context->getRequest()->getParam('id');
        $quote = $this->checkoutSession->getQuote();

        $ecommerce = [
            'items' => [],
            'currency' => $this->getCurrency()
        ];
        foreach ($quote->getAllVisibleItems() as $quoteItem) {

            if ($quoteItem->getId() == $quoteItemId) {
                $item = $this->quoteDataHelper->getItemFromQuoteItem($quoteItem);
                $ecommerce['value'] = round($item['price'] * $item['quantity'], 4);
                $ecommerce['items'] = [$item];
                break;
            }
        }

        $ecommerce['user_data'] = $this->getUserData();

        return $ecommerce;
    }
}
