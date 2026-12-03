import { registerBlockType } from '@wordpress/blocks';
import { __, sprintf } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, ToggleControl, Placeholder } from '@wordpress/components';

import metadata from './block.json';

function Edit( { attributes, setAttributes, context } ) {
	const blockProps = useBlockProps( { className: 'vgtgmb-filters' } );
	const taxonomies = context[ 'viget-maps/filterTaxonomies' ] || [];
	const facetwp = context[ 'viget-maps/useFacetWP' ];

	let instructions = sprintf(
		/* translators: %s: taxonomy names. */
		__( 'Dropdowns for: %s', 'viget-google-maps-block' ),
		taxonomies.join( ', ' )
	);

	if ( facetwp ) {
		instructions = __(
			'FacetWP is on for this map, so this block is hidden. Use FacetWP facet blocks instead.',
			'viget-google-maps-block'
		);
	} else if ( ! taxonomies.length ) {
		instructions = __(
			'Choose taxonomies under Filters on the Map block.',
			'viget-google-maps-block'
		);
	}

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Filters', 'viget-google-maps-block' ) }>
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
				<Placeholder
					icon="filter"
					label={ __( 'Map Filters', 'viget-google-maps-block' ) }
					instructions={ instructions }
				/>
			</div>
		</>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
