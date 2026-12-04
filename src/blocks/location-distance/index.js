import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import { useBlockProps } from '@wordpress/block-editor';
import { Tooltip } from '@wordpress/components';

import metadata from './block.json';
import { formatDistance, getSample } from '../shared/sample';

function Edit( { context } ) {
	return (
		<Tooltip
			text={ __(
				'Shows only after a visitor searches or uses their location.',
				'viget-google-maps-block'
			) }
		>
			<p { ...useBlockProps( { className: 'vgtgmb-card__distance' } ) }>
				{ formatDistance(
					getSample( context ).distance ?? 3,
					context[ 'viget-maps/units' ]
				) }
			</p>
		</Tooltip>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
