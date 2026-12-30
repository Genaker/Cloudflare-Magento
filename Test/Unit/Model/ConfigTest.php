<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Test\Unit\Model;

use CloudFlare\Plugin\Model\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    private function config(array $values): Config
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(fn (string $path) => $values[$path] ?? null);
        $scopeConfig->method('isSetFlag')->willReturnCallback(fn (string $path) => (bool) ($values[$path] ?? false));

        return new Config($scopeConfig);
    }

    public function testCustomersAreCachedOnlyOnEnterprise(): void
    {
        foreach (['free' => [true, false], 'paid' => [false, false], 'enterprise' => [false, true]] as $plan => $expected) {
            $config = $this->config(['cloudflare/purge/plan' => $plan, 'cloudflare/rules/customers' => '1']);
            $this->assertSame($expected, [$config->isFree(), $config->areCustomersCached()], $plan);
        }
        $this->assertFalse($this->config(['cloudflare/purge/plan' => 'enterprise'])->areCustomersCached());
    }

    public function testNothingIsOnWithoutTheKeys(): void
    {
        $on = ['cloudflare/purge/enabled' => '1', 'cloudflare/rules/enabled' => '1'];
        $this->assertFalse($this->config($on)->areRulesOn());
        $keys = ['cloudflare/purge/zone_id' => ' z ', 'cloudflare/purge/api_token' => 't'];
        $this->assertTrue($this->config($on + $keys)->areRulesOn());
        $this->assertFalse($this->config(['cloudflare/purge/enabled' => '0'] + $on + $keys)->areRulesOn(), 'pages that nobody clears');
    }

    public function testAListIsReadByLines(): void
    {
        $this->assertSame(['/a', '/b'], $this->config(['cloudflare/rules/except_paths' => " /a\r\n\n/b \n/a"])->getExceptPaths());
    }
}
