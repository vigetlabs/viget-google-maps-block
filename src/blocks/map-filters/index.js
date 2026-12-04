import { registerBlockType } from '@wordpress/blocks';
import { __, sprintf } from '@wordpress/i18n';
import {
	InspectorControls,
	store as blockEditorStore,
	useBlockProps,
} from '@wordpress/block-editor';
import {
	CheckboxControl,
	Disabled,
	Notice,
	PanelBody,
	ToggleControl,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';

import metadata from './block.json';

function FilterPreview( { taxonomy } ) {
	const terms = useSelect(
		( select ) =>
			select( coreStore ).getEntityRecords( 'taxonomy', taxonomy.slug, {
				per_page: 20,
				_fields: 'id,name',
			} ) || [],
		[ taxonomy.slug ]
	);

	return (
		<div className="vgtgmb-filters__field">
			<label className="vgtgmb-filters__label" htmlFor={ taxonomy.slug }>
				{ taxonomy.labels?.singular_name || taxonomy.name }
			</label>
			<select id={ taxonomy.slug } className="vgtgmb-filters__select">
				<option>
					{ sprintf(
						/* translators: %s: taxonomy name, plural. */
						__( 'All %s', 'viget-google-maps-block' ),
						taxonomy.name
					) }
				</option>
				{ terms.map( ( term ) => (
					<option key={ term.id }>{ term.name }</option>
				) ) }
			</select>
		</div>
	);
}

function Edit( { attributes, setAttributes, context, clientId } ) {
	const blockProps = useBlockProps( { className: 'vgtgmb-filters' } );
	const selected = context[ 'viget-maps/filterTaxonomies' ] || [];
	const facetwp = context[ 'viget-maps/useFacetWP' ];
	const postTypes = context[ 'viget-maps/postTypes' ]?.length
		? context[ 'viget-maps/postTypes' ]
		: ( window.vgtgmbBlockEditor?.postTypes || [] ).map(
				( type ) => type.slug
			);
	const postTypesKey = postTypes.join( ',' );

	const { mapId, taxonomies } = useSelect(
		( select ) => ( {
			mapId: select( blockEditorStore ).getBlockParentsByBlockName(
				clientId,
				'viget-maps/map'
			)[ 0 ],
			taxonomies: (
				select( coreStore ).getTaxonomies( { per_page: -1 } ) || []
			).filter(
				( taxonomy ) =>
					taxonomy.visibility?.show_ui !== false &&
					taxonomy.types.some( ( type ) =>
						postTypesKey.split( ',' ).includes( type )
					)
			),
		} ),
		[ clientId, postTypesKey ]
	);
	const { updateBlockAttributes } = useDispatch( blockEditorStore );

	// The taxonomy list lives on the Map block so the map and results share it.
	const toggle = ( slug, checked ) =>
		updateBlockAttributes( mapId, {
			filterTaxonomies: checked
				? [ ...new Set( [ ...selected, slug ] ) ]
				: selected.filter( ( item ) => item !== slug ),
		} );

	const shown = taxonomies.filter( ( taxonomy ) =>
		selected.includes( taxonomy.slug )
	);

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Filters', 'viget-google-maps-block' ) }>
					{ facetwp && (
						<Notice status="info" isDismissible={ false }>
							{ __(
								'FacetWP is on for this map, so this block is hidden. Use FacetWP facets instead.',
								'viget-google-maps-block'
							) }
						</Notice>
					) }
					{ ! facetwp &&
						taxonomies.map( ( taxonomy ) => (
							<CheckboxControl
								key={ taxonomy.slug }
								__nextHasNoMarginBottom
								label={ taxonomy.name }
								checked={ selected.includes( taxonomy.slug ) }
								onChange={ ( checked ) =>
									toggle( taxonomy.slug, checked )
								}
							/>
						) ) }
					{ ! facetwp && ! taxonomies.length && (
						<p>
							{ __(
								'These locations have no taxonomies to filter by.',
								'viget-google-maps-block'
							) }
						</p>
					) }
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Show “Clear filters” button',
							'viget-google-maps-block'
						) }
						checked={ attributes.showReset }
						onChange={ ( value ) =>
							setAttributes( { showReset: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				{ facetwp || ! shown.length ? (
					<p className="vgtgmb-filters__empty">
						{ facetwp
							? __(
									'Map Filters: hidden while FacetWP is on.',
									'viget-google-maps-block'
								)
							: __(
									'Map Filters: choose taxonomies in the block settings.',
									'viget-google-maps-block'
								) }
					</p>
				) : (
					<Disabled>
						<form className="vgtgmb-filters__form">
							{ shown.map( ( taxonomy ) => (
								<FilterPreview
									key={ taxonomy.slug }
									taxonomy={ taxonomy }
								/>
							) ) }
							{ attributes.showReset && (
								<button
									type="button"
									className="vgtgmb-filters__reset wp-element-button is-style-outline"
								>
									{ __(
										'Clear filters',
										'viget-google-maps-block'
									) }
								</button>
							) }
						</form>
					</Disabled>
				) }
			</div>
		</>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
