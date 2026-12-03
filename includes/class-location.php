<?php
/**
 * Location class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * Location fields, normalized location data and geocode state for map post types.
 */
class Location {

	/**
	 * Precision: a pin on the map.
	 */
	const PRECISION_POINT = 'point';

	/**
	 * Precision: city bounds, no pin.
	 */
	const PRECISION_CITY = 'city';

	/**
	 * Precision: state/province bounds, no pin.
	 */
	const PRECISION_REGION = 'region';

	/**
	 * Precision: not enough to place anywhere.
	 */
	const PRECISION_NONE = 'none';

	/**
	 * Geocode detail meta key.
	 */
	const GEO_KEY = '_vgtgmb_geo';

	/**
	 * Queue status meta key.
	 */
	const STATUS_KEY = '_vgtgmb_status';

	/**
	 * Expiry timestamp meta key for cached Google coordinates.
	 */
	const EXPIRES_KEY = '_vgtgmb_expires';

	/**
	 * Flat latitude meta key (for sorting and FacetWP proximity).
	 */
	const LAT_KEY = '_vgtgmb_lat';

	/**
	 * Flat longitude meta key.
	 */
	const LNG_KEY = '_vgtgmb_lng';

	/**
	 * Logical fields => default meta keys.
	 */
	const FIELDS = [
		'street'  => '_vgtgmb_street',
		'line2'   => '_vgtgmb_line2',
		'city'    => '_vgtgmb_city',
		'region'  => '_vgtgmb_region',
		'postal'  => '_vgtgmb_postal',
		'country' => '_vgtgmb_country',
		'phone'   => '_vgtgmb_phone',
		'email'   => '_vgtgmb_email',
		'website' => '_vgtgmb_website',
		'lat'     => '_vgtgmb_lat_override',
		'lng'     => '_vgtgmb_lng_override',
	];

