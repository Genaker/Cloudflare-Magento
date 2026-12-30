<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Observer;

use CloudFlare\Plugin\Model\Purge;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/** "Flush Magento Cache" and the like clear everything at Cloudflare */
class FlushAllCloudFlareObserver implements ObserverInterface
{
    public function __construct(private Purge $purge)
    {
    }

    public function execute(Observer $observer)
    {
        $this->purge->everything();
    }
}
