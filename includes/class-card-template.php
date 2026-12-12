<?php
/**
 * Card_Template class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Renders location cards from block templates: the Location Template and No Results blocks inside
 * Map Results, and the Info Window block. Templates are stored by hash so the REST API can render them.
 */
class Card_Template {

	/**
	 * Option holding stored templates, hash => block markup.
	 */
	const OPTION = 'vgtgmb_card_templates';

	/**
	 * Most templates kept.
	 */
	const MAX_STORED = 50;

	/**
	 * Location card template block.
	 */
	const CARD_BLOCK = 'viget-maps/location-template';

	/**
	 * Context for cards rendered in the info window.
	 */
	const INFO_WINDOW = 'info-window';

	/**
	 * No results block.
	 */
	const EMPTY_BLOCK = 'viget-maps/map-no-results';

	/**
	 * Location being rendered, read by the location field blocks.
	 *
	 * @var array|null
	 */
	private static ?array $current = null;

	/**
	 * Whether a card or empty state is being rendered.
	 *
	 * @var bool
	 */
	private static bool $rendering = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'pre_render_block', [ $this, 'skip_template_blocks' ], 10, 2 );
	}

	/**
	 * Template blocks only render through this class, not in place.
	 *
	 * @param string|null $pre    Short-circuit output.
	 * @param array       $parsed Parsed block.
	 *
	 * @return string|null
	 */
	public function skip_template_blocks( $pre, $parsed ) {
		if ( ! self::$rendering && \in_array( $parsed['blockName'] ?? '', [ self::CARD_BLOCK, self::EMPTY_BLOCK ], true ) ) {
			return '';
		}

		return $pre;
	}

	/**
	 * The location being rendered.
	 *
	 * @return array|null { location: array, units: string, heading: string, context: string }
	 */
	public static function current(): ?array {
		return self::$current;
	}

	/**
	 * Store a block's inner blocks as a template.
	 *
	 * @param array $blocks Parsed inner blocks.
	 *
	 * @return string Template key, or '' when there's no card template.
	 */
	public static function store( array $blocks ): string {
		$card = self::find( $blocks, self::CARD_BLOCK );

		if ( ! $card || ! $card['innerBlocks'] ) {
			return '';
		}

		$markup = serialize_blocks( $blocks );
		$key    = md5( $markup );
		$stored = get_option( self::OPTION, [] );
		$stored = \is_array( $stored ) ? $stored : [];

		if ( ! isset( $stored[ $key ] ) ) {
			$stored[ $key ] = $markup;

			update_option( self::OPTION, \array_slice( $stored, -self::MAX_STORED, null, true ), false );
		}

		return $key;
	}

	/**
	 * Store an Info Window block's inner blocks as a card template.
	 *
	 * @param array $blocks Parsed inner blocks.
	 *
	 * @return string Template key, or '' to reuse the result card.
	 */
	public static function store_card( array $blocks ): string {
		if ( ! $blocks ) {
			return '';
		}

		return self::store(
			[
				[
					'blockName'    => self::CARD_BLOCK,
					'attrs'        => [ 'context' => self::INFO_WINDOW ],
					'innerBlocks'  => $blocks,
					'innerHTML'    => '',
					'innerContent' => array_fill( 0, \count( $blocks ), null ),
				],
			]
		);
	}

	/**
	 * Stored template blocks.
	 *
	 * @param string $key Template key.
	 *
	 * @return array|null Parsed blocks.
	 */
	public static function get( string $key ): ?array {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			return null;
		}

		$stored = get_option( self::OPTION, [] );

		return isset( $stored[ $key ] ) ? parse_blocks( $stored[ $key ] ) : null;
	}

	/**
	 * Template args for results.php that render cards and the empty state from a stored template.
	 *
	 * @param string $key  Template key.
	 * @param array  $args Template args (units, heading).
	 *
	 * @return array
	 */
	public static function results_args( string $key, array $args ): array {
		$blocks = '' !== $key ? self::get( $key ) : null;

		if ( ! $blocks ) {
			return [];
		}

		$card  = self::find( $blocks, self::CARD_BLOCK );
		$empty = self::find( $blocks, self::EMPTY_BLOCK );

		return [
			'render_card'  => static fn( array $location ): string => self::render_card( $card, $location, $args ),
			'render_empty' => static fn(): string => $empty ? self::render_empty( $empty ) : '',
		];
	}

	/**
	 * Render one location card.
	 *
	 * @param array $card     Parsed Location Template block.
	 * @param array $location Location data, plus distance.
	 * @param array $args     Template args (units, heading).
	 *
	 * @return string
	 */
	public static function render_card( array $card, array $location, array $args ): string {
		$post     = ( $location['post'] ?? null ) instanceof \WP_Post ? $location['post'] : null;
		$context  = $post ? [
			'postId'   => $post->ID,
			'postType' => $post->post_type,
		] : [];
		$previous = [ self::$current, self::$rendering, $GLOBALS['post'] ?? null ];

		self::$current   = [
			'location' => $location,
			'units'    => (string) ( $args['units'] ?? vgtgmb()->settings->get( 'units' ) ),
			'heading'  => (string) ( $args['heading'] ?? 'h3' ),
			'context'  => self::INFO_WINDOW === ( $card['attrs']['context'] ?? '' ) ? self::INFO_WINDOW : 'results',
		];
		self::$rendering = true;

		// Core blocks such as Post Excerpt read the global post.
		if ( $post ) {
			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored below.
			setup_postdata( $post );
		}

		$html = '';

		foreach ( $card['innerBlocks'] as $inner ) {
			$html .= ( new \WP_Block( $inner, $context ) )->render();
		}

		[ self::$current, self::$rendering, $GLOBALS['post'] ] = $previous;

		if ( $GLOBALS['post'] instanceof \WP_Post ) {
			setup_postdata( $GLOBALS['post'] );
		}

		$is_point  = Location::PRECISION_POINT === $location['precision'];
		$title_id  = self::title_id( $location );
		$has_title = str_contains( $html, 'id="' . $title_id . '"' );
		$classes   = trim( 'vgtgmb-card vgtgmb-card--' . ( self::INFO_WINDOW === ( $card['attrs']['context'] ?? '' ) ? self::INFO_WINDOW : 'results' ) . ' ' . ( $is_point ? '' : 'is-area ' ) . ( $card['attrs']['className'] ?? '' ) );
		$show      = '';

		if ( $is_point || ( Location::PRECISION_CITY === $location['precision'] && ( Map::features()['city_pins'] ?? false ) ) ) {
			$show = sprintf(
				'<button type="button" class="vgtgmb-card__show screen-reader-text" data-vgtgmb-show="%1$s">%2$s</button>',
				esc_attr( $location['id'] ),
				/* translators: %s: location name. */
				esc_html( sprintf( __( 'Show %s on the map', 'viget-google-maps-block' ), $location['title'] ) )
			);
		}

		return sprintf(
			'<article class="%1$s" data-location-id="%2$s"%3$s>%4$s%5$s</article>',
			esc_attr( $classes ),
			esc_attr( $location['id'] ),
			$has_title ? ' aria-labelledby="' . esc_attr( $title_id ) . '"' : '',
			$html,
			$show
		);
	}

	/**
	 * Render the No Results block's content.
	 *
	 * @param array $block Parsed No Results block.
	 *
	 * @return string
	 */
	public static function render_empty( array $block ): string {
		$rendering       = self::$rendering;
		self::$rendering = true;
		$html            = ( new \WP_Block( $block ) )->render();
		self::$rendering = $rendering;

		return $html;
	}

	/**
	 * Heading ID for a card's title, used for the card's accessible name.
	 *
	 * @param array $location Location data.
	 *
	 * @return string
	 */
	public static function title_id( array $location ): string {
		return 'vgtgmb-card-title-' . sanitize_html_class( (string) $location['id'] );
	}

	/**
	 * First block with a name, searched depth first.
	 *
	 * @param array  $blocks Parsed blocks.
	 * @param string $name   Block name.
	 *
	 * @return array|null
	 */
	public static function find( array $blocks, string $name ): ?array {
		foreach ( $blocks as $block ) {
			if ( ( $block['blockName'] ?? '' ) === $name ) {
				return $block;
			}

			$found = self::find( $block['innerBlocks'] ?? [], $name );

			if ( $found ) {
				return $found;
			}
		}

		return null;
	}
}
