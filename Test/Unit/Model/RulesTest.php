<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Test\Unit\Model;

use CloudFlare\Plugin\Model\Api;
use CloudFlare\Plugin\Model\ApiException;
use CloudFlare\Plugin\Model\Config;
use CloudFlare\Plugin\Model\Rules;
use CloudFlare\Plugin\Model\RuleSet;
use PHPUnit\Framework\TestCase;

class RulesTest extends TestCase
{
    private const WANTED = [
        RuleSet::BYPASS => ['ref' => RuleSet::BYPASS, 'enabled' => true],
        RuleSet::CACHE => ['ref' => RuleSet::CACHE, 'enabled' => true],
    ];

    /** @var array[] calls that change something */
    private array $changes = [];

    private function apply(bool $areOn, array|ApiException $found): int
    {
        $config = $this->createStub(Config::class);
        $config->method('areRulesOn')->willReturn($areOn);
        $ruleSet = $this->createStub(RuleSet::class);
        $ruleSet->method('get')->willReturn(self::WANTED);
        $api = $this->createStub(Api::class);
        $api->method('call')->willReturnCallback(function (string $method, string $path, ?array $body = null) use ($found) {
            if ($method === 'GET') {
                return $found instanceof ApiException ? throw $found : $found;
            }
            $this->changes[] = [$method, $path, $body];

            return [];
        });

        return (new Rules($config, $api, $ruleSet))->apply();
    }

    public function testAZoneWithoutRulesGetsBoth(): void
    {
        $this->assertSame(2, $this->apply(true, new ApiException('not found', 404)));
        $this->assertSame([['POST', 'rulesets']], array_map(fn (array $change) => array_slice($change, 0, 2), $this->changes));
        $this->assertSame(array_values(self::WANTED), $this->changes[0][2]['rules']);
    }

    public function testRulesOfOthersStay(): void
    {
        $this->apply(true, ['id' => 'set', 'rules' => [['id' => 'theirs', 'ref' => 'theirs']]]);
        $this->assertSame([
            ['POST', 'rulesets/set/rules', self::WANTED[RuleSet::BYPASS]],
            ['POST', 'rulesets/set/rules', self::WANTED[RuleSet::CACHE]],
        ], $this->changes);
    }

    public function testOurRulesAreUpdatedAndOneThatWasSwitchedOffStaysOff(): void
    {
        $this->apply(true, ['id' => 'set', 'rules' => [
            ['id' => 'c', 'ref' => RuleSet::CACHE, 'enabled' => false],
            ['id' => 'b', 'ref' => RuleSet::BYPASS, 'enabled' => true],
        ]]);
        $this->assertSame(['rulesets/set/rules/b', 'rulesets/set/rules/c'], array_column($this->changes, 1));
        $this->assertSame([true, false], array_map(fn (array $change) => $change[2]['enabled'], $this->changes));
    }

    public function testSwitchedOffOnlyOurRulesAreRemoved(): void
    {
        $count = $this->apply(false, ['id' => 'set', 'rules' => [
            ['id' => 'b', 'ref' => RuleSet::BYPASS], ['id' => 'x', 'ref' => 'x'], ['id' => 'c', 'ref' => RuleSet::CACHE],
        ]]);
        $this->assertSame(0, $count);
        $this->assertSame([['DELETE', 'rulesets/set/rules/c', null], ['DELETE', 'rulesets/set/rules/b', null]], $this->changes);
    }

    public function testATokenWithoutThePermissionChangesNothing(): void
    {
        try {
            $this->apply(true, new ApiException('HTTP 403', 403));
            $this->fail('no exception');
        } catch (ApiException $e) {
            $this->assertSame([], $this->changes);
        }
    }
}
