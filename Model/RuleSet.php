<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\App\Response\Http;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The two cache rules of the shop as Cloudflare takes them.
 *
 * An address is in one rule or in the other, never in both, so their order does not matter. The second one is there for rules
 * of somebody else in the same zone, such as an old "cache everything". Files in /static/ and /media/ are in none: Cloudflare
 * keeps them by itself.
 */
class RuleSet
{
    public const CACHE = 'magento_cloudflare_cache';

    public const BYPASS = 'magento_cloudflare_bypass';

    /** Cloudflare compares with the case; Magento opens some addresses in any case */
    private const PATH = 'lower(http.request.uri.path)';

    /**
     * Ajax: the same address can answer with a page and, for the script of a theme, with a part of it. jQuery sends the header,
     * others only "ajax=1" or "isAjax=true".
     */
    private const AJAX = [
        'any(http.request.headers["x-requested-with"][*] == "XMLHttpRequest")',
        'lower(http.request.uri.query) contains "ajax="',
    ];

    private const FILES = ['/static/', '/media/', '/pub/static/', '/pub/media/'];

    public function __construct(
        private Config $config,
        private StoreManagerInterface $storeManager,
        private FrontNameResolver $frontNameResolver
    ) {
    }

    /** @return array<string, array> by "ref"; the one that forbids is first, so it is also made first */
    public function get(): array
    {
        $pages = 'http.host in {' . implode(' ', array_map([$this, 'quote'], $this->hosts())) . '}';
        foreach (self::FILES as $folder) {
            $pages .= ' and not starts_with(' . self::PATH . ', ' . $this->quote($folder) . ')';
        }
        $except = '(' . implode(' or ', $this->except()) . ')';
        $only = $this->config->isHtmlOnly() ? ' and (http.request.uri.path eq "/" or ends_with(' . self::PATH . ', ".html"))' : '';
        $settings = [
            'cache' => true,
            // the page says itself whether and how long it can be kept; one that says nothing is not kept
            'edge_ttl' => ['mode' => 'bypass_by_default'],
            'browser_ttl' => ['mode' => 'respect_origin'],
        ];
        if ($this->config->areCustomersCached()) {
            $settings['cache_key'] = ['custom_key' => ['cookie' => ['include' => [Http::COOKIE_VARY_STRING]]]];
        }

        return [
            self::BYPASS => $this->rule(self::BYPASS, 'Magento: never cache checkout, account, admin', "$pages and $except", ['cache' => false]),
            self::CACHE => $this->rule(self::CACHE, 'Magento: cache pages', "$pages$only and not $except", $settings),
        ];
    }

    private function rule(string $ref, string $description, string $expression, array $settings): array
    {
        return [
            'ref' => $ref,
            'description' => $description,
            'expression' => $expression,
            'action' => 'set_cache_settings',
            'action_parameters' => $settings,
            'enabled' => true,
        ];
    }

    /** @return string[] conditions */
    private function except(): array
    {
        $paths = array_merge(['/' . $this->frontNameResolver->getFrontName()], $this->config->getExceptPaths());
        $cookies = $this->config->getExceptCookies();
        if (!$this->config->areCustomersCached()) {
            // Magento gives it to everybody whose pages differ: a customer, another currency, another store view
            $cookies[] = Http::COOKIE_VARY_STRING . '=';
        }

        return array_merge(
            array_map(fn (string $path) => self::PATH . ' contains ' . $this->quote(strtolower($path)), array_unique($paths)),
            array_map(fn (string $cookie) => 'http.cookie contains ' . $this->quote($cookie), $cookies),
            self::AJAX
        );
    }

    /** @return string[] */
    private function hosts(): array
    {
        $hosts = $this->config->getHosts();
        if (!$hosts) {
            foreach ($this->storeManager->getStores() as $store) {
                foreach ([true, false] as $isSecure) {
                    $hosts[] = (string) parse_url($store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $isSecure), PHP_URL_HOST);
                }
            }
        }
        $hosts = array_values(array_unique(array_filter(array_map('strtolower', $hosts))));
        if (!$hosts) {
            throw new \RuntimeException('No store has a host in its base URL');
        }

        return $hosts;
    }

    private function quote(string $text): string
    {
        return '"' . addcslashes($text, '"\\') . '"';
    }
}
