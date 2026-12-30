<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Test\Unit\Observer;

use CloudFlare\Plugin\Model\Purge;
use CloudFlare\Plugin\Observer\FlushAllCloudFlareObserver;
use CloudFlare\Plugin\Observer\InvalidateCloudFlareObserver;
use Magento\Framework\App\Cache\Tag\Resolver;
use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\TestCase;

class ObserversTest extends TestCase
{
    public function testClearedTagsGoToCloudflare(): void
    {
        $object = new DataObject();
        $resolver = $this->createMock(Resolver::class);
        $resolver->expects($this->once())->method('getTags')->with($object)->willReturn(['cat_p_12']);
        $purge = $this->createMock(Purge::class);
        $purge->expects($this->once())->method('tags')->with(['cat_p_12']);

        (new InvalidateCloudFlareObserver($purge, $resolver))->execute($this->observer(['object' => $object]));
    }

    public function testAnEventWithoutAnObjectClearsNothing(): void
    {
        $purge = $this->createMock(Purge::class);
        $purge->expects($this->never())->method('tags');

        (new InvalidateCloudFlareObserver($purge, $this->createStub(Resolver::class)))->execute($this->observer([]));
    }

    public function testAFlushClearsEverything(): void
    {
        $purge = $this->createMock(Purge::class);
        $purge->expects($this->once())->method('everything');

        (new FlushAllCloudFlareObserver($purge))->execute($this->observer([]));
    }

    private function observer(array $data): Observer
    {
        return (new Observer())->setEvent(new Event($data));
    }
}
