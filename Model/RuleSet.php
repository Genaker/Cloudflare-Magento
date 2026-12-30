<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\App\Response\Http;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The cache rules of the shop as Cloudflare takes them.
 *
 * An address is never in two rules, so their order does not matter. The one that forbids is there for rules
 * of somebody else in the same zone, such as an old "cache everything". Files in /media/ are in none: Cloudflare keeps images by
 * itself. In /static/ it does so for scripts and styles, but not for JSON (js-translation.json) and HTML (the templates of the
 * checkout and the cart), so these files have a rule.
 */
class RuleSet
{
    public const CACHE = 'magento_cloudflare_cache';

    public const BYPASS = 'magento_cloudflare_bypass';

    public const FILES = 'magento_cloudflare_static';

    /** In the order in which they can be removed: the one that forbids is last */
    public const ALL = [self::CACHE, self::FILES, self::BYPASS];

    /** Cloudflare compares with the case; Magento opens some addresses in any case */
    private const PATH = 'lower(http.request.uri.path)';

    /** jQuery sends this header with an Ajax request; others have only "ajax=1" or "isAjax=true" in the address */
    private const AJAX = 'any(http.request.headers["x-requested-with"][*] == "XMLHttpRequest")';

    private const AJAX_QUERY = 'lower(http.request.uri.query) contains "ajax="';

    private const STATIC = ['/static/', '/pub/static/'];

    private const MEDIA = ['/media/', '/pub/media/'];

    public function __construct(
        private Config $config,
        private StoreManagerInterface $storeManager,
        private FrontNameResolver $frontNameResolver
    ) {
    }

    /** @return array<string, array> by "ref"; the one that forbids is first, so it is also made first */
    public function get(): array
    {
        $hosts = 'http.host in {' . implode(' ', array_map([$this, 'quote'], $this->hosts())) . '}';
        $pages = $hosts . ' and not ' . $this->inFolders(array_merge(self::STATIC, self::MEDIA));
        $except = '((' . implode(') or (', $this->except()) . '))';
        $only = '';
        if ($this->config->isHtmlOnly()) {
            $only = ' and (http.request.uri.path eq "/" or ends_with(' . self::PATH . ', ".html")'
                . ($this->isShared() ? ' or ' . $this->isShared() : '') . ')';
        }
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
            self::FILES => $this->rule(self::FILES, 'Magento: cache static JSON and HTML', $hosts . ' and ' . $this->inFolders(self::STATIC), [
                'cache' => true,
                'edge_ttl' => ['mode' => 'respect_origin'],
                'browser_ttl' => ['mode' => 'respect_origin'],
            ]),
            self::CACHE => $this->rule(self::CACHE, 'Magento: cache pages', "$pages$only and not $except", $settings),
        ];
    }

    /** @param string[] $folders */
    private function inFolders(array $folders): string
    {
        return '(' . implode(' or ', array_map(fn ($folder) => 'starts_with(' . self::PATH . ', ' . $this->quote($folder) . ')', $folders)) . ')';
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
        $cookies = $this->config->getExceptCookies();
        if (!$this->config->areCustomersCached()) {
            // Magento gives it to everybody whose pages differ: a customer, another currency, another store view
            $cookies[] = Http::COOKIE_VARY_STRING . '=';
        }

        return array_merge(
            $this->exceptPaths(),
            array_map(fn (string $cookie) => 'http.cookie contains ' . $this->quote($cookie), $cookies),
            $this->ajax()
        );
    }

    /**
     * The more exact address wins: with "/swatches/ajax" here and "/swatches/ajax/media" in the list of Ajax to keep, the pictures are
     * kept and the rest of "/swatches/ajax" is not.
     *
     * @return string[] conditions
     */
    private function exceptPaths(): array
    {
        $always = ['/' . $this->frontNameResolver->getFrontName()];
        $unlessShared = [];
        foreach ($this->config->getExceptPaths() as $path) {
            $moreExactThan = array_filter($this->config->getAjaxPaths(), fn (string $shared) => stripos($path, $shared) !== false);
            if ($moreExactThan || !$this->isShared()) {
                $always[] = $path;
            } else {
                $unlessShared[] = $path;
            }
        }

        return array_merge(
            array_map([$this, 'has'], $always),
            $unlessShared ? ['(' . implode(' or ', array_map([$this, 'has'], $unlessShared)) . ') and not ' . $this->isShared()] : []
        );
    }

    /**
     * An address can answer with a page and, for the script of a theme, with a part of it, so Ajax is not kept. Some addresses are
     * only for Ajax and answer the same to everybody; without Ajax Magento says 404 there, and that must not be kept instead.
     *
     * @return string[] conditions
     */
    private function ajax(): array
    {
        $isAjax = '(' . self::AJAX . ' or ' . self::AJAX_QUERY . ')';
        $isShared = $this->isShared();

        return $isShared ? [$isAjax . ' and not ' . $isShared, $isShared . ' and not ' . self::AJAX] : [$isAjax];
    }

    private function has(string $path): string
    {
        return self::PATH . ' contains ' . $this->quote(strtolower($path));
    }

    private function isShared(): string
    {
        $paths = array_map([$this, 'has'], $this->config->getAjaxPaths());

        return $paths ? '(' . implode(' or ', $paths) . ')' : '';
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
