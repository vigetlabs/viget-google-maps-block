import { registerBlockType } from '@wordpress/blocks';
import {
	InnerBlocks,
	store as blockEditorStore,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';

import metadata from './block.json';
import { RESULT_FIELDS } from '../shared/templates';

function Edit( { clientId } ) {
	const inInfoWindow = useSelect(
		( select ) =>
			select( blockEditorStore ).getBlockParentsByBlockName(
				clientId,
				'viget-maps/map-info-window'
			).length > 0,
		[ clientId ]
	);
	const blockProps = useBlockProps( {
		className: `vgtgmb-result vgtgmb-result--${
			inInfoWindow ? 'info-window' : 'results'
		}`,
	} );

	return (
		<div
			{ ...useInnerBlocksProps( blockProps, {
				template: RESULT_FIELDS,
			} ) }
		/>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => <InnerBlocks.Content />,
} );
