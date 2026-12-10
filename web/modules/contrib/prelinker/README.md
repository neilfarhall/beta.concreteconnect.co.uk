# Prelinker

This module allows preconnect domains and preload files to be added to either the response headers for HTTP/2 servers, or as a `<Link>` in the `<Head>` section of the HTML.

## Features

- **Preload**: Configure files (scripts, styles, fonts, images, etc.) to be preloaded via `Link` headers or HTML `<link rel="preload">` tags.
- **Preconnect**: Configure domains to be preconnected via `Link` headers or HTML `<link rel="preconnect">` tags.
- **Visibility conditions**: Control when each preload or preconnect entry is active using Drupal's condition plugin system.

### Features release 3.x

- **Drupal 11 only**: The 3.x branch drops support for Drupal 10 and requires Drupal 11.
- **Visibility conditions**: Preload and preconnect entities now support Drupal's condition plugin system to control when each entry is active (e.g. restrict to specific pages, roles, or request contexts).
- **`fetchpriority` attribute**: Preload link elements support the `fetchpriority` attribute (`high`, `low`, or `auto`) to hint the browser's resource prioritisation.
