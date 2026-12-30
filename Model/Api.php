<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model;

use Magento\Framework\HTTP\Client\CurlFactory;
use Magento\Framework\Serialize\Serializer\Json;

/** The API of Cloudflare for the zone of the shop, see https://developers.cloudflare.com/api/ */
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
        try {
            $this->call('POST', 'purge_cache', $what);
        } catch (ApiException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * @param string $path inside the zone
     * @return array "result" of the answer
     * @throws ApiException with the HTTP status as its code, 0 when there was no answer
     */
    public function call(string $method, string $path, ?array $body = null): array
    {
        $curl = $this->curlFactory->create();
        $curl->setTimeout(self::SECONDS);
        $curl->setHeaders(['Authorization' => 'Bearer ' . $this->config->getApiToken(), 'Content-Type' => 'application/json']);
        try {
            if ($method === 'GET') {
                $curl->get($this->config->getZoneUrl() . $path);
            } else {
                $curl->setOption(CURLOPT_CUSTOMREQUEST, $method);
                $curl->post($this->config->getZoneUrl() . $path, $body === null ? '' : $this->json->serialize($body));
            }
        } catch (\Exception $e) {
            throw new ApiException($e->getMessage(), 0, $e);
        }
        $status = (int) $curl->getStatus();
        if ($status < 200 || $status > 299) {
            throw new ApiException('HTTP ' . $status . ' ' . substr((string) $curl->getBody(), 0, 500), $status);
        }
        try {
            $answer = $this->json->unserialize((string) $curl->getBody() ?: '{}');
        } catch (\InvalidArgumentException $e) {
            throw new ApiException('The answer is not JSON', $status, $e);
        }

        return is_array($answer['result'] ?? null) ? $answer['result'] : [];
    }
}
