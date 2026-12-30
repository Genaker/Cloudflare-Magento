<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model;

use CloudFlare\Plugin\Model\Config\Source\Pages;
use CloudFlare\Plugin\Model\Config\Source\Plan;
use Magento\Framework\App\Config\ScopeConfigInterface;

/** Stores > Configuration > Advanced > Cloudflare */
class Config
{
    private const PURGE = 'cloudflare/purge/';

    private const RULES = 'cloudflare/rules/';

    public function __construct(private ScopeConfigInterface $scopeConfig)
    {
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PURGE . 'enabled') && $this->hasKeys();
    }

    public function hasKeys(): bool
    {
        return $this->getZoneId() !== '' && $this->getApiToken() !== '';
    }

    /** A Free plan takes few requests: see Budget */
    public function isFree(): bool
    {
        return !in_array($this->scopeConfig->getValue(self::PURGE . 'plan'), [Plan::PAID, Plan::ENTERPRISE], true);
    }

    public function getZoneId(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::PURGE . 'zone_id'));
    }

    public function getApiToken(): string
    {
        // it is kept encrypted; Magento decrypts it because of the backend model in etc/config.xml
        return trim((string) $this->scopeConfig->getValue(self::PURGE . 'api_token'));
    }

    /** The address of the zone in the API, with "/" at the end */
    public function getZoneUrl(): string
    {
        return rtrim((string) $this->scopeConfig->getValue(self::PURGE . 'api_url'), '/') . '/zones/' . rawurlencode($this->getZoneId()) . '/';
    }

    /** Pages are kept only when they are cleared too */
    public function areRulesOn(): bool
    {
        return $this->isEnabled() && $this->scopeConfig->isSetFlag(self::RULES . 'enabled');
    }

    public function isHtmlOnly(): bool
    {
        return $this->scopeConfig->getValue(self::RULES . 'pages') === Pages::HTML;
    }

    /** Only an Enterprise plan can have a cookie in the cache key; on the others the setting does nothing */
    public function areCustomersCached(): bool
    {
        return $this->scopeConfig->getValue(self::PURGE . 'plan') === Plan::ENTERPRISE
            && $this->scopeConfig->isSetFlag(self::RULES . 'customers');
    }

    /** @return string[] empty: the hosts of the stores */
    public function getHosts(): array
    {
        return $this->lines('hosts');
    }

    /** @return string[] parts of addresses that are never cached */
    public function getExceptPaths(): array
    {
        return $this->lines('except_paths');
    }

    /** @return string[] parts of addresses whose Ajax answers are the same for everybody */
    public function getAjaxPaths(): array
    {
        return $this->lines('ajax_paths');
    }

    /** @return string[] parts of the header "Cookie" of visitors who have pages of their own */
    public function getExceptCookies(): array
    {
        return $this->lines('except_cookies');
    }

    /** @return string[] */
    private function lines(string $field): array
    {
        $lines = preg_split('/\R/', (string) $this->scopeConfig->getValue(self::RULES . $field));

        return array_values(array_unique(array_filter(array_map('trim', $lines), fn (string $line) => $line !== '')));
    }
}
