# Viget Google Maps Block: initial build (v1.0.0)

First consumer: IAFF Local Directory (TO-06, launch target 12/11/2026).
Lineage: BoatUS `salesforce-map-section` → WRN `wrn-locations` → this plugin.

## Goals

- A generic, Viget-branded plugin. Nothing IAFF-specific ships here.
- Native blocks (no ACF dependency). Map, list and search all work with or without FacetWP.
- Geocoding and syncing happen in the background. Editors never wait on a geocoder.
- Full i18n (WPML-ready) and a11y. The list is the accessible equivalent of the map.
- Follows the PTTS/VPT standards. See "Repo standards" below.

## Decisions

| Topic | Decision |
| --- | --- |
| Slug / text domain / Composer | `viget-google-maps-block` / `viget-google-maps-block` / `viget/viget-google-maps-block` |
| Namespace / prefixes | `Viget\GoogleMapsBlock`, `VGTGMB_` constants, `vgtgmb_` hooks/options/meta, `vgtgmb()` accessor |
| Block namespace | `viget-maps/*` |
| Requirements | WP 6.6+, PHP 8.2+. No ACF, no Viget Blocks Toolkit. |
| Keys | Browser key, server (geocoding) key, Map ID. Constants `VGTGMB_BROWSER_KEY`, `VGTGMB_SERVER_KEY`, `VGTGMB_MAP_ID` (or env vars of the same name) override the settings page. Server key is never printed. No Map ID falls back to `DEMO_MAP_ID` with an admin notice. |
| Data source | `Data_Source` interface + registry (`vgtgmb_data_sources`). Default `post_type` source. The setting defaults to the built-in `vgtgmb_location` post type. Algolia/Elastic adapters are future work. |
| Built-in post type | `vgtgmb_location`, not publicly queryable, excluded from search and sitemaps by default (filterable). Can be disabled when another post type is used. |
| Location precision | `point` (address or manual lat/lng), `city`, `region` (state/province). No state = not indexed. |
| Map vs. list | Only `point` locations get a pin. `city`/`region` locations appear in the list when their bounds intersect the map viewport, sorted after all `point` results. |
| Region bounds | Simplified boundary polygons + bbox from Nominatim (OSM, ODbL, attribution shown). State/province bounds ship as a static file (Natural Earth, public domain). Avoids the Google "point-in-polygon" restriction (Maps ToS 3.2.3(c)). |
| PO boxes | Detected by pattern, treated as `city` precision (no pin). |
| Geocode caching | Google ToS allows caching lat/lng for 30 days; place IDs indefinitely. Store `place_id` + coordinates + `geocoded_at`. Rolling refresh after `vgtgmb_geocode_ttl` (default 30 days, `0` = never). Manual overrides never expire. |
| Spatial index | Custom table `{prefix}vgtgmb_index` (post_id, source, lat, lng, south, west, north, east, precision, lang). Fast bounds/proximity queries without meta joins. Rebuilt per post on change and by WP-CLI. |
| Background work | WRN queue pattern: single events, batch size, `add_option` lock, provider pauses, daily limit. `spawn_cron()` kick after imports. WP-CLI for everything. |
| FacetWP | Optional. When active: a `viget_map` facet type (bounds + proximity), map redraws on `facetwp-loaded`, point-first ordering via `facetwp_filtered_post_ids`. Without it: the plugin's own REST results endpoint. |
| Templates | PHP templates in `templates/`, overridable at `{theme}/viget-google-maps-block/…` (child → parent → plugin). Each has `@version`; outdated overrides flagged in Site Health. |
| Updates | Shared namespaced `GitHub_Plugin_Updater` + Composer (`composer require viget/viget-google-maps-block`). |

## Features (merged from WRN + Boat)

