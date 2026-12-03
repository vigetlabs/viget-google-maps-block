import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, TextControl, Placeholder } from '@wordpress/components';

import metadata from './block.json';

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps( {
		className: 'vgtgmb-canvas',
		style: { '--vgtgmb-map-height': attributes.height },
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Map', 'viget-google-maps-block' ) }>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Height', 'viget-google-maps-block' ) }
						help={ __(
							'Any CSS length, like 560px or 70vh.',
							'viget-google-maps-block'
						) }
						value={ attributes.height }
						onChange={ ( height ) => setAttributes( { height } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Accessible name',
							'viget-google-maps-block'
						) }
						help={ __(
							'Read by screen readers. Defaults to “Map of locations”.',
							'viget-google-maps-block'
						) }
						value={ attributes.label }
						onChange={ ( label ) => setAttributes( { label } ) }
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				<Placeholder
					icon="location-alt"
					label={ __( 'Map', 'viget-google-maps-block' ) }
					instructions={ __(
						'The map loads on the site. It isn’t shown in the editor.',
						'viget-google-maps-block'
					) }
					className="vgtgmb-canvas__placeholder"
				/>
			</div>
		</>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
