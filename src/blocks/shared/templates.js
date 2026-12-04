export const RESULT_FIELDS = [
	[ 'viget-maps/location-title' ],
	[ 'viget-maps/location-distance' ],
	[ 'viget-maps/location-address' ],
	[ 'viget-maps/location-link', { type: 'phone' } ],
	[ 'viget-maps/location-link', { type: 'website' } ],
	[ 'viget-maps/location-link', { type: 'directions' } ],
];

export const RESULT_TEMPLATE = [
	[ 'viget-maps/location-result', {}, RESULT_FIELDS ],
];
