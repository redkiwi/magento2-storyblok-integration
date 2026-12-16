# Magento 2 Storyblok Integration
![Unit Tests](https://github.com/Media-Lounge/magento2-storyblok-integration/workflows/Unit%20Tests/badge.svg)
![Coding Standards](https://github.com/Media-Lounge/magento2-storyblok-integration/workflows/Coding%20Standards/badge.svg)
[![codecov](https://codecov.io/gh/Media-Lounge/magento2-storyblok-integration/branch/master/graph/badge.svg?token=5GDZEF7FMQ)](https://codecov.io/gh/Media-Lounge/magento2-storyblok-integration)
[![License: GPL v3](https://img.shields.io/badge/License-GPLv3-blue.svg)](https://www.gnu.org/licenses/gpl-3.0)

Our Magento 2 integration allows developers and digital agencies to create content-rich pages that are easily editable using the Storyblok interface.

![Storyblok Integration Overview](https://user-images.githubusercontent.com/661330/109396266-a0e5ce80-7928-11eb-933a-2ed1e86ad42b.gif)

## Why Storyblok?

Storyblok allows you to manage content through a CMS that is intuitive and easy to use. It offers features like:

- Visual Editor
- Content Types with Blocks
- Custom Fields
- Internationalization Support
- Content Scheduling, and more!

It can be used as an **alternative to Magento Commerce's Page Builder** as it provides all of its features and, combined with our integration module, it allows for a more pleasant developer experience when it comes to creating custom blocks.

## Documentation

* [Installation](https://github.com/Media-Lounge/magento2-storyblok-integration/wiki/Installation)
* [Getting Started](https://github.com/Media-Lounge/magento2-storyblok-integration/wiki/Getting-Started)
* [Configuration](https://github.com/Media-Lounge/magento2-storyblok-integration/wiki/Configuration)
* [Creating Blocks](https://github.com/Media-Lounge/magento2-storyblok-integration/wiki/Creating-Blocks)
* [Helper Methods](https://github.com/Media-Lounge/magento2-storyblok-integration/wiki/Helper-Methods)
* [Editable Sections](https://github.com/Media-Lounge/magento2-storyblok-integration/wiki/Editable-Sections)
* [SEO](https://github.com/Media-Lounge/magento2-storyblok-integration/wiki/SEO)
* [Custom Fields](https://github.com/Media-Lounge/magento2-storyblok-integration/wiki/Custom-Fields)

## Asset Proxy

Optional feature that routes Storyblok asset URLs (images, PDFs, videos, etc.) through Magento, enabling Varnish/page cache to serve assets from the same domain.

### Configuration

1. Navigate to **Stores > Configuration > Media Lounge > Storyblok > General > Asset Proxy** and set to **Yes**
2. Configure **Asset Hosts** with your Storyblok CDN hostname(s) as a comma-separated list

Storyblok uses regional CDN domains. See [Storyblok Asset Documentation](https://www.storyblok.com/docs/concepts/assets) for your region's hosts. The first host is used for fetching, all are matched for URL rewriting. Examples: `a.storyblok.com` (EU), `a-us.storyblok.com` (US), `a-ap.storyblok.com` (AU).

### How It Works

When enabled, Storyblok asset URLs from configured hosts are rewritten to `{base_url}/storyblok/asset/proxy/path/{encoded_path}`. The proxy fetches the asset from the primary host and returns it with `Cache-Control: public, max-age=31536000` headers, allowing Varnish to cache the response.

Two integration points:
- **Output plugin** — Automatically rewrites all Storyblok asset URLs in Element block HTML output (images, WYSIWYG, everything)
- **`ViewModel\AssetProxy`** — For use in custom `.phtml` templates outside Storyblok blocks via `getProxiedUrl($url)`

Only assets of the spaces behind the configured API tokens are proxied — see [Security](#security).

### Cache Behavior

Proxied assets are served with a 1-year cache header. Since Storyblok asset URLs contain content hashes, they are effectively immutable — a new asset produces a new URL.

## Security

The storefront endpoints of this module are public, so each one only trusts what it can verify:

- **Story pages render only a story set by the router.** `Controller\Index\Index` reads `story` as a request
  *user param* (`getUserParam()`), never through `getParam()`, which falls back to the query string — that
  let `/storyblok/index/index/?story[content][…]=…` render, and cache under a real story id, whatever content
  the request carried. Anything forwarding to this controller must set the story with `setParams()`, as
  `Controller\Router` does.
- **The visual editor's live preview is never cached.** `POST /storyblok/index/ajax` renders whatever story
  it is posted, anonymously and without a form key, while `Block\Container` keys `block_html` on little more
  than the story id. On `storyblok_index_ajax` the container's cache lifetime is `null`, so a forged story
  carrying a real id cannot be stored as that story's markup.
- **The asset proxy serves only this installation's own spaces.** `Model\AssetProxyUrl::decodePath()` accepted
  any `f/…` path, so an SVG with a script uploaded to anyone's free Storyblok space was served from the shop's
  origin and cached for a year. A path must now be `f/{space id}/…` for a space behind one of the stores' API
  tokens (`Model\SpaceIds`, resolved via `/v2/cdn/spaces/me`, cached a week per token, failures uncached),
  and dot segments, backslashes and encoded `.` `/` `\` are refused first — the HTTP client resolves
  `f/{ours}/../../f/{theirs}/x.svg` before fetching. A refused path is a 404 and logs *Invalid encoded path*.
- **The publish webhook refuses what it cannot verify.** With signature validation on, an empty
  *Webhook Secret* refuses every request (an empty HMAC key is public), a request without a
  `Webhook-Signature` header is refused instead of failing with a 500, and the signature is compared with
  `hash_equals()`.
- **Only the query param `_storyblok` switches the caches off.** `App\Cache\State` no longer honours a
  `_storyblok` in a JSON POST body, which any visitor could send to any page; the live preview opts out of the
  block cache itself (see above).
- **Story components render only templates under `story/`.** `Block\Container` refuses a component name that
  is not a flat `[A-Za-z0-9_-]+` (logged as *Storyblok component name rejected*), so the live-preview render
  cannot reach `../Magento_Theme::html/…`. The editor's bridge (`view/frontend/web/js/config.js`, `hyva/config.js`)
  forwards the `_storyblok_tk` signature from its iframe URL, so a project can verify the preview request.

## Cache invalidation

The publish webhook (`POST /storyblok/cache/clean`) purges by tag through `Model\Cache\StoryCachePurger`:

- **Story published:** the tags `storyblok_<story id>` and `storyblok_slug_<full slug>` are cleaned in the
  Magento cache (story data, and container HTML in `block_html`) and dispatched as `clean_cache_by_tags`, which
  purges the pages carrying them in Varnish or the built-in page cache. Other pages stay cached. A container given
  only a slug (the homepage, a CMS widget) is tagged with the full slug, store prefix included
  (`storyblok_slug_nl/home`).
- **Release merged:** the payload does not list its stories, so the bare `storyblok` tag is purged, which every
  `Block\Container` and all cached story data carry: every page showing a story, not the whole site.

Never purge through `Magento\PageCache\Model\Cache\Type::clean()` or `TypeListInterface::cleanType('full_page')`:
whatever tags they are given, they dispatch `adminhtml_cache_refresh_type`, which bans the whole Varnish cache.

## Sitemap

`Model\ItemProvider\Story` lists the stories whose content type is in its `components` argument (default
`page`; set more in a project's `di.xml`). `Model\ItemProvider\StoryExclusion::isExcluded()` leaves out stories
with `no_index` or `no_follow`; a project can add rules with an `afterIsExcluded` plugin.

## Videos

If you want to see it in action you can watch our [YouTube playlist](https://www.youtube.com/watch?v=I8_TCyOCKAo&list=PLn3mpLgxMjLSRWmmmf0RRX8wEVgv4dZ0k).

---

### Do you want to work in projects like these?

At Media Lounge we're always looking for talented Magento developers, if you're interested feel free to [get in touch](https://twitter.com/jahvi)!

<a href="https://www.medialounge.co.uk" target="_blank">
  <img src="https://user-images.githubusercontent.com/661330/109396090-d3db9280-7927-11eb-9a96-ee1706db5779.png" alt="Media Lounge Logo" width="200" height="27" />
</a>
