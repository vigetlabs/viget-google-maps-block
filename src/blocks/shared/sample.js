import { __, sprintf } from '@wordpress/i18n';

export const SAMPLE_CONTEXT = 'viget-maps/sample';

// Locations from the Map block's editor settings, for card previews.
export function getSample( context = {} ) {
	const samples = window.vgtgmbBlockEditor?.samples || [];

	return samples[ context[ SAMPLE_CONTEXT ] ?? 0 ] || samples[ 0 ] || {};
}

export function formatDistance( km, units ) {
	const miles = 'km' !== ( units || window.vgtgmbBlockEditor?.units );
	const value = miles ? km * 0.621371 : km;
	const text = value.toFixed( value < 10 ? 1 : 0 );

	return miles
		? /* translators: %s: distance in miles. */
			sprintf( __( '%s mi away', 'viget-google-maps-block' ), text )
		: /* translators: %s: distance in kilometers. */
			sprintf( __( '%s km away', 'viget-google-maps-block' ), text );
}
