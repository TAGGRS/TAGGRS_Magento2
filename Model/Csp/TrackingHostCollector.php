<?php

declare(strict_types=1);

namespace Taggrs\DataLayer\Model\Csp;

use Magento\Csp\Api\PolicyCollectorInterface;
use Magento\Csp\Model\Policy\FetchPolicy;
use Taggrs\DataLayer\Model\TrackingScriptConfig;

/**
 * Allows the configured tracking host ("Google Tag Manager URL", e.g. the TAGGRS subdomain of the shop) in the
 * Content Security Policy. csp_whitelist.xml can only list fixed hosts (*.taggrs.io); a shop's own tracking
 * subdomain would otherwise be blocked wherever Magento enforces CSP (checkout payment pages, Hyvä strict mode).
 */
class TrackingHostCollector implements PolicyCollectorInterface
{
    private const POLICIES = ['script-src', 'connect-src', 'img-src', 'frame-src'];

    private TrackingScriptConfig $trackingScriptConfig;

    public function __construct(TrackingScriptConfig $trackingScriptConfig)
    {
        $this->trackingScriptConfig = $trackingScriptConfig;
    }

    public function collect(array $defaultPolicies = []): array
    {
        if (!$this->trackingScriptConfig->isEnabled()) {
            return $defaultPolicies;
        }

        $host = $this->trackingScriptConfig->getGtmUrl();
        // only a plain host name (optionally with port): never let config inject other CSP sources
        if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host)) {
            return $defaultPolicies;
        }

        foreach (self::POLICIES as $policyId) {
            $defaultPolicies[] = new FetchPolicy($policyId, false, [$host]);
        }

        return $defaultPolicies;
    }
}
