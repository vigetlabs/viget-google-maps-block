# Developer API

## Constants

| Constant | Overrides |
| --- | --- |
| `VGTGMB_BROWSER_KEY` | Browser API key (Maps JavaScript API, Places API (New) for admin autocomplete) |
| `VGTGMB_SERVER_KEY` | Server API key (Geocoding API). Never printed on the page. |
| `VGTGMB_MAP_ID` | Map ID. Without one the map uses `DEMO_MAP_ID` and admins see a notice. |
| `VGTGMB_UNINSTALL_DATA` | When true, uninstall also deletes Location posts, `_vgtgmb_*` meta and Location Type terms. |

Environment variables with the same names work too. Constants win.

## Locations

A location is any published, non-password-protected post of a map post type (default `vgtgmb_location`) with address meta.

| Field | Default meta key |
| --- | --- |
| `street`, `line2`, `city`, `region`, `postal`, `country` | `_vgtgmb_street` … `_vgtgmb_country` |
| `phone`, `email`, `website` | `_vgtgmb_phone`, `_vgtgmb_email`, `_vgtgmb_website` |
| `lat`, `lng` (manual override) | `_vgtgmb_lat_override`, `_vgtgmb_lng_override` |

`region` is a state or province code (or name). `country` is inferred from US and Canadian codes when empty.

Precision decides how a location shows:

| Precision | When | Shows |
| --- | --- | --- |
| `point` | Manual coordinates, or a street address that isn't a PO box | Pin on the map, in results when the pin is in view |
| `city` | PO box or no street, with a city | With **Pin locations with only a city** on, one pin at the city's center, shared by every city-only location there, with previous/next in the info window. In results, after pins, when the city's boundary overlaps the map. With **Pin locations with only a city** off (the default), no pin |
| `region` | State/province only | Same as city, using the state's boundary |
| `none` | No state/province | Not indexed |

The plugin writes `_vgtgmb_geo` (array), `_vgtgmb_status`, `_vgtgmb_expires`, `_vgtgmb_lat` and `_vgtgmb_lng`. Treat them as read-only.

Statuses: `pending`, `geocoded`, `manual`, `area` (city/state boundary), `failed`, `none`.

### Geocoding and caching

Street addresses go to Google, then Nominatim if Google is unavailable. City and state boundaries always come from OpenStreetMap Nominatim, because Google's terms don't allow point-in-polygon use of its data.

