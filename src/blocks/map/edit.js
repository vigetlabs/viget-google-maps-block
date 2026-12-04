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
	ToggleControl,
	Notice,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';

import { RESULT_TEMPLATE } from '../shared/templates';

const TEMPLATE = [
	[
		'core/group',
		{ layout: { type: 'flex', flexWrap: 'wrap' } },
		[ [ 'viget-maps/map-search' ], [ 'viget-maps/map-locate' ] ],
	],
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
					[
						'viget-maps/map-results',
						{},
						[
							[ 'viget-maps/location-template' ],
							[ 'viget-maps/map-no-results' ],
						],
					],
				],
			],
		],
	],
	[ 'viget-maps/map-info-window', {}, RESULT_TEMPLATE ],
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
	const { postTypes, taxQuery, useFacetWP } = attributes;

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

				{ settings.facetwp && (
					<PanelBody
						title={ __( 'FacetWP', 'viget-google-maps-block' ) }
						initialOpen={ false }
					>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Use FacetWP',
								'viget-google-maps-block'
							) }
							help={ __(
								'FacetWP facets anywhere on this page filter the map and results, and the results use FacetWP pagination.',
								'viget-google-maps-block'
							) }
							checked={ useFacetWP }
							onChange={ ( value ) =>
								setAttributes( { useFacetWP: value } )
							}
						/>
					</PanelBody>
				) }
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
