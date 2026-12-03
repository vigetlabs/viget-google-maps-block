import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import {
	InspectorControls,
	useBlockProps,
	RichText,
} from '@wordpress/block-editor';
import { PanelBody, TextControl, ToggleControl } from '@wordpress/components';

import metadata from './block.json';

function Edit( { attributes, setAttributes } ) {
	const { label, placeholder, buttonText, showLabel } = attributes;
	const blockProps = useBlockProps( { className: 'vgtgmb-search' } );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Search', 'viget-google-maps-block' ) }>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Show label', 'viget-google-maps-block' ) }
						help={ __(
							'A hidden label is still read by screen readers.',
							'viget-google-maps-block'
						) }
						checked={ showLabel }
						onChange={ ( value ) =>
							setAttributes( { showLabel: value } )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Placeholder', 'viget-google-maps-block' ) }
						value={ placeholder }
						placeholder={ __(
							'City, address or postal code',
							'viget-google-maps-block'
						) }
						onChange={ ( value ) =>
							setAttributes( { placeholder: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				<div className="vgtgmb-search__form">
					<RichText
						tagName="label"
						className={ `vgtgmb-search__label${ showLabel ? '' : ' is-hidden-label' }` }
						value={ label }
						placeholder={ __(
							'Find locations near',
							'viget-google-maps-block'
						) }
						onChange={ ( value ) =>
							setAttributes( { label: value } )
						}
						allowedFormats={ [] }
					/>
					<div className="vgtgmb-search__controls">
						<input
							type="search"
							className="vgtgmb-search__input"
							placeholder={
								placeholder ||
								__(
									'City, address or postal code',
									'viget-google-maps-block'
								)
							}
							disabled
						/>
						<RichText
							tagName="span"
							className="vgtgmb-search__submit wp-element-button"
							value={ buttonText }
							placeholder={ __(
								'Search',
								'viget-google-maps-block'
							) }
							onChange={ ( value ) =>
								setAttributes( { buttonText: value } )
							}
							allowedFormats={ [] }
						/>
					</div>
				</div>
			</div>
		</>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
