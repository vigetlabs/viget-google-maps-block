/**
 * Optional Google Places (New) address autocomplete. Needs the Places API on the browser key.
 */
import { __ } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { ComboboxControl } from '@wordpress/components';
import { useDebounce } from '@wordpress/compose';

let placesLibrary = null;

function loadPlaces( apiKey ) {
	if ( ! placesLibrary ) {
		placesLibrary = new Promise( ( resolve, reject ) => {
			if ( window.google?.maps?.importLibrary ) {
				resolve();
				return;
			}

			window.__vgtgmbPlacesReady = resolve;

			const script = document.createElement( 'script' );
			script.src = `https://maps.googleapis.com/maps/api/js?${ new URLSearchParams(
				{
					key: apiKey,
					v: 'weekly',
					loading: 'async',
					callback: '__vgtgmbPlacesReady',
				}
			) }`;
			script.async = true;
			script.onerror = reject;
			document.head.append( script );
		} ).then( () => window.google.maps.importLibrary( 'places' ) );
	}

	return placesLibrary;
}

const component = ( place, type, short = false ) => {
	const match = place.addressComponents?.find( ( item ) =>
		item.types.includes( type )
	);
	if ( ! match ) {
		return '';
	}

	return short ? match.shortText : match.longText;
};

export default function AddressAutocomplete( { apiKey, country, onSelect } ) {
	const [ options, setOptions ] = useState( [] );
	const [ error, setError ] = useState( '' );
	const suggestions = useRef( {} );
	const token = useRef( null );
	const request = useRef( 0 );

	useEffect( () => {
		loadPlaces( apiKey ).catch( () =>
			setError(
				__(
					'Address search isn’t available.',
					'viget-google-maps-block'
				)
			)
		);
	}, [ apiKey ] );

	const search = useDebounce( async ( input ) => {
		const current = ++request.current;

		if ( ! input || input.length < 3 ) {
			setOptions( [] );
			return;
		}

		try {
			const { AutocompleteSuggestion, AutocompleteSessionToken } =
				await loadPlaces( apiKey );

			token.current = token.current || new AutocompleteSessionToken();

			const { suggestions: results } =
				await AutocompleteSuggestion.fetchAutocompleteSuggestions( {
					input,
					sessionToken: token.current,
					includedRegionCodes: country
						? [ country.toLowerCase() ]
						: undefined,
				} );

			// A newer search started while this one was in flight.
			if ( current !== request.current ) {
				return;
			}

			suggestions.current = {};
			setOptions(
				results
					.filter( ( item ) => item.placePrediction )
					.map( ( item ) => {
						const id = item.placePrediction.placeId;
						suggestions.current[ id ] = item.placePrediction;
						return {
							value: id,
							label: item.placePrediction.text.text,
						};
					} )
			);
		} catch {
			setError(
				__(
					'Address search isn’t available.',
					'viget-google-maps-block'
				)
			);
		}
	}, 300 );

	const select = async ( placeId ) => {
		const prediction = suggestions.current[ placeId ];

		if ( ! prediction ) {
			return;
		}

		const place = prediction.toPlace();

		await place.fetchFields( {
			fields: [ 'addressComponents', 'location' ],
		} );
		token.current = null;

		const street = [
			component( place, 'street_number' ),
			component( place, 'route' ),
		]
			.filter( Boolean )
			.join( ' ' );

		onSelect( {
			street,
			city:
				component( place, 'locality' ) ||
				component( place, 'postal_town' ) ||
				component( place, 'sublocality' ),
			region: component( place, 'administrative_area_level_1', true ),
			postal: component( place, 'postal_code' ),
			country: component( place, 'country', true ),
		} );
	};

	return (
		<ComboboxControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ __( 'Find an address', 'viget-google-maps-block' ) }
			help={
				error ||
				__(
					'Fills in the fields below. Powered by Google.',
					'viget-google-maps-block'
				)
			}
			options={ options }
			onFilterValueChange={ search }
			onChange={ select }
			value={ null }
		/>
	);
}
