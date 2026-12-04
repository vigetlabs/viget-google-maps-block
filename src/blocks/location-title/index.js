import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import {
	BlockControls,
	HeadingLevelDropdown,
	InspectorControls,
	useBlockProps,
} from '@wordpress/block-editor';
import { PanelBody, ToggleControl } from '@wordpress/components';

import metadata from './block.json';
import { getSample } from '../shared/sample';

function Edit( { attributes, setAttributes, context } ) {
	const Tag = `h${ attributes.level || 3 }`;

	return (
		<>
			<BlockControls group="block">
				<HeadingLevelDropdown
					options={ [ 2, 3, 4, 5, 6 ] }
					value={ attributes.level || 3 }
					onChange={ ( level ) => setAttributes( { level } ) }
				/>
			</BlockControls>
			<InspectorControls>
				<PanelBody
					title={ __( 'Settings', 'viget-google-maps-block' ) }
				>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Link to the location',
							'viget-google-maps-block'
						) }
						help={ __(
							'Only when the location has its own page.',
							'viget-google-maps-block'
						) }
						checked={ attributes.isLink }
						onChange={ ( isLink ) => setAttributes( { isLink } ) }
					/>
				</PanelBody>
			</InspectorControls>
			<Tag { ...useBlockProps( { className: 'vgtgmb-card__title' } ) }>
				{ getSample( context ).title ||
					__( 'Location name', 'viget-google-maps-block' ) }
			</Tag>
		</>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
