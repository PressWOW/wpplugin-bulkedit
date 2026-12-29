import actions, {
	buildBulkEditUrl,
	getEditorBaseUrl,
	openInBulkEditAction,
} from '../../assets/js/entity-actions';

describe( 'PressWOW Bulk Edit entity actions module', () => {
	afterEach( () => {
		document.body.innerHTML = '';
		jest.restoreAllMocks();
	} );

	test( 'exports the open-in-bulk-edit action keyed by its WP action ID', () => {
		expect( actions[ 'presswow-bulkedit/open-in-bulk-edit' ] ).toBe(
			openInBulkEditAction
		);
	} );

	test( 'isEligible allows non-trashed items with positive numeric IDs', () => {
		expect(
			openInBulkEditAction.isEligible( {
				id: 42,
				type: 'post',
				status: 'publish',
			} )
		).toBe( true );
		expect(
			openInBulkEditAction.isEligible( {
				id: 42,
				type: 'post',
				status: 'trash',
			} )
		).toBe( false );
		expect( openInBulkEditAction.isEligible( { id: 0 } ) ).toBe( false );
		expect( openInBulkEditAction.isEligible( null ) ).toBe( false );
	} );

	test( 'getEditorBaseUrl reads script module JSON data or falls back', () => {
		expect( getEditorBaseUrl( document ) ).toBe(
			'tools.php?page=pwbulk-editor'
		);

		const script = document.createElement( 'script' );
		script.type = 'application/json';
		script.id = 'wp-script-module-data-presswow-bulkedit/entity-actions';
		script.textContent = JSON.stringify( {
			editorUrl:
				'https://example.test/wp-admin/tools.php?page=pwbulk-editor',
		} );
		document.body.appendChild( script );

		expect( getEditorBaseUrl( document ) ).toBe(
			'https://example.test/wp-admin/tools.php?page=pwbulk-editor'
		);

		script.textContent = '{invalid json';
		expect( getEditorBaseUrl( document ) ).toBe(
			'tools.php?page=pwbulk-editor'
		);
	} );

	test( 'buildBulkEditUrl constructs single and bulk item URLs cleanly', () => {
		const single = buildBulkEditUrl(
			[ { id: 12, type: 'page' } ],
			'https://example.test/wp-admin/tools.php?page=pwbulk-editor'
		);
		expect( single ).toBe(
			'https://example.test/wp-admin/tools.php?page=pwbulk-editor&pwbulk_type=page&post_ids=12'
		);

		const bulk = buildBulkEditUrl(
			[
				{ id: 7, type: 'attachment' },
				{ id: 9, type: 'attachment' },
			],
			'https://example.test/wp-admin/tools.php?page=pwbulk-editor'
		);
		expect( bulk ).toBe(
			'https://example.test/wp-admin/tools.php?page=pwbulk-editor&pwbulk_type=attachment&post_ids=7%2C9'
		);

		expect(
			buildBulkEditUrl(
				[],
				'https://example.test/wp-admin/tools.php?page=pwbulk-editor'
			)
		).toBeNull();
	} );

	test( 'callback navigates and notifies onActionPerformed', () => {
		const script = document.createElement( 'script' );
		script.type = 'application/json';
		script.id = 'wp-script-module-data-presswow-bulkedit/entity-actions';
		script.textContent = JSON.stringify( {
			editorUrl:
				'https://example.test/wp-admin/tools.php?page=pwbulk-editor',
		} );
		document.body.appendChild( script );

		const navigate = jest.fn();
		const onActionPerformed = jest.fn();
		const items = [ { id: 15, type: 'post' } ];

		openInBulkEditAction.callback( items, {
			onActionPerformed,
			navigate,
		} );

		expect( onActionPerformed ).toHaveBeenCalledWith( items );
		expect( navigate ).toHaveBeenCalledWith(
			'https://example.test/wp-admin/tools.php?page=pwbulk-editor&pwbulk_type=post&post_ids=15'
		);
	} );
} );
