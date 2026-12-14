/**
 * Map block frontend. One controller per Map block: loads Google Maps when the map scrolls
 * into view, keeps markers, search, filters and the results list in step, and exposes
 * DOM events (vgtgmb:ready, vgtgmb:update, vgtgmb:select) for themes.
 */
import { MarkerClusterer } from '@googlemaps/markerclusterer';

const EARTH_RADIUS_KM = 6371.0088;
const PRECISION = 10000;
// Wait after the map settles before refreshing, so resizes and drags send one request.
const IDLE_DELAY = 400;
// Map left showing around an open info window, in pixels.
const INFO_WINDOW_MARGIN = { top: 48, side: 16 };

let googleLoader = null;

const authFailureMaps = new Set();

/**
 * Show the unavailable message on every map when Google rejects the key.
 *
 * @param {LocationMap} map Map controller.
 */
function watchAuthFailure( map ) {
	if ( ! authFailureMaps.size ) {
		const previous = window.gm_authFailure;

		window.gm_authFailure = () => {
			authFailureMaps.forEach( ( item ) => item.showUnavailable() );
			previous?.();
		};
	}

	authFailureMaps.add( map );
}

/**
 * Load the Maps JavaScript API once per page.
 *
 * @param {Object} config Map config.
 * @return {Promise<void>} Resolves when google.maps.importLibrary is ready.
 */
function loadGoogleMaps( config ) {
	if ( window.google?.maps?.importLibrary ) {
		return Promise.resolve();
	}

	if ( ! googleLoader ) {
		googleLoader = new Promise( ( resolve, reject ) => {
			const callback = '__vgtgmbMapsReady';
			const params = new URLSearchParams( {
				key: config.apiKey,
				v: 'weekly',
				loading: 'async',
				callback,
				language: config.language,
			} );

			if ( config.region ) {
				params.set( 'region', config.region );
			}

			window[ callback ] = () => resolve();

			const script = document.createElement( 'script' );
			script.src = `https://maps.googleapis.com/maps/api/js?${ params }`;
			script.async = true;
			script.onerror = () =>
				reject( new Error( 'Google Maps failed to load' ) );
			document.head.append( script );
		} );
	}

	return googleLoader;
}

/**
 * Great-circle distance in kilometers.
 *
 * @param {number[]} a [lat, lng].
 * @param {number[]} b [lat, lng].
 * @return {number} Kilometers.
 */
function distanceKm( a, b ) {
	const toRad = ( deg ) => ( deg * Math.PI ) / 180;
	const dLat = toRad( b[ 0 ] - a[ 0 ] );
	const dLng = toRad( b[ 1 ] - a[ 1 ] );
	const h =
		Math.sin( dLat / 2 ) ** 2 +
		Math.cos( toRad( a[ 0 ] ) ) *
			Math.cos( toRad( b[ 0 ] ) ) *
			Math.sin( dLng / 2 ) ** 2;

	return 2 * EARTH_RADIUS_KM * Math.asin( Math.min( 1, Math.sqrt( h ) ) );
}

const round = ( value ) => Math.round( value * PRECISION ) / PRECISION;

const prefersReducedMotion = () =>
	window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

const format = ( text, ...values ) => {
	let i = 0;
	return text.replace( /%(\d+\$)?s/g, ( match, position ) =>
		String(
			position ? values[ parseInt( position, 10 ) - 1 ] : values[ i++ ]
		)
	);
};

class LocationMap {
	/**
	 * @param {HTMLElement} root Map block element.
	 */
	constructor( root ) {
		this.root = root;
		this.config = JSON.parse( root.dataset.vgtgmbMap || '{}' );
		this.strings = this.config.strings || {};
		this.features = this.config.features || {};
		this.hooks = window.vgtgmbHooks || {};

		this.canvas = root.querySelector( '[data-vgtgmb-canvas]' );
		this.message = root.querySelector( '[data-vgtgmb-message]' );
		this.searchForm = root.querySelector( '[data-vgtgmb-search]' );
		this.filtersForm = root.querySelector( '[data-vgtgmb-filters]' );
		this.resultsWrapper = root.querySelector( '.vgtgmb-results' );
		this.locateButtons = root.querySelectorAll( '[data-vgtgmb-locate]' );
		this.infoWindowConfig = root.querySelector(
			'[data-vgtgmb-info-window]'
		);
		this.status = root.querySelector( '[data-vgtgmb-status]' );
		this.counts = root.querySelectorAll( '[data-vgtgmb-count]' );

		this.state = {
			bounds: null,
			origin: null,
			originLabel: '',
			text: '',
			filters: {},
			page: 1,
		};

		this.map = null;
		this.markers = new Map();
		this.markerData = [];
		this.pins = [];
		this.visibleIds = null;
		this.facetIds = null;
		this.clusterer = null;
		this.infoWindow = null;
		this.originMarker = null;
		this.selectedId = null;
		this.ignoreNextIdle = true;
		this.resultsRequest = null;
		this.searchController = null;
		this.originToken = 0;
		this.searchCache = new Map();
		this.cardCache = new Map();
		this.statusTimer = null;

		root.vgtgmbMap = this;

		this.readUrlState();
		this.bindSearch();
		this.bindLocate();
		this.bindFilters();
		this.bindResults();
		this.bindFacetWP();
		this.setupMap();
	}

	get results() {
		if ( this.config.facetwp ) {
			return this.root.querySelector( '.facetwp-template' );
		}

		return this.root.querySelector( '[data-vgtgmb-results]' );
	}

