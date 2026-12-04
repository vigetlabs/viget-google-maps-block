import { store as blockEditorStore } from '@wordpress/block-editor';
import { useDispatch, useSelect } from '@wordpress/data';

// Settings for the whole map live on the Location Map block; child blocks edit them there.
export function useMapAttributes( clientId ) {
	const { mapId, attributes } = useSelect(
		( select ) => {
			const editor = select( blockEditorStore );
			const id = editor.getBlockParentsByBlockName(
				clientId,
				'viget-maps/map'
			)[ 0 ];

			return {
				mapId: id,
				attributes: id ? editor.getBlockAttributes( id ) : {},
			};
		},
		[ clientId ]
	);
	const { updateBlockAttributes } = useDispatch( blockEditorStore );

	return [
		attributes || {},
		( values ) => mapId && updateBlockAttributes( mapId, values ),
	];
}

export const editorSettings = () =>
	window.vgtgmbBlockEditor || {
		postTypes: [],
		features: {},
		siteFeatures: {},
		facetwp: false,
		units: 'mi',
		samples: [],
		fields: [],
		browserKey: '',
		mapId: '',
	};
