<?php

declare(strict_types=1);

namespace Taggrs\DataLayer\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Which tracking script is rendered in <head> / <body>:
 *
 * - TAGGRS enhanced tracking: when a Container Identifier is configured (and a TAGGRS subdomain in
 *   "Google Tag Manager URL"): https://{subdomain}/{identifier}.js and .../{identifier}.html (noscript).
 * - Otherwise the classic Google Tag Manager snippet with the GTM-code (legacy behaviour).
 */
class TrackingScriptConfig
{
    public const XML_PATH_GTM_CODE = 'taggrs_datalayer/gtm/gtm_code';
    public const XML_PATH_GTM_URL = 'taggrs_datalayer/gtm/gtm_url';
    public const XML_PATH_CONTAINER_IDENTIFIER = 'taggrs_datalayer/gtm/container_identifier';
    public const DEFAULT_GTM_URL = 'www.googletagmanager.com';

    private ScopeConfigInterface $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    public function getGtmCode(): ?string
    {
        $gtmCode = $this->getValue(self::XML_PATH_GTM_CODE);

        return $gtmCode !== '' ? $gtmCode : null;
    }

    /**
     * Host the scripts are loaded from, without protocol (default www.googletagmanager.com)
     */
    public function getGtmUrl(): string
    {
        return $this->getConfiguredHost() ?? self::DEFAULT_GTM_URL;
    }

    /**
     * Container Identifier of the TAGGRS enhanced tracking script, or null when not configured.
     * Only letters, digits, "-" and "_" are kept: the value ends up in a URL and in JavaScript.
     */
    public function getContainerIdentifier(): ?string
    {
        $identifier = preg_replace('/[^A-Za-z0-9_-]/', '', $this->getValue(self::XML_PATH_CONTAINER_IDENTIFIER));

        return $identifier !== '' ? $identifier : null;
    }

    /**
     * The enhanced script needs both the identifier and the TAGGRS subdomain; without either the classic
     * GTM snippet is used.
     */
    public function isEnhancedScript(): bool
    {
        return $this->getContainerIdentifier() !== null && $this->getConfiguredHost() !== null;
    }

    /**
     * Whether any tracking script is rendered at all
     */
    public function isEnabled(): bool
    {
        return $this->isEnhancedScript() || $this->getGtmCode() !== null;
    }

    private function getConfiguredHost(): ?string
    {
        $host = $this->getValue(self::XML_PATH_GTM_URL);
        // be lenient: strip a protocol and trailing slashes if someone entered them anyway
        $host = preg_replace('#^[a-z]+://#i', '', $host);
        $host = rtrim((string) $host, '/');

        return $host !== '' ? $host : null;
    }

    private function getValue(string $path): string
    {
        $value = $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