	/**
	 * Fields that change where a location is.
	 */
	const ADDRESS_FIELDS = [ 'street', 'city', 'region', 'postal', 'country', 'lat', 'lng' ];

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register_meta' ], 20 );
	}

	/**
	 * Post types that hold locations.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		$post_types = (array) vgtgmb()->settings->get( 'post_types' );

		if ( ! Post_Type::enabled() ) {
			$post_types = array_diff( $post_types, [ Post_Type::POST_TYPE ] );
		}

		/**
		 * Filters the post types that hold locations.
		 *
		 * @param string[] $post_types Post type names.
		 */
		return array_values( array_unique( (array) apply_filters( 'vgtgmb_post_types', $post_types ) ) );
	}

	/**
	 * Whether a post type holds locations.
	 *
	 * @param string $post_type Post type.
	 *
	 * @return bool
	 */
	public static function is_location_type( string $post_type ): bool {
		return \in_array( $post_type, self::post_types(), true );
	}

	/**
	 * Meta keys for a post type's location fields.
	 *
	 * @param string $post_type Post type.
	 *
	 * @return array Field => meta key.
	 */
	public static function fields( string $post_type ): array {
		/**
		 * Filters which meta keys hold each location field, so existing post types can be mapped.
		 *
		 * @param array  $fields    Field => meta key.
		 * @param string $post_type Post type.
		 */
		$fields = (array) apply_filters( 'vgtgmb_location_fields', self::FIELDS, $post_type );

		return array_merge( self::FIELDS, array_intersect_key( $fields, self::FIELDS ) );
	}

	/**
	 * Register location meta for the REST API and the editor sidebar.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		foreach ( self::post_types() as $post_type ) {
			foreach ( self::fields( $post_type ) as $field => $meta_key ) {
				register_post_meta(
					$post_type,
					$meta_key,
					[
						'type'              => 'string',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => static fn( $value ) => self::sanitize_field( $field, $value ),
						'auth_callback'     => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id ),
					]
				);
			}

			register_post_meta(
				$post_type,
				self::GEO_KEY,
				[
					'type'          => 'object',
					'single'        => true,
					'show_in_rest'  => [
						'schema' => [
							'type'                 => 'object',
							'additionalProperties' => true,
						],
					],
					'auth_callback' => '__return_false',
				]
			);
		}
	}

	/**
	 * Sanitize a location field.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Raw value.
	 *
	 * @return string
	 */
	public static function sanitize_field( string $field, mixed $value ): string {
		$value = trim( (string) $value );

		return match ( $field ) {
			'lat'     => is_numeric( $value ) && abs( (float) $value ) <= 90 ? (string) (float) $value : '',
			'lng'     => is_numeric( $value ) && abs( (float) $value ) <= 180 ? (string) (float) $value : '',
			'email'   => sanitize_email( $value ),
			'website' => esc_url_raw( self::normalize_url( $value ) ),
			'country' => strtoupper( substr( sanitize_text_field( $value ), 0, 2 ) ),
			default   => sanitize_text_field( $value ),
		};
	}

	/**
	 * Add a scheme to bare website values like "www.example.org".
	 *
	 * @param string $url URL.
	 *
	 * @return string
	 */
	public static function normalize_url( string $url ): string {
		if ( '' === $url || preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ) {
			return $url;
		}

		return 'https://' . ltrim( $url, '/' );
	}

	/**
	 * Raw location fields for a post.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return array Field => value.
	 */
	public static function get_fields( int $post_id ): array {
		$post_type = (string) get_post_type( $post_id );
		$values    = [];

		foreach ( self::fields( $post_type ) as $field => $meta_key ) {
			$values[ $field ] = trim( (string) get_post_meta( $post_id, $meta_key, true ) );
		}

		$values['country'] = strtoupper( $values['country'] );

		if ( '' === $values['country'] ) {
			/**
			 * Filters the country used when a location has none.
			 *
			 * @param string $country Two-letter country code. Default inferred from a US state or Canadian province code.
			 * @param int    $post_id Post ID.
			 */
			$values['country'] = strtoupper( (string) apply_filters( 'vgtgmb_default_country', Location_Data::country_for_region( $values['region'] ?? '' ), $post_id ) );
		}

		return $values;
	}

	/**
	 * Geocode details for a post.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return array
	 */
	public static function get_geo( int $post_id ): array {
		$geo = get_post_meta( $post_id, self::GEO_KEY, true );

		return \is_array( $geo ) ? $geo : [];
	}

	/**
	 * Whether manual coordinates are set.
	 *
	 * @param array $fields Location fields.
	 *
	 * @return bool
	 */
	public static function has_manual_coordinates( array $fields ): bool {
		return '' !== ( $fields['lat'] ?? '' ) && '' !== ( $fields['lng'] ?? '' );
	}

	/**
	 * Whether a street address is a PO box.
	 *
	 * @param string $street Street address.
	 *
	 * @return bool
	 */
	public static function is_po_box( string $street ): bool {
		$is_po_box = (bool) preg_match( '/\b(p\.?\s*o\.?\s*box|post\s+office\s+box|box\s+\d+|c\.?p\.?\s+\d+|case\s+postale|postal\s+box|drawer\s+\d+|pmb\s+\d+)/i', $street );

		/**
		 * Filters whether a street address is treated as a PO box (no pin, city bounds only).
		 *
		 * @param bool   $is_po_box Whether it's a PO box.
		 * @param string $street    Street address.
		 */
		return (bool) apply_filters( 'vgtgmb_is_po_box', $is_po_box, $street );
	}

	/**
	 * The most precise placement the fields allow, before geocoding.
	 *
	 * @param array $fields  Location fields.
	 * @param int   $post_id Post ID.
	 *
	 * @return string One of the PRECISION_* constants.
	 */
	public static function get_target_precision( array $fields, int $post_id = 0 ): string {
		if ( self::has_manual_coordinates( $fields ) ) {
			$precision = self::PRECISION_POINT;
		} elseif ( '' === $fields['region'] ) {
			/**
			 * Filters whether locations need a state/province to be placed. When false, a city
			 * and country are enough.
			 *
			 * @param bool $requires_region Default true.
			 */
			$requires_region = (bool) apply_filters( 'vgtgmb_requires_region', true );
			$precision       = ! $requires_region && '' !== $fields['city'] && '' !== $fields['country'] ? self::PRECISION_CITY : self::PRECISION_NONE;
		} elseif ( '' !== $fields['street'] && ! self::is_po_box( $fields['street'] ) ) {
			$precision = self::PRECISION_POINT;
		} elseif ( '' !== $fields['city'] ) {
			$precision = self::PRECISION_CITY;
		} else {
			$precision = self::PRECISION_REGION;
		}

		/**
		 * Filters the precision a location is placed at.
		 *
		 * @param string $precision point, city, region or none.
		 * @param array  $fields    Location fields.
		 * @param int    $post_id   Post ID.
		 */
		return (string) apply_filters( 'vgtgmb_precision', $precision, $fields, $post_id );
	}

	/**
	 * Hash of the fields that place a location. A change means it needs placing again.
	 *
	 * @param array $fields Location fields.
	 *
	 * @return string
	 */
	public static function hash( array $fields ): string {
		$parts = array_map( static fn( $field ) => strtolower( (string) ( $fields[ $field ] ?? '' ) ), self::ADDRESS_FIELDS );

		return md5( implode( '|', $parts ) );
	}

	/**
	 * Address lines for display.
	 *
	 * @param array $fields Location fields.
	 *
	 * @return string[]
	 */
	public static function address_lines( array $fields ): array {
		$locality = trim(
			implode(
				' ',
				array_filter(
					[
						trim( $fields['city'] . ( '' !== $fields['city'] && '' !== $fields['region'] ? ',' : '' ) ),
						$fields['region'],
						$fields['postal'],
					]
				)
			)
		);

		$lines = array_values( array_filter( [ $fields['street'], $fields['line2'], $locality ] ) );

		/**
		 * Filters the address lines shown for a location.
		 *
		 * @param string[] $lines  Address lines.
		 * @param array    $fields Location fields.
		 */
		return (array) apply_filters( 'vgtgmb_address_lines', $lines, $fields );
	}

	/**
	 * Address string sent to geocoders.
	 *
	 * @param array  $fields    Location fields.
	 * @param string $precision Target precision.
	 *
	 * @return string
	 */
	public static function geocoding_address( array $fields, string $precision ): string {
		$parts = match ( $precision ) {
			self::PRECISION_POINT => [ $fields['street'], $fields['city'], trim( $fields['region'] . ' ' . $fields['postal'] ), $fields['country'] ],
			self::PRECISION_CITY  => [ $fields['city'], $fields['region'], $fields['country'] ],
			default               => [ $fields['region'], $fields['country'] ],
		};

		$address = implode( ', ', array_filter( array_map( 'trim', $parts ) ) );

		/**
		 * Filters the address sent to geocoders.
		 *
		 * @param string $address   Address.
		 * @param array  $fields    Location fields.
		 * @param string $precision Target precision.
		 */
		return (string) apply_filters( 'vgtgmb_geocoding_address', $address, $fields, $precision );
	}

	/**
	 * Normalized location data for templates and the map.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return array
	 */
	public static function get( int $post_id ): array {
		$fields = self::get_fields( $post_id );
		$geo    = self::get_geo( $post_id );
		$point  = self::PRECISION_POINT === ( $geo['precision'] ?? '' ) && isset( $geo['lat'], $geo['lng'] );

		$location = [
			'id'         => $post_id,
			'title'      => get_the_title( $post_id ),
			'fields'     => $fields,
			'address'    => self::address_lines( $fields ),
			'phone'      => $fields['phone'],
			'email'      => $fields['email'],
			'website'    => $fields['website'],
			'precision'  => $geo['precision'] ?? self::PRECISION_NONE,
			'lat'        => $point ? (float) $geo['lat'] : null,
			'lng'        => $point ? (float) $geo['lng'] : null,
			'place_id'   => $geo['place_id'] ?? '',
			'directions' => self::directions_url( $fields, $geo ),
		];

		/**
		 * Filters a location's normalized data, used by templates and the map.
		 *
		 * @param array $location Location data.
		 * @param int   $post_id  Post ID.
		 */
		return (array) apply_filters( 'vgtgmb_location', $location, $post_id );
	}

	/**
	 * Google Maps directions URL.
	 *
	 * @param array $fields Location fields.
	 * @param array $geo    Geocode details.
	 *
	 * @return string
	 */
	public static function directions_url( array $fields, array $geo ): string {
		$args = [ 'api' => '1' ];

		if ( self::PRECISION_POINT === ( $geo['precision'] ?? '' ) && isset( $geo['lat'], $geo['lng'] ) ) {
			$args['destination'] = $geo['lat'] . ',' . $geo['lng'];

			if ( ! empty( $geo['place_id'] ) ) {
				$args['destination_place_id'] = $geo['place_id'];
			}
		} else {
			$address = implode( ', ', self::address_lines( $fields ) );

			if ( '' === $address ) {
				return '';
			}

			$args['destination'] = $address;
		}

		return add_query_arg( array_map( 'rawurlencode', $args ), 'https://www.google.com/maps/dir/' );
	}
}
