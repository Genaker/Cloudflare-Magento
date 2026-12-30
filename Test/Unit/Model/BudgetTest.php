<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Test\Unit\Model;

use CloudFlare\Plugin\Model\Budget;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;

class BudgetTest extends TestCase
{
    private const TAGS = [['tags' => ['cat_p_12']]];

    private const EVERYTHING = [['purge_everything' => true]];

    /** @var array<string, string> the cache of Magento */
    private array $kept = [];

    private int $now = 600;

    private function budget(): Budget
    {
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturnCallback(fn (string $id) => $this->kept[$id] ?? false);
        $cache->method('save')->willReturnCallback(function (string $data, string $id) {
            $this->kept[$id] = $data;

            return true;
        });
        $cache->method('remove')->willReturnCallback(function (string $id) {
            unset($this->kept[$id]);

            return true;
        });
        $date = $this->createStub(DateTime::class);
        $date->method('gmtTimestamp')->willReturnCallback(fn () => $this->now);

        return new Budget($cache, $date);
    }

    public function testInsideTheLimitTheTagsAreSent(): void
    {
        $budget = $this->budget();
        foreach (range(1, Budget::PER_MINUTE) as $ignored) {
            $this->assertSame(self::TAGS, $budget->fit(self::TAGS));
        }
    }

    public function testWhatNeedsSeveralRequestsClearsEverything(): void
    {
        $this->assertSame(self::EVERYTHING, $this->budget()->fit([['tags' => ['a']], ['tags' => ['b']]]));
    }

    public function testOverTheLimitNothingIsSentAndEverythingIsClearedInTheNextMinute(): void
    {
        $budget = $this->budget();
        foreach (range(1, Budget::PER_MINUTE) as $ignored) {
            $budget->fit(self::TAGS);
        }
        $this->assertSame([], $budget->fit(self::TAGS));
        $this->assertSame([], $budget->fit([]), 'the cron job in the same minute');

        $this->now += 60;
        $this->assertSame(self::EVERYTHING, $budget->fit([]), 'the cron job');
        $this->assertSame([], $budget->fit([]), 'nothing is owed any more');
        $this->assertSame(self::TAGS, $budget->fit(self::TAGS));
    }

    public function testWhatIsOwedIsSentWithTheNextChange(): void
    {
        $budget = $this->budget();
        foreach (range(0, Budget::PER_MINUTE) as $ignored) {
            $budget->fit(self::TAGS);
        }
        $this->now += 60;
        $this->assertSame(self::EVERYTHING, $budget->fit(self::TAGS));
    }

    public function testNothingToSendTakesNothingFromTheLimit(): void
    {
        $budget = $this->budget();
        $this->assertSame([], $budget->fit([]));
        $this->assertSame([], $this->kept);
    }
}
