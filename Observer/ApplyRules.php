<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Observer;

use CloudFlare\Plugin\Model\Config;
use CloudFlare\Plugin\Model\Rules;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\PageCache\Model\Cache\Type;

/** The settings of Cloudflare were saved in the admin panel: the cache rules follow them */
class ApplyRules implements ObserverInterface
{
    public function __construct(
        private Config $config,
        private Rules $rules,
        private ManagerInterface $messages,
        private TypeListInterface $cacheTypes
    ) {
    }

    public function execute(Observer $observer)
    {
        if (!$this->config->hasKeys()) {
            return;
        }
        try {
            $count = $this->rules->apply();
        } catch (\RuntimeException $e) {
            $this->messages->addErrorMessage(__('The settings are saved, but Cloudflare did not take the cache rules: %1', $e->getMessage()));

            return;
        }
        // pages that Magento has already kept do not have the headers for Cloudflare
        $this->cacheTypes->invalidate(Type::TYPE_IDENTIFIER);
        $this->messages->addSuccessMessage(
            $count ? __('The cache rules are set in Cloudflare.') : __('Cloudflare has no cache rules of this shop.')
        );
    }
}
