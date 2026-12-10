# Concrete Connect public caching

Embedded Poll results call Drupal's page-cache kill switch. The poll view builder keeps the public page cacheable and loads the original Poll form/results in an independent private/no-store Drupal AJAX request. Poll permissions, voting callbacks and user/IP checks remain unchanged; a canonical poll link is available without JavaScript.

## Cloudflare integration

Cloudflare caching is off unless server-only `Settings::get('cc_performance_cloudflare')` enables it. Live loads this from a restricted `.secrets` file outside the web document root. The credential has only Cache Purge permission for the Concrete Connect zone; never put it in exported configuration, Git, JavaScript or beta settings.

The response policy preserves Drupal's private decisions. Only anonymous, successful public HTML on canonical node/taxonomy or public Views routes can receive `Cloudflare-CDN-Cache-Control: public, max-age=300` and `Cache-Tag: cc_public_html`. It rejects account/admin routes, authenticated users, session cookies, authorization, query strings, Set-Cookie responses, and non-HTML responses. Apache's empty Authorization header is treated as absent. Browser HTML keeps `max-age=0, must-revalidate` so old listings are rechecked; static assets retain their separate long lifetimes.

The Cloudflare zone has a live-host-only extensionless-HTML eligibility rule that respects origin and browser cache control, followed by a private-route/session/dynamic-request bypass rule. Existing static-asset caching and the non-www redirect are preserved. Neither rule applies to beta. Private responses are never force-cached; personalized poll content is always fetched separately.

Content saves/deletes (including Scheduler publication), configuration changes and cache rebuilds queue a public-HTML purge. Entity changes purge only after the root database transaction commits. Failed API calls remain in a reliable Drupal queue; concurrent changes are not discarded. `cc_performance_cron()` retries pending work through regular cron. Update 10001/fresh installation configures its own Ultimate Cron retry job; it does not add or enable a publication scheduler. Normal successful edits clear cached HTML immediately; the five-minute edge TTL bounds stale content if the purge API is unavailable.

No public HTML is stored in browser caches for a fresh period. A browser recheck may receive either a 304 or a cached 200 response (Cloudflare may omit ETags). Drupal's own tagged page cache still handles these efficiently.

## Deployment and rollback

Enable with `drush en cc_performance -y`; existing installations run `drush updb -y`, then rebuild caches. Keep production credentials only on production. Without these settings the integration makes no Cloudflare requests, so local and beta remain independent.

Before removing the integration, disable its anonymous-public-HTML Cloudflare rule and purge `cc_public_html`, then disable the private settings and rebuild Drupal caches. The separate bypass rule may stay enabled for protection. Uninstalling the whole module also removes the original poll caching fix. Retain the configured cron service while any pending purge needs retrying.

## Verification on 10 December 2026

- Public Drupal page-cache hits and browser AJAX poll rendering.
- Disposable beta registration with captured/suppressed welcome mail, password setup returning to the article, fresh login and private authenticated responses; temporary data/helper removed.
- Mocked Cloudflare tests: rollback safety, transaction coalescing, API failure/retry, concurrent queued changes, session/account exclusions, and Scheduler publication purging only after commit.
- Live Cloudflare MISS then HIT on the homepage, news and an article, while login/registration/password/admin/preview/query/session/authorization/poll requests bypass the edge cache.
- A temporary unpublished live draft triggered a real automatic purge: a previously cached homepage became MISS, then returned to HIT after the draft was removed. No test content was published on live.
