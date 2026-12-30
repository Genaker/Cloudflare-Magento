<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model;

use CloudFlare\Plugin\Model\Config\Source\Plan;
use Magento\Framework\App\Config\ScopeConfigInterface;

/** Stores > Configuration > Advanced > Cloudflare */
class Config
{
    private const PATH = 'cloudflare/purge/';

    public function __construct(private ScopeConfigInterface $scopeConfig)
    {
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH . 'enabled') && $this->getZoneId() !== '' && $this->getApiToken() !== '';
    }

    /** A Free plan takes few requests: see Budget */
    public function isFree(): bool
    {
        return $this->scopeConfig->getValue(self::PATH . 'plan') !== Plan::PAID;
    }

    public function getZoneId(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::PATH . 'zone_id'));
    }

    public function getApiToken(): string
    {
        // it is kept encrypted; Magento decrypts it because of the backend model in etc/config.xml
        return trim((string) $this->scopeConfig->getValue(self::PATH . 'api_token'));
    }

    /** The address of "purge_cache" of the zone */
    public function getPurgeUrl(): string
    {
        return rtrim((string) $this->scopeConfig->getValue(self::PATH . 'api_url'), '/') . '/zones/' . rawurlencode($this->getZoneId()) . '/purge_cache';
    }
}
