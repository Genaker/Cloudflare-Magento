<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Cron;

use CloudFlare\Plugin\Model\Purge;

/** On a Free plan: clears what did not fit into the limit of Cloudflare a minute ago */
class SendOwed
{
    public function __construct(private Purge $purge)
    {
    }

    public function execute(): void
    {
        $this->purge->send();
    }
}
