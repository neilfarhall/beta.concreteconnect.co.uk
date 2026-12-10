# Concrete Connect public caching

Embedded Poll results call Drupal's page-cache kill switch. This made complete public pages private even though the poll was already lazy-built. This module renders embedded polls as a cacheable placeholder and loads the original Poll form/results in an independent Drupal AJAX request.

- Poll's canonical pages, voting callbacks, access permissions, vote storage and user/IP checks stay with the Poll module.
- `/cc/poll-widget/{poll}` checks `poll.view`, returns private/no-store JSON, and attaches the normal poll assets through Drupal's AJAX commands.
- Cached page HTML contains no visitor-specific poll state. A link to the canonical poll is available without JavaScript or on a failed widget request.
- A response subscriber changes only already-public successful HTML to `max-age=0, must-revalidate`. Drupal still stores its tagged page cache and invalidates it when content is edited or Scheduler publishes it. Browsers/proxies recheck HTML instead of holding a stale listing for 15 minutes. Static assets keep their existing long lifetimes; private responses are untouched.
- Cloudflare HTML caching rules and purge integration are separate deployment work. Do not force-cache private pages, sessions, forms, preview URLs or the widget endpoint.

Enable with `drush en cc_performance -y`, then `drush cr`. Roll back with `drush pm:uninstall cc_performance -y` and rebuild caches. No content schema or poll data is changed by enabling/uninstalling the module.

Verified on beta on 10 December 2026: anonymous homepage MISS then HIT; public news/article pages; private registration and confirmation; private uncached poll endpoint and original poll route; browser AJAX poll rendering; real disposable registration with captured/suppressed welcome mail; password setup returning to its article; fresh login with the chosen password; authenticated HTML remaining private; fresh anonymous cache isolation; a disposable scheduled story invalidating a warmed news listing and becoming public. Disposable test data and the temporary email-capture helper were removed afterwards.
