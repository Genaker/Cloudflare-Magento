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

Clearing does not need the full page cache of Magento to be on, and it does not depend on which storefront shows the pages.

## The cache rules

Cloudflare does not keep HTML until a cache rule says so. When the settings are saved with a zone ID and a token, the module sets three
rules in the zone (`bin/magento cloudflare:rules` does the same after a deployment or `config:set`):

- **Magento: cache pages** keeps a page for as long as the page itself allows; a page that says nothing is not kept. All pages, or
  only addresses with `.html` and the home page: a setting.
- **Magento: never cache checkout, account, admin** forbids it for the checkout, the cart, the account, the admin path (it is read from
  Magento), the APIs with GraphQL, Ajax requests and everything else in the lists of the settings.
  Two kinds of Ajax are kept, because they are the same for everybody and Magento clears them by tags: the pictures of a swatch and
  the reviews of a product. A list in the settings has their addresses. When an
  address is in this list and in the one that forbids, the more exact line wins: `/swatches/ajax/media` over `/swatches/ajax`.
- **Magento: cache static JSON and HTML** keeps everything in `/static/`: `js-translation.json` and the templates of the checkout and
  the cart are JSON and HTML, which Cloudflare does not keep by itself.

Only these three rules are changed or removed; other rules of the zone stay. A rule that was switched off in the dashboard stays off.
The rules are only for the hosts of the store views. When the storefront has another host than Magento, write it into "Hosts".
Changed base URLs or a changed admin path need the settings to be saved again. "No" in "Set the cache rules" removes them; do
this before the module is removed or the zone is changed.

**Customers who are logged in are not cached**, and neither are visitors with another currency or store view: Magento marks them with
the cookie `X-Magento-Vary`, and only an Enterprise plan can have a cookie in the cache key. On Enterprise there is a setting for it,
off by default: one copy of a page for each value of this cookie. Other cookies, such as the ones of an
analytics script, change nothing.

## The pages must carry the tags

Cloudflare clears a page by tag only when the page was answered with the header `Cache-Tag`.

- **Pages of Magento** (Luma, Hyvä): this module adds it, together with `Cloudflare-CDN-Cache-Control`, a header that only Cloudflare
  reads, with the lifetime of the full page cache of Magento. What the browser and Varnish get does not change. It needs the full page
  cache to be on. Flush it once after the rules are set, because pages that Magento has already kept do not have the headers.
- **Another storefront** sends it itself. [Laragento](https://github.com/Genaker/laragento) does for the pages of guests when
  `STORE_EDGE_SECONDS` is set:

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
| Cloudflare plan | Free (the default), Pro or Business, or Enterprise: see below |
| Zone ID | from the overview page of the domain in the Cloudflare dashboard |
| API token | a token with the permission Zone > Cache Purge for this zone, and Zone > Cache Rules > Edit for the cache rules; it is kept encrypted |

## Cloudflare plans

Clearing by tag is on every plan, with different limits for the whole account
([Cloudflare docs](https://developers.cloudflare.com/cache/how-to/purge-cache/)):

| | Free | Pro | Business | Enterprise |
|---|---|---|---|---|
| Purge requests | 5 a minute | 5 a second | 10 a second | 50 a second |
| Tags in one request | 100 | 100 | 100 | 100 |

Cloudflare does not tell a module which plan a zone has with a cache-purge token, so the plan is a setting.

- **Pro, Business or Enterprise:** one save in Magento is one request with its tags, always.
- **Free:** the module stays inside 5 requests a minute.
  - The first 5 requests of a minute clear by tags, as on a paid plan.
  - A change that needs more than one request (over 100 tags, such as an import) clears all pages with one request.
  - What does not fit into the minute is remembered. The next request that fits clears all pages: with the next change, or by the
    cron job `cloudflare_purge_owed` of this module, which runs every minute. So Magento's cron must run.
  - Until then a changed page can be old for up to a minute or two. A short `s-maxage` with `stale-while-revalidate` on the pages
    keeps this small in any case.

## Tests

```
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/CloudFlare/Plugin/Test/Unit
```
