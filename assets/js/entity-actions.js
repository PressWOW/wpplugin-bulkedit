/**
 * WordPress 7.2 DataViews entity action module for PressWOW Bulk Edit.
 *
 * Registers the client-side callbacks for `presswow-bulkedit/open-in-bulk-edit`.
 */

const SCRIPT_MODULE_ID = 'presswow-bulkedit/entity-actions';

/**
 * Resolve the Bulk Edit base URL injected by WordPress script module data.
 *
 * @param {Document} [doc] Optional document reference for testing.
 * @return {string} Bulk Edit admin page URL.
 */
export function getEditorBaseUrl( doc ) {
	const root =
		doc || ( typeof document !== 'undefined' ? document : undefined );
	const dataNode = root?.getElementById(
		`wp-script-module-data-${ SCRIPT_MODULE_ID }`
	);

	if ( dataNode?.textContent ) {
		try {
			const parsed = JSON.parse( dataNode.textContent );
			if (
				parsed &&
				typeof parsed.editorUrl === 'string' &&
				parsed.editorUrl
			) {
				return parsed.editorUrl;
			}
		} catch {
			// Fall back to relative admin path when script data cannot be parsed.
		}
	}

	return 'tools.php?page=pwbulk-editor';
}

/**
 * Build a Bulk Edit URL targeting one or more selected items.
 *
 * @param {Array<Object>} items   Selected DataViews post records.
 * @param {string}        baseUrl Base admin URL for Bulk Edit.
 * @return {string|null} Navigation URL, or null when no valid post IDs exist.
 */
export function buildBulkEditUrl( items, baseUrl ) {
	if ( ! Array.isArray( items ) || items.length === 0 ) {
		return null;
	}

	const ids = items
		.map( ( item ) => Number.parseInt( item?.id, 10 ) )
		.filter( ( id ) => Number.isFinite( id ) && id > 0 );

	if ( ids.length === 0 ) {
		return null;
	}

	const firstType =
		typeof items[ 0 ]?.type === 'string' && items[ 0 ].type
			? items[ 0 ].type
			: 'post';

	const url = new URL(
		baseUrl || getEditorBaseUrl(),
		typeof window !== 'undefined' && window.location?.origin
			? window.location.origin
			: 'http://localhost'
	);

	url.searchParams.set( 'page', 'pwbulk-editor' );
	url.searchParams.set( 'pwbulk_type', firstType );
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

		if ( typeof onActionPerformed === 'function' ) {
			onActionPerformed( items );
		}

		if ( typeof navigate === 'function' ) {
			navigate( targetUrl );
			return;
		}

		if ( typeof window !== 'undefined' && window.location ) {
			window.location.assign( targetUrl );
		}
	},
};

export default {
	'presswow-bulkedit/open-in-bulk-edit': openInBulkEditAction,
};
