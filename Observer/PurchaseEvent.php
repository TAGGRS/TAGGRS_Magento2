<?php

namespace Taggrs\DataLayer\Observer;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Taggrs\DataLayer\Helper\ProductViewDataHelper;
use Taggrs\DataLayer\Helper\UserDataHelper;

class PurchaseEvent implements ObserverInterface
{
    private const API_URL = 'https://www.google-analytics.com/mp/collect';

    private const TIMEOUT_SECONDS = 3;

    private ScopeConfigInterface $config;

    private UserDataHelper $userDataHelper;

    private ProductViewDataHelper $productViewDataHelper;

    private CookieManagerInterface $cookieManager;

    private CurlFactory $curlFactory;

    private LoggerInterface $logger;

    private StoreManagerInterface $storeManager;

    private Session $checkoutSession;

    private OrderRepositoryInterface $orderRepository;

    public function __construct(
        ScopeConfigInterface $config,
        CookieManagerInterface $cookieManager,
        UserDataHelper $userDataHelper,
        ProductViewDataHelper $productViewDataHelper,
        StoreManagerInterface $storeManager,
        OrderRepositoryInterface $orderRepository,
        CurlFactory $curlFactory,
        Session $checkoutSession,
        LoggerInterface $logger
    ) {
        $this->config        = $config;
        $this->cookieManager = $cookieManager;
        $this->userDataHelper = $userDataHelper;
        $this->productViewDataHelper = $productViewDataHelper;
        $this->curlFactory = $curlFactory;
        $this->logger = $logger;
        $this->storeManager = $storeManager;
        $this->checkoutSession = $checkoutSession;
        $this->orderRepository = $orderRepository;
    }

    public function execute(Observer $observer)
    {
        if (!$this->config->getValue('taggrs_datalayer/events/purchase_via_measurement_api')) {
            return;
        }

        $measurementId = (string)$this->config->getValue('taggrs_datalayer/gtm/api_measurement_id');
        $apiSecret = (string)$this->config->getValue('taggrs_datalayer/gtm/api_secret');

        if ($measurementId === '' || $apiSecret === '') {
            return;
        }

        // Sending the purchase event must never break placing the order.
        try {
            /** @var OrderInterface $order */
            $order = $observer->getEvent()->getOrder();

            $url = self::API_URL . '?' . http_build_query([
                'measurement_id' => $measurementId,
                'api_secret' => $apiSecret,
            ]);

            $ecommerce = [
                'transaction_id' => $order->getIncrementId(),
                'currency' => $this->storeManager->getStore()->getCurrentCurrency()->getCode(),
                'value' => $this->productViewDataHelper->getOrderValue($order),
                'tax' => (float)$order->getTaxAmount(),
                'shipping' => (float)$order->getShippingAmount(),
            ];
            if ($order->getCouponCode()) {
                $ecommerce['coupon'] = $order->getCouponCode();
            }
            $ecommerce['items'] = $this->productViewDataHelper->getItemsFromOrder($order);
            $ecommerce['user_data'] = $this->getUserData($order);

            $body = [
                'client_id' => $this->getClientId(),
                'events' => [
                    [
                        'name' => 'purchase',
                        'params' => [
                            'ecommerce' => $ecommerce,
                        ]
                    ]
                ]
            ];

            $jsonBody = json_encode($body, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            $jsonBody = strtr($jsonBody, [':[]' => ':{}']);

            if ($this->config->isSetFlag('taggrs_datalayer/gtm/debug_mode')) {
                $this->logger->info(
                    sprintf('Taggrs DataLayer: Measurement API purchase payload for order %s', $order->getIncrementId()),
                    ['measurement_id' => $measurementId, 'payload' => $jsonBody]
                );
            }

            $curl = $this->curlFactory->create();
            $curl->setTimeout(self::TIMEOUT_SECONDS);
            $curl->setOption(CURLOPT_CONNECTTIMEOUT, self::TIMEOUT_SECONDS);
            $curl->addHeader('Content-Type', 'application/json;charset=utf-8');
            $curl->post($url, $jsonBody);

            $status = $curl->getStatus();
            if ($status < 200 || $status >= 300) {
                $this->logger->warning(sprintf(
                    'Taggrs DataLayer: Measurement API purchase event for order %s returned HTTP %d',
                    $order->getIncrementId(),
                    $status
                ));
            }
        } catch (\Throwable $e) {
            $this->logger->error(
                'Taggrs DataLayer: failed to send purchase event to Measurement API: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }
    }

    /**
     * GA client id: FPID (server-side GTM) or _ga cookie. The Measurement API rejects events without a
     * client_id, so without either cookie (consent denied, blocked GTM) a random id in GA format is used:
     * the purchase is then still counted, but not attributed to an existing session.
     */
    private function getClientId(): string
    {
        $fpid = $this->cookieManager->getCookie('FPID');
        if (!empty($fpid)) {
            return (string)$fpid;
        }

        $ga = (string)$this->cookieManager->getCookie('_ga');
        // _ga cookie: GA1.1.<random>.<timestamp>; the client id is the last two parts
        if (preg_match('/^GA\d\.\d+\.(\d+\.\d+)$/', $ga, $matches)) {
            return $matches[1];
        }
        if ($ga !== '') {
            return $ga;
        }

        return random_int(100000000, 2147483647) . '.' . time();
    }

    private function getUserData(OrderInterface $order): array
    {

        $userData = $this->userDataHelper->getUserData();

        $billingAddress = $order->getBillingAddress();
        $shippingAddress = $order->getShippingAddress();
        $addressSource = $billingAddress ?: $shippingAddress;

        if ($addressSource === null) {
            return $userData;
        }

        $email = (string)$addressSource->getEmail();
        if ($email !== '') {
            $userData['email'] = $email;
            $userData['email_hashed'] = hash('sha256', $email);
        }

        $phone = (string)$addressSource->getTelephone();
        if ($phone !== '') {
            $userData['phone'] = $phone;
            $userData['phone_hashed'] = hash('sha256', $phone);
        }

        $address = [];

        $address['first_name'] = $addressSource->getFirstname();
        $address['last_name'] = $addressSource->getLastname();
        $street = $addressSource->getStreet();

        $address['street'] = is_array($street) ? implode(' ', $street) : (string)$street;

        $address['city'] = $addressSource->getCity();
        $address['postcode'] = $addressSource->getPostcode();
        $address['country'] = $addressSource->getCountryId();

        $userData['address'] = $address;

        return $userData;
    }
}
