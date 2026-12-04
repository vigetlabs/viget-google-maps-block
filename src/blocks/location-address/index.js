import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';

import metadata from './block.json';
import { getSample } from '../shared/sample';

function Edit( { context } ) {
	const lines = getSample( context ).address || [];

	return (
		<address { ...useBlockProps( { className: 'vgtgmb-card__address' } ) }>
			{ lines.map( ( line, index ) => (
				<span key={ index }>
					{ index > 0 && <br /> }
					{ line }
				</span>
			) ) }
		</address>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
