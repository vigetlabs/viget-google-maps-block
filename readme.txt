=== Viget Google Maps Block ===
Contributors: viget, briandichiara
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 0.1.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Google Maps blocks for any post type: background geocoding, clustering, search, near me and an accessible results list. FacetWP optional.

== Description ==

* Map, search, filters and results blocks that work together inside one Map block.
* Uses a built-in Locations post type, or any post type you choose.
* Geocodes in the background. Coordinates can be set by hand and are never overwritten.
* Locations with only a city or state show in results when the map covers them.
* Marker clustering, "use my location", distance sorting and directions links.
* Works with FacetWP when it's active. Doesn't need it.
* Translation-ready and WPML compatible. Templates can be overridden in the theme.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/viget-google-maps-block/`, or install with Composer: `composer require viget/viget-google-maps-block`.
2. Activate it.
3. Add your API keys and Map ID under **Settings → Google Maps**, or define `VGTGMB_BROWSER_KEY`, `VGTGMB_SERVER_KEY` and `VGTGMB_MAP_ID`.

== Changelog ==
