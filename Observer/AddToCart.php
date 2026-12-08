<?php

namespace Taggrs\DataLayer\Observer;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Stdlib\Cookie\CookieMetadataFactory;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Taggrs\DataLayer\DataLayer;
use Taggrs\DataLayer\Helper\QuoteDataHelper;
use Taggrs\DataLayer\Helper\UserDataHelper;

class AddToCart extends DataLayer implements ObserverInterface
{
    private CheckoutSession $checkoutSession;

    private CustomerSession $customerSession;

    private QuoteDataHelper $quoteDataHelper;

    private ProductRepositoryInterface $productRepository;

    private StoreManagerInterface $storeManager;

    private CookieManagerInterface $cookieManager;

    private CookieMetadataFactory $cookieMetadataFactory;

    public function __construct(
        CheckoutSession $checkoutSession,
        QuoteDataHelper $quoteDataHelper,
        ProductRepositoryInterface $productRepository,
        StoreManagerInterface $storeManager,
        UserDataHelper $userDataHelper,
        CustomerSession $customerSession,
        CookieManagerInterface $cookieManager,
        CookieMetadataFactory $cookieMetadataFactory
    ) {
        $this->checkoutSession       = $checkoutSession;
        $this->quoteDataHelper       = $quoteDataHelper;
        $this->productRepository     = $productRepository;
        $this->storeManager          = $storeManager;
        $this->customerSession       = $customerSession;
        $this->cookieManager         = $cookieManager;
        $this->cookieMetadataFactory = $cookieMetadataFactory;

        parent::__construct($userDataHelper);
    }

    public function execute(Observer $observer): void
    {
        $this->customerSession->setDataLayer($this->getDataLayer());

        $meta = $this->cookieMetadataFactory
            ->createPublicCookieMetadata()
            ->setPath('/')
            ->setDuration(300)
            ->setSameSite('Lax');

        $this->cookieManager->setPublicCookie('taggrs_dl_pending', '1', $meta);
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
            'currency'  => $this->storeManager->getStore()->getCurrentCurrency()->getCode(),
            'items'     => $ecommerce['items'],
            'user_data' => $this->getUserData(),
        ];
    }
}
