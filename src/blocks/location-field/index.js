import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { PanelBody, SelectControl, TextControl } from '@wordpress/components';
import { useState } from '@wordpress/element';

import metadata from './block.json';
import { getSample } from '../shared/sample';

const CUSTOM = '__custom';

function Edit( { attributes, setAttributes, context } ) {
	const { key, prefix, suffix } = attributes;
	const fields = window.vgtgmbBlockEditor?.fields || [];
	const known = fields.some( ( field ) => field.key === key );
	const [ custom, setCustom ] = useState( !! key && ! known );
	const isCustom = custom || ( !! key && ! known );
	const sample = getSample( context );
	const found = sample[ key ] ?? sample.fields?.[ key ];
	const sampleValue =
		[ 'string', 'number' ].includes( typeof found ) && '' !== found
			? found
			: `{${ key }}`;

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Settings', 'viget-google-maps-block' ) }
				>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Field', 'viget-google-maps-block' ) }
						value={ isCustom ? CUSTOM : key }
						options={ [
							{
								value: '',
								label: __(
									'Choose a field',
									'viget-google-maps-block'
								),
							},
							...fields.map( ( field ) => ( {
								value: field.key,
								label: field.label,
							} ) ),
							{
								value: CUSTOM,
								label: __(
									'Other (enter a key)',
									'viget-google-maps-block'
								),
							},
						] }
						onChange={ ( value ) => {
							setCustom( CUSTOM === value );
							setAttributes( {
								key: CUSTOM === value ? '' : value,
							} );
						} }
					/>
					{ isCustom && (
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Key', 'viget-google-maps-block' ) }
							help={ __(
								'A key in the location data, such as one added with the vgtgmb_location filter.',
								'viget-google-maps-block'
							) }
							value={ key }
							onChange={ ( value ) =>
								setAttributes( { key: value } )
							}
						/>
					) }
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Text before', 'viget-google-maps-block' ) }
						value={ prefix }
						onChange={ ( value ) =>
							setAttributes( { prefix: value } )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Text after', 'viget-google-maps-block' ) }
						value={ suffix }
						onChange={ ( value ) =>
							setAttributes( { suffix: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<p
				{ ...useBlockProps( {
					className: 'vgtgmb-card__field',
				} ) }
			>
				{ prefix }
				{ key
					? sampleValue
					: __( 'Choose a field', 'viget-google-maps-block' ) }
				{ suffix }
			</p>
		</>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
