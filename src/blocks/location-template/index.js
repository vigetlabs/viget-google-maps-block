import { registerBlockType } from '@wordpress/blocks';
import {
	BlockContextProvider,
	InnerBlocks,
	useBlockProps,
	useInnerBlocksProps,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis -- Core Post Template uses it for the same previews.
	__experimentalUseBlockPreview as useBlockPreview,
} from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { memo } from '@wordpress/element';

import metadata from './block.json';
import { SAMPLE_CONTEXT } from '../shared/sample';
import { RESULT_TEMPLATE } from '../shared/templates';

function EditableCard( { className } ) {
	const innerBlocksProps = useInnerBlocksProps(
		{ className },
		{ template: RESULT_TEMPLATE, __unstableDisableLayoutClassNames: true }
	);

	return <div { ...innerBlocksProps } />;
}

// Read-only copies that show the first card's design with other locations.
const PreviewCard = memo( function Preview( { blocks, className } ) {
	return <div { ...useBlockPreview( { blocks, props: { className } } ) } />;
} );

function Edit( { attributes, clientId } ) {
	const blocks = useSelect(
		( select ) => select( 'core/block-editor' ).getBlocks( clientId ),
		[ clientId ]
	);
	const count = Math.max( window.vgtgmbBlockEditor?.samples?.length || 1, 1 );
	const custom = ( attributes.className || '' ).split( ' ' );
	const blockProps = useBlockProps( {
		className: 'vgtgmb-results__list',
	} );

	// The custom class belongs on each card, not the list.
	blockProps.className = blockProps.className
		.split( ' ' )
		.filter( ( name ) => ! custom.includes( name ) )
		.join( ' ' );

	const cardClass = [ 'vgtgmb-card vgtgmb-card--results', ...custom ]
		.join( ' ' )
		.trim();

	return (
		<ul { ...blockProps }>
			{ Array.from( { length: count }, ( _, index ) => (
				<BlockContextProvider
					key={ index }
					value={ { [ SAMPLE_CONTEXT ]: index } }
				>
					{ 0 === index ? (
						<li className="vgtgmb-results__item">
							<EditableCard className={ cardClass } />
						</li>
					) : (
						<li
							className="vgtgmb-results__item is-preview"
							aria-hidden="true"
							style={ { pointerEvents: 'none' } }
						>
							<PreviewCard
								blocks={ blocks }
								className={ cardClass }
							/>
						</li>
					) }
				</BlockContextProvider>
			) ) }
		</ul>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => <InnerBlocks.Content />,
} );
