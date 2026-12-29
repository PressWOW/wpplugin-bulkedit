/**
 * PressWOW Bulk Edit admin E2E tests.
 *
 * @package PressWOW\BulkEdit\Tests
 */

const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

test.describe( 'PressWOW Bulk Edit admin editor', () => {
	let pageErrors = [];
	let failedAssets = [];

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'presswow-bulk-edit' );
	} );

	test.beforeEach( async ( { page, requestUtils } ) => {
		pageErrors = [];
		failedAssets = [];

		page.on( 'pageerror', ( error ) => pageErrors.push( error.message ) );
		page.on( 'response', ( response ) => {
			const url = response.url();
			const status = response.status();
			const isAsset =
				url.includes( '/presswow-bulkedit/assets/' ) ||
				/\.(?:js|css)(?:\?|$)/.test( url );

			if ( ( isAsset && status >= 400 ) || ( url.includes( '/wp-json/pwbulk/' ) && status >= 500 ) ) {
				failedAssets.push( `${ status } ${ url }` );
			}
		} );

		await requestUtils.rest( { method: 'POST', path: '/pwbulk-test/v1/reset' } );
	} );

	test.afterEach( async () => {
		expect( pageErrors, 'Unexpected uncaught page errors' ).toEqual( [] );
		expect( failedAssets, 'Unexpected failed asset or 5xx responses' ).toEqual( [] );
	} );

	async function createCategory( requestUtils, name ) {
		return requestUtils.rest( { method: 'POST', path: '/wp/v2/categories', data: { name } } );
	}

	async function createPage( requestUtils, data ) {
		return requestUtils.rest( { method: 'POST', path: '/wp/v2/pages', data: { status: 'publish', ...data } } );
	}

	function editorPath( postType, fields = [], extra = '' ) {
		const fieldParams = fields.length
			? `&${ fields.map( ( f ) => `fields[]=${ encodeURIComponent( f ) }` ).join( '&' ) }`
			: '';
		return `tools.php?page=pwbulk-editor&pwbulk_type=${ postType }${ extra ? `&${ extra }` : '' }${ fieldParams }`;
	}

	const fieldLocator = ( page, postId, fieldKey ) =>
		page.locator( `.pwbulk-field[data-post-id="${ postId }"][data-field-key="${ fieldKey }"]` );

	const cellLocator = ( page, postId, fieldKey ) =>
		page.locator( `tr[data-post-id="${ postId }"] td[data-field-key="${ fieldKey }"]` );

	async function waitForUpdate( page, fieldKey, action, status = 200 ) {
		const responsePromise = page.waitForResponse( ( response ) => {
			const req = response.request();
			return (
				req.method() === 'POST' &&
				response.url().includes( '/wp-json/pwbulk/v1/update' ) &&
				response.status() === status &&
				( req.postData() || '' ).includes( `"field_key":"${ fieldKey }"` )
			);
		} );
		await action();
		return responsePromise;
	}

	async function saveAndExpectSuccess( page, postId, fieldKey, action ) {
		const response = await waitForUpdate( page, fieldKey, action );
		expect( response.ok() ).toBe( true );
		await expect( cellLocator( page, postId, fieldKey ) ).toHaveClass( /pwbulk-field--success/ );
	}

	async function saveAndExpectError( page, postId, fieldKey, action ) {
		await waitForUpdate( page, fieldKey, action, 400 );
		await expect( cellLocator( page, postId, fieldKey ) ).toHaveClass( /pwbulk-field--error/ );
	}

	async function getPostState( requestUtils, postId ) {
		return requestUtils.rest( { path: `/pwbulk-e2e/v1/post-state/${ postId }` } );
	}

	async function logInAs( page, user ) {
		await page.context().clearCookies();
		await page.goto( '/wp-login.php' );
		const response = await page.request.post( '/wp-login.php', {
			form: {
				log: user.username,
				pwd: user.password,
				'wp-submit': 'Log In',
				redirect_to: '/wp-admin/',
				testcookie: '1',
			},
		} );
		expect( response.status() ).toBeLessThan( 400 );
		await page.goto( '/wp-admin/' );
		await expect( page.locator( '#wpadminbar' ) ).toBeVisible();
	}

	function createTempPng() {
		const filePath = path.join( os.tmpdir(), `pwbulk-e2e-${ Date.now() }.png` );
		fs.writeFileSync(
			filePath,
			Buffer.from( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=', 'base64' )
		);
		return filePath;
	}

	test( 'saves title and renders Quick View with and without active title column', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			status: 'publish',
			title: 'Bulk Edit Before',
			content: '<h2>Preview Heading</h2><p>Preview body.</p>',
		} );

		await admin.visitAdminPage( editorPath( 'post' ) );
		await expect( page.locator( `tr[data-post-id="${ post.id }"]` ) ).toBeVisible();

		await saveAndExpectSuccess( page, post.id, 'post_title', async () => {
			const input = fieldLocator( page, post.id, 'post_title' );
			await input.fill( 'Bulk Edit After' );
			await input.blur();
		} );

		const updated = await requestUtils.rest( { path: `/wp/v2/posts/${ post.id }`, params: { context: 'edit' } } );
		expect( updated.title.raw ).toBe( 'Bulk Edit After' );

		// Quick View omits redundant title when post_title column is active.
		const row = page.locator( `tr[data-post-id="${ post.id }"]` );
		await row.hover();
		await row.locator( '.pwbulk-quick-view-trigger' ).click();
		await expect( page.locator( '.pwbulk-quick-view__title' ) ).toHaveCount( 0 );
		await expect( page.locator( '.pwbulk-quick-view__content' ) ).toContainText( 'Preview Heading' );

		// Quick View renders the post title when post_title column is hidden.
		await admin.visitAdminPage( editorPath( 'post', [ 'post_excerpt' ] ) );
		const hiddenTitleRow = page.locator( `tr[data-post-id="${ post.id }"]` );
		await hiddenTitleRow.hover();
		await hiddenTitleRow.locator( '.pwbulk-quick-view-trigger' ).click();
		await expect( page.locator( '.pwbulk-quick-view__title' ) ).toContainText( 'Bulk Edit After' );
		await expect( page.locator( '.pwbulk-quick-view__content' ) ).toContainText( 'Preview Heading' );
	} );

	test( 'saves core post fields including author and hierarchical category popover', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const category = await createCategory( requestUtils, `Bulk Category ${ Date.now() }` );
		const secondAuthor = await requestUtils.createUser( {
			username: `pwbulksecond${ Date.now() }`,
			email: `pwbulksecond${ Date.now() }@example.com`,
			password: 'password',
			roles: [ 'editor' ],
		} );
		const post = await requestUtils.createPost( {
			status: 'publish',
			title: 'Core Fields Target',
			excerpt: 'Before excerpt',
			slug: 'core-fields-before',
			date: '2026-01-02T09:00:00',
		} );

		await admin.visitAdminPage(
			editorPath( 'post', [ 'post_excerpt', 'post_date', 'post_status', 'post_author', 'post_name', 'category', 'post_tag' ] )
		);

		await saveAndExpectSuccess( page, post.id, 'post_excerpt', async () => {
			const f = fieldLocator( page, post.id, 'post_excerpt' );
			await f.fill( 'Updated excerpt from e2e.' );
			await f.blur();
		} );

		await saveAndExpectSuccess( page, post.id, 'post_date', async () => {
			await fieldLocator( page, post.id, 'post_date' ).fill( '2026-06-15T10:30' );
		} );

		await saveAndExpectSuccess( page, post.id, 'post_status', async () => {
			await fieldLocator( page, post.id, 'post_status' ).selectOption( 'draft' );
		} );

		await saveAndExpectSuccess( page, post.id, 'post_author', async () => {
			await fieldLocator( page, post.id, 'post_author' ).selectOption( String( secondAuthor.id ) );
		} );

		await saveAndExpectSuccess( page, post.id, 'post_name', async () => {
			const f = fieldLocator( page, post.id, 'post_name' );
			await f.fill( 'core-fields-after' );
			await f.blur();
		} );

		await saveAndExpectSuccess( page, post.id, 'category', async () => {
			const catCell = cellLocator( page, post.id, 'category' );
			await catCell.locator( '.pwbulk-dropdown__trigger' ).click();
			await expect( catCell.locator( '.pwbulk-dropdown__panel' ) ).toBeVisible();
			await catCell.locator( `.pwbulk-dropdown__item input[value="${ category.id }"]` ).check();
		} );
		await expect( cellLocator( page, post.id, 'category' ).locator( '.pwbulk-dropdown__label' ) ).toContainText( category.name );

		await saveAndExpectSuccess( page, post.id, 'post_tag', async () => {
			const f = fieldLocator( page, post.id, 'post_tag' );
			await f.fill( 'alpha, beta' );
			await f.blur();
		} );

		const updated = await requestUtils.rest( { path: `/wp/v2/posts/${ post.id }`, params: { context: 'edit' } } );
		const state = await getPostState( requestUtils, post.id );

		expect( updated.excerpt.raw ).toBe( 'Updated excerpt from e2e.' );
		expect( updated.date ).toContain( '2026-06-15T10:30' );
		expect( updated.status ).toBe( 'draft' );
		expect( updated.author ).toBe( secondAuthor.id );
		expect( updated.slug ).toBe( 'core-fields-after' );
		expect( updated.categories ).toContain( category.id );
		expect( state.tags.map( ( t ) => t.name ) ).toEqual( expect.arrayContaining( [ 'alpha', 'beta' ] ) );
	} );

	test( 'saves custom meta fields, multi-select set/add/remove operations, and shows validation errors', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( { status: 'publish', title: 'Meta Fields Target' } );

		await admin.visitAdminPage(
			editorPath( 'post', [
				'_pwbulk_e2e_price',
				'_pwbulk_e2e_featured',
				'_pwbulk_e2e_canonical',
				'_pwbulk_e2e_contact',
				'_pwbulk_e2e_intent',
				'_pwbulk_e2e_channels',
			] )
		);

		// Invalid price triggers 400 error feedback and does not persist.
		await saveAndExpectError( page, post.id, '_pwbulk_e2e_price', async () => {
			const f = fieldLocator( page, post.id, '_pwbulk_e2e_price' );
			await f.fill( '-1' );
			await f.blur();
		} );
		expect( ( await getPostState( requestUtils, post.id ) ).meta._pwbulk_e2e_price ).toBe( '' );

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_price', async () => {
			const f = fieldLocator( page, post.id, '_pwbulk_e2e_price' );
			await f.fill( '42.5' );
			await f.blur();
		} );

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_featured', async () => {
			await fieldLocator( page, post.id, '_pwbulk_e2e_featured' ).check();
		} );

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_canonical', async () => {
			const f = fieldLocator( page, post.id, '_pwbulk_e2e_canonical' );
			await f.fill( 'https://example.com/e2e' );
			await f.blur();
		} );

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_contact', async () => {
			const f = fieldLocator( page, post.id, '_pwbulk_e2e_contact' );
			await f.fill( 'editor@example.com' );
			await f.blur();
		} );

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_intent', async () => {
			await fieldLocator( page, post.id, '_pwbulk_e2e_intent' ).selectOption( 'buy' );
		} );

		// Multi-select: set -> add -> remove through the popover UI.
		const chCell = cellLocator( page, post.id, '_pwbulk_e2e_channels' );
		await chCell.locator( '.pwbulk-dropdown__trigger' ).click();
		await expect( chCell.locator( '.pwbulk-dropdown__panel' ) ).toBeVisible();

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_channels', async () => {
			await chCell.locator( '.pwbulk-dropdown__item input[value="newsletter"]' ).check();
		} );
		expect( ( await getPostState( requestUtils, post.id ) ).meta._pwbulk_e2e_channels ).toEqual( [ 'newsletter' ] );

		await chCell.locator( '.pwbulk-dropdown__operation' ).selectOption( 'add' );
		const socialBox = chCell.locator( '.pwbulk-dropdown__item input[value="social"]' );
		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_channels', async () => {
			await socialBox.click();
		} );
		await expect( socialBox ).toBeDisabled();
		await expect( socialBox ).not.toBeChecked();
		expect( ( await getPostState( requestUtils, post.id ) ).meta._pwbulk_e2e_channels ).toEqual( [ 'newsletter', 'social' ] );

		await chCell.locator( '.pwbulk-dropdown__operation' ).selectOption( 'remove' );
		const newsletterBox = chCell.locator( '.pwbulk-dropdown__item input[value="newsletter"]' );
		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_channels', async () => {
			await newsletterBox.click();
		} );
		await expect( newsletterBox ).toBeDisabled();
		await expect( newsletterBox ).not.toBeChecked();

		const state = await getPostState( requestUtils, post.id );
		expect( state.meta._pwbulk_e2e_price ).toBe( '42.5' );
		expect( state.meta._pwbulk_e2e_featured ).toBe( '1' );
		expect( state.meta._pwbulk_e2e_canonical ).toBe( 'https://example.com/e2e' );
		expect( state.meta._pwbulk_e2e_contact ).toBe( 'editor@example.com' );
		expect( state.meta._pwbulk_e2e_intent ).toBe( 'buy' );
		expect( state.meta._pwbulk_e2e_channels ).toEqual( [ 'social' ] );
	} );

	test( 'saves attachment alt text and caption in attachment mode', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const filePath = createTempPng();
		let media;
		try {
			media = await requestUtils.uploadMedia( filePath );
		} finally {
			fs.unlinkSync( filePath );
		}

		await admin.visitAdminPage(
			editorPath( 'attachment', [ '_wp_attachment_image_alt', 'post_excerpt' ], `post_ids=${ media.id }` )
		);

		await saveAndExpectSuccess( page, media.id, '_wp_attachment_image_alt', async () => {
			const f = fieldLocator( page, media.id, '_wp_attachment_image_alt' );
			await f.fill( 'One pixel test image' );
			await f.blur();
		} );

		await saveAndExpectSuccess( page, media.id, 'post_excerpt', async () => {
			const f = fieldLocator( page, media.id, 'post_excerpt' );
			await f.fill( 'E2E attachment caption' );
			await f.blur();
		} );

		const updated = await requestUtils.rest( { path: `/wp/v2/media/${ media.id }`, params: { context: 'edit' } } );
		expect( updated.alt_text ).toBe( 'One pixel test image' );
		expect( updated.caption.raw ).toBe( 'E2E attachment caption' );
	} );

	test( 'enters from post list view/bulk action and preserves selected post order without filters', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const first = await requestUtils.createPost( { status: 'publish', title: 'List Entry First' } );
		const second = await requestUtils.createPost( { status: 'publish', title: 'List Entry Second' } );
		await requestUtils.createPost( { status: 'publish', title: 'List Entry Unselected' } );

		await admin.visitAdminPage( 'edit.php' );
		await page.locator( '.subsubsub .pwbulk a' ).click();
		await expect( page ).toHaveURL( /tools\.php\?page=pwbulk-editor&pwbulk_type=post/ );
		await expect( page.locator( `tr[data-post-id="${ first.id }"]` ) ).toBeVisible();

		await admin.visitAdminPage( 'edit.php' );
		await page.locator( `#post-${ first.id } input[name="post[]"]` ).check();
		await page.locator( `#post-${ second.id } input[name="post[]"]` ).check();
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'pwbulk_edit' );
		await Promise.all( [
			page.waitForURL( /tools\.php\?page=pwbulk-editor/ ),
			page.locator( '#doaction' ).click(),
		] );

		await expect( page.locator( '.pwbulk-filters' ) ).toHaveCount( 0 );
		await expect( page.locator( `tr[data-post-id="${ first.id }"]` ) ).toBeVisible();
		await expect( page.locator( `tr[data-post-id="${ second.id }"]` ) ).toBeVisible();
		await expect( page.getByText( 'List Entry Unselected' ) ).toHaveCount( 0 );

		// Explicit post_ids URL preserves exact requested order.
		await admin.visitAdminPage( editorPath( 'post', [ 'post_title' ], `post_ids=${ second.id },${ first.id }` ) );
		const rows = page.locator( 'table.pwbulk-table tbody tr' );
		await expect( rows ).toHaveCount( 2 );
		await expect( rows.nth( 0 ) ).toHaveAttribute( 'data-post-id', String( second.id ) );
		await expect( rows.nth( 1 ) ).toHaveAttribute( 'data-post-id', String( first.id ) );
	} );

	test( 'applies filters, preserves columns across filter & post-type switches, and refreshes filter bar via AJAX', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const category = await createCategory( requestUtils, `UI Category ${ Date.now() }` );
		const parent = await createPage( requestUtils, { title: 'Switch Target Parent' } );
		const child = await createPage( requestUtils, { title: 'Switch Target Child', parent: parent.id } );
		const otherParent = await createPage( requestUtils, { title: 'Other Parent' } );
		const foreignChild = await createPage( requestUtils, { title: 'Foreign Child', parent: otherParent.id } );

		const draftPost = await requestUtils.createPost( { status: 'draft', title: 'Visible Draft Filter' } );
		const marchPost = await requestUtils.createPost( { status: 'publish', title: 'Visible March Filter', date: '2026-03-10T10:00:00' } );
		const catPost = await requestUtils.createPost( { status: 'publish', title: 'Visible Category Filter', categories: [ category.id ], date: '2026-04-10T10:00:00' } );

		// AJAX post-type switch adds #pwbulk-parent without reloading the post table.
		await admin.visitAdminPage( editorPath( 'post', [ 'post_title' ] ) );
		await expect( page.locator( '#pwbulk-parent' ) ).toHaveCount( 0 );
		await expect( page.locator( `tr[data-post-id="${ marchPost.id }"]` ) ).toBeVisible();

		await page.locator( '#pwbulk-post-type' ).selectOption( 'page' );
		await expect( page.locator( '#pwbulk-parent' ) ).toBeVisible();
		await expect( page.locator( `tr[data-post-id="${ marchPost.id }"]` ) ).toBeVisible();

		await Promise.all( [
			page.waitForURL( /pwbulk_type=page/ ),
			page.locator( '#filter_action' ).click(),
		] );
		await expect( page.locator( `tr[data-post-id="${ parent.id }"]` ) ).toBeVisible();
		await expect( page.locator( `tr[data-post-id="${ marchPost.id }"]` ) ).toHaveCount( 0 );

		// Parent dropdown filters to children of selected parent, and top-level-only excludes children.
		const parentSelect = page.locator( '#pwbulk-parent' );
		await expect( page.locator( '#pwbulk-language' ) ).toHaveCount( 0 );
		await expect( parentSelect.locator( `option[value="${ parent.id }"]` ) ).toHaveCount( 1 );
		await expect( parentSelect.locator( `option[value="${ foreignChild.id }"]` ) ).toHaveCount( 0 );

		await parentSelect.selectOption( String( parent.id ) );
		await Promise.all( [
			page.waitForURL( new RegExp( `pwbulk_parent=${ parent.id }` ) ),
			page.locator( '#filter_action' ).click(),
		] );
		await expect( page.locator( `tr[data-post-id="${ child.id }"]` ) ).toBeVisible();
		await expect( page.locator( `tr[data-post-id="${ foreignChild.id }"]` ) ).toHaveCount( 0 );

		await parentSelect.selectOption( 'top' );
		await Promise.all( [
			page.waitForURL( /pwbulk_parent=top/ ),
			page.locator( '#filter_action' ).click(),
		] );
		await expect( page.locator( `tr[data-post-id="${ parent.id }"]` ) ).toBeVisible();
		await expect( page.locator( `tr[data-post-id="${ child.id }"]` ) ).toHaveCount( 0 );

		// Native <details> field toggle collapses/expands, and column carry-over preserves choices across post-type switch.
		await admin.visitAdminPage( editorPath( 'page' ) );
		const details = page.locator( 'details.pwbulk-field-toggle' );
		await expect( details ).toHaveAttribute( 'open', '' );
		await details.locator( 'summary.pwbulk-field-toggle__header' ).click();
		await expect( details ).not.toHaveAttribute( 'open', '' );
		await details.locator( 'summary.pwbulk-field-toggle__header' ).click();
		await expect( details ).toHaveAttribute( 'open', '' );

		await page.locator( '.pwbulk-field-toggle__item input[value="post_excerpt"]' ).uncheck();
		await Promise.all( [
			page.waitForURL( /pwbulk_type=page/ ),
			page.locator( 'input[name="update_fields"]' ).click(),
		] );
		await expect( page.locator( 'th.pwbulk-table__col-post_excerpt' ) ).toHaveCount( 0 );

		await Promise.all( [
			page.waitForResponse( ( r ) => r.url().includes( '/wp-json/pwbulk/v1/filters' ) && r.ok() ),
			page.locator( '#pwbulk-post-type' ).selectOption( 'post' ),
		] );
		await expect( page.locator( '#pwbulk-parent' ) ).toHaveCount( 0 );
		await expect( page.locator( '.pwbulk-filters.pwbulk-filters--loading' ) ).toHaveCount( 0 );
		await Promise.all( [
			page.waitForURL( /pwbulk_type=post/ ),
			page.locator( '#filter_action' ).click(),
		] );
		await expect( page.locator( 'th.pwbulk-table__col-post_title' ) ).toBeVisible();
		await expect( page.locator( 'th.pwbulk-table__col-post_excerpt' ) ).toHaveCount( 0 );
		await expect( page.locator( 'th.pwbulk-table__col-category' ) ).toBeVisible();

		// Status, month, taxonomy filters + column preservation + empty state.
		await page.locator( '#pwbulk-post-status' ).selectOption( 'draft' );
		await Promise.all( [ page.waitForURL( /post_status=draft/ ), page.locator( '#filter_action' ).click() ] );
		await expect( page.locator( `tr[data-post-id="${ draftPost.id }"]` ) ).toBeVisible();
		await expect( page.locator( `tr[data-post-id="${ marchPost.id }"]` ) ).toHaveCount( 0 );

		await admin.visitAdminPage( editorPath( 'post' ) );
		await page.locator( '#pwbulk-month' ).selectOption( '202603' );
		await Promise.all( [ page.waitForURL( /m=202603/ ), page.locator( '#filter_action' ).click() ] );
		await expect( page.locator( `tr[data-post-id="${ marchPost.id }"]` ) ).toBeVisible();
		await expect( page.locator( `tr[data-post-id="${ catPost.id }"]` ) ).toHaveCount( 0 );

		await admin.visitAdminPage( editorPath( 'post' ) );
		await page.locator( '#pwbulk-tax-category' ).selectOption( category.slug );
		await Promise.all( [ page.waitForURL( /taxonomy=category/ ), page.locator( '#filter_action' ).click() ] );
		await expect( page.locator( `tr[data-post-id="${ catPost.id }"]` ) ).toBeVisible();

		await page.locator( '.pwbulk-field-toggle__item input[value="post_status"]' ).check();
		await Promise.all( [ page.waitForURL( /fields/ ), page.locator( 'input[name="update_fields"]' ).click() ] );
		await expect( page ).toHaveURL( /taxonomy=category/ );
		await expect( page.locator( 'th.pwbulk-table__col-post_status' ) ).toBeVisible();

		await page.locator( '#pwbulk-post-status' ).selectOption( 'publish' );
		await Promise.all( [ page.waitForURL( /post_status=publish/ ), page.locator( '#filter_action' ).click() ] );
		await expect( page.locator( 'th.pwbulk-table__col-post_status' ) ).toBeVisible();

		await page.locator( '#pwbulk-post-status' ).selectOption( 'future' );
		await Promise.all( [ page.waitForURL( /post_status=future/ ), page.locator( '#filter_action' ).click() ] );
		await expect( page.locator( '.pwbulk-no-results' ) ).toBeVisible();
	} );

	test( 'preserves selected fields while paging through large result sets', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		await Promise.all(
			Array.from( { length: 101 }, ( _, index ) =>
				requestUtils.createPost( {
					status: 'publish',
					title: `Paged Post ${ String( index + 1 ).padStart( 3, '0' ) }`,
				} )
			)
		);

		await admin.visitAdminPage( editorPath( 'post', [ 'post_title', 'post_excerpt' ], 'post_status=publish' ) );

		await expect( page.locator( 'table.pwbulk-table tbody tr' ) ).toHaveCount( 100 );
		await page.locator( '.pwbulk-pagination__links a.next' ).first().click();
		await expect( page ).toHaveURL( /paged=2/ );
		await expect( page.locator( 'table.pwbulk-table tbody tr' ) ).toHaveCount( 1 );
		await expect( page.locator( 'th.pwbulk-table__col-post_excerpt' ) ).toBeVisible();
		await expect( page.locator( 'th.pwbulk-table__col-category' ) ).toHaveCount( 0 );
	} );

	test( 'limits author users to their editable posts in the browser', async ( {
		page,
		requestUtils,
	} ) => {
		const author = { username: `pwbulkauthor${ Date.now() }`, password: 'password' };
		const authorUser = await requestUtils.createUser( {
			...author,
			email: `${ author.username }@example.com`,
			roles: [ 'author' ],
		} );

		const ownPost = await requestUtils.createPost( { status: 'publish', title: 'Visible Author Owned Post', author: authorUser.id } );
		const otherPost = await requestUtils.createPost( { status: 'publish', title: 'Hidden Other Author Post' } );

		await logInAs( page, author );
		await page.goto( '/wp-admin/tools.php?page=pwbulk-editor&pwbulk_type=post' );

		await expect( page.locator( `tr[data-post-id="${ ownPost.id }"]` ) ).toBeVisible();
		await expect( page.locator( `tr[data-post-id="${ otherPost.id }"]` ) ).toHaveCount( 0 );
	} );
} );
