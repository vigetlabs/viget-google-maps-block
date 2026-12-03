<?php
/**
 * Location_Data class
 *
 * @package Viget\GoogleMapsBlock
 */

namespace Viget\GoogleMapsBlock;

/**
 * State/province names for countries the plugin knows. Other countries can be added with a filter.
 */
class Location_Data {

	/**
	 * Subdivision code => name for a country.
	 *
	 * @param string $country Two-letter country code.
	 *
	 * @return array
	 */
	public static function subdivisions( string $country ): array {
		$country = strtoupper( $country );
		$data    = match ( $country ) {
			'US'    => self::us(),
			'CA'    => self::ca(),
			default => [],
		};

		/**
		 * Filters the state/province names for a country.
		 *
		 * @param array  $data    Code => name.
		 * @param string $country Two-letter country code.
		 */
		return (array) apply_filters( 'vgtgmb_subdivisions', $data, $country );
	}

	/**
	 * Countries with subdivision data.
	 *
	 * @return array Code => name.
	 */
	public static function countries(): array {
		/**
		 * Filters the countries offered in location fields.
		 *
		 * @param array $countries Code => name.
		 */
		return (array) apply_filters(
			'vgtgmb_countries',
			[
				'US' => __( 'United States', 'viget-google-maps-block' ),
				'CA' => __( 'Canada', 'viget-google-maps-block' ),
			]
		);
	}

	/**
	 * Guess a country from a subdivision code. Canadian province codes don't overlap US state codes.
	 *
	 * @param string $region Region code.
	 *
	 * @return string Two-letter country code, or empty.
	 */
	public static function country_for_region( string $region ): string {
		$region = strtoupper( trim( $region ) );

		foreach ( array_keys( self::countries() ) as $country ) {
			if ( isset( self::subdivisions( $country )[ $region ] ) ) {
				return $country;
			}
		}

		return '';
	}

	/**
	 * US states, DC and territories.
	 *
	 * @return array
	 */
	private static function us(): array {
		return [
			'AL' => __( 'Alabama', 'viget-google-maps-block' ),
			'AK' => __( 'Alaska', 'viget-google-maps-block' ),
			'AS' => __( 'American Samoa', 'viget-google-maps-block' ),
			'AZ' => __( 'Arizona', 'viget-google-maps-block' ),
			'AR' => __( 'Arkansas', 'viget-google-maps-block' ),
			'CA' => __( 'California', 'viget-google-maps-block' ),
			'CO' => __( 'Colorado', 'viget-google-maps-block' ),
			'CT' => __( 'Connecticut', 'viget-google-maps-block' ),
			'DE' => __( 'Delaware', 'viget-google-maps-block' ),
			'DC' => __( 'District of Columbia', 'viget-google-maps-block' ),
			'FL' => __( 'Florida', 'viget-google-maps-block' ),
			'GA' => __( 'Georgia', 'viget-google-maps-block' ),
			'GU' => __( 'Guam', 'viget-google-maps-block' ),
			'HI' => __( 'Hawaii', 'viget-google-maps-block' ),
			'ID' => __( 'Idaho', 'viget-google-maps-block' ),
			'IL' => __( 'Illinois', 'viget-google-maps-block' ),
			'IN' => __( 'Indiana', 'viget-google-maps-block' ),
			'IA' => __( 'Iowa', 'viget-google-maps-block' ),
			'KS' => __( 'Kansas', 'viget-google-maps-block' ),
			'KY' => __( 'Kentucky', 'viget-google-maps-block' ),
			'LA' => __( 'Louisiana', 'viget-google-maps-block' ),
			'ME' => __( 'Maine', 'viget-google-maps-block' ),
			'MD' => __( 'Maryland', 'viget-google-maps-block' ),
			'MA' => __( 'Massachusetts', 'viget-google-maps-block' ),
			'MI' => __( 'Michigan', 'viget-google-maps-block' ),
			'MN' => __( 'Minnesota', 'viget-google-maps-block' ),
			'MS' => __( 'Mississippi', 'viget-google-maps-block' ),
			'MO' => __( 'Missouri', 'viget-google-maps-block' ),
			'MT' => __( 'Montana', 'viget-google-maps-block' ),
			'NE' => __( 'Nebraska', 'viget-google-maps-block' ),
			'NV' => __( 'Nevada', 'viget-google-maps-block' ),
			'NH' => __( 'New Hampshire', 'viget-google-maps-block' ),
			'NJ' => __( 'New Jersey', 'viget-google-maps-block' ),
			'NM' => __( 'New Mexico', 'viget-google-maps-block' ),
			'NY' => __( 'New York', 'viget-google-maps-block' ),
			'NC' => __( 'North Carolina', 'viget-google-maps-block' ),
			'ND' => __( 'North Dakota', 'viget-google-maps-block' ),
			'MP' => __( 'Northern Mariana Islands', 'viget-google-maps-block' ),
			'OH' => __( 'Ohio', 'viget-google-maps-block' ),
			'OK' => __( 'Oklahoma', 'viget-google-maps-block' ),
			'OR' => __( 'Oregon', 'viget-google-maps-block' ),
			'PA' => __( 'Pennsylvania', 'viget-google-maps-block' ),
			'PR' => __( 'Puerto Rico', 'viget-google-maps-block' ),
			'RI' => __( 'Rhode Island', 'viget-google-maps-block' ),
			'SC' => __( 'South Carolina', 'viget-google-maps-block' ),
			'SD' => __( 'South Dakota', 'viget-google-maps-block' ),
			'TN' => __( 'Tennessee', 'viget-google-maps-block' ),
			'TX' => __( 'Texas', 'viget-google-maps-block' ),
			'UT' => __( 'Utah', 'viget-google-maps-block' ),
			'VT' => __( 'Vermont', 'viget-google-maps-block' ),
			'VI' => __( 'U.S. Virgin Islands', 'viget-google-maps-block' ),
			'VA' => __( 'Virginia', 'viget-google-maps-block' ),
			'WA' => __( 'Washington', 'viget-google-maps-block' ),
			'WV' => __( 'West Virginia', 'viget-google-maps-block' ),
			'WI' => __( 'Wisconsin', 'viget-google-maps-block' ),
			'WY' => __( 'Wyoming', 'viget-google-maps-block' ),
		];
	}

	/**
	 * Canadian provinces and territories.
	 *
	 * @return array
	 */
	private static function ca(): array {
		return [
			'AB' => __( 'Alberta', 'viget-google-maps-block' ),
			'BC' => __( 'British Columbia', 'viget-google-maps-block' ),
			'MB' => __( 'Manitoba', 'viget-google-maps-block' ),
			'NB' => __( 'New Brunswick', 'viget-google-maps-block' ),
			'NL' => __( 'Newfoundland and Labrador', 'viget-google-maps-block' ),
			'NT' => __( 'Northwest Territories', 'viget-google-maps-block' ),
			'NS' => __( 'Nova Scotia', 'viget-google-maps-block' ),
			'NU' => __( 'Nunavut', 'viget-google-maps-block' ),
			'ON' => __( 'Ontario', 'viget-google-maps-block' ),
			'PE' => __( 'Prince Edward Island', 'viget-google-maps-block' ),
			'QC' => __( 'Quebec', 'viget-google-maps-block' ),
			'SK' => __( 'Saskatchewan', 'viget-google-maps-block' ),
			'YT' => __( 'Yukon', 'viget-google-maps-block' ),
		];
	}
}
