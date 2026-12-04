import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { useState } from '@wordpress/element';
import {
	PanelBody,
	Placeholder,
	RangeControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';

import metadata from './block.json';
import { editorSettings, useMapAttributes } from '../shared/map';

// Maps Static API image of the map's default view.
function staticMapUrl( { browserKey, mapId }, center, zoom ) {
	const params = new URLSearchParams( {
		center: `${ center?.lat ?? 39.5 },${ center?.lng ?? -98.35 }`,
		zoom: zoom ?? 4,
		size: '640x400',
		scale: 2,
		key: browserKey,
	} );

	if ( mapId && 'DEMO_MAP_ID' !== mapId ) {
		params.set( 'map_id', mapId );
	}

	return `https://maps.googleapis.com/maps/api/staticmap?${ params }`;
}

function Edit( { attributes, setAttributes, clientId } ) {
	const settings = editorSettings();
	const [ map, setMap ] = useMapAttributes( clientId );
	const { features = {}, nearestCount, focusZoom, zoom, center } = map;
	const [ failed, setFailed ] = useState( false );
	const showPreview = !! settings.browserKey && ! failed;
	const blockProps = useBlockProps( {
		className: 'vgtgmb-canvas',
		style: { '--vgtgmb-map-height': attributes.height },
	} );

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Map', 'viget-google-maps-block' ) }>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Height', 'viget-google-maps-block' ) }
						help={ __(
							'Any CSS length, like 560px or 70vh.',
							'viget-google-maps-block'
						) }
						value={ attributes.height }
						onChange={ ( height ) => setAttributes( { height } ) }
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Accessible name',
							'viget-google-maps-block'
						) }
						help={ __(
							'Read by screen readers. Defaults to “Map of locations”.',
							'viget-google-maps-block'
						) }
						value={ attributes.label }
						onChange={ ( label ) => setAttributes( { label } ) }
					/>
				</PanelBody>
				<PanelBody
					title={ __( 'Features', 'viget-google-maps-block' ) }
					initialOpen={ false }
				>
					{ Object.entries( settings.features ).map(
						( [ key, label ] ) => (
							<ToggleControl
								key={ key }
								__nextHasNoMarginBottom
								label={ label }
								disabled={ ! settings.siteFeatures[ key ] }
								help={
									! settings.siteFeatures[ key ]
										? __(
												'Turned off in settings.',
												'viget-google-maps-block'
											)
										: undefined
								}
								checked={
									!! settings.siteFeatures[ key ] &&
									features[ key ] !== false
								}
								onChange={ ( value ) =>
									setMap( {
										features: {
											...features,
											[ key ]: value,
										},
									} )
								}
							/>
						)
					) }
				</PanelBody>

				<PanelBody
					title={ __( 'Map view', 'viget-google-maps-block' ) }
					initialOpen={ false }
				>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						step="any"
						label={ __(
							'Default center latitude',
							'viget-google-maps-block'
						) }
						value={ center?.lat ?? '' }
						onChange={ ( value ) =>
							setMap( {
								center: {
									...center,
									lat: parseFloat( value ) || 0,
								},
							} )
						}
					/>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						step="any"
						label={ __(
							'Default center longitude',
							'viget-google-maps-block'
						) }
						value={ center?.lng ?? '' }
						onChange={ ( value ) =>
							setMap( {
								center: {
									...center,
									lng: parseFloat( value ) || 0,
								},
							} )
						}
					/>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Default zoom',
							'viget-google-maps-block'
						) }
						help={ __(
							'Used when there are no locations to fit.',
							'viget-google-maps-block'
						) }
						min={ 1 }
						max={ 18 }
						value={ zoom }
						onChange={ ( value ) => setMap( { zoom: value } ) }
					/>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Zoom for a single location',
							'viget-google-maps-block'
						) }
						min={ 1 }
						max={ 20 }
						value={ focusZoom }
						onChange={ ( value ) => setMap( { focusZoom: value } ) }
					/>
					<RangeControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Nearest locations shown after a search',
							'viget-google-maps-block'
						) }
						min={ 1 }
						max={ 25 }
						value={ nearestCount }
						onChange={ ( value ) =>
							setMap( { nearestCount: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>
			<div { ...blockProps }>
				{ showPreview ? (
					<figure className="vgtgmb-canvas__preview">
						<img
							src={ staticMapUrl( settings, center, zoom ) }
							alt=""
							onError={ () => setFailed( true ) }
						/>
						<figcaption>
							{ __(
								'Preview of the default view. The live map loads on the site.',
								'viget-google-maps-block'
							) }
						</figcaption>
					</figure>
				) : (
					<Placeholder
						icon="location-alt"
						label={ __( 'Map', 'viget-google-maps-block' ) }
						instructions={ __(
							'The map loads on the site. It isn’t shown in the editor.',
							'viget-google-maps-block'
						) }
						className="vgtgmb-canvas__placeholder"
					/>
				) }
			</div>
		</>
	);
}

registerBlockType( metadata.name, { edit: Edit } );
