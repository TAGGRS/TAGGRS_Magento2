<?php

namespace Taggrs\DataLayer\Block;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\ScopeInterface;
use Taggrs\DataLayer\Helper\QuoteDataHelper;
use Taggrs\DataLayer\Model\TrackingScriptConfig;

/**
 * Renders the Google Tag Manager loading script
 */
class Gtag extends Template
{
    /**
     * @var QuoteDataHelper to retrieve data from current customer quote
     */
    private QuoteDataHelper $quoteDataHelper;

    private TrackingScriptConfig $trackingScriptConfig;

    /**
     * Class constructor
     *
     * @param QuoteDataHelper $quoteDataHelper
     * @param Context $context
     * @param array $data
     */
    public function __construct(
        QuoteDataHelper $quoteDataHelper,
        Template\Context $context,
        array $data = [],
        ?TrackingScriptConfig $trackingScriptConfig = null
    ) {
        parent::__construct($context, $data);
        $this->quoteDataHelper = $quoteDataHelper;
        $this->trackingScriptConfig = $trackingScriptConfig
            ?? ObjectManager::getInstance()->get(TrackingScriptConfig::class);
    }

    /**
     * Get the Google Tag Manager code
     *
     * @return string|null
     */
    public function getGtmCode(): ?string
    {
        return $this->trackingScriptConfig->getGtmCode();
    }

    /**
     * Get the Google Tag Manager URL (host without protocol)
     *
     * @return string
     */
    public function getGtmUrl(): string
    {
        return $this->trackingScriptConfig->getGtmUrl();
    }

    /**
     * Container Identifier of the TAGGRS enhanced tracking script
     */
    public function getContainerIdentifier(): ?string
    {
        return $this->trackingScriptConfig->getContainerIdentifier();
    }

    /**
     * Render the TAGGRS enhanced tracking script instead of the classic GTM snippet
     */
    public function isEnhancedScript(): bool
    {
        return $this->trackingScriptConfig->isEnhancedScript();
    }

    /**
     * Checks if the debug mode for the Data Layer push is enabled
     *
     * @return bool whether the debug mode is enabled
     */
    public function isDebugMode(): bool
    {
        return (bool)$this->_scopeConfig->getValue('taggrs_datalayer/gtm/debug_mode', ScopeInterface::SCOPE_STORE);
    }

    /**
     * Get the current customer's quote data
     *
     * @return string
     */
    public function getQuoteData(): string
    {
        return json_encode($this->quoteDataHelper->getQuoteData(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * Get the store's currency code
     *
     * @return string
     */
    public function getCurrency(): ?string
    {
        try {
            return $this->_storeManager->getStore()->getCurrentCurrency()->getCode();
        } catch ( NoSuchEntityException|LocalizedException $e ) {
            return null;
        }
    }

    /**
     * Get the configuration for the events, if they are enabled or not
     *
     * @return string
     */
    public function getAjaxEventsConfig(): string
    {
        return json_encode([
             'remove_from_cart' => (bool)$this->_scopeConfig->getValue('taggrs_datalayer/events/remove_from_cart', ScopeInterface::SCOPE_STORE),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
