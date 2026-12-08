<?php

namespace Taggrs\DataLayer\Plugin;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Customer\Model\Session;
use Magento\Framework\App\ObjectManager;
use Magento\Quote\Api\Data\CartItemInterface;
use Magento\Store\Model\StoreManagerInterface;
use Taggrs\DataLayer\Api\DataLayerInterface;
use Taggrs\DataLayer\Helper\ProductViewDataHelper;
use Taggrs\DataLayer\Helper\QuoteDataHelper;
use Taggrs\DataLayer\Helper\UserDataHelper;

/**
 * Shared logic for the remove_from_cart plugins (cart page and Hyvä minicart).
 *
 * Subclasses add a beforeExecute() for their controller and pass the quote item id
 * to storeRemovedItem(). The datalayer is stored in the customer session and
 * delivered on the next page load via the GetSessionDataLayer controller.
 */
abstract class AbstractRemoveFromCart implements DataLayerInterface
{
    private Session $session;

    private UserDataHelper $userDataHelper;

    private ProductViewDataHelper $productDataHelper;

    private CheckoutSession $checkoutSession;

    private StoreManagerInterface $storeManager;

    private QuoteDataHelper $quoteDataHelper;

    private ?CartItemInterface $removedItem = null;

    public function __construct(
        Session               $session,
        UserDataHelper        $userDataHelper,
        ProductViewDataHelper $productDataHelper,
        CheckoutSession       $checkoutSession,
        StoreManagerInterface $storeManager,
        ?QuoteDataHelper      $quoteDataHelper = null
    ) {
        $this->session = $session;
        $this->userDataHelper = $userDataHelper;
        $this->productDataHelper = $productDataHelper;
        $this->checkoutSession = $checkoutSession;
        $this->storeManager = $storeManager;
        $this->quoteDataHelper = $quoteDataHelper ?? ObjectManager::getInstance()->get(QuoteDataHelper::class);
    }

    /**
     * Look up the quote item that is about to be removed and store its datalayer in the session.
     *
     * @param mixed $quoteItemId
     */
    protected function storeRemovedItem($quoteItemId): void
    {
        $this->removedItem = null;

        if ($quoteItemId !== null) {
            foreach ($this->checkoutSession->getQuote()->getItems() as $quoteItem) {
                if ($quoteItemId == $quoteItem->getItemId()) {
                    $this->removedItem = $quoteItem;
                    break;
                }
            }
        }

        if ($this->removedItem !== null) {
            $this->session->setDataLayer($this->getDataLayer());
        }
    }

    public function getEvent(): string
    {
        return 'remove_from_cart';
    }

    public function getEcommerce(): array
    {
        $ecommerce = ['currency' => $this->storeManager->getStore()->getCurrentCurrency()->getCode()];

        if ($this->removedItem !== null) {

            $item = $this->quoteDataHelper->getItemFromQuoteItem($this->removedItem);

            $ecommerce['value'] = round($item['price'] * $item['quantity'], 4);
            $ecommerce['items'] = [$item];

            $ecommerce['user_data'] = $this->getUserData();
        }

        return $ecommerce;
    }

    public function getUserData(): array
    {
        return $this->userDataHelper->getUserData();
    }

    public function getDataLayer(): array
    {
        return [
            'event' => $this->getEvent(),
            'ecommerce' => $this->getEcommerce(),
        ];
    }
}
