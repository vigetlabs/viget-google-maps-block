import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import {
	BlockControls,
	HeadingLevelDropdown,
	InnerBlocks,
	InspectorControls,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	PanelBody,
	RangeControl,
	SelectControl,
	ToggleControl,
} from '@wordpress/components';

import metadata from './block.json';
import { useMapAttributes } from '../shared/map';

export const TEMPLATE = [
	[ 'viget-maps/location-template' ],
	[ 'viget-maps/map-no-results' ],
];

function Edit( { attributes, setAttributes, clientId } ) {
	const [ map, setMap ] = useMapAttributes( clientId );
	const { perPage, units } = map;
	const blockProps = useBlockProps( {
		className: attributes.scroll
			? 'vgtgmb-results is-scrollable'
			: 'vgtgmb-results',
	} );
	const innerBlocksProps = useInnerBlocksProps( blockProps, {
		template: TEMPLATE,
		renderAppender: false,
	} );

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
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Results per page',
							'viget-google-maps-block'
						) }
						min={ 1 }
						max={ 100 }
						value={ perPage }
						onChange={ ( value ) => setMap( { perPage: value } ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Distance units',
							'viget-google-maps-block'
						) }
						value={ units }
						options={ [
							{
								value: '',
								label: __(
									'Site default',
									'viget-google-maps-block'
								),
							},
							{
								value: 'mi',
								label: __( 'Miles', 'viget-google-maps-block' ),
							},
							{
								value: 'km',
								label: __(
									'Kilometers',
									'viget-google-maps-block'
								),
							},
						] }
						onChange={ ( value ) => setMap( { units: value } ) }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Scroll inside the map’s height',
							'viget-google-maps-block'
						) }
						help={ __(
							'For results beside the map. Turn off for results below it.',
							'viget-google-maps-block'
						) }
						checked={ attributes.scroll }
						onChange={ ( scroll ) => setAttributes( { scroll } ) }
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...innerBlocksProps } />
		</>
	);
}

registerBlockType( metadata.name, {
	edit: Edit,
	save: () => <InnerBlocks.Content />,
} );
