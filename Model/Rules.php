<?php
declare(strict_types=1);

namespace CloudFlare\Plugin\Model;

/**
 * Puts the cache rules of the shop into its Cloudflare zone, or takes them away. Rules of anybody else stay as they are.
 *
 * See https://developers.cloudflare.com/cache/how-to/cache-rules/create-api/
 */
class Rules
{
    private const PHASE = 'http_request_cache_settings';

    public function __construct(private Config $config, private Api $api, private RuleSet $ruleSet)
    {
    }

    /**
     * @return int how many rules the shop has in Cloudflare now
     * @throws \RuntimeException
     */
    public function apply(): int
    {
        $wanted = $this->config->areRulesOn() ? $this->ruleSet->get() : [];
        $count = count($wanted);
        try {
            $found = $this->api->call('GET', 'rulesets/phases/' . self::PHASE . '/entrypoint');
        } catch (ApiException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
            // the zone has no cache rules yet
            if ($wanted) {
                $this->api->call('POST', 'rulesets', [
                    'name' => 'default', 'kind' => 'zone', 'phase' => self::PHASE, 'rules' => array_values($wanted),
                ]);
            }

            return $count;
        }
        $rules = 'rulesets/' . $found['id'] . '/rules';
        $old = [];
        foreach ($found['rules'] ?? [] as $rule) {
            if (in_array($rule['ref'] ?? '', [RuleSet::CACHE, RuleSet::BYPASS], true)) {
                $old[$rule['ref']] = $rule;
            }
        }
        // the one that forbids comes first and goes last: there is no moment when a checkout can be kept
        foreach ($wanted as $ref => $rule) {
            if (isset($old[$ref])) {
                // somebody who has switched it off in Cloudflare had a reason
                $this->api->call('PATCH', $rules . '/' . $old[$ref]['id'], ['enabled' => $old[$ref]['enabled'] ?? true] + $rule);
            } else {
                $this->api->call('POST', $rules, $rule);
            }
        }
        foreach ([RuleSet::CACHE, RuleSet::BYPASS] as $ref) {
            if (isset($old[$ref]) && !isset($wanted[$ref])) {
                $this->api->call('DELETE', $rules . '/' . $old[$ref]['id']);
            }
        }

        return $count;
    }
}