Google coordinates expire 30 days after they're fetched (setting, or `vgtgmb_geocode_ttl`) and a daily job refreshes them. Google's [Maps Platform service terms](https://cloud.google.com/maps-platform/terms/maps-service-terms) allow caching latitude/longitude for up to 30 consecutive days; place IDs can be kept indefinitely. A longer TTL, or `0` (never refresh), is outside those terms. Manual coordinates and OpenStreetMap boundaries never expire.

Saves of up to three locations by a logged-in user are geocoded during the request. Everything else (imports, cron, WP-CLI, bulk edits) is queued and processed in the background in batches.

## Filters

### Settings and keys

| Filter | Args | Use |
| --- | --- | --- |
| `vgtgmb_settings` | `$settings` | Settings merged over defaults, with constants applied |
| `vgtgmb_can_manage` | `$capability` | Capability for the settings page. Default `manage_options` |
| `vgtgmb_settings_tabs` | `$tabs` | Settings page tabs (`id => label`). Render custom tabs on `vgtgmb_settings_tab_{id}` |
| `vgtgmb_browser_key` | `$key` | Browser key sent to the page |
| `vgtgmb_server_key` | `$key` | Server key used for geocoding |
| `vgtgmb_map_id` | `$map_id` | Map ID |

```php
add_filter( 'vgtgmb_settings_tabs', fn( $tabs ) => $tabs + [ 'imis' => __( 'iMIS', 'my-plugin' ) ] );
add_action( 'vgtgmb_settings_tab_imis', 'my_plugin_render_imis_tab' );
```

### Post types and fields

| Filter | Args | Use |
| --- | --- | --- |
| `vgtgmb_post_types` | `$post_types` | Map post types |
| `vgtgmb_post_type_args` | `$args` | `register_post_type()` args for `vgtgmb_location` |
| `vgtgmb_taxonomy_args` | `$args` | `register_taxonomy()` args for `vgtgmb_location_type` |
| `vgtgmb_location_fields` | `$fields, $post_type` | Field => meta key map. Use it to map an existing post type's meta |
| `vgtgmb_default_country` | `$country, $post_id` | Country when a location has none |
| `vgtgmb_subdivisions` | `$subdivisions, $country` | State/province codes => names |
| `vgtgmb_countries` | `$countries` | Countries offered in the editor |
| `vgtgmb_address_lines` | `$lines, $fields` | Address lines shown on cards |
| `vgtgmb_location` | `$location, $post_id` | Normalized location passed to templates |
| `vgtgmb_indexed_statuses` | `$statuses` | Post statuses that appear on the map. Default `publish` |

```php
// Use an existing post type with its own meta keys.
add_filter( 'vgtgmb_location_fields', function ( $fields, $post_type ) {
	return 'store' === $post_type ? array_merge( $fields, [ 'street' => 'address_1', 'city' => 'town' ] ) : $fields;
}, 10, 2 );
```

### Geocoding

| Filter | Args | Use |
| --- | --- | --- |
| `vgtgmb_precision` | `$precision, $fields, $post_id` | Target precision |
| `vgtgmb_requires_region` | `$required` | Return false to place locations that have no state/province |
| `vgtgmb_is_po_box` | `$is_po_box, $street` | PO box detection |
| `vgtgmb_geocoding_address` | `$address, $fields, $precision` | Address string sent to providers |
| `vgtgmb_geocoding_providers` | `$providers` | Provider instances (`Providers\Provider`), keyed by ID |
| `vgtgmb_provider_order` | `$order, $purpose` | Provider order for `point` or `boundary` lookups |
| `vgtgmb_geocode_ttl` | `$days, $post_id` | Days Google coordinates are kept, counted from when they were fetched. `0` keeps them |
| `vgtgmb_geocode_immediately` | `$immediate, $post_ids` | Geocode during the request, or queue |
| `vgtgmb_geocoder_min_interval` | `$seconds, $provider_id` | Minimum time between requests to a provider |
| `vgtgmb_geocoder_pause_duration` | `$seconds, $provider_id, $reason` | Pause after a quota or access error. Default one hour |
| `vgtgmb_nominatim_user_agent` | `$user_agent` | User agent sent to Nominatim |
| `vgtgmb_log_enabled` | `$enabled, $event` | Write to the debug log |

### Map, markers and results

| Filter | Args | Use |
| --- | --- | --- |
| `vgtgmb_data_sources` | `$sources` | Data sources (`Sources\Data_Source`) |
| `vgtgmb_features` | `$features, $block_overrides` | Enabled features for a map |
| `vgtgmb_map_config` | `$config, $attributes` | Config passed to the map script |
| `vgtgmb_strings` | `$strings` | Front-end strings |
| `vgtgmb_marker` | `$pin, $marker, $args` | A marker's pin. See below |
| `vgtgmb_result_ids` | `$ids, $args` | Ordered result IDs |
| `vgtgmb_search_rate_limit` | `$per_minute` | Searches per visitor per minute. Default 20 |
| `vgtgmb_search_daily_limit` | `$limit, $daily_limit` | Daily requests visitor searches may use. Default 20% of the daily limit. Background geocoding gets the rest |
| `vgtgmb_facetwp_query_args` | `$query_args, $attributes` | Query for the FacetWP results template |
| `vgtgmb_location_result_attributes` | `$attributes, $location, $context` | Location Result wrapper attributes. `$context` is `results` or `info-window` |
| `vgtgmb_location_field_choices` | `$choices` | Key => label offered by the Location Field block |

`vgtgmb_marker` returns `null` for the default pin, or an array:

- Styled pin: `background`, `borderColor`, `glyphColor`, `scale`
- Image pin: `url`, `width`, `height`
- Either: `className`

`$marker` has `id`, `title`, `lat`, `lng` and `terms` (taxonomy => term IDs). A city pin also has `area`, plus `members` (the same keys per location) when more than one location shares it. Pins are de-duplicated, so return the same array for markers that share a style.

```php
add_filter( 'vgtgmb_marker', function ( $pin, $marker ) {
	return in_array( 12, $marker['terms']['vgtgmb_location_type'] ?? [], true )
		? [ 'background' => '#0C0C2D', 'borderColor' => '#0C0C2D', 'glyphColor' => '#fff' ]
		: $pin;
}, 10, 2 );
```

Taxonomies included in `terms` are the map's filter taxonomies.

### Templates

| Filter | Args | Use |
| --- | --- | --- |
| `vgtgmb_template` | `$path, $name` | Template path |
| `vgtgmb_template_args` | `$args, $name` | Template variables |

## Actions

| Action | Args | When |
| --- | --- | --- |
| `vgtgmb_settings_tab_{id}` | `$settings` | Renders a custom settings tab. The tab owns its form and option |
| `vgtgmb_location_indexed` | `$post_id, $row` | A location's index row was written |
| `vgtgmb_queue_complete` | | The background queue emptied |

## Templates

Copy any of these to `{theme}/viget-google-maps-block/` to override them (child theme first, then parent). Each has an `@version`. Site Health flags overrides older than the plugin's copy.

| Template | Renders |
| --- | --- |
| `location-card.php` | A result when Map Results has no Location Template. Also cloned into an empty Map Info Window |
| `results.php` | Result lists (pins, then areas), empty state and pagination |
| `search.php` | Search form and clear |
| `filters.php` | Taxonomy filters |
| `canvas.php` | Map region, skip link and status message |

Keep the `data-vgtgmb-*` attributes. The script uses them.

## Blocks

| Block | Notes |
| --- | --- |
| `viget-maps/map` | Wrapper. Holds the settings its children share: source, post types, taxonomy query, filter taxonomies, features (turn off only), units, per page, center/zoom, FacetWP mode. Features and map view are edited on Map Canvas, per page and units on Map Results, filter taxonomies on Map Filters |
| `viget-maps/map-canvas` | The map. Height and accessible label |
| `viget-maps/map-search` | Label, placeholder, button text |
| `viget-maps/map-locate` | "Use my location" button. Button text. Hidden when the browser can't share a location |
| `viget-maps/map-filters` | Selects for the map's filter taxonomies |
| `viget-maps/map-results` | Results list, heading level, `scroll` (scroll inside the map's height). Holds the Location Template and No Results blocks. Without them, cards come from `location-card.php` |
| `viget-maps/location-template` | The card for each result. Holds a Location Result |
| `viget-maps/location-result` | Wraps one location's fields in a card or the info window. Classes `vgtgmb-result--results` or `vgtgmb-result--info-window` |
| `viget-maps/map-no-results` | Shown in Map Results when nothing matches |
| `viget-maps/map-results-count` | Count text for no, one and several results. Tokens: `{start}`, `{end}`, `{total}`, `{points}`, `{areas}`, `{page}`, `{pages}` |
| `viget-maps/map-info-window` | Turns on the info window. Holds a Location Result. Empty, it shows the result card |

Children only work inside `viget-maps/map` and read its settings through block context. One map per page.

### Location fields

These render inside a Location Template or Map Info Window, for the location being rendered. Core blocks that read `postId` (Post Excerpt, Post Featured Image, Post Terms) also work there when the location is a post.

| Block | Notes |
| --- | --- |
| `viget-maps/location-title` | Heading level (defaults to Map Results' level), link to the location |
| `viget-maps/location-address` | Address lines |
| `viget-maps/location-distance` | Distance from the search or visitor. Only shown after one |
| `viget-maps/location-link` | `type`: `phone`, `email`, `website` or `directions`, plus link text |
| `viget-maps/location-field` | Any scalar key in the location data (see `vgtgmb_location`), with text before and after |

`Card_Template::current()` returns the location being rendered (`location`, `units`, `heading`, `context`) for custom field blocks. `context` is `results` or `info-window`. Card templates are stored by hash in the `vgtgmb_card_templates` option so `/results` can render them.

## REST API

Namespace `vgtgmb/v1`. All routes are public and read-only.

| Route | Params | Returns |
| --- | --- | --- |
| `GET /markers` | `source`, `post_types`, `tax`, `lang`, `v` | `{ pins, markers }`. Each marker is `[ id, lat, lng, title, pinIndex, terms ]`. Cached a day when `v` matches the cache version |
| `GET /results` | `source`, `post_types`, `tax`, `filters`, `search`, `bounds` (`s,w,n,e`), `origin` (`lat,lng`), `ids`, `page`, `per_page`, `heading`, `features`, `units`, `template`, `lang` | `{ html, total, points, areas, page, pages, per_page, ids, status }` |
| `GET /geocode` | `query`, `country`, `source`, `post_types`, `lang` | `{ type: "place", lat, lng, bounds, label }` or `{ type: "text", label }`. Always 200 |

### Search

`/geocode` matches the map's own locations first (region code or name, postal code, "City, Region", or a city in one region) through the source's `find_place()`. Then it asks the geocoders, within the visitor budget. Anything else, including a geocoder error or a hit rate limit, returns `type: "text"` and the map filters results by text. Errors are logged, never shown to visitors.

Post types outside the map post types are ignored.

## JavaScript

Each map root (`[data-vgtgmb-map]`) dispatches bubbling events:

| Event | `detail` |
| --- | --- |
| `vgtgmb:ready` | `{ map, markers, controller }` |
| `vgtgmb:update` | `{ ids, total, bounds }` |
| `vgtgmb:select` | `{ id }` |

Customize markers and clusters before the map loads:

```js
window.vgtgmbHooks = {
	// Return an element to replace the default pin, or nothing to keep it.
	marker( item, pin, element ) {},
	// Return an element for a cluster of `count` markers.
	cluster( count, element ) {},
};
```

## CSS custom properties

Set these on `.wp-block-viget-maps-map` or any ancestor.

| Property | Default use |
| --- | --- |
| `--vgtgmb-map-height` | Map height |
| `--vgtgmb-accent` | Focus and active states |
| `--vgtgmb-pin-background`, `--vgtgmb-pin-border`, `--vgtgmb-pin-glyph` | Default pin colors |
| `--vgtgmb-cluster-background`, `--vgtgmb-cluster-color` | Cluster colors |
| `--vgtgmb-origin-color` | Search origin marker |
| `--vgtgmb-selected-background` | Selected result |
| `--vgtgmb-results-max-height` | Scrollable results height |

## FacetWP

When FacetWP is active and the Location Map block's FacetWP option is on, the results block renders a FacetWP template and FacetWP facets drive filtering. The map sends its bounds and search origin with each refresh, and results keep pins first, then areas.

## WP-CLI

```bash
wp vgtgmb status                         # Counts by status, queue and provider state
wp vgtgmb queue [--status=<status>] [--all] [--expired]
wp vgtgmb process [--batch=<n>]          # Process the queue now
wp vgtgmb place <post_id>                # Geocode one location now
wp vgtgmb reindex                        # Rebuild the spatial index
wp vgtgmb clear-cache                    # Clear geocode and marker caches, resume providers
```