From WRN:
- Lazy map load (IntersectionObserver), `importLibrary`, Advanced Markers, Map ID styling, `restriction`, cooperative gestures.
- Vendored → npm `@googlemaps/markerclusterer`, custom cluster renderer (colors via CSS custom properties).
- Single InfoWindow cloned from the server-rendered card.
- Search ("Find nearest") through a rate-limited REST geocode endpoint, client cache + AbortController.
- "Use my location" (on click only, never stored), Haversine distance, `Intl.NumberFormat` units.
- Zoom to fit, `nearestCount`, `focusZoom`, card ↔ pin highlight, "Show on map" button, list anchor restore.
- Geocoder provider chain (Google → Nominatim), cache, pauses, stats, daily limit, debug log.
- Queue with per-post status meta, key-change handling, admin "Map pin" column.
- Places (New) autocomplete on the address field in the admin.
- International address data (commerceguys/addressing generated files).
- JS events `vgtgmb:ready|update|select` + controller on the element.

From Boat:
- Pluggable data sources (registry/interface).
- List follows the map (on by default here, toggle per block).
- Tiered cluster styling.
- Debug panel (admins only, `?vgtgmb_debug=1`).

New:
- Region-only locations (city/state bounds) in results.
- URL state (search, bounds, filters) with `history.replaceState`.
- Manual lat/lng override fields.
- Feature toggles (settings defaults + per-block attributes): clustering, search, geolocation, distance, list follows map, info windows, directions link, built-in post type, admin autocomplete, debug log.

## Blocks

Parent with InnerBlocks and a default template. Children are `ancestor`-locked and read the parent's settings through block context.

- `viget-maps/map` — wrapper. Attributes: source, query (post type, taxonomy terms), feature toggles, units, nearestCount, focusZoom, initial center/zoom. Provides context.
- `viget-maps/map-canvas` — the map. Editor shows a static placeholder (never loads Google).
- `viget-maps/map-search` — search field, "Use my location", clear. Hidden when FacetWP mode uses its own search facet.
- `viget-maps/map-filters` — taxonomy/region selects (non-FacetWP mode). In FacetWP mode, editors use FacetWP blocks instead.
- `viget-maps/map-results` — results list + status line + pagination. Renders `templates/location-card.php`.
- `viget-maps/map-results-count` — optional standalone "Showing X of Y".

All dynamic (`render.php`), `viewScriptModule`, Interactivity API not used (WRN class pattern, ported to TS-free ES modules built by wp-scripts).

## Data flow

1. Source saves/imports → change tracked → queue geocodes or bounds-lookups in the background → index row written → map cache version bumped.
2. Map markers: `GET /vgtgmb/v1/markers?source=&lang=&v=` returns compact JSON (id, lat, lng, pin index). Long cache headers keyed by cache version; CDN-safe (no nonce).
3. Results: server renders the first page in the block. Map moves/searches call `GET /vgtgmb/v1/results?bounds=&origin=&filters=&page=` which returns rendered card HTML + counts. Or FacetWP refreshes, in FacetWP mode.
4. Search geocoding: `GET /vgtgmb/v1/geocode?query=` (server key, per-IP rate limit).

## Extension points (all documented in `docs/api.md`)

- `vgtgmb_data_sources`, `vgtgmb_location` (normalized location data per item), `vgtgmb_marker` (pin url/size/anchor/className per location), `vgtgmb_map_config`, `vgtgmb_strings`, `vgtgmb_query_args`, `vgtgmb_location_fields` (field map for other post types), `vgtgmb_geocoding_address`, `vgtgmb_geocoding_providers`, `vgtgmb_geocode_ttl`, `vgtgmb_geocode_immediately`, `vgtgmb_precision`, `vgtgmb_is_po_box`, `vgtgmb_template`, `vgtgmb_settings`, `vgtgmb_can_manage`, `vgtgmb_features`.
- Actions: `vgtgmb_settings_tabs` / `vgtgmb_settings_tab_{id}` (lets other plugins add a settings tab, e.g. iMIS credentials), `vgtgmb_location_indexed`, `vgtgmb_sync_complete`.
- JS: `vgtgmb:*` DOM events, `wp.hooks` filters `vgtgmb.marker`, `vgtgmb.clusterRenderer`, `vgtgmb.infoWindow`.

