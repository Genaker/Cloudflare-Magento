<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/** Which pages Cloudflare may keep */
class Pages implements OptionSourceInterface
{
    public const ALL = 'all';

    public const HTML = 'html';

    public function toOptionArray(): array
    {
        return [
            ['value' => self::ALL, 'label' => __('All pages')],
            ['value' => self::HTML, 'label' => __('Only addresses with .html and the home page')],
        ];
    }
}
