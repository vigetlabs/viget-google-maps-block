import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import {
	InnerBlocks,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';

import metadata from './block.json';

function Edit( { clientId } ) {
	const hasBlocks = useSelect(
		( select ) =>
			select( 'core/block-editor' ).getBlockCount( clientId ) > 0,
		[ clientId ]
	);
	const blockProps = useBlockProps( { className: 'vgtgmb-info-window' } );
	const innerBlocksProps = useInnerBlocksProps(
		{ className: 'vgtgmb-card vgtgmb-info' },
		{ renderAppender: InnerBlocks.ButtonBlockAppender }
	);

	return (
		<div { ...blockProps }>
			<p className="vgtgmb-info-window__label">
				{ __( 'Map Info Window', 'viget-google-maps-block' ) }
			</p>
			<p className="vgtgmb-info-window__help">
				{ hasBlocks
					? __(
							'Opens when a visitor clicks a map marker.',
							'viget-google-maps-block'
						)
					: __(
							'Opens when a visitor clicks a map marker and shows the result card. Add a Location Result to design a different one.',
							'viget-google-maps-block'
						) }
			</p>
			<div { ...innerBlocksProps } />
		</div>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => <InnerBlocks.Content />,
} );