## i18n / WPML

- All PHP and JS strings use the text domain. `wp_set_script_translations` for every script.
- `update-pot` scans `build/` JS too. The PTTS/VPT command excludes `src` and `build`, which would miss JS strings. A CI job fails if the POT is stale.
- `wpml-config.xml`: post type `display-as-translated`, address/coordinate meta `copy`, display fields `translate`, block attributes with user-facing text, settings strings.
- Maps API `language`/`region` from `determine_locale()`. Marker/result caches keyed by language.
- Index rows carry `lang` so WPML language filtering works in results.

## a11y

- Skip link past the map. Map region labelled. Markers are focusable buttons with accessible names.
- Cluster markers announce counts and zoom on Enter/Space.
- InfoWindow focus management (focus in on open, return on close), Escape closes.
- `role=status` live region for result counts; debounced announcements on map moves.
- `prefers-reduced-motion` disables pan/zoom animation and smooth scroll.
- Search errors use `aria-invalid` + `aria-describedby`. All controls labelled. Target sizes ≥ 24px.
- Everything on the map is reachable in the list.

## Repo standards (copy from VPT/PTTS)

Main file header and constants, singleton `Core` + `vgtgmb()` accessor, `includes/class-*.php` with `require_once`, namespaced `GitHub_Plugin_Updater` (gated to admin/cron), `.phpcs.xml`, `ci.yaml` (php, js, stale-build check, tests), `release.yaml`, `bin/sync-version.js` with the changelog check, committed `build/`, package.json `files`, `.gitattributes` export-ignore, `.wp-env.json`, PHPUnit setup from PTTS, dependabot, PR/issue templates, `AGENTS.md`, `README.md`, `readme.txt` changelog, `docs/api.md`, `uninstall.php` (options, transients, index table, cron; keeps posts/meta unless `VGTGMB_UNINSTALL_DATA` is true), GPL-2.0 LICENSE.

## IAFF side (not in this repo)

- **`iaff-imis-sync` plugin** (IAFF repo):
  - Adds an "iMIS" tab to the VGMB settings page via `vgtgmb_settings_tabs` (endpoint, token endpoint, client id/secret; constants override).
  - Paginated pull (500/page), upsert into `vgtgmb_location` keyed on Local Number, drafts records missing from iMIS, content hash to skip unchanged rows.
  - Maps Type → taxonomy, District → taxonomy, Local Number/Phone/Website → meta.
  - Daily cron + `wp iaff-imis sync`.
- **Theme** (`local-directory` branch):
  - Find a Local page template with the map blocks.
  - `viget-google-maps-block/location-card.php` override per the Figma card.
  - FacetWP facets (search, state/province, type, district if needed) + `viget_map` facet.
  - Map ID styling already in Google Cloud; cluster/pin colors via CSS custom properties (navy `#0C0C2D`).

## Phases

1. **Scaffold** (12/2) — repo standards, bootstrap, settings page + key constants, updater, CI, wp-env, PHPUnit.
2. **Data layer** (12/3) — built-in post type + meta + admin fields/overrides, data source interface + post type source, index table, precision/PO box rules.
3. **Geocoding** (12/3–4) — providers, queue, TTL refresh, region bounds (Nominatim + static states), WP-CLI.
4. **Blocks + frontend** (12/4–7) — blocks, REST endpoints, map JS, results, search/geolocation, URL state, templates/overrides.
5. **FacetWP** (12/7) — facet type, refresh sync, ordering.
6. **IAFF** (12/7–9) — iMIS sync plugin, theme templates, facets, styling.
7. **Hardening** (12/9–10) — ce-code-review on each phase PR, a11y pass, WPML pass (POT, wpml-config, second language smoke test), tests, docs, v1.0.0 release.
8. **QA/launch** (12/10–11).

## Open questions

- Does the Figma card show Phone? (Data has it on 1,084 Locals.)
- Does IAFF need District as a filter?
- Who owns the Google Cloud project long-term?
