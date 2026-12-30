<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Observer;

use CloudFlare\Plugin\Model\Purge;
use Magento\Framework\App\Cache\Tag\Resolver;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/** What Magento clears in its cache by tags is cleared at Cloudflare by the same tags */
class InvalidateCloudFlareObserver implements ObserverInterface
{
    public function __construct(private Purge $purge, private Resolver $tagResolver)
    {
    }

    public function execute(Observer $observer)
    {
        $object = $observer->getEvent()->getObject();
        if (is_object($object)) {
            $this->purge->tags($this->tagResolver->getTags($object));
        }
    }
}
