# Developer API

## Constants

| Constant | Overrides |
| --- | --- |
| `VGTGMB_BROWSER_KEY` | Browser API key (Maps JavaScript API) |
| `VGTGMB_SERVER_KEY` | Server API key (Geocoding API) |
| `VGTGMB_MAP_ID` | Map ID |
| `VGTGMB_UNINSTALL_DATA` | When true, uninstall also deletes Location posts and location meta |

Environment variables with the same names work too. Constants win.

## Filters

### `vgtgmb_settings`

Settings merged over defaults, with constants applied.

### `vgtgmb_can_manage`

Capability needed for the settings page. Default `manage_options`.

### `vgtgmb_settings_tabs`

Tabs on the settings page (`id => label`). Render a custom tab on `vgtgmb_settings_tab_{id}`.

```php
add_filter( 'vgtgmb_settings_tabs', fn( $tabs ) => $tabs + [ 'imis' => __( 'iMIS', 'my-plugin' ) ] );
add_action( 'vgtgmb_settings_tab_imis', 'my_plugin_render_imis_tab' );
```

## Actions

### `vgtgmb_settings_tab_{id}`

Renders a custom settings tab. Receives the plugin settings. The tab owns its own form and option.
