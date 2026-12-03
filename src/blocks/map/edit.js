import { __, sprintf } from '@wordpress/i18n';
import {
	InspectorControls,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	CheckboxControl,
	FormTokenField,
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
	Notice,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';

const TEMPLATE = [
	[ 'viget-maps/map-search' ],
	[ 'viget-maps/map-filters' ],
	[
		'core/columns',
		{},
		[
			[
				'core/column',
				{ width: '60%' },
				[ [ 'viget-maps/map-canvas' ] ],
			],
			[
				'core/column',
				{ width: '40%' },
				[
					[ 'viget-maps/map-results-count' ],
					[ 'viget-maps/map-results', { showCount: false } ],
				],
			],
		],
	],
];

const settings = window.vgtgmbBlockEditor || {
	postTypes: [],
	features: {},
	siteFeatures: {},
	facetwp: false,
	units: 'mi',
};

function TermsField( { taxonomy, label, value, onChange } ) {
	const terms = useSelect(
		( select ) =>
			select( coreStore ).getEntityRecords( 'taxonomy', taxonomy, {
				per_page: 100,
				hide_empty: false,
				_fields: 'id,name',
			} ) || [],
		[ taxonomy ]
	);

	const byName = Object.fromEntries(
		terms.map( ( term ) => [ term.name, term.id ] )
	);
	const byId = Object.fromEntries(
		terms.map( ( term ) => [ term.id, term.name ] )
	);

	return (
		<FormTokenField
			__next40pxDefaultSize
			__experimentalExpandOnFocus
			label={ label }
			value={ ( value || [] )
				.map( ( id ) => byId[ id ] )
				.filter( Boolean ) }
			suggestions={ Object.keys( byName ) }
			onChange={ ( names ) =>
				onChange(
					names.map( ( name ) => byName[ name ] ).filter( Boolean )
				)
			}
		/>
	);
}

export default function Edit( { attributes, setAttributes } ) {
	const {
		postTypes,
		taxQuery,
		filterTaxonomies,
		features,
		perPage,
		units,
		nearestCount,
		focusZoom,
		zoom,
		center,
		useFacetWP,
	} = attributes;

	const selectedTypes = postTypes.length
		? postTypes
		: settings.postTypes.map( ( type ) => type.slug );
	const selectedKey = selectedTypes.join( ',' );

	const taxonomies = useSelect(
		( select ) => {
			const all =
				select( coreStore ).getTaxonomies( { per_page: -1 } ) || [];

			return all.filter(
				( taxonomy ) =>
					taxonomy.visibility?.show_ui !== false &&
					taxonomy.types.some( ( type ) =>
						selectedKey.split( ',' ).includes( type )
					)
			);
		},
		[ selectedKey ]
	);

	const blockProps = useBlockProps( { className: 'vgtgmb-map' } );
	const innerBlocksProps = useInnerBlocksProps( blockProps, {
		template: TEMPLATE,
		templateLock: false,
	} );

	const toggleArrayValue = ( list, value, checked ) =>
		checked
			? [ ...new Set( [ ...list, value ] ) ]
			: list.filter( ( item ) => item !== value );

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Locations', 'viget-google-maps-block' ) }
				>
					{ ! settings.postTypes.length && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'No post types are set up for maps. Choose them under Settings → Google Maps.',
								'viget-google-maps-block'
							) }
						</Notice>
					) }
					{ settings.postTypes.length > 1 &&
						settings.postTypes.map( ( type ) => (
							<CheckboxControl
								key={ type.slug }
								__nextHasNoMarginBottom
								label={ type.label }
								checked={ selectedTypes.includes( type.slug ) }
								onChange={ ( checked ) =>
									setAttributes( {
										postTypes: toggleArrayValue(
											selectedTypes,
											type.slug,
											checked
										),
									} )
								}
							/>
						) ) }
					{ taxonomies.map( ( taxonomy ) => (
						<TermsField
							key={ taxonomy.slug }
							taxonomy={ taxonomy.slug }
							label={ sprintfLabel( taxonomy.name ) }
							value={ taxQuery[ taxonomy.slug ] }
							onChange={ ( ids ) =>
								setAttributes( {
									taxQuery: {
										...taxQuery,
										[ taxonomy.slug ]: ids,
									},
								} )
							}
						/>
					) ) }
				</PanelBody>

				<PanelBody
					title={ __( 'Filters', 'viget-google-maps-block' ) }
					initialOpen={ false }
				>
					{ settings.facetwp && (
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Use FacetWP',
								'viget-google-maps-block'
							) }
							help={ __(
								'FacetWP facets filter the map and results. Add facet blocks inside this Map block.',
								'viget-google-maps-block'
							) }
							checked={ useFacetWP }
							onChange={ ( value ) =>
								setAttributes( { useFacetWP: value } )
							}
						/>
					) }
					{ ! useFacetWP &&
						taxonomies.map( ( taxonomy ) => (
							<CheckboxControl
								key={ taxonomy.slug }
								__nextHasNoMarginBottom
								label={ taxonomy.name }
								help={ __(
									'Show a dropdown in the Map Filters block.',
									'viget-google-maps-block'
								) }
								checked={ filterTaxonomies.includes(
									taxonomy.slug
								) }
								onChange={ ( checked ) =>
									setAttributes( {
										filterTaxonomies: toggleArrayValue(
											filterTaxonomies,
											taxonomy.slug,
											checked
										),
									} )
								}
							/>
						) ) }
				</PanelBody>

				<PanelBody
					title={ __( 'Features', 'viget-google-maps-block' ) }
					initialOpen={ false }
				>
					{ Object.entries( settings.features ).map(
						( [ key, label ] ) => (
							<ToggleControl
								key={ key }
								__nextHasNoMarginBottom
								label={ label }
								disabled={ ! settings.siteFeatures[ key ] }
								help={
									! settings.siteFeatures[ key ]
										? __(
												'Turned off in settings.',
												'viget-google-maps-block'
											)
										: undefined
								}
								checked={
									!! settings.siteFeatures[ key ] &&
									features[ key ] !== false
								}
								onChange={ ( value ) =>
									setAttributes( {
										features: {
											...features,
											[ key ]: value,
										},
									} )
								}
							/>
						)
					) }
				</PanelBody>

				<PanelBody
					title={ __( 'Results', 'viget-google-maps-block' ) }
					initialOpen={ false }
				>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Results per page',
							'viget-google-maps-block'
						) }
						min={ 1 }
						max={ 100 }
						value={ perPage }
						onChange={ ( value ) =>
							setAttributes( { perPage: value } )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Distance units',
							'viget-google-maps-block'
						) }
						value={ units }
						options={ [
							{
								value: '',
								label: __(
									'Site default',
									'viget-google-maps-block'
								),
							},
							{
								value: 'mi',
								label: __( 'Miles', 'viget-google-maps-block' ),
							},
							{
								value: 'km',
								label: __(
									'Kilometers',
									'viget-google-maps-block'
								),
							},
						] }
						onChange={ ( value ) =>
							setAttributes( { units: value } )
						}
					/>
				</PanelBody>

				<PanelBody
					title={ __( 'Map view', 'viget-google-maps-block' ) }
					initialOpen={ false }
				>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						step="any"
						label={ __(
							'Default center latitude',
							'viget-google-maps-block'
						) }
						value={ center?.lat ?? '' }
						onChange={ ( value ) =>
							setAttributes( {
								center: {
									...center,
									lat: parseFloat( value ) || 0,
								},
							} )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						step="any"
						label={ __(
							'Default center longitude',
							'viget-google-maps-block'
						) }
						value={ center?.lng ?? '' }
						onChange={ ( value ) =>
							setAttributes( {
								center: {
									...center,
									lng: parseFloat( value ) || 0,
								},
							} )
						}
					/>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Default zoom',
							'viget-google-maps-block'
						) }
						help={ __(
							'Used when there are no locations to fit.',
							'viget-google-maps-block'
						) }
						min={ 1 }
						max={ 18 }
						value={ zoom }
						onChange={ ( value ) =>
							setAttributes( { zoom: value } )
						}
					/>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Zoom for a single location',
							'viget-google-maps-block'
						) }
						min={ 1 }
						max={ 20 }
						value={ focusZoom }
						onChange={ ( value ) =>
							setAttributes( { focusZoom: value } )
						}
					/>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Nearest locations shown after a search',
							'viget-google-maps-block'
						) }
						min={ 1 }
						max={ 25 }
						value={ nearestCount }
						onChange={ ( value ) =>
							setAttributes( { nearestCount: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...innerBlocksProps } />
		</>
	);
}

function sprintfLabel( name ) {
	return sprintf(
		/* translators: %s: taxonomy name. */
		__( 'Only show these %s', 'viget-google-maps-block' ),
		name
	);
}
