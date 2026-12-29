/**
 * WordPress 7.2 DataViews entity action module for PressWOW Bulk Edit.
 */

const SCRIPT_MODULE_ID = 'presswow-bulkedit/entity-actions';

export function getEditorBaseUrl( doc ) {
	const root =
		doc || ( typeof document !== 'undefined' ? document : undefined );
	const raw = root?.getElementById(
		`wp-script-module-data-${ SCRIPT_MODULE_ID }`
	)?.textContent;
	if ( raw ) {
		try {
			const editorUrl = JSON.parse( raw )?.editorUrl;
			if ( typeof editorUrl === 'string' && editorUrl ) {
				return editorUrl;
			}
		} catch {
			// Fall back to relative admin path.
		}
	}
	return 'tools.php?page=pwbulk-editor';
}

export function buildBulkEditUrl( items, baseUrl ) {
	if ( ! Array.isArray( items ) || ! items.length ) {
		return null;
	}
	const ids = items
		.map( ( item ) => Number.parseInt( item?.id, 10 ) )
		.filter( ( id ) => Number.isFinite( id ) && id > 0 );
	if ( ! ids.length ) {
		return null;
	}

	const origin =
		typeof window !== 'undefined' && window.location?.origin
			? window.location.origin
			: 'http://localhost';
	const url = new URL( baseUrl || getEditorBaseUrl(), origin );
	url.searchParams.set( 'page', 'pwbulk-editor' );
	url.searchParams.set(
		'pwbulk_type',
		typeof items[ 0 ]?.type === 'string' && items[ 0 ].type
			? items[ 0 ].type
			: 'post'
	);
	url.searchParams.set( 'post_ids', ids.join( ',' ) );
	return url.toString();
}

export const openInBulkEditAction = {
	isEligible( item ) {
		const id = Number.parseInt( item?.id, 10 );
		return Number.isFinite( id ) && id > 0 && item?.status !== 'trash';
	},
	callback( items, { onActionPerformed, navigate } = {} ) {
		const targetUrl = buildBulkEditUrl( items, getEditorBaseUrl() );
		if ( ! targetUrl ) {
			return;
		}
		onActionPerformed?.( items );
		if ( typeof navigate === 'function' ) {
			navigate( targetUrl );
		} else {
			window?.location?.assign( targetUrl );
		}
	},
};

export default {
	'presswow-bulkedit/open-in-bulk-edit': openInBulkEditAction,
};
