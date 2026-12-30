<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Plugin;

use CloudFlare\Plugin\Model\Config;
use Magento\Framework\App\Http\Context;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\PageCache\NotCacheableInterface;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\PageCache\Model\Config as PageCache;

/**
 * Tells Cloudflare which answers of Magento it can keep and by which tags they are cleared: the ones that Magento itself marks for
 * its page cache, so pages and also some Ajax answers, such as the pictures of a swatch.
 *
 * "Cloudflare-CDN-Cache-Control" is read only by Cloudflare, so what Magento and Varnish tell the browser stays as it was. The
 * built-in cache of Magento keeps the headers with the page.
 */
class EdgeHeaders
{
    private const CONTROL = 'Cloudflare-CDN-Cache-Control';

    private const TAGS = 'Cache-Tag';

    /** Cloudflare does not clear a page by a tag after this many */
    private const MAX_TAGS = 1000;

    /** Seconds that an old page is shown while a new one is made */
    private const STALE = 30;

    /** The answer was made in this request; else it comes from the cache of Magento */
    private bool $isMade = false;

    public function __construct(
        private Config $config,
        private PageCache $pageCache,
        private Request $request,
        private Context $context
    ) {
    }

    /** The built-in cache is about to keep the answer, to remove its tags and to tell the browser "no-store" */
    public function beforeProcess(Kernel $subject, Response $response): void
    {
        $this->allow($response);
    }

    /** After Magento has decided about its cookie "X-Magento-Vary" */
    public function beforeSendResponse(Response $subject): void
    {
        if ($this->pageCache->getType() !== PageCache::BUILT_IN) {
            $this->allow($subject);
        }
        if (!$subject->getHeader(self::CONTROL)) {
            return;
        }
        // a page from the cache of Magento was found by this cookie, so it is the right one; a new one can be for a customer whose
        // cookie is not there yet
        $asked = $this->getVaryCookie();
        $made = $this->isMade ? (string) $this->context->getVaryString() : $asked;
        if (
            $asked !== $made
            || ($asked !== '' && !$this->config->areCustomersCached())
            || !$this->config->areRulesOn()
            || $subject instanceof NotCacheableInterface
            || !in_array($subject->getHttpResponseCode(), [200, 404])
            || !($this->request->isGet() || $this->request->isHead())
        ) {
            $subject->setHeader(self::CONTROL, 'private, no-store', true);
            $subject->clearHeader(self::TAGS);

            return;
        }
        // Cloudflare does not keep an answer with a cookie; Varnish and the built-in cache take cookies away in the same way
        $subject->clearHeader('Set-Cookie');
        if (!headers_sent()) {
            header_remove('Set-Cookie');
        }
    }

    private function allow(Response $response): void
    {
        $control = $response->getHeader('Cache-Control');
        $header = $response->getHeader('X-Magento-Tags');
        if (
            !$control || !$header || !$this->config->areRulesOn()
            || !preg_match('/public.*s-maxage=(\d+)/', $control->getFieldValue(), $found)
        ) {
            return;
        }
        $tags = array_filter(array_unique(array_map('trim', explode(',', strtolower($header->getFieldValue())))));
        if ($tags && count($tags) <= self::MAX_TAGS) {
            $response->setHeader(self::TAGS, implode(',', $tags), true);
            $response->setHeader(self::CONTROL, 'public, max-age=' . $found[1] . ', stale-while-revalidate=' . self::STALE, true);
            $this->isMade = true;
        }
    }

    /** As the visitor sent it: from its list of cookies Magento removes one that does not fit before the page is sent */
    private function getVaryCookie(): string
    {
        $isFound = preg_match(
            '/(?:^|;)\s*' . Response::COOKIE_VARY_STRING . '=([^;]*)/',
            (string) $this->request->getServerValue('HTTP_COOKIE', ''),
            $found
        );

        return $isFound ? trim($found[1]) : '';
    }
}
