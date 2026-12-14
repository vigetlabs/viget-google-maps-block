<?php
/**
 * Settings class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Stores and renders plugin settings.
 */
class Settings {

	/**
	 * Option name.
	 */
	const OPTION_NAME = 'vgtgmb_settings';

	/**
	 * Settings page slug.
	 */
	const PAGE_SLUG = 'vgtgmb-settings';

	/**
	 * Settings that a constant or environment variable can set. Setting key => constant name.
	 */
	const CONSTANTS = [
		'browser_key' => 'VGTGMB_BROWSER_KEY',
		'server_key'  => 'VGTGMB_SERVER_KEY',
		'map_id'      => 'VGTGMB_MAP_ID',
	];

	/**
	 * Cached settings for the request.
	 *
	 * @var array|null
	 */
	private ?array $settings = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_init', [ $this, 'register' ] );
		add_action( 'admin_menu', [ $this, 'add_page' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( VGTGMB_PLUGIN_FILE ), [ $this, 'action_links' ] );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults(): array {
		return [
			'browser_key'      => '',
			'server_key'       => '',
			'map_id'           => '',
			'source'           => 'post_type',
			'post_types'       => [ 'vgtgmb_location' ],
			'location_type'    => true,
			'features'         => array_merge(
				array_fill_keys( array_keys( self::feature_choices() ), true ),
				[
					'city_pins'    => false,
					'autocomplete' => false,
					'debug_log'    => false,
				]
			),
			'units'            => 'mi',
			'provider_order'   => [ 'google', 'nominatim' ],
			'daily_limit'      => 2500,
			'batch_size'       => 25,
			'geocode_ttl_days' => 30,
		];
	}

	/**
	 * Features that can be turned off site-wide. Blocks can turn them off again per map.
	 * Search, Use My Location, distance, directions and the info window are blocks.
	 *
	 * @return array
	 */
	public static function feature_choices(): array {
		return [
			'clustering'         => __( 'Cluster nearby markers', 'viget-google-maps-block' ),
			'city_pins'          => __( 'Pin locations with only a city (one shared pin at the city’s center)', 'viget-google-maps-block' ),
			'list_follows_map'   => __( 'Results follow the map', 'viget-google-maps-block' ),
			'map_follows_facets' => __( 'Map follows the FacetWP facets', 'viget-google-maps-block' ),
			'url_state'          => __( 'Keep search and map position in the URL', 'viget-google-maps-block' ),
			'autocomplete'       => __( 'Address autocomplete in the editor (needs the Places API on the browser key)', 'viget-google-maps-block' ),
			'debug_log'          => __( 'Detailed log (errors are always logged)', 'viget-google-maps-block' ),
		];
	}

	/**
	 * Store defaults without autoloading them.
	 *
	 * @return void
	 */
	public static function add_defaults(): void {
		add_option( self::OPTION_NAME, self::defaults(), '', false );
	}

	/**
	 * Get all settings merged over defaults, with constants applied.
	 *
	 * @return array
	 */
	public function get_settings(): array {
		if ( null === $this->settings ) {
			$saved    = get_option( self::OPTION_NAME, [] );
			$settings = array_merge( self::defaults(), \is_array( $saved ) ? $saved : [] );

			$settings['features'] = array_merge( self::defaults()['features'], (array) $settings['features'] );

			foreach ( self::CONSTANTS as $key => $constant ) {
				$value = self::get_constant( $constant );
				if ( null !== $value ) {
					$settings[ $key ] = $value;
				}
			}

			$this->settings = $settings;
		}

		/**
		 * Filters the plugin settings.
		 *
		 * @param array $settings Settings merged over defaults, constants applied.
		 */
		return apply_filters( 'vgtgmb_settings', $this->settings );
	}

	/**
	 * Clear the request cache so the next read picks up saved changes.
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->settings = null;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key Setting key.
	 *
	 * @return mixed
	 */
	public function get( string $key ): mixed {
		return $this->get_settings()[ $key ] ?? null;
	}

	/**
	 * Whether a feature is on site-wide.
	 *
	 * @param string $feature Feature key.
	 *
	 * @return bool
	 */
	public function feature( string $feature ): bool {
		return ! empty( $this->get( 'features' )[ $feature ] );
	}

	/**
	 * Read a constant, falling back to an environment variable of the same name.
	 *
	 * @param string $name Constant name.
	 *
	 * @return string|null
	 */
	public static function get_constant( string $name ): ?string {
		if ( \defined( $name ) ) {
			return (string) \constant( $name );
		}

		$env = getenv( $name );

		return false === $env || '' === $env ? null : $env;
	}

	/**
	 * Whether a setting is locked by a constant or environment variable.
	 *
	 * @param string $key Setting key.
	 *
	 * @return bool
	 */
	public static function is_locked( string $key ): bool {
		return isset( self::CONSTANTS[ $key ] ) && null !== self::get_constant( self::CONSTANTS[ $key ] );
	}

	/**
	 * Capability needed to manage settings.
	 *
	 * @return string
	 */
	public static function capability(): string {
		/**
		 * Filters the capability needed to manage map settings.
		 *
		 * @param string $capability Capability. Default manage_options.
		 */
		return (string) apply_filters( 'vgtgmb_can_manage', 'manage_options' );
	}

	/**
	 * Settings tabs. Other plugins can add a tab and render it on `vgtgmb_settings_tab_{id}`.
	 *
	 * @return array Tab id => label.
	 */
	public function get_tabs(): array {
		$tabs = [
			'general'   => __( 'General', 'viget-google-maps-block' ),
			'features'  => __( 'Features', 'viget-google-maps-block' ),
			'geocoding' => __( 'Geocoding', 'viget-google-maps-block' ),
		];

		/**
		 * Filters the settings page tabs.
		 *
		 * @param array $tabs Tab id => label.
		 */
		return (array) apply_filters( 'vgtgmb_settings_tabs', $tabs );
	}

	/**
	 * Register the setting with the Settings API.
	 *
	 * @return void
	 */
	public function register(): void {
		register_setting(
			self::PAGE_SLUG,
			self::OPTION_NAME,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize' ],
				'default'           => self::defaults(),
			]
		);

		add_filter( 'option_page_capability_' . self::PAGE_SLUG, [ self::class, 'capability' ] );
	}

