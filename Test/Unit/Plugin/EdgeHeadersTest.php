<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Test\Unit\Plugin;

use CloudFlare\Plugin\Model\Config;
use CloudFlare\Plugin\Plugin\EdgeHeaders;
use Laminas\Http\Header\GenericHeader;
use Magento\Framework\App\Http\Context;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\PageCache\Model\Config as PageCache;
use PHPUnit\Framework\TestCase;

class EdgeHeadersTest extends TestCase
{
    private const CONTROL = 'Cloudflare-CDN-Cache-Control';

    /** @var array<string, string> of the page */
    private array $headers = ['X-Magento-Tags' => 'cat_p_1,CAT_P_1,cms_b_2', 'Cache-Control' => 'public, max-age=600, s-maxage=600', 'Set-Cookie' => 'a=b'];

    private bool $areRulesOn = true;

    private bool $areCustomersCached = false;

    /** @param string $cookie what the visitor sent, @param string|null $vary for whom Magento made the page */
    private function page(string $cookie = '', ?string $vary = null, bool $isMade = true, int $type = PageCache::BUILT_IN): void
    {
        $config = $this->createStub(Config::class);
        $config->method('areRulesOn')->willReturnCallback(fn () => $this->areRulesOn);
        $config->method('areCustomersCached')->willReturnCallback(fn () => $this->areCustomersCached);
        $pageCache = $this->createStub(PageCache::class);
        $pageCache->method('getType')->willReturn($type);
        $request = $this->createStub(Request::class);
        $request->method('getServerValue')->willReturn('_ga=1; X-Magento-Vary=' . $cookie . '; b=2');
        $request->method('isGet')->willReturn(true);
        $context = $this->createStub(Context::class);
        $context->method('getVaryString')->willReturn($vary);
        $response = $this->createStub(Response::class);
        $response->method('getHttpResponseCode')->willReturn(200);
        $response->method('getHeader')->willReturnCallback(fn ($name) => isset($this->headers[$name]) ? new GenericHeader($name, $this->headers[$name]) : false);
        $response->method('setHeader')->willReturnCallback(function ($name, $value) use ($response) {
            $this->headers[$name] = $value;

            return $response;
        });
        $response->method('clearHeader')->willReturnCallback(function ($name) use ($response) {
            unset($this->headers[$name]);

            return $response;
        });
        $edge = new EdgeHeaders($config, $pageCache, $request, $context);
        if ($isMade && $type === PageCache::BUILT_IN) {
            $edge->beforeProcess($this->createStub(Kernel::class), $response);
            // what the built-in cache does with a page that it keeps
            if (str_contains($this->headers['Cache-Control'], 'public')) {
                $this->headers['Cache-Control'] = 'no-store';
                unset($this->headers['X-Magento-Tags']);
            }
        }
        $edge->beforeSendResponse($response);
    }

    public function testAPageOfAGuestCanBeKept(): void
    {
        $this->page();
        $this->assertSame('cat_p_1,cms_b_2', $this->headers['Cache-Tag']);
        $this->assertSame('public, max-age=600, stale-while-revalidate=30', $this->headers[self::CONTROL]);
        $this->assertArrayNotHasKey('Set-Cookie', $this->headers);
    }

    private function assertForbidden(): void
    {
        $this->assertSame('private, no-store', $this->headers[self::CONTROL]);
        $this->assertArrayNotHasKey('Cache-Tag', $this->headers);
        $this->assertArrayHasKey('Set-Cookie', $this->headers);
    }

    public function testAPageOfACustomerWithoutTheCookieIsNotKeptForGuests(): void
    {
        $this->page('', 'wholesale');
        $this->assertForbidden();
    }

    public function testAPageOfACustomerIsNotKept(): void
    {
        $page = $this->headers;
        $this->page('wholesale', 'wholesale');
        $this->assertForbidden();

        // the customer is logged out, the cookie is still there
        $this->headers = $page;
        $this->page('wholesale', null);
        $this->assertForbidden();
    }

    public function testOnEnterpriseAPageOfACustomerIsKeptWhenItFitsTheCookie(): void
    {
        [$page, $this->areCustomersCached] = [$this->headers, true];
        $this->page('wholesale', 'wholesale');
        $this->assertStringStartsWith('public', $this->headers[self::CONTROL]);

        foreach ([['', 'wholesale'], ['other', 'wholesale'], ['wholesale', null]] as [$cookie, $vary]) {
            $this->headers = $page;
            $this->page($cookie, $vary);
            $this->assertForbidden();
        }
    }

    public function testAPageThatMagentoDoesNotKeepIsNotKept(): void
    {
        $this->headers['Cache-Control'] = 'no-store';
        $page = $this->headers;
        foreach ([PageCache::BUILT_IN, PageCache::VARNISH] as $type) {
            $this->headers = $page;
            $this->page(type: $type);
            $this->assertSame($page, $this->headers);
        }
    }

    public function testWithVarnishThePageIsMarkedWhenItIsSent(): void
    {
        $page = $this->headers;
        $this->page(type: PageCache::VARNISH);
        $this->assertSame('cat_p_1,cms_b_2', $this->headers['Cache-Tag']);
        $this->assertSame($page['Cache-Control'], $this->headers['Cache-Control']);

        $this->headers = $page;
        $this->page('', 'wholesale', type: PageCache::VARNISH);
        $this->assertForbidden();
    }

    public function testAPageFromTheCacheOfMagentoHasItsHeaders(): void
    {
        $this->headers = [self::CONTROL => 'public, max-age=600', 'Cache-Tag' => 'cat_p_1', 'Cache-Control' => 'no-store', 'Set-Cookie' => 'a=b'];
        $page = $this->headers;
        $this->page(isMade: false);
        $this->assertSame('public, max-age=600', $this->headers[self::CONTROL]);

        // the rules were switched off after the page was kept
        [$this->headers, $this->areRulesOn] = [$page, false];
        $this->page(isMade: false);
        $this->assertForbidden();
    }

    public function testAPageWithTooManyTagsIsNotKept(): void
    {
        $this->headers['X-Magento-Tags'] = implode(',', array_map(fn (int $id) => "cat_p_$id", range(1, 1001)));
        $this->page();
        $this->assertArrayNotHasKey(self::CONTROL, $this->headers);
    }
}
