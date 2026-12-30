<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Plugin;

use CloudFlare\Plugin\Model\Config;
use Magento\Framework\App\Http\Context;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\PageCache\NotCacheableInterface;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\View\Layout;
use Magento\PageCache\Model\Config as PageCache;

/**
 * Tells Cloudflare which pages of Magento it can keep and by which tags they are cleared.
 *
 * "Cloudflare-CDN-Cache-Control" is read only by Cloudflare, so what Magento and Varnish tell the browser stays as it was. The
 * headers are added when a page is made, and the page cache of Magento keeps them with the page.
 */
class EdgeHeaders
{
    private const CONTROL = 'Cloudflare-CDN-Cache-Control';

    private const TAGS = 'Cache-Tag';

    /** Cloudflare does not clear a page by a tag after this many */
    private const MAX_TAGS = 1000;

    /** Seconds that an old page is shown while a new one is made */
    private const STALE = 30;

    /** The page was made in this request; else it comes from the cache of Magento */
    private bool $isMade = false;

    private bool $isProcessed = false;

    /** "X-Magento-Vary" as the visitor sent it: Magento removes an old one before the page is sent */
    private string $asked = '';

    public function __construct(
        private Config $config,
        private PageCache $pageCache,
        private Request $request,
        private Response $response,
        private Context $context
    ) {
    }

    /** After Magento has put the tags of the page into "X-Magento-Tags" */
    public function afterGetOutput(Layout $subject, $result)
    {
        if ($this->config->areRulesOn() && $this->pageCache->isEnabled() && $subject->isCacheable()) {
            $header = $this->response->getHeader('X-Magento-Tags');
            $tags = $header ? array_filter(array_unique(explode(',', strtolower($header->getFieldValue())))) : [];
            if ($tags && count($tags) <= self::MAX_TAGS) {
                $this->response->setHeader(self::TAGS, implode(',', $tags), true);
                $this->response->setHeader(
                    self::CONTROL,
                    'public, max-age=' . (int) $this->pageCache->getTtl() . ', stale-while-revalidate=' . self::STALE,
                    true
                );
                $this->isMade = true;
                $this->asked = $this->getVaryCookie();
            }
        }

        return $result;
    }

    /** The built-in cache is about to keep the page and to tell the browser "no-store": the last moment to see what Magento decided */
    public function beforeProcess(Kernel $subject, Response $response): void
    {
        // Magento can come here twice; after the first time every page says "no-store" to the browser
        if ($this->isMade && !$this->isProcessed && !$this->isPublic($response)) {
            $this->forbid($response);
        }
        $this->isProcessed = true;
    }

    /** After Magento has decided about its cookie "X-Magento-Vary" */
    public function beforeSendResponse(Response $subject): void
    {
        $control = $subject->getHeader(self::CONTROL);
        if (!$control || !str_starts_with($control->getFieldValue(), 'public')) {
            return;
        }
        // a page from the cache of Magento was found by this cookie, so it is the right one; a new one can be for a customer whose
        // cookie is not there yet
        $asked = $this->isMade ? $this->asked : $this->getVaryCookie();
        $made = $this->isMade ? (string) $this->context->getVaryString() : $asked;
        if (
            $asked !== $made
            || ($asked !== '' && !$this->config->areCustomersCached())
            || !$this->config->areRulesOn()
            || $subject instanceof NotCacheableInterface
            || !in_array($subject->getHttpResponseCode(), [200, 404])
            || !($this->request->isGet() || $this->request->isHead())
            || ($this->pageCache->getType() !== PageCache::BUILT_IN && !$this->isPublic($subject))
        ) {
            $this->forbid($subject);

            return;
        }
        // Cloudflare does not keep an answer with a cookie; Varnish and the built-in cache take cookies away in the same way
        $subject->clearHeader('Set-Cookie');
        if (!headers_sent()) {
            header_remove('Set-Cookie');
        }
    }

    private function getVaryCookie(): string
    {
        return (string) $this->request->getCookie(Response::COOKIE_VARY_STRING, '');
    }

    private function isPublic(Response $response): bool
    {
        $header = $response->getHeader('Cache-Control');

        return $header && preg_match('/public.*s-maxage=\d+/', $header->getFieldValue());
    }

    private function forbid(Response $response): void
    {
        $response->setHeader(self::CONTROL, 'private, no-store', true);
        $response->clearHeader(self::TAGS);
    }
}
