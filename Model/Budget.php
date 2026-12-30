<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;

/**
 * Keeps the clearing inside what a Free plan of Cloudflare allows: a few requests in a minute.
 *
 * Inside the limit the cache is cleared by tags. What does not fit is not lost: it is remembered as owed, and the next request
 * that fits clears everything. The cron job of this module sends what is owed when nothing else changes.
 */
class Budget
{
    /** Requests in a minute on a Free plan, see https://developers.cloudflare.com/cache/how-to/purge-cache/#availability-and-limits */
    public const PER_MINUTE = 5;

    private const USED = 'cloudflare_purge_used';

    private const OWED = 'cloudflare_purge_owed';

    private const EVERYTHING = [['purge_everything' => true]];

    public function __construct(private CacheInterface $cache, private DateTime $date)
    {
    }

    /**
     * @param array[] $requests what should be cleared, each as Cloudflare takes it; none to send only what is owed
     * @return array[] what may be sent now: the same request, or one that clears everything, or nothing
     */
    public function fit(array $requests): array
    {
        $isOwed = (bool) $this->cache->load(self::OWED);
        if (!$requests && !$isOwed) {
            return [];
        }
        $minute = intdiv($this->date->gmtTimestamp(), 60);
        [$of, $used] = array_map('intval', explode(':', (string) $this->cache->load(self::USED)) + [0, 0]);
        $used = $of === $minute ? $used : 0;
        if ($used >= self::PER_MINUTE) {
            $this->cache->save('1', self::OWED);

            return [];
        }
        $this->cache->save($minute . ':' . ($used + 1), self::USED, [], 120);
        if ($isOwed) {
            $this->cache->remove(self::OWED);
        }

        // more than one request, or something was not cleared before: one request for all pages
        return $isOwed || count($requests) > 1 ? self::EVERYTHING : $requests;
    }
}