	/* ---------------------------------------------------------------- URL state */

	readUrlState() {
		if ( ! this.features.url_state ) {
			return;
		}

		const params = new URLSearchParams( window.location.search );
		const bounds = ( params.get( 'map_bounds' ) || '' )
			.split( ',' )
			.map( Number );
		const origin = ( params.get( 'map_near' ) || '' )
			.split( ',' )
			.map( Number );

		if ( bounds.length === 4 && bounds.every( Number.isFinite ) ) {
			this.state.bounds = bounds;
		}

		const label = params.get( 'map_search' ) || '';

		if ( origin.length === 2 && origin.every( Number.isFinite ) ) {
			this.state.origin = origin;
			this.state.originLabel = label;
		} else {
			this.state.text = label;
		}

		const input = this.searchForm?.querySelector( 'input' );

		if ( input && label ) {
			input.value = label;
			this.toggleClear( true );
		}
	}

	writeUrlState() {
		if ( ! this.features.url_state ) {
			return;
		}

		const url = new URL( window.location.href );
		const set = ( key, value ) =>
			value
				? url.searchParams.set( key, value )
				: url.searchParams.delete( key );

		set( 'map_bounds', this.state.bounds?.map( round ).join( ',' ) );
		set( 'map_near', this.state.origin?.map( round ).join( ',' ) );
		set(
			'map_search',
			this.state.origin ? this.state.originLabel : this.state.text
		);

		window.history.replaceState( window.history.state, '', url );
	}

	/* ---------------------------------------------------------------- Map setup */

	setupMap() {
		if ( ! this.canvas ) {
			return;
		}

		if ( ! this.config.apiKey ) {
			this.showUnavailable();
			return;
		}

		watchAuthFailure( this );

		if ( ! ( 'IntersectionObserver' in window ) ) {
			this.initMap();
			return;
		}

		// Map loads are billed, so wait until the map is nearly on screen.
		const observer = new window.IntersectionObserver(
			( entries ) => {
				if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
					observer.disconnect();
					this.initMap();
				}
			},
			{ rootMargin: '300px' }
		);

