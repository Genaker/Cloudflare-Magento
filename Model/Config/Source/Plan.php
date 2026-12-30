<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/** The plan of the Cloudflare zone: it decides how many requests Cloudflare takes, and what can be in a cache key */
class Plan implements OptionSourceInterface
{
    public const FREE = 'free';

    public const PAID = 'paid';

    public const ENTERPRISE = 'enterprise';

    public function toOptionArray(): array
    {
        return [
            ['value' => self::FREE, 'label' => __('Free')],
            ['value' => self::PAID, 'label' => __('Pro or Business')],
            ['value' => self::ENTERPRISE, 'label' => __('Enterprise')],
        ];
    }
}
