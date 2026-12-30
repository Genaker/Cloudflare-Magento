<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Test\Unit\Model;

use CloudFlare\Plugin\Model\Api;
use CloudFlare\Plugin\Model\Config;
use CloudFlare\Plugin\Model\Purge;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PurgeTest extends TestCase
{
    /** @var array[] what was sent to Cloudflare */
    private array $sent = [];

    private ?string $problem = null;

    private bool $isEnabled = true;

    private array $logged = [];

    private function purge(): Purge
    {
        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturnCallback(fn () => $this->isEnabled);
        $api = $this->createStub(Api::class);
        $api->method('purge')->willReturnCallback(function (array $what) {
            $this->sent[] = $what;

            return $this->problem;
        });
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('error')->willReturnCallback(function ($message) {
            $this->logged[] = (string) $message;
        });

        return new Purge($config, $api, $logger);
    }

    public function testTagsOfOneRequestAreSentTogetherAndOnce(): void
    {
        $purge = $this->purge();
        $purge->tags(['cat_p_12', 'CAT_P_12']);
        $purge->tags(['cat_p_12', 'cat_p_13', '', 'with space', "new\nline", 'a,b']);
        $this->assertSame([], $this->sent);
        $purge->send();
        $this->assertSame([['tags' => ['cat_p_12', 'cat_p_13']]], $this->sent);
        $purge->send();
        $this->assertCount(1, $this->sent);
    }

    public function testAnyCategoryClearsThePagesWithTheMenu(): void
    {
        $purge = $this->purge();
        $purge->tags(['cat_c_4', 'cat_c_p_4']);
        $purge->send();
        $this->assertSame([['tags' => ['cat_c_4', 'cat_c', 'cat_c_p_4']]], $this->sent);
    }

    public function testManyTagsAreSentInRequestsOfOneHundred(): void
    {
        $purge = $this->purge();
        $purge->tags(array_map(fn (int $id) => "cat_p_{$id}", range(1, 250)));
        // so many do not wait for the end of the request
        $this->assertSame([100, 100, 50], array_map(fn (array $what) => count($what['tags']), $this->sent));
        $purge->send();
        $this->assertCount(3, $this->sent);
        $this->assertSame('cat_p_250', end($this->sent[2]['tags']));
    }

    public function testEverythingReplacesTheTags(): void
    {
        $purge = $this->purge();
        $purge->tags(['cat_p_12']);
        $purge->everything();
        $purge->tags(['cat_p_13']);
        $purge->send();
        $this->assertSame([['purge_everything' => true]], $this->sent);
        $purge->tags(['cat_p_14']);
        $purge->send();
        $this->assertSame(['tags' => ['cat_p_14']], $this->sent[1]);
    }

    public function testNothingIsSentWhenItIsOff(): void
    {
        $this->isEnabled = false;
        $purge = $this->purge();
        $purge->tags(['cat_p_12']);
        $purge->everything();
        $purge->send();
        $this->assertSame([], $this->sent);
    }

    public function testAProblemIsLoggedAndDoesNotStopMagento(): void
    {
        $this->problem = 'HTTP 429 too many requests';
        $purge = $this->purge();
        $purge->tags(['cat_p_12']);
        $purge->send();
        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('HTTP 429', $this->logged[0]);
    }
}
