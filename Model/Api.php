<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model;

use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;

/** POST zones/{zone}/purge_cache, see https://developers.cloudflare.com/api/resources/cache/methods/purge/ */
class Api
{
    private const SECONDS = 5;

    public function __construct(private Config $config, private CurlFactory $curlFactory, private Json $json)
    {
    }

    /**
     * @param array $what {"tags": [...]} or {"purge_everything": true}
     * @return string|null null when Cloudflare has done it, else what went wrong
     */
    public function purge(array $what): ?string
    {
        $curl = $this->curlFactory->create();
        $curl->setTimeout(self::SECONDS);
        $curl->setHeaders(['Authorization' => 'Bearer ' . $this->config->getApiToken(), 'Content-Type' => 'application/json']);
        try {
            $curl->post($this->config->getPurgeUrl(), $this->json->serialize($what));
        } catch (\Exception $e) {
            return $e->getMessage();
        }

        return $curl->getStatus() === 200 ? null : 'HTTP ' . $curl->getStatus() . ' ' . substr((string) $curl->getBody(), 0, 500);
    }
}
