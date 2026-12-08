<?php

namespace Taggrs\DataLayer\Controller\AddToCart;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Checkout\Model\Session;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Taggrs\DataLayer\Controller\AbstractDataLayerController;
use Taggrs\DataLayer\Helper\QuoteDataHelper;
use Taggrs\DataLayer\Helper\UserDataHelper;

class Index extends AbstractDataLayerController
{

    private Session $checkoutSession;

    private QuoteDataHelper $quoteDataHelper;

    private ProductRepositoryInterface $productRepository;

    private CustomerSession $customerSession;

    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        Session $checkoutSession,
        UserDataHelper $userDataHelper,
        StoreManagerInterface $storeManager,
        QuoteDataHelper $quoteDataHelper,
        ProductRepositoryInterface $productRepository,
        CustomerSession $customerSession
    ) {
        parent::__construct($context, $resultJsonFactory, $userDataHelper, $storeManager);

        $this->checkoutSession = $checkoutSession;
        $this->quoteDataHelper = $quoteDataHelper;
        $this->productRepository = $productRepository;
        $this->customerSession = $customerSession;
    }

    public function execute(): ResultInterface
    {
        $result = parent::execute();
        $this->customerSession->unsDataLayer();
        return $result;
    }

    public function getEvent(): string
    {
        return 'add_to_cart';
    }

    public function getEcommerce(): array
    {
        $ecommerce = $this->quoteDataHelper->getAddToCartEcommerce();
        if ($ecommerce === []) {
            return [];
        }

        return [
            'value'     => $ecommerce['value'],
            'currency'  => $this->getCurrency(),
            'items'     => $ecommerce['items'],
            'user_data' => $this->getUserData(),
        ];
    }
}
