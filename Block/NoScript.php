<?php

namespace Taggrs\DataLayer\Block;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\View\Element\Template;
use Taggrs\DataLayer\Model\TrackingScriptConfig;

/**
 * Renders the 'noscript' iframe for Google Tag Manager / TAGGRS enhanced tracking
 */
class NoScript extends Template
{
    private TrackingScriptConfig $trackingScriptConfig;

    public function __construct(
        Template\Context $context,
        array $data = [],
        ?TrackingScriptConfig $trackingScriptConfig = null
    ) {
        parent::__construct($context, $data);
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
}
