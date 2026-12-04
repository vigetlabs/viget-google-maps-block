<?php
/**
 * Core class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Core class
 */
class Core {

	/**
	 * Instance of this class.
	 *
	 * @var Core|null
	 */
	private static ?Core $instance = null;

	/**
	 * Settings instance.
	 *
	 * @var Settings|null
	 */
	public ?Settings $settings = null;

	/**
	 * Post type instance.
	 *
	 * @var Post_Type|null
	 */
	public ?Post_Type $post_type = null;

	/**
	 * Location instance.
	 *
	 * @var Location|null
	 */
	public ?Location $location = null;

	/**
	 * Index instance.
	 *
	 * @var Index|null
	 */
	public ?Index $index = null;

	/**
	 * Geocoder instance.
	 *
	 * @var Geocoder|null
	 */
	public ?Geocoder $geocoder = null;

	/**
	 * Queue instance.
	 *
	 * @var Queue|null
	 */
	public ?Queue $queue = null;

	/**
	 * Sources instance.
	 *
	 * @var Sources|null
	 */
	public ?Sources $sources = null;

	/**
	 * Templates instance.
	 *
	 * @var Templates|null
	 */
	public ?Templates $templates = null;

	/**
	 * Block card templates.
	 *
	 * @var Card_Template|null
	 */
	public ?Card_Template $card_template = null;

	/**
	 * REST instance.
	 *
	 * @var REST|null
	 */
	public ?REST $rest = null;

	/**
	 * Blocks instance.
	 *
	 * @var Blocks|null
	 */
	public ?Blocks $blocks = null;

	/**
	 * FacetWP instance.
	 *
	 * @var FacetWP|null
	 */
	public ?FacetWP $facetwp = null;

	/**
	 * Admin instance.
	 *
	 * @var Admin|null
	 */
	public ?Admin $admin = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Core
	 */
	public static function get_instance(): Core {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->init();
	}

	/**
	 * Load classes and register hooks.
	 *
	 * @return void
	 */
	private function init(): void {
		foreach ( [ 'settings', 'location-data', 'post-type', 'location', 'geometry', 'index', 'log', 'geocoder', 'queue', 'sources', 'templates', 'card-template', 'url-state', 'map', 'rest', 'blocks', 'facetwp', 'admin', 'github-plugin-updater' ] as $file ) {
			require_once VGTGMB_PLUGIN_PATH . 'includes/class-' . $file . '.php';
		}

		require_once VGTGMB_PLUGIN_PATH . 'includes/providers/interface-provider.php';
		require_once VGTGMB_PLUGIN_PATH . 'includes/providers/class-google.php';
		require_once VGTGMB_PLUGIN_PATH . 'includes/providers/class-nominatim.php';

		$this->settings      = new Settings();
		$this->post_type     = new Post_Type();
		$this->location      = new Location();
		$this->index         = new Index();
		$this->geocoder      = new Geocoder();
		$this->queue         = new Queue();
		$this->sources       = new Sources();
		$this->templates     = new Templates();
		$this->card_template = new Card_Template();
		$this->rest          = new REST();
		$this->blocks        = new Blocks();
		$this->facetwp       = new FacetWP();
		$this->admin         = new Admin();

		add_action( 'init', [ $this, 'load_textdomain' ] );
		add_action( 'update_option_' . Settings::OPTION_NAME, [ $this, 'on_settings_change' ], 10, 2 );

		if ( \defined( 'WP_CLI' ) && WP_CLI ) {
			require_once VGTGMB_PLUGIN_PATH . 'includes/class-cli.php';
			\WP_CLI::add_command( 'vgtgmb', CLI::class );
		}

		if ( is_admin() || wp_doing_cron() ) {
			new GitHub_Plugin_Updater( VGTGMB_PLUGIN_FILE, 'vigetlabs', 'viget-google-maps-block' );
		}
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'viget-google-maps-block', false, dirname( plugin_basename( VGTGMB_PLUGIN_FILE ) ) . '/languages' );
	}

	/**
	 * When the map post types change, drop old index rows and place new locations.
	 *
	 * @param mixed $old_value Old settings.
	 * @param mixed $value     New settings.
	 *
	 * @return void
	 */
	public function on_settings_change( $old_value, $value ): void {
		$this->settings->flush();

		$old = (array) ( $old_value['post_types'] ?? [] );
		$new = (array) ( $value['post_types'] ?? [] );

		$old_location_type = $old_value['location_type'] ?? true;
		$new_location_type = $value['location_type'] ?? true;

		if ( $old !== $new || $old_location_type !== $new_location_type ) {
			$this->index->prune();
			$this->queue->queue( [ 'unplaced' ] );

			// Re-enabled types already have placements, so rebuild their rows from saved meta.
			$added = array_diff( $new, $old );

			if ( $new_location_type && ! $old_location_type ) {
				$added[] = Post_Type::POST_TYPE;
			}

			$added = array_intersect( $added, Location::post_types() );

			if ( $added ) {
				$ids = get_posts(
					[
						'post_type'        => array_values( $added ),
						'post_status'      => 'any',
						'posts_per_page'   => -1,
						'fields'           => 'ids',
						'suppress_filters' => true,
						'no_found_rows'    => true,
					]
				);

				foreach ( $ids as $post_id ) {
					$this->index->sync( (int) $post_id );
				}
			}
		}

		if ( ( $old_value['features'] ?? [] ) !== ( $value['features'] ?? [] ) ) {
			$this->index->bump();
		}
	}

	/**
	 * Activation hook.
	 *
	 * @return void
	 */
	public static function activate(): void {
		Settings::add_defaults();
		Index::install();
	}

	/**
	 * Deactivation hook.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( Queue::CRON_HOOK );
		wp_clear_scheduled_hook( Queue::REFRESH_HOOK );
	}
}
