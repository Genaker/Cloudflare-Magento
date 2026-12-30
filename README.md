# Cloudflare cache tags for Magento 2

Clears the Cloudflare cache by cache tags when Magento changes something. A product is saved in the admin panel, Magento clears
`cat_p_12` in its own cache, and this module tells Cloudflare to drop every page that carries the tag `cat_p_12`.

This is a fork of [cloudflare/Cloudflare-Magento](https://github.com/cloudflare/Cloudflare-Magento), which Cloudflare no longer
supports and which runs only on Magento up to 2.2 and PHP up to 7.0. Version 2 keeps the module name `CloudFlare_Plugin` and its
purpose, clearing by tags, and drops the rest: the Cloudflare settings app inside the admin panel and its library
`cloudflare/cloudflare-plugin-backend`, which cannot be installed with a current Magento.

## What it does

- Listens for the same events as `Magento_CacheInvalidate` (the Varnish purge of Magento): a saved product, category, CMS page or block,
  a review, a rating, a store, a reindex, a catalog price rule.
- Sends the tags to `POST zones/{zone}/purge_cache` of the Cloudflare API with the real names of Magento (`cat_p_12`, `cat_c_4`,
  `cms_b_3`, `review_block`), not hashes.
- A changed category also clears `cat_c`: a page with a menu shows all categories and carries this one tag for them.
- Collects the tags of one request and sends them together at its end, at most 100 in one call, as Cloudflare asks. A long process
  (a queue consumer, an import) sends them every 2 seconds or every 100 tags.
- "Flush Magento Cache", `bin/magento cache:flush` and `cache:clean` clear everything at Cloudflare.
- A problem with Cloudflare is written to `var/log/system.log` and never stops the save in Magento.

It does not need the full page cache of Magento to be on, and it does not depend on which storefront shows the pages.

## The pages must carry the tags

Cloudflare clears a page by tag only when the page was answered with the header `Cache-Tag`. This module does not add it: the storefront
does. [Laragento](https://github.com/Genaker/laragento) sends it for the pages of guests when `STORE_EDGE_SECONDS` is set:

```
Cache-Control: public, max-age=0, s-maxage=600, stale-while-revalidate=30
Cache-Tag: cat_p_12,cat_c_4,cat_c,cms_b_footer,review_block,store_group
```

## Install

```
composer config repositories.cloudflare-magento vcs https://github.com/Genaker/Cloudflare-Magento
composer require cloudflare/cloudflare-magento:dev-master
bin/magento module:enable CloudFlare_Plugin
bin/magento setup:upgrade
bin/magento setup:di:compile
```

Then Stores > Configuration > Advanced > Cloudflare:

| Setting | Value |
|---|---|
| Clear the Cloudflare cache | Yes |
| Zone ID | from the overview page of the domain in the Cloudflare dashboard |
| API token | a token with the permission Zone > Cache Purge for this zone; it is kept encrypted |

## Cloudflare plans

Clearing by tag is on every plan, with different limits for the whole account
([Cloudflare docs](https://developers.cloudflare.com/cache/how-to/purge-cache/)):

| | Free | Pro | Business | Enterprise |
|---|---|---|---|---|
| Purge requests | 5 a minute | 5 a second | 10 a second | 50 a second |
| Tags in one request | 100 | 100 | 100 | 100 |

- **Pro and above:** use this module. One save in Magento is one request.
- **Free:** 5 requests a minute are too few for a shop where products are saved often. Leave the module off and let the pages
  get old by themselves: a short `s-maxage` (30 to 60 seconds) with `stale-while-revalidate`, so a visitor never waits for a new page.

## Tests

```
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/CloudFlare/Plugin/Test/Unit
```
