=== Viget Google Maps Block ===
Contributors: viget, briandichiara
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.2.1
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Google Maps blocks for any post type: background geocoding, clustering, search, near me and an accessible results list. FacetWP optional.

== Description ==

* Map, search, filters and results blocks that work together inside one Location Map block.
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

== Frequently Asked Questions ==

= Which Google APIs do I need? =

The browser key needs the Maps JavaScript API, plus Places API (New) for address autocomplete in the editor. Restrict it to your domains. The server key needs the Geocoding API. Restrict it by IP if your host allows it.

= What happens to locations without a street address? =

PO boxes and locations with only a city get that city's boundary. Locations with only a state or province get the state's boundary. With **Pin locations with only a city** on in Settings, city-only locations share one pin at the city's center, and its info window pages through them. Otherwise, and for state-only locations, there's no pin. Both are listed after pinned results whenever the map overlaps their boundary. Locations without a state or province aren't shown.

= What do visitors see when geocoding fails? =

Their results, filtered by what they typed. Searches match your own locations first (state, postal code, or city), then the geocoder. Geocoder errors and limits go to the log under Settings → Google Maps → Log. The only error a visitor sees is when the Google Maps JavaScript API itself doesn't load.

= Can I have two maps on a page? =

Not yet. The Location Map block can be used once per page.

= How long are coordinates kept? =

Google's Maps Platform service terms allow caching geocoded latitude/longitude for up to 30 consecutive days, so they're refreshed in the background after that by default. Place IDs can be stored indefinitely. You can change the refresh period under Settings → Google Maps → Geocoding, but longer than 30 days (or 0, never) is outside Google's terms. Coordinates you enter by hand are kept.

== External services ==

This plugin connects to:

* **Google Maps Platform** (Maps JavaScript API, Geocoding API, Places API). The map loads from Google in the visitor's browser. Addresses are sent from your server for geocoding, and search terms when visitors search. [Terms](https://cloud.google.com/maps-platform/terms), [Privacy](https://policies.google.com/privacy).
* **OpenStreetMap Nominatim**, for city and state/province boundaries and as a backup geocoder. Addresses are sent from your server. Data © OpenStreetMap contributors, ODbL. [Usage policy](https://operations.osmfoundation.org/policies/nominatim/), [Privacy](https://osmfoundation.org/wiki/Privacy_Policy).

"Use my location" runs in the visitor's browser. Their position isn't sent to your server or stored.

== Changelog ==

= 1.2.1 =
* Paging a shared pin's info window shows a spinner and slides in the next location. Its neighbors load ahead of time.
* Fix: With FacetWP, a new search fits the map to its results.

= 1.2.0 =
* New setting: locations with only a city can share one pin at the city's center, and its info window pages through them.
* New setting: Map follows the FacetWP facets.
* Fix: With FacetWP, the map follows the facets and the results follow the map.
* Fix: Marker and cluster clicks no longer log a console warning.

= 1.1.1 =
* Fix: The map refreshes the results once after it settles, not on every resize or idle.
* Fix: Opening an info window no longer refreshes the results when the map pans to fit it, and leaves some map above it near the edge.
* Info windows start loading on marker hover or focus, so they open faster.
* Password managers no longer fill the API key fields.

= 1.1.0 =
* Design result cards and the info window with blocks: Location Template, Location Result, Title, Address, Distance, Link and Field, plus core blocks.
* New Use My Location, Map Info Window and No Results blocks.
* Allowed Post Types are chosen from dropdowns.
* Editor previews: sample result cards, a static map of the default view and a Location Field dropdown.
* Map Canvas, Map Results and Map Filters hold their own settings.
* Fix: `wp vgtgmb clear-cache` runs under its documented name.

= 1.0.0 =
* Initial release.
* Map, Map Canvas, Map Search, Map Filters, Map Results and Map Results Count blocks.
* Built-in Locations post type and Location Type taxonomy, or any post type with mapped meta.
* Background geocoding with Google and Nominatim, a queue, provider pauses, a daily limit and 30-day refresh.
* City and state/province boundaries for PO boxes and partial addresses. Shown in results after pinned locations.
* Manual latitude/longitude overrides.
* Clustering, search, "use my location", distance sorting, directions links, info windows and URL state. Each can be turned off site-wide or per map.
* Optional FacetWP integration.
* Theme template overrides with Site Health version checks.
* REST API, WP-CLI commands, JavaScript events and marker hooks.
* Translation-ready, WPML config included.
