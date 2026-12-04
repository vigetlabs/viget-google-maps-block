import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import { RichText, useBlockProps } from '@wordpress/block-editor';

import metadata from './block.json';

function Edit( { attributes, setAttributes } ) {
	return (
		<div { ...useBlockProps( { className: 'vgtgmb-locate' } ) }>
			<RichText
				tagName="span"
				className="vgtgmb-locate__button wp-element-button"
				allowedFormats={ [] }
				withoutInteractiveFormatting
				placeholder={ __(
					'Use my location',
					'viget-google-maps-block'
				) }
				value={ attributes.text }
				onChange={ ( text ) => setAttributes( { text } ) }
			/>
		</div>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