	/**
	 * Add the settings page.
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_options_page(
			__( 'Google Maps', 'viget-google-maps-block' ),
			__( 'Google Maps', 'viget-google-maps-block' ),
			self::capability(),
			self::PAGE_SLUG,
			[ $this, 'render_page' ]
		);
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 *
	 * @return array
	 */
	public function action_links( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ),
				esc_html__( 'Settings', 'viget-google-maps-block' )
			)
		);

		return $links;
	}

	/**
	 * Sanitize submitted settings. Tabs post only their own fields, so missing keys keep their saved value.
	 *
	 * @param mixed $input Raw input.
	 *
	 * @return array
	 */
	public function sanitize( mixed $input ): array {
		$input    = \is_array( $input ) ? $input : [];
		$saved    = get_option( self::OPTION_NAME, [] );
		$output   = array_merge( self::defaults(), \is_array( $saved ) ? $saved : [] );
		$tab      = sanitize_key( $input['_tab'] ?? '' );
		$defaults = self::defaults();

		// A programmatic update_option() has no tab, so every section is sanitized over the saved values.
		$sections = $tab ? [ $tab ] : [ 'general', 'features', 'geocoding' ];
		if ( ! $tab ) {
			$input             = array_merge( $output, $input );
			$input['features'] = array_merge( $output['features'], (array) $input['features'] );
		}

		if ( \in_array( 'general', $sections, true ) ) {
			foreach ( array_keys( self::CONSTANTS ) as $key ) {
				if ( ! self::is_locked( $key ) ) {
					$output[ $key ] = sanitize_text_field( $input[ $key ] ?? '' );
				}
			}

			$output['post_types']    = array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) ( $input['post_types'] ?? [] ) ) ) ) );
			$output['location_type'] = ! empty( $input['location_type'] );
			$output['units']         = 'km' === ( $input['units'] ?? '' ) ? 'km' : 'mi';
			$output['source']        = sanitize_key( $input['source'] ?? $defaults['source'] );
		}

		if ( \in_array( 'features', $sections, true ) ) {
			foreach ( array_keys( self::feature_choices() ) as $feature ) {
				if ( isset( $input['features'][ $feature ] ) ) {
					$output['features'][ $feature ] = ! empty( $input['features'][ $feature ] );
				}
			}
		}

		// Drops features that became blocks in 1.1.
		$output['features'] = array_intersect_key( (array) $output['features'], self::feature_choices() );

		if ( \in_array( 'geocoding', $sections, true ) ) {
			$output['daily_limit']      = max( 0, absint( $input['daily_limit'] ?? $defaults['daily_limit'] ) );
			$output['batch_size']       = min( 100, max( 1, absint( $input['batch_size'] ?? $defaults['batch_size'] ) ) );
			$output['geocode_ttl_days'] = max( 0, absint( $input['geocode_ttl_days'] ?? $defaults['geocode_ttl_days'] ) );

			$order = array_values( array_intersect( (array) ( $input['provider_order'] ?? [] ), $defaults['provider_order'] ) );

			$output['provider_order'] = $order ? $order : $defaults['provider_order'];
		}

		$this->settings = null;

		return $output;
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		$tabs     = $this->get_tabs();
		$settings = $this->get_settings();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab switch.
		$tab = sanitize_key( $_GET['tab'] ?? 'general' );
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'general';

		require VGTGMB_PLUGIN_PATH . 'views/admin/settings.php';
	}
}
