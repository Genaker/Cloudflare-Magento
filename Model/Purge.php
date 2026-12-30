<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model;

use Psr\Log\LoggerInterface;

/**
 * Clears the Cloudflare cache by cache tags. The pages must have these tags in the header "Cache-Tag".
 *
 * One save in Magento clears tags several times, and Cloudflare limits the number of requests, so the tags are collected and sent
 * together: at the end of the request or of the command, and before that when there are many of them or they have waited too long
 * (a queue consumer does not end).
 *
 * On a Free plan Cloudflare takes few requests: there Budget decides whether the tags are sent or all pages are cleared.
 */
class Purge
{
    /** Cloudflare takes this many tags in one request */
    public const PER_REQUEST = 100;

    /** Seconds that a tag may wait in a process that does not end */
    private const WAIT = 2.0;

    /** @var array<string, true> */
    private array $tags = [];

    private bool $isEverything = false;

    private bool $isRegistered = false;

    private float $since = 0.0;

    public function __construct(private Config $config, private Api $api, private Budget $budget, private LoggerInterface $logger)
    {
    }

    /** @param string[] $tags of Magento, such as cat_p_12 */
    public function tags(array $tags): void
    {
        if ($this->isEverything || !$this->config->isEnabled()) {
            return;
        }
        foreach ($tags as $tag) {
            $tag = strtolower(trim((string) $tag));
            // what Cloudflare accepts: printable ASCII without spaces, a comma separates tags
            if (!preg_match('/^[\x21-\x2B\x2D-\x7E]{1,1024}$/', $tag)) {
                continue;
            }
            $this->tags[$tag] = true;
            // a menu shows all categories: a page that has one carries "cat_c", so any changed category clears it
            if (preg_match('/^cat_c_\d+$/', $tag)) {
                $this->tags['cat_c'] = true;
            }
        }
        if ($this->tags) {
            $this->wait();
        }
    }

    public function everything(): void
    {
        if ($this->config->isEnabled()) {
            [$this->isEverything, $this->tags] = [true, []];
            $this->wait();
        }
    }

    /** Sends what was collected. A problem is written to the log and never stops the save in Magento. */
    public function send(): void
    {
        $requests = $this->isEverything ? [['purge_everything' => true]]
            : array_map(fn (array $tags) => ['tags' => $tags], array_chunk(array_map('strval', array_keys($this->tags)), self::PER_REQUEST));
        [$this->isEverything, $this->tags, $this->since] = [false, [], 0.0];
        if ($this->config->isEnabled() && $this->config->isFree()) {
            $requests = $this->budget->fit($requests);
        }
        foreach ($requests as $request) {
            $problem = $this->api->purge($request);
            if ($problem !== null) {
                $this->logger->error('Cloudflare did not clear its cache: ' . $problem, ['request' => $request]);
            }
        }
    }

    private function wait(): void
    {
        if (!$this->isRegistered) {
            $this->isRegistered = true;
            register_shutdown_function([$this, 'send']);
        }
        $now = microtime(true);
        $this->since = $this->since ?: $now;
        if (count($this->tags) >= self::PER_REQUEST || $now - $this->since >= self::WAIT) {
            $this->send();
        }
    }
}
