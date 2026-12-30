<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Test\Unit\Model;

use CloudFlare\Plugin\Model\Config;
use CloudFlare\Plugin\Model\RuleSet;
use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class RuleSetTest extends TestCase
{
    private function rules(bool $isHtmlOnly = false, bool $areCustomersCached = false, array $hosts = [], array $ajaxPaths = ['/listAjax'], array $exceptPaths = ['/checkout', '/a"b\\']): array
    {
        $config = $this->createStub(Config::class);
        $config->method('isHtmlOnly')->willReturn($isHtmlOnly);
        $config->method('areCustomersCached')->willReturn($areCustomersCached);
        $config->method('getHosts')->willReturn($hosts);
        $config->method('getExceptPaths')->willReturn($exceptPaths);
        $config->method('getAjaxPaths')->willReturn($ajaxPaths);
        $config->method('getExceptCookies')->willReturn(['store_visitor=own']);
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturnCallback(fn ($type, $isSecure) => $isSecure ? 'https://Shop.test/en/' : 'http://shop.test:8080/');
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStores')->willReturn([$store]);
        $admin = $this->createStub(FrontNameResolver::class);
        $admin->method('getFrontName')->willReturn('Admin_x1');

        return (new RuleSet($config, $stores, $admin))->get();
    }

    public function testCheckoutAdminAndOwnPagesAreForbiddenAndTheRestIsKept(): void
    {
        $rules = $this->rules();
        [$bypass, $cache] = [$rules[RuleSet::BYPASS], $rules[RuleSet::CACHE]];
        $this->assertFalse($bypass['action_parameters']['cache']);
        $this->assertTrue($cache['action_parameters']['cache']);
        $this->assertSame('bypass_by_default', $cache['action_parameters']['edge_ttl']['mode']);
        foreach (['"/admin_x1"', '"/checkout"', '"/a\\"b\\\\"', '"store_visitor=own"', '"X-Magento-Vary="'] as $part) {
            $this->assertStringContainsString('contains ' . $part, $bypass['expression']);
        }
        $this->assertStringStartsWith('http.host in {"shop.test"} and not (starts_with(', $cache['expression']);
        // the same conditions, once with "not": no address is in both
        [$pages, $except] = explode(' and ((', $bypass['expression'], 2);
        $this->assertSame($pages . ' and not ((' . $except, $cache['expression']);
    }

    public function testStaticFilesAreKeptAndMediaIsLeftToCloudflare(): void
    {
        $files = $this->rules()[RuleSet::FILES];
        $this->assertTrue($files['action_parameters']['cache']);
        $this->assertStringContainsString('"/static/"', $files['expression']);
        $this->assertStringNotContainsString('"/media/"', $files['expression']);
    }

    public function testAjaxIsForbidden(): void
    {
        $bypass = $this->rules()[RuleSet::BYPASS]['expression'];
        $this->assertStringContainsString('http.request.headers["x-requested-with"][*] == "XMLHttpRequest"', $bypass);
        $this->assertStringContainsString('lower(http.request.uri.query) contains "ajax=") and not (lower(http.request.uri.path) contains "/listajax")', $bypass);
        // the address of the reviews without Ajax is a 404
        $this->assertStringContainsString('(lower(http.request.uri.path) contains "/listajax") and not any(', $bypass);
        $this->assertStringNotContainsString('and not', explode('((', $this->rules(ajaxPaths: [])[RuleSet::BYPASS]['expression'], 2)[1]);
    }

    public function testTheMoreExactAddressWins(): void
    {
        $path = fn (string $path) => 'lower(http.request.uri.path) contains "' . $path . '"';
        $bypass = $this->rules(ajaxPaths: ['/swatches/ajax'], exceptPaths: ['/swatches', '/swatches/ajax/own'])[RuleSet::BYPASS]['expression'];
        $this->assertStringContainsString('((' . $path('/swatches') . ') and not (' . $path('/swatches/ajax') . '))', $bypass);
        $this->assertStringContainsString('(' . $path('/swatches/ajax/own') . ')', $bypass);
        $this->assertStringContainsString('(' . $path('/admin_x1') . ')', $bypass);
    }

    public function testOnlyHtml(): void
    {
        $rules = $this->rules(isHtmlOnly: true);
        $this->assertStringContainsString('".html"', $rules[RuleSet::CACHE]['expression']);
        $this->assertStringNotContainsString('".html"', $rules[RuleSet::BYPASS]['expression']);
    }

    public function testOnEnterpriseCustomersHaveACopyByTheirCookie(): void
    {
        $this->assertArrayNotHasKey('cache_key', $this->rules()[RuleSet::CACHE]['action_parameters']);

        $rules = $this->rules(areCustomersCached: true);
        $this->assertSame(['include' => ['X-Magento-Vary']], $rules[RuleSet::CACHE]['action_parameters']['cache_key']['custom_key']['cookie']);
        $this->assertStringNotContainsString('X-Magento-Vary', $rules[RuleSet::BYPASS]['expression']);
    }

    public function testHostsOfTheSettingsReplaceTheOnesOfTheStores(): void
    {
        $this->assertStringStartsWith('http.host in {"a.test" "b.test"} ', $this->rules(hosts: ['a.test', 'b.test'])[RuleSet::CACHE]['expression']);
    }
}
