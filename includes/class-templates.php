<?php
/**
 * Templates class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Finds and renders templates. Themes override them at {theme}/viget-google-maps-block/{name}.php.
 */
class Templates {

	/**
	 * Theme folder for overrides.
	 */
	const THEME_DIR = 'viget-google-maps-block';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'site_status_tests', [ $this, 'add_site_health_test' ] );
	}

	/**
	 * Template names that can be overridden.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		$files = glob( VGTGMB_PLUGIN_PATH . 'templates/*.php' );

		return array_map( static fn( $file ) => basename( $file, '.php' ), $files ? $files : [] );
	}

	/**
	 * Path of a template, child theme first, then parent theme, then the plugin.
	 *
	 * @param string $name Template name without .php.
	 *
	 * @return string
	 */
	public function locate( string $name ): string {
		$name = sanitize_file_name( $name );
		$path = locate_template( [ self::THEME_DIR . '/' . $name . '.php' ] );

		if ( ! $path ) {
			$path = VGTGMB_PLUGIN_PATH . 'templates/' . $name . '.php';
		}

		/**
		 * Filters the path of a template.
		 *
		 * @param string $path Template path.
		 * @param string $name Template name.
		 */
		return (string) apply_filters( 'vgtgmb_template', $path, $name );
	}

	/**
	 * Output a template.
	 *
	 * @param string $name Template name.
	 * @param array  $args Variables for the template, available as $args.
	 *
	 * @return void
	 */
	public function render( string $name, array $args = [] ): void {
		$path = $this->locate( $name );

		if ( ! is_readable( $path ) ) {
			return;
		}

		/**
		 * Filters the variables passed to a template.
		 *
		 * @param array  $args Template variables.
		 * @param string $name Template name.
		 */
		$args = (array) apply_filters( 'vgtgmb_template_args', $args, $name );

		( static function () use ( $path, $args ) {
			include $path;
		} )();
	}

	/**
	 * Return a template's markup.
	 *
	 * @param string $name Template name.
	 * @param array  $args Template variables.
	 *
	 * @return string
	 */
	public function get_html( string $name, array $args = [] ): string {
		ob_start();
		$this->render( $name, $args );

		return (string) ob_get_clean();
	}

	/**
	 * The @version in a template file's header.
	 *
	 * @param string $path File path.
	 *
	 * @return string
	 */
	public static function get_version( string $path ): string {
		// get_file_data() only matches "Version:" headers.
		$header = is_readable( $path ) ? (string) file_get_contents( $path, false, null, 0, 8192 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.

		return preg_match( '/@version\s+([0-9][0-9a-z.\-]*)/i', $header, $match ) ? $match[1] : '';
	}

	/**
	 * Theme overrides older than the plugin's template.
	 *
	 * @return array[] Each: name, path, theme_version, plugin_version.
	 */
	public function get_outdated(): array {
		$outdated = [];

		foreach ( self::names() as $name ) {
			$override = locate_template( [ self::THEME_DIR . '/' . $name . '.php' ] );

			if ( ! $override ) {
				continue;
			}

			$plugin_version = self::get_version( VGTGMB_PLUGIN_PATH . 'templates/' . $name . '.php' );
			$theme_version  = self::get_version( $override );

			if ( version_compare( $theme_version ? $theme_version : '0', $plugin_version, '<' ) ) {
				$outdated[] = [
					'name'           => $name,
					'path'           => $override,
					'theme_version'  => $theme_version,
					'plugin_version' => $plugin_version,
				];
			}
		}

		return $outdated;
	}

	/**
	 * Add Site Health tests.
	 *
	 * @param array $tests Tests.
	 *
	 * @return array
	 */
	public function add_site_health_test( $tests ) {
		$tests['direct']['vgtgmb_templates'] = [
			'label' => __( 'Google Maps template overrides', 'viget-google-maps-block' ),
			'test'  => [ $this, 'site_health_test' ],
		];

		return $tests;
	}

	/**
	 * Site Health test for outdated overrides.
	 *
	 * @return array
	 */
	public function site_health_test(): array {
		$outdated = $this->get_outdated();
		$result   = [
			'label'       => __( 'Google Maps template overrides are up to date', 'viget-google-maps-block' ),
			'status'      => 'good',
			'badge'       => [
				'label' => __( 'Google Maps', 'viget-google-maps-block' ),
				'color' => 'blue',
			],
			'description' => '<p>' . esc_html__( 'Theme copies of the map templates match the plugin’s versions.', 'viget-google-maps-block' ) . '</p>',
			'test'        => 'vgtgmb_templates',
		];

		if ( $outdated ) {
			$items = array_map(
				static fn( $item ) => sprintf(
					/* translators: 1: template file, 2: theme template version, 3: plugin template version. */
					esc_html__( '%1$s is version %2$s; the plugin’s is %3$s.', 'viget-google-maps-block' ),
					'<code>' . esc_html( str_replace( ABSPATH, '', $item['path'] ) ) . '</code>',
					esc_html( $item['theme_version'] ? $item['theme_version'] : '?' ),
					esc_html( $item['plugin_version'] )
				),
				$outdated
			);

			$result['status']      = 'recommended';
			$result['label']       = __( 'Some Google Maps template overrides are out of date', 'viget-google-maps-block' );
			$result['description'] = '<p>' . esc_html__( 'Compare these theme templates with the plugin’s copies and update them.', 'viget-google-maps-block' ) . '</p><ul><li>' . implode( '</li><li>', $items ) . '</li></ul>';
		}

		return $result;
	}
}