		observer.observe( this.canvas );
	}

	showUnavailable() {
		this.root.classList.add( 'is-map-unavailable' );

		if ( this.message ) {
			this.message.textContent = this.strings.mapUnavailable;
			this.message.hidden = false;
		}
	}

	async initMap() {
		try {
			await loadGoogleMaps( this.config );

			const [ { Map: GoogleMap, InfoWindow }, markerLib, coreLib ] =
				await Promise.all( [
					window.google.maps.importLibrary( 'maps' ),
					window.google.maps.importLibrary( 'marker' ),
					window.google.maps.importLibrary( 'core' ),
				] );

			this.lib = { ...markerLib, ...coreLib, InfoWindow };

			this.map = new GoogleMap( this.canvas, {
				mapId: this.config.mapId,
				center: this.config.center,
				zoom: this.config.zoom,
				gestureHandling: 'cooperative',
				disableDefaultUI: true,
				zoomControl: true,
				fullscreenControl: true,
				clickableIcons: false,
				restriction: {
					latLngBounds: {
						north: 85,
						south: -85,
						west: -180,
						east: 180,
					},
					strictBounds: false,
				},
				...( this.config.mapOptions || {} ),
			} );

			this.infoWindow = new InfoWindow( {
				ariaLabel: '',
				headerDisabled: false,
				disableAutoPan: true,
			} );
			this.infoWindow.addListener( 'domready', () =>
				window.requestAnimationFrame( () => {
					this.fitInfoWindow();
					this.pagerFocus?.focus();
					this.pagerFocus = null;
				} )
			);
			this.infoWindow.addListener( 'closeclick', () =>
				this.restoreFocus()
			);

			await this.loadMarkers();

			this.map.addListener( 'idle', () => this.onIdle() );
			this.map.addListener( 'dragstart', () => {
				this.infoPan = null;
			} );

			this.fitInitial();

			this.root.classList.add( 'is-map-ready' );
			this.dispatch( 'ready', {
				map: this.map,
				markers: this.markers,
				controller: this,
			} );
		} catch ( error ) {
			// eslint-disable-next-line no-console
			console.error( error );
			this.showUnavailable();
		}
	}

	async loadMarkers() {
		const url = new URL( this.config.endpoints.markers );

		Object.entries( this.config.query ).forEach( ( [ key, value ] ) => {
			if ( value !== '' && value !== undefined ) {
				url.searchParams.set( key, value );
			}
		} );

		const response = await window.fetch( url );

		if ( ! response.ok ) {
			throw new Error( this.strings.loadError );
		}

		const data = await response.json();

		this.pins = data.pins || [];
		this.markerData = ( data.markers || [] ).map(
			( [ id, lat, lng, title, pin, terms, members ] ) => ( {
				id,
				lat,
				lng,
				title,
				pin,
				// Locations placed by city share a marker, listed as its members.
				members: members
					? members.map(
							( [ memberId, memberTitle, memberTerms ] ) => ( {
								id: memberId,
								title: memberTitle,
								terms: memberTerms || [],
							} )
						)
					: [ { id, title, terms: terms || [] } ],
				visibleMembers: [],
			} )
		);

		this.markerData.forEach( ( item ) => {
			const marker = new this.lib.AdvancedMarkerElement( {
				position: { lat: item.lat, lng: item.lng },
				content: this.createPin( item ),
				gmpClickable: true,
			} );
			const firstId = () => ( item.visibleMembers[ 0 ] || item ).id;

			marker.vgtgmbId = item.id;
			marker.vgtgmbItem = item;
			marker.addEventListener( 'gmp-click', () =>
				this.select( firstId(), { fromMarker: true } )
			);

			// Start loading the info window before the click.
			if ( this.infoWindowConfig ) {
				[ 'pointerenter', 'focusin' ].forEach( ( type ) =>
					marker.addEventListener( type, () =>
						this.getCardContent( firstId() )
					)
				);
			}

			item.members.forEach( ( member ) =>
				this.markers.set( member.id, marker )
			);
		} );

		if ( this.features.clustering ) {
			this.clusterer = new MarkerClusterer( {
				map: this.map,
				markers: [],
				// The clusterer binds clicks with addListener, which Google warns about.
				onClusterClick: null,
				renderer: {
					render: ( cluster ) => this.renderCluster( cluster ),
				},
			} );
		}

		this.updateMarkers();
	}

	// Follows the filters, so a shared pin narrowed to one location reads as that location.
	markerTitle( item ) {
		const members = item.visibleMembers.length
			? item.visibleMembers
			: item.members;

		return members.length > 1
			? format( this.strings.cityMarker, members.length )
			: format( this.strings.marker, members[ 0 ].title );
	}

	/**
	 * Marker content. Pins come from the vgtgmb_marker PHP filter; themes can also set
	 * window.vgtgmbHooks.marker( item, pin, element ) to return their own element.
	 *
	 * @param {Object} item Marker data.
	 * @return {HTMLElement} Content.
	 */
	createPin( item ) {
		const pin = item.pin >= 0 ? this.pins[ item.pin ] : null;
		let element;

		if ( pin?.url ) {
			element = document.createElement( 'img' );
			element.src = pin.url;
			element.alt = '';
			element.width = pin.width || 32;
			element.height = pin.height || 40;
		} else {
			const style = window.getComputedStyle( this.root );
			const css = ( name ) =>
				style.getPropertyValue( name ).trim() || undefined;
			const pinElement = new this.lib.PinElement( {
				background: pin?.background || css( '--vgtgmb-pin-background' ),
				borderColor: pin?.borderColor || css( '--vgtgmb-pin-border' ),
				glyphColor: pin?.glyphColor || css( '--vgtgmb-pin-glyph' ),
				scale: pin?.scale,
			} );
			element = pinElement.element;
		}

		element.classList.add( 'vgtgmb-pin' );

		if ( pin?.className ) {
			element.classList.add(
				...pin.className.split( ' ' ).filter( Boolean )
			);
		}

		element.dataset.locationId = item.id;

		return typeof this.hooks.marker === 'function'
			? this.hooks.marker( item, pin, element ) || element
			: element;
	}

	renderCluster( { markers, position, bounds } ) {
		// A city marker counts each location it holds.
		const count = markers.reduce(
			( sum, marker ) =>
				sum + ( marker.vgtgmbItem?.visibleMembers.length || 1 ),
			0
		);
		const element = document.createElement( 'div' );
		let size = 'large';

		if ( count < 10 ) {
			size = 'small';
		} else if ( count < 100 ) {
			size = 'medium';
		}

		element.className = `vgtgmb-cluster is-${ size }`;
		element.textContent = new Intl.NumberFormat(
			this.config.language
		).format( count );

		const content =
			typeof this.hooks.cluster === 'function'
				? this.hooks.cluster( count, element ) || element
				: element;

		const marker = new this.lib.AdvancedMarkerElement( {
			position,
			content,
			title: format(
				this.strings.cluster,
				new Intl.NumberFormat( this.config.language ).format( count )
			),
			zIndex: 1000 + count,
			gmpClickable: true,
		} );

		marker.addEventListener( 'gmp-click', () =>
			this.map.fitBounds( bounds )
		);

		return marker;
	}

	/**
	 * Show markers that match the filters (and FacetWP, when it's driving).
	 */
	updateMarkers() {
		const filters = Object.entries( this.state.filters ).filter(
			( [ , value ] ) => value
		);
		const matches = ( member ) =>
			filters.every( ( [ , termId ] ) =>
				member.terms.includes( Number( termId ) )
			) &&
			( ! this.facetIds || this.facetIds.has( member.id ) );
		const visible = [];

		this.visibleIds = new Set();

		this.markerData.forEach( ( item ) => {
			item.visibleMembers = item.members.filter( matches );
			this.markers.get( item.id ).title = this.markerTitle( item );

			if ( item.visibleMembers.length ) {
				visible.push( item );
				item.visibleMembers.forEach( ( member ) =>
					this.visibleIds.add( member.id )
				);
			}
		} );

		if ( this.clusterer ) {
			this.clusterer.clearMarkers( true );
			this.clusterer.addMarkers(
				visible.map( ( item ) => this.markers.get( item.id ) )
			);
		} else {
			this.markerData.forEach( ( item ) => {
				this.markers.get( item.id ).map = item.visibleMembers.length
					? this.map
					: null;
			} );
		}
	}

	fitInitial() {
		if ( this.state.bounds ) {
			const [ south, west, north, east ] = this.state.bounds;
			this.map.fitBounds( { south, west, north, east }, 0 );
			this.ignoreNextIdle = false;
			return;
		}

		if ( this.state.origin ) {
			this.showOrigin();
			this.fitNearest();
			return;
		}

		this.fitAll();
	}

	fitAll() {
		const items = this.markerData.filter(
			( item ) => item.visibleMembers.length
		);

		if ( ! items.length ) {
			this.map.setCenter( this.config.center );
			this.map.setZoom( this.config.zoom );
			return;
		}

		this.fitItems( items );
	}

	fitItems( items, extra = null ) {
		if ( items.length === 1 && ! extra ) {
			this.map.setCenter( { lat: items[ 0 ].lat, lng: items[ 0 ].lng } );
			this.map.setZoom( this.config.focusZoom );
			return;
		}

		const bounds = new this.lib.LatLngBounds();

		items.forEach( ( item ) =>
			bounds.extend( { lat: item.lat, lng: item.lng } )
		);

		if ( extra ) {
			bounds.extend( { lat: extra[ 0 ], lng: extra[ 1 ] } );
		}

		this.map.fitBounds( bounds, 48 );
	}

	/**
	 * Fit the map to keyword search matches without letting that move re-filter the list.
	 *
	 * @param {number[]} ids Location IDs.
	 */
	fitIds( ids ) {
		if ( ! this.map ) {
			return;
		}

		const wanted = new Set( ids );
		const items = this.markerData.filter( ( item ) =>
			item.members.some( ( member ) => wanted.has( member.id ) )
		);

		if ( items.length ) {
			this.ignoreNextIdle = this.features.list_follows_map;
			this.fitItems( items );
		}
	}

	fitNearest() {
		const origin = this.state.origin;
		const items = this.markerData
			.filter( ( item ) => item.visibleMembers.length )
			.map( ( item ) => ( {
				...item,
				distance: distanceKm( origin, [ item.lat, item.lng ] ),
			} ) )
			.sort( ( a, b ) => a.distance - b.distance )
			.slice( 0, Math.max( 1, this.config.nearestCount ) );

		if ( ! items.length ) {
			this.map.setCenter( { lat: origin[ 0 ], lng: origin[ 1 ] } );
			this.map.setZoom( this.config.focusZoom );
			return;
		}

		this.fitItems( items, origin );
	}

	onIdle() {
		if ( this.ignoreNextIdle ) {
			this.ignoreNextIdle = false;
			return;
		}

		const infoPan = this.infoPan;
		this.infoPan = null;

		// The map only moved to fit an info window.
		if (
			infoPan &&
			infoPan.zoom === this.map.getZoom() &&
			window.performance.now() < infoPan.until
		) {
			return;
		}

		if ( ! this.features.list_follows_map ) {
			return;
		}

		const bounds = this.map.getBounds();

		if ( ! bounds ) {
			return;
		}

		const ne = bounds.getNorthEast();
		const sw = bounds.getSouthWest();
		const next = [ sw.lat(), sw.lng(), ne.lat(), ne.lng() ];

		if (
			this.state.bounds &&
			next.every(
				( value, index ) =>
					round( value ) === round( this.state.bounds[ index ] )
			)
		) {
			return;
		}

		this.state.bounds = next;
		this.state.page = 1;
		window.clearTimeout( this.idleTimer );
		this.idleTimer = window.setTimeout( () => this.refresh(), IDLE_DELAY );
	}

	/* ---------------------------------------------------------------- Search */

	bindSearch() {
		const form = this.searchForm;

		if ( ! form ) {
			return;
		}

		const input = form.querySelector( 'input' );

		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			this.search( input.value.trim() );
		} );

		form.addEventListener( 'reset', () => {
			window.setTimeout( () => this.clearSearch(), 0 );
		} );

		input.addEventListener( 'input', () =>
			this.toggleClear( !! input.value )
		);
		input.addEventListener( 'keydown', ( event ) => {
			if ( event.key === 'Escape' && input.value ) {
				event.preventDefault();
				form.reset();
			}
		} );
	}

	bindLocate() {
		if ( ! ( 'geolocation' in navigator ) ) {
			return;
		}

		this.locateButtons.forEach( ( button ) => {
			button.hidden = false;
			button.addEventListener( 'click', () => this.locate() );
		} );
	}

	toggleClear( show ) {
		const clear = this.searchForm?.querySelector( '[data-vgtgmb-clear]' );

		if ( clear ) {
			clear.hidden = ! show;
		}
	}

	setSearchError( message ) {
		const input = this.searchForm?.querySelector( 'input' );
		const error = this.searchForm?.querySelector( '.vgtgmb-search__error' );

		if ( error ) {
			error.textContent = message || '';
		}

		if ( input ) {
			if ( message ) {
				input.setAttribute( 'aria-invalid', 'true' );
			} else {
				input.removeAttribute( 'aria-invalid' );
			}
		}
	}

	async search( query ) {
		if ( ! query ) {
			this.setSearchError( this.strings.searchEmpty );
			return;
		}

		this.setSearchError( '' );
		this.searchController?.abort();
		this.searchController = new window.AbortController();

		const token = ++this.originToken;
		let result = this.searchCache.get( query.toLowerCase() );

		try {
			if ( ! result ) {
				const url = new URL( this.config.endpoints.geocode );

				[ 'source', 'post_types', 'lang' ].forEach( ( key ) => {
					if ( this.config.query[ key ] ) {
						url.searchParams.set( key, this.config.query[ key ] );
					}
				} );
				url.searchParams.set( 'query', query );

				const response = await window.fetch( url, {
					signal: this.searchController.signal,
				} );

				if ( ! response.ok ) {
					throw new Error( response.statusText );
				}

				result = await response.json();
				this.searchCache.set( query.toLowerCase(), result );
			}
		} catch ( error ) {
			if ( error.name === 'AbortError' ) {
				return;
			}

			// Never show a geocoding problem; search the locations by keyword instead.
			result = { type: 'text' };
		}

		if ( token !== this.originToken ) {
			return;
		}

		if ( result.type === 'text' ) {
			this.setText( query );
			return;
		}

		this.setOrigin( [ result.lat, result.lng ], query );
	}

	setText( text ) {
		this.state.origin = null;
		this.state.originLabel = '';
		this.state.text = text;
		this.state.bounds = null;
		this.state.page = 1;
		this.toggleClear( true );

		if ( this.originMarker ) {
			this.originMarker.map = null;
			this.originMarker = null;
		}

		this.refresh( { fitResults: true } );
	}

	locate() {
		this.setSearchError( '' );
		this.announce( this.strings.locating );
		this.searchController?.abort();

		const token = ++this.originToken;

		navigator.geolocation.getCurrentPosition(
			( position ) => {
				if ( token !== this.originToken ) {
					return;
				}

				const input = this.searchForm?.querySelector( 'input' );

				if ( input ) {
					input.value = '';
				}

				this.toggleClear( true );
				this.setOrigin(
					[ position.coords.latitude, position.coords.longitude ],
					this.strings.nearYou
				);
			},
			( error ) => {
				if ( token !== this.originToken ) {
					return;
				}

				const message =
					error.code === error.PERMISSION_DENIED
						? this.strings.locationDenied
						: this.strings.locationFailed;

				this.setSearchError( message );

				// Without a search form there's no error slot.
				if ( ! this.searchForm ) {
					this.announce( message );
				}
			},
			{ maximumAge: 600000, timeout: 10000 }
		);
	}

	setOrigin( origin, label ) {
		this.state.origin = origin;
		this.state.originLabel = label;
		this.state.text = '';
		this.state.page = 1;
		this.toggleClear( true );

		if ( this.map ) {
			this.showOrigin();
			// The fit fires idle, which sets the area and refreshes results when the list follows the map.
			this.fitNearest();

			if ( ! this.features.list_follows_map ) {
				this.refresh();
			}
		} else {
			this.state.bounds = null;
			this.refresh();
		}
	}

	showOrigin() {
		if ( ! this.map || ! this.state.origin ) {
			return;
		}

		const element = document.createElement( 'div' );
		element.className = 'vgtgmb-origin';

		if ( this.originMarker ) {
			this.originMarker.map = null;
		}

		this.originMarker = new this.lib.AdvancedMarkerElement( {
			map: this.map,
			position: {
				lat: this.state.origin[ 0 ],
				lng: this.state.origin[ 1 ],
			},
			content: element,
			title: this.state.originLabel || this.strings.searchOrigin,
			zIndex: 2000,
		} );
	}

	clearSearch() {
		// Drop any search or geolocation still in flight so it can't bring the origin back.
		this.searchController?.abort();
		this.originToken++;

		this.setSearchError( '' );
		this.toggleClear( false );
		this.state.origin = null;
		this.state.originLabel = '';
		this.state.text = '';
		this.state.page = 1;

		if ( this.originMarker ) {
			this.originMarker.map = null;
			this.originMarker = null;
		}

		if ( this.map ) {
			this.fitAll();

			if ( ! this.features.list_follows_map ) {
				this.refresh();
			}
		} else {
			this.refresh();
		}
	}

	/* ---------------------------------------------------------------- Filters */

	bindFilters() {
		const form = this.filtersForm;

		if ( ! form ) {
			return;
		}

		form.addEventListener( 'change', () => this.applyFilters() );
		form.addEventListener( 'reset', () =>
			window.setTimeout( () => this.applyFilters(), 0 )
		);
		form.addEventListener( 'submit', ( event ) => event.preventDefault() );
	}

	applyFilters() {
		const filters = {};

		this.filtersForm
			.querySelectorAll( '[data-vgtgmb-filter]' )
			.forEach( ( select ) => {
				filters[ select.dataset.vgtgmbFilter ] = select.value;
			} );

		this.state.filters = filters;
		this.state.page = 1;

		if ( this.map ) {
			this.updateMarkers();
		}

		this.refresh();
	}

	/* ---------------------------------------------------------------- Results */

	bindResults() {
		this.root.addEventListener( 'click', ( event ) => {
			const page = event.target.closest( '[data-vgtgmb-page]' );

			if ( page && ! page.disabled && this.results?.contains( page ) ) {
				this.state.page = parseInt( page.dataset.vgtgmbPage, 10 ) || 1;
				this.refresh( { focusList: true } );
				return;
			}

			const show = event.target.closest( '[data-vgtgmb-show]' );

			if ( show ) {
				this.select( parseInt( show.dataset.vgtgmbShow, 10 ), {
					pan: true,
					returnFocus: show,
				} );
			}
		} );

		const highlight = ( event, on ) => {
			const card = event.target.closest?.( '[data-location-id]' );

			if ( card && this.results?.contains( card ) ) {
				this.highlight( parseInt( card.dataset.locationId, 10 ), on );
			}
		};

		this.root.addEventListener( 'mouseover', ( event ) =>
			highlight( event, true )
		);
		this.root.addEventListener( 'mouseout', ( event ) =>
			highlight( event, false )
		);
		this.root.addEventListener( 'focusin', ( event ) =>
			highlight( event, true )
		);
		this.root.addEventListener( 'focusout', ( event ) =>
			highlight( event, false )
		);
	}

	highlight( id, on ) {
		const marker = this.markers.get( id );

		marker?.content?.classList.toggle( 'is-highlighted', on );

		if ( marker ) {
			marker.zIndex = on ? 3000 : null;
		}
	}

	async refresh( { focusList = false, fitResults = false } = {} ) {
		window.clearTimeout( this.idleTimer );
		this.writeUrlState();

		if ( this.config.facetwp ) {
			this.refreshFacetWP();
			return;
		}

		const results = this.results;

		if ( ! results ) {
			return;
		}

		this.resultsRequest?.abort();

		const request = new window.AbortController();

		this.resultsRequest = request;

		const url = new URL( this.config.endpoints.results );
		const query = { ...this.config.query };
		const filters = Object.fromEntries(
			Object.entries( this.state.filters )
				.filter( ( [ , value ] ) => value )
				.map( ( [ taxonomy, value ] ) => [
					taxonomy,
					[ Number( value ) ],
				] )
		);

		delete query.v;

		Object.entries( {
			...query,
			filters: Object.keys( filters ).length
				? JSON.stringify( filters )
				: '',
			bounds: this.state.bounds?.join( ',' ) || '',
			origin: this.state.origin?.join( ',' ) || '',
			search: this.state.text,
			page: this.state.page,
			heading: this.resultsWrapper?.dataset.vgtgmbHeading || 'h3',
			template: this.resultsWrapper?.dataset.vgtgmbTemplate || '',
			units: this.config.units,
			features: Object.entries( this.features )
				.filter( ( [ , on ] ) => ! on )
				.map( ( [ key ] ) => key )
				.join( ',' ),
		} ).forEach( ( [ key, value ] ) => {
			if ( value !== '' && value !== undefined && value !== null ) {
				url.searchParams.set( key, value );
			}
		} );

		this.root.classList.add( 'is-loading' );
		results.setAttribute( 'aria-busy', 'true' );

		try {
			const response = await window.fetch( url, {
				signal: request.signal,
			} );

			if ( ! response.ok ) {
				throw new Error( response.statusText );
			}

			const data = await response.json();

			results.innerHTML = data.html;
			this.afterRender( results );
			this.announce( data.status );
			this.updateCount( data );

			if ( focusList ) {
				this.focusResults();
			}

			if ( fitResults ) {
				this.fitIds( data.ids );
			}

			this.dispatch( 'update', {
				ids: data.ids,
				total: data.total,
				bounds: this.state.bounds,
				origin: this.state.origin,
			} );
		} catch ( error ) {
			if ( error.name !== 'AbortError' ) {
				this.announce( this.strings.loadError );
			}
		} finally {
			// A newer request owns the loading state.
			if ( this.resultsRequest === request ) {
				this.root.classList.remove( 'is-loading' );
				results.removeAttribute( 'aria-busy' );
			}
		}
	}

	/**
	 * Carry selection over to freshly rendered cards and drop highlights from the old ones.
	 *
	 * @param {HTMLElement} results Results container.
	 */
	afterRender( results ) {
		this.markers.forEach( ( marker, id ) => {
			if ( marker.content?.classList?.contains( 'is-highlighted' ) ) {
				this.highlight( id, false );
			}
		} );

		if ( this.selectedId !== null ) {
			results
				.querySelector(
					`.vgtgmb-card[data-location-id="${ this.selectedId }"]`
				)
				?.classList.add( 'is-selected' );
		}
	}

	focusResults() {
		const target = this.status || this.results;

		if ( ! target ) {
			return;
		}

		target.setAttribute( 'tabindex', '-1' );
		target.focus( { preventScroll: true } );
		target.scrollIntoView( {
			block: 'start',
			behavior: prefersReducedMotion() ? 'auto' : 'smooth',
		} );
	}

	/**
	 * Fill each count block's template, like Map::count_text().
	 *
	 * @param {Object} data Results response: total, points, areas, page, pages, per_page.
	 */
	updateCount( data ) {
		const number = new Intl.NumberFormat( this.config.language );
		const total = Number( data.total ) || 0;
		const perPage = Math.max( 1, Number( data.per_page ) || 10 );
		const page = Math.max( 1, Number( data.page ) || 1 );
		const tokens = {
			start: total ? ( page - 1 ) * perPage + 1 : 0,
			end: Math.min( total, page * perPage ),
			total,
			points: Number( data.points ) || 0,
			areas: Number( data.areas ) || 0,
			page,
			pages: Math.max( 1, Number( data.pages ) || 1 ),
		};
		let key = 'many';

		if ( total < 2 ) {
			key = total ? 'one' : 'zero';
		}

		this.counts.forEach( ( element ) => {
			let templates;

			try {
				templates = JSON.parse( element.dataset.vgtgmbCount );
			} catch {
				return;
			}

			element.textContent = ( templates[ key ] || '' ).replace(
				/\{(\w+)\}/g,
				( match, token ) =>
					token in tokens ? number.format( tokens[ token ] ) : match
			);
		} );
	}

	/**
	 * Update the live region after the map settles, so panning doesn't flood screen readers.
	 *
	 * @param {string} text Status text.
	 */
	announce( text ) {
		if ( ! this.status ) {
			return;
		}

		window.clearTimeout( this.statusTimer );
		this.statusTimer = window.setTimeout( () => {
			this.status.textContent = text || '';
		}, 400 );
	}

	/* ---------------------------------------------------------------- Selection */

	async select(
		id,
		{
			pan = false,
			fromMarker = false,
			returnFocus = null,
			pagerButton = null,
		} = {}
	) {
		const marker = this.markers.get( id );

		this.selectedId = id;
		this.returnFocus =
			returnFocus || ( fromMarker ? marker?.content : null );

		if ( ! this.map || ! marker ) {
			return;
		}

		if ( pan ) {
			this.map.panTo( marker.position );

			if ( this.map.getZoom() < this.config.focusZoom ) {
				this.map.setZoom( this.config.focusZoom );
			}
		}

		if ( this.infoWindowConfig ) {
			const content = await this.getCardContent( id );

			// A later selection won while the card loaded.
			if ( this.selectedId !== id ) {
				return;
			}

			if ( content ) {
				const heading = content.querySelector( '.vgtgmb-card__title' );
				const title = heading?.textContent.trim() || '';
				const header = document.createElement( 'strong' );

				// A designed Info Window keeps its title where it was placed.
				if ( ! this.infoWindowConfig.dataset.vgtgmbInfoWindow ) {
					header.className = 'vgtgmb-info__title';
					header.textContent = title;
					heading?.remove();
				}

				content.querySelector( '.vgtgmb-card__show' )?.remove();
				content.classList.add( 'vgtgmb-info' );
				this.addPager( content, marker, id, pagerButton );

				this.infoWindow.setHeaderContent( header );
				this.infoWindow.setContent( content );
				this.infoWindow.setOptions( { ariaLabel: title } );
				this.infoWindow.open( {
					anchor: marker,
					map: this.map,
					shouldFocus: true,
				} );
			}
		}

		this.scrollToCard( id );
		this.dispatch( 'select', { id, marker } );
	}

	/**
	 * Previous/next buttons for a marker shared by several locations.
	 *
	 * @param {HTMLElement} content     Info window content.
	 * @param {Object}      marker      Marker.
	 * @param {number}      id          Selected location ID.
	 * @param {string|null} pagerButton Button to focus once shown: previous or next.
	 */
	addPager( content, marker, id, pagerButton ) {
		const members = marker.vgtgmbItem?.visibleMembers || [];
		const index = members.findIndex( ( member ) => member.id === id );

		if ( members.length < 2 || index < 0 ) {
			return;
		}

		const nav = document.createElement( 'div' );
		const count = document.createElement( 'span' );
		const button = ( direction, label, offset ) => {
			const element = document.createElement( 'button' );
			const target =
				members[ ( index + offset + members.length ) % members.length ];

			element.type = 'button';
			element.className = `vgtgmb-info__${ direction }`;
			element.textContent = offset < 0 ? '‹' : '›';
			element.setAttribute( 'aria-label', label );
			element.addEventListener( 'click', async () => {
				content.classList.add( 'is-loading' );
				content.setAttribute( 'aria-busy', 'true' );
				await this.select( target.id, {
					returnFocus: this.returnFocus,
					pagerButton: direction,
				} );

				// A failed load keeps this card open, so it stops loading.
				if ( content.isConnected && this.selectedId === target.id ) {
					this.selectedId = id;
					content.classList.remove( 'is-loading' );
					content.removeAttribute( 'aria-busy' );
				}
			} );

			if ( direction === pagerButton ) {
				this.pagerFocus = element;
			}

			return element;
		};

		nav.className = 'vgtgmb-info__pager';
		count.className = 'vgtgmb-info__count';
		count.setAttribute( 'aria-live', 'polite' );
		count.textContent = format(
			this.strings.memberCount,
			index + 1,
			members.length
		);

		nav.append(
			button( 'previous', this.strings.previousMember, -1 ),
			count,
			button( 'next', this.strings.nextMember, 1 )
		);
		content.append( nav );

		if ( pagerButton ) {
			content.classList.add( `is-from-${ pagerButton }` );
		}

		// Load the neighbors now, so paging is usually instant.
		[ -1, 1 ].forEach( ( offset ) =>
			this.getCardContent(
				members[ ( index + offset + members.length ) % members.length ]
					.id
			)
		);
	}

	// Pans just enough to show the open info window with some map around it.
	fitInfoWindow() {
		const box = this.canvas
			.querySelector( '.gm-style-iw-c' )
			?.getBoundingClientRect();

		if ( ! box ) {
			return;
		}

		const map = this.canvas.getBoundingClientRect();
		const { top, side } = INFO_WINDOW_MARGIN;
		const offset = ( start, end, min, max, margin ) => {
			if ( start < min + margin ) {
				return start - min - margin;
			}

			return Math.max(
				0,
				Math.min( end - max + side, start - min - margin )
			);
		};
		const x = offset( box.left, box.right, map.left, map.right, side );
		const y = offset( box.top, box.bottom, map.top, map.bottom, top );

		if ( ! x && ! y ) {
			return;
		}

		this.infoPan = {
			zoom: this.map.getZoom(),
			until: window.performance.now() + 1000,
		};
		this.map.panBy( x, y );
	}

	async getCardContent( id ) {
		const template = this.infoWindowConfig?.dataset.vgtgmbInfoWindow || '';

		// An empty Info Window block reuses the result card.
		if ( ! template ) {
			const card = this.results?.querySelector(
				`.vgtgmb-card[data-location-id="${ id }"]`
			);

			if ( card ) {
				return card.cloneNode( true );
			}
		}

		const cacheKey = `${ id }|${ this.state.origin?.join( ',' ) || '' }`;

		// The cache holds the request, so a hover and a click share it.
		if ( ! this.cardCache.has( cacheKey ) ) {
			this.cardCache.set( cacheKey, this.fetchCard( id, template ) );
		}

		const card = await this.cardCache.get( cacheKey );

		if ( ! card ) {
			this.cardCache.delete( cacheKey );
		}

		return card?.cloneNode( true ) || null;
	}

	async fetchCard( id, template ) {
		const url = new URL( this.config.endpoints.results );

		[ 'source', 'post_types', 'lang' ].forEach( ( key ) => {
			if ( this.config.query[ key ] ) {
				url.searchParams.set( key, this.config.query[ key ] );
			}
		} );
		url.searchParams.set( 'ids', id );
		url.searchParams.set( 'units', this.config.units );
		url.searchParams.set(
			'template',
			template || this.resultsWrapper?.dataset.vgtgmbTemplate || ''
		);

		if ( this.state.origin ) {
			url.searchParams.set( 'origin', this.state.origin.join( ',' ) );
		}

		try {
			const response = await window.fetch( url );
			const data = await response.json();
			const wrapper = document.createElement( 'div' );

			wrapper.innerHTML = data.html;

			return wrapper.querySelector( '.vgtgmb-card' );
		} catch {
			return null;
		}
	}

	scrollToCard( id ) {
		const card = this.results?.querySelector(
			`.vgtgmb-card[data-location-id="${ id }"]`
		);

		this.results
			?.querySelectorAll( '.vgtgmb-card.is-selected' )
			.forEach( ( item ) => item.classList.remove( 'is-selected' ) );

		if ( ! card ) {
			return;
		}

		card.classList.add( 'is-selected' );

		const list = card.closest( '.vgtgmb-results' );

		if ( list && list.scrollHeight > list.clientHeight ) {
			list.scrollTo( {
				top: card.offsetTop - list.offsetTop,
				behavior: prefersReducedMotion() ? 'auto' : 'smooth',
			} );
		}
	}

	restoreFocus() {
		let target = this.returnFocus;

		// Results may have re-rendered since, replacing the button that opened the window.
		if ( target && ! target.isConnected && this.selectedId !== null ) {
			target = this.results?.querySelector(
				`[data-vgtgmb-show="${ this.selectedId }"]`
			);
		}

		target?.focus?.();
		this.returnFocus = null;
	}

	/* ---------------------------------------------------------------- FacetWP */

	bindFacetWP() {
		if ( ! this.config.facetwp ) {
			return;
		}

		let lastFacets = '';

		// A changed search starts from the whole map, and the map fits its results once loaded.
		document.addEventListener( 'facetwp-refresh', () => {
			const FWP = window.FWP;
			const facets = JSON.stringify( FWP?.facets || {} );
			const changed = FWP?.loaded && facets !== lastFacets;

			lastFacets = facets;

			if ( this.mapRefresh || ! changed ) {
				this.mapRefresh = false;
				return;
			}

			this.state.bounds = null;
			this.fitToFacets = true;

			if ( FWP.extras?.[ this.config.facetwp.facet ] ) {
				FWP.extras[ this.config.facetwp.facet ].bounds = '';
			}
		} );

		document.addEventListener( 'facetwp-loaded', () => {
			const settings =
				window.FWP?.settings?.[ this.config.facetwp.facet ];

			this.facetIds =
				this.features.map_follows_facets && settings?.ids
					? new Set( settings.ids )
					: null;

			if ( this.map ) {
				this.updateMarkers();

				if ( this.fitToFacets && this.facetIds?.size ) {
					this.fitIds( [ ...this.facetIds ] );
				}
			}

			// Drops the old map area from the URL, so a reload doesn't bring it back.
			if ( this.fitToFacets ) {
				this.writeUrlState();
			}

			this.fitToFacets = false;

			const pager = window.FWP?.settings?.pager || {};
			const total = Number( pager.total_rows ?? settings?.total ) || 0;
			const points = settings?.ids?.length || 0;

			this.updateCount( {
				total,
				points,
				areas: Math.max( 0, total - points ),
				page: pager.page,
				pages: pager.total_pages,
				per_page: pager.per_page,
			} );

			this.dispatch( 'update', {
				ids: settings?.ids || [],
				total: settings?.total || 0,
				bounds: this.state.bounds,
				origin: this.state.origin,
			} );
		} );
	}

	refreshFacetWP() {
		const FWP = window.FWP;

		if ( ! FWP?.refresh ) {
			return;
		}

		FWP.extras = FWP.extras || {};
		FWP.extras[ this.config.facetwp.facet ] = {
			bounds: this.state.bounds?.join( ',' ) || '',
			origin: this.state.origin?.join( ',' ) || '',
			search: this.state.text,
		};
		FWP.soft_refresh = true;
		this.mapRefresh = true;
		FWP.refresh();
	}

	/* ---------------------------------------------------------------- Events */

	dispatch( name, detail ) {
		this.root.dispatchEvent(
			new window.CustomEvent( `vgtgmb:${ name }`, {
				detail,
				bubbles: true,
			} )
		);
	}
}

document
	.querySelectorAll( '[data-vgtgmb-map]' )
	.forEach( ( root ) => new LocationMap( root ) );
