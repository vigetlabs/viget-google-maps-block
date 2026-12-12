<!-- markdownlint-disable MD033 MD041 -->
<p align="left">
  <img src="https://img.shields.io/badge/WordPress-6.6%2B-21759b?logo=wordpress&logoColor=white" alt="WordPress 6.6+">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777bb4?logo=php&logoColor=white" alt="PHP 8.2+">
  <img src="https://img.shields.io/github/v/release/vigetlabs/viget-google-maps-block" alt="Latest release">
  <img src="https://img.shields.io/github/actions/workflow/status/vigetlabs/viget-google-maps-block/ci.yaml?branch=main&label=CI" alt="CI status">
  <img src="https://img.shields.io/badge/license-GPL--2.0--or--later-blue" alt="License">
</p>

# Viget Google Maps Block

Google Maps blocks for any post type. Background geocoding, clustering, search, "use my location" and an accessible results list. FacetWP optional.

## Installation

Manual: download the latest release zip and upload it under **Plugins → Add New**.

Composer:

```bash
composer require viget/viget-google-maps-block
```

## Setup

Add keys under **Settings → Google Maps**, or in `wp-config.php` (environment variables with the same names also work):

```php
define( 'VGTGMB_BROWSER_KEY', '...' ); // Maps JavaScript API, restricted to your domains.
define( 'VGTGMB_SERVER_KEY', '...' );  // Geocoding API. Never printed on the page.
define( 'VGTGMB_MAP_ID', '...' );      // Cloud-based map style.
```

Then add a **Location Map** block to a page. It includes search, the map and results by default. Filters are optional.

Add locations under **Locations**, or add your own post types under **Settings → Google Maps → General → Allowed Post Types**. An allowed post type:

- Needs `show_in_rest` and `custom-fields` support.
- Gets a Location panel in the editor sidebar. A pin needs a street and city, or a latitude and longitude.
- Can use address meta it already has. Map it with `vgtgmb_location_fields`.

## Features

- Pins for street addresses. PO boxes and city-only locations can share one pin per city (a setting). State-only locations show in results when the map covers their boundary.
- Geocoding runs in the background. Manual coordinates override it.
- Search, "use my location", filters, results and an info window as blocks. Design result cards and the info window with blocks.
- Clustering, results that follow the map and URL state. Turn any off site-wide or per map.
- Works with FacetWP when it's active.
- Theme template overrides at `{theme}/viget-google-maps-block/`.
- Translation-ready and WPML compatible.

Boundaries come from OpenStreetMap Nominatim (© OpenStreetMap contributors, ODbL).

## Developer API

Filters, actions, REST routes and template overrides are in [docs/api.md](docs/api.md).

## Auto-Updates

The plugin checks GitHub releases every 12 hours and surfaces updates in **Plugins**. See [`includes/class-github-plugin-updater.php`](includes/class-github-plugin-updater.php).

## Development

```bash
npm install
npm run build        # build/ is committed
npm run lint:js
npm run lint:css
composer install
npm run env:start    # requires Docker
npm test
phpcs --standard=.phpcs.xml .
```

See [AGENTS.md](AGENTS.md) for release steps and conventions.

## Changelog

See [readme.txt](readme.txt).

## License

GPL-2.0-or-later
