import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import {
	InspectorControls,
	useBlockProps,
	HeadingLevelDropdown,
	BlockControls,
} from '@wordpress/block-editor';
import { PanelBody, ToggleControl, Disabled } from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';

import metadata from './block.json';

function Edit( { attributes, setAttributes } ) {
	const blockProps = useBlockProps( { className: 'vgtgmb-results' } );

	return (
		<>
			<BlockControls group="block">
				<HeadingLevelDropdown
					options={ [ 2, 3, 4, 5, 6 ] }
					value={ attributes.headingLevel }
					onChange={ ( headingLevel ) =>
						setAttributes( { headingLevel } )
					}
				/>
			</BlockControls>
			<InspectorControls>
				<PanelBody title={ __( 'Results', 'viget-google-maps-block' ) }>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Show result count',
							'viget-google-maps-block'
						) }
						help={ __(
							'A hidden count is still announced to screen readers.',
							'viget-google-maps-block'
						) }
						checked={ attributes.showCount }
						onChange={ ( value ) =>
							setAttributes( { showCount: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				<Disabled>
					<ServerSideRender
						block={ metadata.name }
						attributes={ attributes }
						skipBlockSupportAttributes
					/>
				</Disabled>
			</div>
		</>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
