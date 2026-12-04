import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import {
	InspectorControls,
	RichText,
	useBlockProps,
} from '@wordpress/block-editor';
import { PanelBody, SelectControl } from '@wordpress/components';

import metadata from './block.json';
import { getSample } from '../shared/sample';

const TYPES = {
	phone: { label: __( 'Phone', 'viget-google-maps-block' ) },
	email: { label: __( 'Email', 'viget-google-maps-block' ) },
	website: {
		label: __( 'Website', 'viget-google-maps-block' ),
		text: __( 'Website', 'viget-google-maps-block' ),
	},
	directions: {
		label: __( 'Directions', 'viget-google-maps-block' ),
		text: __( 'Directions', 'viget-google-maps-block' ),
	},
};

function Edit( { attributes, setAttributes, context } ) {
	const type = TYPES[ attributes.type ] || TYPES.website;
	const sample = getSample( context );
	// The placeholder shows what each result displays unless text is typed here.
	const placeholder = type.text || sample[ attributes.type ] || type.label;

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Settings', 'viget-google-maps-block' ) }
				>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Link to', 'viget-google-maps-block' ) }
						value={ attributes.type }
						options={ Object.entries( TYPES ).map(
							( [ value, option ] ) => ( {
								value,
								label: option.label,
							} )
						) }
						onChange={ ( value ) =>
							setAttributes( { type: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<p
				{ ...useBlockProps( {
					className: `vgtgmb-card__link vgtgmb-card__${ attributes.type }`,
				} ) }
			>
				<RichText
					tagName="span"
					allowedFormats={ [] }
					withoutInteractiveFormatting
					placeholder={ placeholder }
					value={ attributes.text }
					onChange={ ( text ) => setAttributes( { text } ) }
				/>
			</p>
		</>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	variations: Object.entries( TYPES ).map( ( [ name, { label } ] ) => ( {
		name,
		title: label,
		attributes: { type: name },
		isActive: [ 'type' ],
		scope: [ 'inserter', 'transform' ],
	} ) ),
} );
