import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import {
	InnerBlocks,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';

import metadata from './block.json';

const TEMPLATE = [
	[
		'core/paragraph',
		{
			content: __(
				'No locations match. Try zooming out or clearing filters.',
				'viget-google-maps-block'
			),
		},
	],
];

function Edit() {
	const innerBlocksProps = useInnerBlocksProps(
		useBlockProps( { className: 'vgtgmb-results__empty' } ),
		{ template: TEMPLATE }
	);

	return <div { ...innerBlocksProps } />;
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => (
		<div
			{ ...useBlockProps.save( { className: 'vgtgmb-results__empty' } ) }
		>
			<InnerBlocks.Content />
		</div>
	),
} );
