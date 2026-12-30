# Change Log
All notable changes to this project will be documented in this file.
This project adheres to [Semantic Versioning](http://semver.org/).

## [2.1.0](#2.1.0) - 2026-12-30
## Added
- Three cache rules are set in Cloudflare when the settings are saved, or by `bin/magento cloudflare:rules`.
- Pages of Magento carry `Cache-Tag` and `Cloudflare-CDN-Cache-Control`.
## Changed
- Clearing is on as soon as the zone ID and the token are set.

## [2.0.0](#2.0.0) - 2026-12-30
## Changed
- Works with a current Magento 2.4 / Mage-OS and PHP 8.1 or later.
- Tags are sent with their real names in batches of up to 100, once at the end of a request, to `POST zones/{zone}/purge_cache` with an API token.
- The settings are in Stores > Configuration > Advanced > Cloudflare.
- The setting "Cloudflare plan": on Free the module stays inside 5 requests a minute, and when more has changed it clears all pages with one request.
## Removed
- The Cloudflare settings app of the admin panel and the dependency on `cloudflare/cloudflare-plugin-backend`.
- The header `X-Cache-Tags` with hashed tags on the pages of Magento: the storefront sends `Cache-Tag`.

## [1.1.8](#1.1.8) - 2018-07-23
## Fixed
- Magento 2 js minification bug [#72](https://github.com/cloudflare/Cloudflare-Magento/pull/72)

## [1.1.7](#1.1.7) - 2017-11-29
## Added
- Support for PHP version 7.x. [#68](https://github.com/cloudflare/Cloudflare-Magento/pull/68)

## [1.1.6](#1.1.6) - 2017-05-24
## Fixed
- Fixed bug where DB errors weren't being caught. [#59](https://github.com/cloudflare/Cloudflare-Magento/pull/59)

## [1.1.5](#1.1.5) - 2017-04-21
## Fixed
- Fixed bug where Magento 2.1 DI couldn't inject PHP classes from non Magento module composer classes [#55](https://github.com/cloudflare/Cloudflare-Magento/pull/55)
