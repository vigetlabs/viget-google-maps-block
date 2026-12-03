import { registerBlockType } from '@wordpress/blocks';
import { __, sprintf } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, TextControl } from '@wordpress/components';

import metadata from './block.json';

// Mirrors Map::count_templates() so the editor preview matches the front end.
const DEFAULTS = {
	zero: __( 'No locations found', 'viget-google-maps-block' ),
	one: __( 'Showing 1 location', 'viget-google-maps-block' ),
	many: __(
		'Showing {start}–{end} of {total} locations',
		'viget-google-maps-block'
	),
};

const SAMPLE = {
	start: 1,
	end: 10,
	total: 42,
	points: 38,
	areas: 4,
	page: 1,
	pages: 5,
};

const TOKENS = Object.keys( SAMPLE )
	.map( ( token ) => `{${ token }}` )
	.join( ' ' );

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps( { className: 'vgtgmb-count' } );
	const template = attributes.many || DEFAULTS.many;
	const preview = template.replace( /\{(\w+)\}/g, ( match, token ) =>
		token in SAMPLE ? String( SAMPLE[ token ] ) : match
	);

	const fields = {
		zero: __( 'No results', 'viget-google-maps-block' ),
		one: __( 'One result', 'viget-google-maps-block' ),
		many: __( 'Several results', 'viget-google-maps-block' ),
	};

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Count text', 'viget-google-maps-block' ) }
				>
					{ Object.entries( fields ).map( ( [ key, label ] ) => (
						<TextControl
							key={ key }
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ label }
							placeholder={ DEFAULTS[ key ] }
							value={ attributes[ key ] }
							onChange={ ( value ) =>
								setAttributes( { [ key ]: value } )
							}
						/>
					) ) }
					<p className="components-base-control__help">
						{ sprintf(
							/* translators: %s: list of tokens. */
							__(
								'Tokens: %s. Leave blank for the default.',
								'viget-google-maps-block'
							),
							TOKENS
						) }
					</p>
				</PanelBody>
			</InspectorControls>
			<p { ...blockProps }>{ preview }</p>
		</>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
