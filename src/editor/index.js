/**
 * Location fields in the editor sidebar for map post types.
 */
import { __, sprintf } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import { useSelect } from '@wordpress/data';
import { useEntityProp } from '@wordpress/core-data';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import {
	BaseControl,
	ComboboxControl,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';

import AddressAutocomplete from './autocomplete';

const settings = window.vgtgmbEditor || {};

function LocationPanel() {
	const postType = useSelect(
		( select ) => select( editorStore ).getCurrentPostType(),
		[]
	);
	const [ meta, setMeta ] = useEntityProp( 'postType', postType, 'meta' );

	if ( ! meta || ! settings.fields ) {
		return null;
	}

	const keys = settings.fields;
	const value = ( field ) => meta[ keys[ field ] ] ?? '';
	const update = ( changes ) => {
		const next = {};

		Object.entries( changes ).forEach( ( [ field, fieldValue ] ) => {
			next[ keys[ field ] ] = fieldValue;
		} );

		setMeta( { ...meta, ...next } );
	};

	const country = value( 'country' ) || 'US';
	const subdivisions = settings.subdivisions?.[ country ] || {};
	const regionLabel =
		country === 'CA'
			? __( 'Province or territory', 'viget-google-maps-block' )
			: __( 'State', 'viget-google-maps-block' );
	const geo = meta[ settings.geoKey ] || {};
	const status = geo.status
		? settings.statusLabels?.[ geo.status ] || geo.status
		: settings.statusLabels?.unplaced;

	const text = ( field, label, extra = {} ) => (
		<TextControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			value={ value( field ) }
			onChange={ ( fieldValue ) => update( { [ field ]: fieldValue } ) }
			{ ...extra }
		/>
	);

	return (
		<PluginDocumentSettingPanel
			name="vgtgmb-location"
			title={ __( 'Location', 'viget-google-maps-block' ) }
			className="vgtgmb-location-panel"
		>
			<div
				className="vgtgmb-location-fields"
				style={ { display: 'grid', gap: '16px' } }
			>
				{ settings.autocomplete ? (
					<AddressAutocomplete
						apiKey={ settings.autocomplete }
						country={ country }
						onSelect={ update }
					/>
				) : null }
				{ text(
					'street',
					__( 'Street address', 'viget-google-maps-block' ),
					{
						help: __(
							'PO boxes aren’t pinned. They show in results for their city.',
							'viget-google-maps-block'
						),
					}
				) }
				{ text(
					'line2',
					__( 'Address line 2', 'viget-google-maps-block' )
				) }
				{ text( 'city', __( 'City', 'viget-google-maps-block' ) ) }
				{ Object.keys( subdivisions ).length ? (
					<ComboboxControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ regionLabel }
						value={ value( 'region' ) }
						options={ Object.entries( subdivisions ).map(
							( [ code, name ] ) => ( {
								value: code,
								label: name,
							} )
						) }
						onChange={ ( region ) =>
							update( { region: region || '' } )
						}
					/>
				) : (
					text(
						'region',
						__( 'State or province', 'viget-google-maps-block' )
					)
				) }
				{ text(
					'postal',
					__( 'Postal code', 'viget-google-maps-block' )
				) }
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Country', 'viget-google-maps-block' ) }
					value={ value( 'country' ) }
					options={ [
						{
							value: '',
							label: __( '—', 'viget-google-maps-block' ),
						},
						...Object.entries( settings.countries || {} ).map(
							( [ code, name ] ) => ( {
								value: code,
								label: name,
							} )
						),
					] }
					onChange={ ( fieldValue ) =>
						update( { country: fieldValue } )
					}
				/>
				{ text( 'phone', __( 'Phone', 'viget-google-maps-block' ), {
					type: 'tel',
				} ) }
				{ text( 'email', __( 'Email', 'viget-google-maps-block' ), {
					type: 'email',
				} ) }
				{ text( 'website', __( 'Website', 'viget-google-maps-block' ), {
					type: 'url',
				} ) }

				<BaseControl
					__nextHasNoMarginBottom
					id="vgtgmb-coordinates"
					label={ __( 'Pin location', 'viget-google-maps-block' ) }
					help={ __(
						'Set both to place the pin by hand. These are never overwritten by geocoding.',
						'viget-google-maps-block'
					) }
				>
					<div
						className="vgtgmb-location-fields"
						style={ { display: 'grid', gap: '8px' } }
					>
						{ text(
							'lat',
							__( 'Latitude', 'viget-google-maps-block' ),
							{ type: 'number', step: 'any', min: -90, max: 90 }
						) }
						{ text(
							'lng',
							__( 'Longitude', 'viget-google-maps-block' ),
							{ type: 'number', step: 'any', min: -180, max: 180 }
						) }
					</div>
				</BaseControl>

				<Notice
					status={ geo.status === 'failed' ? 'warning' : 'info' }
					isDismissible={ false }
				>
					{ sprintf(
						/* translators: %s: map status, e.g. "Pinned". */
						__( 'Map: %s', 'viget-google-maps-block' ),
						status
					) }
					{ geo.error ? ` — ${ geo.error }` : '' }
					{ geo.lat !== undefined &&
					geo.lng !== undefined &&
					geo.precision === 'point'
						? ` (${ Number( geo.lat ).toFixed( 5 ) }, ${ Number( geo.lng ).toFixed( 5 ) })`
						: '' }
				</Notice>
			</div>
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'vgtgmb-location', { render: LocationPanel } );
