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
	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.activatePlugin( 'presswow-bulk-edit' );
		await deleteAllPostsSafely( requestUtils );
		await deleteAllPostsSafely( requestUtils, 'pages' );
		await deleteAllMediaSafely( requestUtils );
		await requestUtils.deleteAllUsers();
	} );

	async function deleteAllPostsSafely( requestUtils, postType = 'posts' ) {
		for ( ;; ) {
			const posts = await requestUtils.rest( {
				path: `/wp/v2/${ postType }`,
				params: {
					per_page: 100,
					status: 'publish,future,draft,pending,private,trash',
				},
			} );

			if ( ! posts.length ) {
				return;
			}

			for ( const post of posts ) {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/${ postType }/${ post.id }`,
					params: { force: true },
				} );
			}
		}
	}

	async function deleteAllMediaSafely( requestUtils ) {
		for ( ;; ) {
			const media = await requestUtils.rest( {
				path: '/wp/v2/media',
				params: {
					per_page: 100,
				},
			} );

			if ( ! media.length ) {
				return;
			}

			for ( const item of media ) {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/wp/v2/media/${ item.id }`,
					params: { force: true },
				} );
			}
		}
	}

	async function createCategory( requestUtils, name ) {
		return requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/categories',
			data: { name },
		} );
	}

	function fieldsQuery( fields ) {
		return fields.map( ( field ) => `fields[]=${ encodeURIComponent( field ) }` ).join( '&' );
	}

	function editorPath( postType, fields = [], extra = '' ) {
		const fieldParams = fields.length ? `&${ fieldsQuery( fields ) }` : '';
		const extraParams = extra ? `&${ extra }` : '';

		return `tools.php?page=pwbulk-editor&pwbulk_type=${ postType }${ extraParams }${ fieldParams }`;
	}

	function fieldLocator( page, postId, fieldKey ) {
		return page.locator(
			`.pwbulk-field[data-post-id="${ postId }"][data-field-key="${ fieldKey }"]`
		);
	}

	function cellLocator( page, postId, fieldKey ) {
		return page.locator( `tr[data-post-id="${ postId }"] td[data-field-key="${ fieldKey }"]` );
	}

	async function waitForUpdate( page, fieldKey, action, status = 200 ) {
		const responsePromise = page.waitForResponse( ( response ) => {
			const request = response.request();
			const postData = request.postData() || '';

			return (
				request.method() === 'POST' &&
				response.url().includes( '/wp-json/pwbulk/v1/update' ) &&
				response.status() === status &&
				postData.includes( `"field_key":"${ fieldKey }"` )
			);
		} );

		await action();

		return responsePromise;
	}

	async function saveAndExpectSuccess( page, postId, fieldKey, action ) {
		const response = await waitForUpdate( page, fieldKey, action );

		expect( response.ok() ).toBe( true );
		await expect( cellLocator( page, postId, fieldKey ) ).toHaveClass(
			/pwbulk-field--success/
		);
	}

	async function saveAndExpectError( page, postId, fieldKey, action ) {
		await waitForUpdate( page, fieldKey, action, 400 );
		await expect( cellLocator( page, postId, fieldKey ) ).toHaveClass(
			/pwbulk-field--error/
		);
	}

	async function getPostState( requestUtils, postId ) {
		return requestUtils.rest( {
			path: `/pwbulk-e2e/v1/post-state/${ postId }`,
		} );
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
		const png = Buffer.from(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/p9sAAAAASUVORK5CYII=',
			'base64'
		);

		fs.writeFileSync( filePath, png );

		return filePath;
	}

	test( 'loads the editor and saves a post title through the real table UI', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			status: 'publish',
			title: 'Bulk Edit Before',
			content: '<h2>Preview Heading</h2><p>Preview body.</p>',
		} );

		await admin.visitAdminPage( 'tools.php?page=pwbulk-editor&pwbulk_type=post' );

		await expect( page.getByRole( 'heading', { name: 'Bulk Editor' } ) ).toBeVisible();
		await expect( page.getByText( 'Bulk Edit Before' ) ).toBeVisible();

		const titleField = page.locator(
			`.pwbulk-field[data-post-id="${ post.id }"][data-field-key="post_title"]`
		);
		await titleField.fill( 'Bulk Edit After' );
		await titleField.blur();

		await expect(
			page.locator( `tr[data-post-id="${ post.id }"] td[data-field-key="post_title"]` )
		).toHaveClass( /pwbulk-field--success/ );

		const updated = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }`,
			params: { context: 'edit' },
		} );

		expect( updated.title.raw ).toBe( 'Bulk Edit After' );

		const row = page.locator( `tr[data-post-id="${ post.id }"]` );

		await row.hover();
		await row.locator( '.pwbulk-quick-view-trigger' ).click();
		await expect( page.locator( '.pwbulk-quick-view__title' ) ).toHaveCount( 0 );
		await expect( page.locator( '.pwbulk-quick-view__content' ) ).toContainText(
			'Preview Heading'
		);
	} );

	test( 'saves category changes through the hierarchical dropdown', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const category = await createCategory( requestUtils, `Bulk Category ${ Date.now() }` );
		const post = await requestUtils.createPost( {
			status: 'publish',
			title: 'Category Target',
		} );

		await admin.visitAdminPage(
			'tools.php?page=pwbulk-editor&pwbulk_type=post&fields[]=post_title&fields[]=category'
		);

		const row = page.locator( `tr[data-post-id="${ post.id }"]` );
		const categoryCell = row.locator( 'td[data-field-key="category"]' );

		await categoryCell.locator( '.pwbulk-taxonomy-dropdown__trigger' ).click();
		await categoryCell
			.locator( `.pwbulk-taxonomy-dropdown__item input[value="${ category.id }"]` )
			.check();

		await expect( categoryCell ).toHaveClass( /pwbulk-field--success/ );
		await expect( categoryCell.locator( '.pwbulk-taxonomy-dropdown__label' ) ).toContainText(
			category.name
		);

		const updated = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }`,
			params: { context: 'edit' },
		} );

		expect( updated.categories ).toContain( category.id );
	} );

	test( 'filters rows by taxonomy and updates active field columns', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const category = await createCategory( requestUtils, `Filtered Category ${ Date.now() }` );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'Visible Filtered Post',
			categories: [ category.id ],
		} );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'Hidden Unfiltered Post',
		} );

		await admin.visitAdminPage(
			`tools.php?page=pwbulk-editor&pwbulk_type=post&taxonomy=category&term=${ category.slug }&fields[]=post_title&fields[]=post_excerpt`
		);

		await expect( page.getByText( 'Visible Filtered Post' ) ).toBeVisible();
		await expect( page.getByText( 'Hidden Unfiltered Post' ) ).toHaveCount( 0 );
		await expect( page.locator( 'th.pwbulk-table__col-post_title' ) ).toBeVisible();
		await expect( page.locator( 'th.pwbulk-table__col-post_excerpt' ) ).toBeVisible();
		await expect( page.locator( 'th.pwbulk-table__col-category' ) ).toHaveCount( 0 );
	} );

	test( 'bulk-entry mode hides filters and keeps selected post order', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const first = await requestUtils.createPost( {
			status: 'publish',
			title: 'First Selected Post',
		} );
		const second = await requestUtils.createPost( {
			status: 'publish',
			title: 'Second Selected Post',
		} );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'Unselected Post',
		} );

		await admin.visitAdminPage(
			`tools.php?page=pwbulk-editor&pwbulk_type=post&post_ids=${ second.id },${ first.id }&fields[]=post_title`
		);

		const rows = page.locator( 'table.pwbulk-table tbody tr' );

		await expect( page.locator( '.pwbulk-filters' ) ).toHaveCount( 0 );
		await expect( page.locator( '#pwbulk-post-type' ) ).toHaveCount( 0 );
		await expect( rows ).toHaveCount( 2 );
		await expect( rows.nth( 0 ) ).toHaveAttribute( 'data-post-id', String( second.id ) );
		await expect( rows.nth( 1 ) ).toHaveAttribute( 'data-post-id', String( first.id ) );
		await expect( page.getByText( 'Unselected Post' ) ).toHaveCount( 0 );
	} );

	test( 'enters the editor from the post list view link and bulk action', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const first = await requestUtils.createPost( {
			status: 'publish',
			title: 'List Entry First',
		} );
		const second = await requestUtils.createPost( {
			status: 'publish',
			title: 'List Entry Second',
		} );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'List Entry Unselected',
		} );

		await admin.visitAdminPage( 'edit.php' );
		await page.locator( '.subsubsub a' ).filter( { hasText: 'Bulk Edit' } ).click();

		await expect( page ).toHaveURL( /tools\.php\?page=pwbulk-editor&pwbulk_type=post/ );
		await expect( page.getByText( 'List Entry First' ) ).toBeVisible();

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
	} );

	test( 'saves core post fields beyond title through the real table UI', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			status: 'publish',
			title: 'Core Fields Target',
			excerpt: 'Before excerpt',
			slug: 'core-fields-before',
			date: '2026-01-02T09:00:00',
		} );

		await admin.visitAdminPage(
			editorPath( 'post', [
				'post_excerpt',
				'post_date',
				'post_status',
				'post_name',
				'post_tag',
			] )
		);

		await saveAndExpectSuccess( page, post.id, 'post_excerpt', async () => {
			await fieldLocator( page, post.id, 'post_excerpt' ).fill(
				'Updated excerpt from e2e.'
			);
			await fieldLocator( page, post.id, 'post_excerpt' ).blur();
		} );

		await saveAndExpectSuccess( page, post.id, 'post_date', async () => {
			await fieldLocator( page, post.id, 'post_date' ).evaluate( ( input ) => {
				input.value = '2026-06-15T10:30';
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
		} );

		await saveAndExpectSuccess( page, post.id, 'post_status', async () => {
			await fieldLocator( page, post.id, 'post_status' ).selectOption( 'draft' );
		} );

		await saveAndExpectSuccess( page, post.id, 'post_name', async () => {
			await fieldLocator( page, post.id, 'post_name' ).fill( 'core-fields-after' );
			await fieldLocator( page, post.id, 'post_name' ).blur();
		} );

		await saveAndExpectSuccess( page, post.id, 'post_tag', async () => {
			await fieldLocator( page, post.id, 'post_tag' ).fill( 'alpha, beta' );
			await fieldLocator( page, post.id, 'post_tag' ).blur();
		} );

		const updated = await requestUtils.rest( {
			path: `/wp/v2/posts/${ post.id }`,
			params: { context: 'edit' },
		} );
		const state = await getPostState( requestUtils, post.id );
		const tagNames = state.tags.map( ( tag ) => tag.name );

		expect( updated.excerpt.raw ).toBe( 'Updated excerpt from e2e.' );
		expect( updated.date ).toContain( '2026-06-15T10:30' );
		expect( updated.status ).toBe( 'draft' );
		expect( updated.slug ).toBe( 'core-fields-after' );
		expect( tagNames ).toEqual( expect.arrayContaining( [ 'alpha', 'beta' ] ) );
	} );

	test( 'saves registered meta fields through rendered custom controls', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			status: 'publish',
			title: 'Meta Fields Target',
		} );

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

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_price', async () => {
			await fieldLocator( page, post.id, '_pwbulk_e2e_price' ).fill( '42.5' );
			await fieldLocator( page, post.id, '_pwbulk_e2e_price' ).blur();
		} );

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_featured', async () => {
			await fieldLocator( page, post.id, '_pwbulk_e2e_featured' ).check();
		} );

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_canonical', async () => {
			await fieldLocator( page, post.id, '_pwbulk_e2e_canonical' ).fill(
				'https://example.com/e2e'
			);
			await fieldLocator( page, post.id, '_pwbulk_e2e_canonical' ).blur();
		} );

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_contact', async () => {
			await fieldLocator( page, post.id, '_pwbulk_e2e_contact' ).fill(
				'editor@example.com'
			);
			await fieldLocator( page, post.id, '_pwbulk_e2e_contact' ).blur();
		} );

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_intent', async () => {
			await fieldLocator( page, post.id, '_pwbulk_e2e_intent' ).selectOption( 'buy' );
		} );

		await saveAndExpectSuccess( page, post.id, '_pwbulk_e2e_channels', async () => {
			const channelCell = cellLocator( page, post.id, '_pwbulk_e2e_channels' );

			await channelCell.locator( '.pwbulk-multi-select__trigger' ).click();
			await channelCell
				.locator( '.pwbulk-multi-select__item input[value="newsletter"]' )
				.check();
		} );

		const state = await getPostState( requestUtils, post.id );

		expect( state.meta._pwbulk_e2e_price ).toBe( '42.5' );
		expect( state.meta._pwbulk_e2e_featured ).toBe( '1' );
		expect( state.meta._pwbulk_e2e_canonical ).toBe( 'https://example.com/e2e' );
		expect( state.meta._pwbulk_e2e_contact ).toBe( 'editor@example.com' );
		expect( state.meta._pwbulk_e2e_intent ).toBe( 'buy' );
		expect( state.meta._pwbulk_e2e_channels ).toEqual( [ 'newsletter' ] );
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
			editorPath(
				'attachment',
				[ '_wp_attachment_image_alt', 'post_excerpt' ],
				`post_ids=${ media.id }`
			)
		);

		await saveAndExpectSuccess(
			page,
			media.id,
			'_wp_attachment_image_alt',
			async () => {
				await fieldLocator( page, media.id, '_wp_attachment_image_alt' ).fill(
					'One pixel test image'
				);
				await fieldLocator( page, media.id, '_wp_attachment_image_alt' ).blur();
			}
		);

		await saveAndExpectSuccess( page, media.id, 'post_excerpt', async () => {
			await fieldLocator( page, media.id, 'post_excerpt' ).fill(
				'E2E attachment caption'
			);
			await fieldLocator( page, media.id, 'post_excerpt' ).blur();
		} );

		const updated = await requestUtils.rest( {
			path: `/wp/v2/media/${ media.id }`,
			params: { context: 'edit' },
		} );

		expect( updated.alt_text ).toBe( 'One pixel test image' );
		expect( updated.caption.raw ).toBe( 'E2E attachment caption' );
	} );

	test( 'applies filter controls, preserves filters through field toggles, and shows no results', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const category = await createCategory( requestUtils, `UI Category ${ Date.now() }` );
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: {
				status: 'publish',
				title: 'Visible Page Type',
			},
		} );
		await requestUtils.createPost( {
			status: 'draft',
			title: 'Visible Draft Filter',
		} );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'Hidden Published Filter',
		} );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'Visible March Filter',
			date: '2026-03-10T10:00:00',
		} );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'Hidden April Filter',
			date: '2026-04-10T10:00:00',
		} );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'Visible Category Filter',
			categories: [ category.id ],
		} );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'Hidden Category Filter',
		} );

		await admin.visitAdminPage( 'tools.php?page=pwbulk-editor&pwbulk_type=post' );
		await page.locator( '#pwbulk-post-type' ).selectOption( 'page' );
		await Promise.all( [
			page.waitForURL( /pwbulk_type=page/ ),
			page.getByRole( 'button', { name: 'Apply Filters' } ).click(),
		] );
		await expect( page.getByText( 'Visible Page Type' ) ).toBeVisible();
		await expect( page.getByText( 'Hidden Published Filter' ) ).toHaveCount( 0 );

		await admin.visitAdminPage( 'tools.php?page=pwbulk-editor&pwbulk_type=post' );
		await page.locator( '#pwbulk-post-status' ).selectOption( 'draft' );
		await Promise.all( [
			page.waitForURL( /post_status=draft/ ),
			page.getByRole( 'button', { name: 'Apply Filters' } ).click(),
		] );
		await expect( page.getByText( 'Visible Draft Filter' ) ).toBeVisible();
		await expect( page.getByText( 'Hidden Published Filter' ) ).toHaveCount( 0 );

		await admin.visitAdminPage( 'tools.php?page=pwbulk-editor&pwbulk_type=post' );
		await page.locator( '#pwbulk-month' ).selectOption( '202603' );
		await Promise.all( [
			page.waitForURL( /m=202603/ ),
			page.getByRole( 'button', { name: 'Apply Filters' } ).click(),
		] );
		await expect( page.getByText( 'Visible March Filter' ) ).toBeVisible();
		await expect( page.getByText( 'Hidden April Filter' ) ).toHaveCount( 0 );

		await admin.visitAdminPage( 'tools.php?page=pwbulk-editor&pwbulk_type=post' );
		await page.locator( '#pwbulk-tax-category' ).selectOption( category.slug );
		await Promise.all( [
			page.waitForURL( /taxonomy=category/ ),
			page.getByRole( 'button', { name: 'Apply Filters' } ).click(),
		] );
		await expect( page.getByText( 'Visible Category Filter' ) ).toBeVisible();
		await expect( page.getByText( 'Hidden Category Filter' ) ).toHaveCount( 0 );

		await page
			.locator( '.pwbulk-field-toggle__item input[value="post_status"]' )
			.check();
		await Promise.all( [
			page.waitForURL( /fields%5B%5D=post_status|fields\[\]=post_status/ ),
			page.getByRole( 'button', { name: 'Update Columns' } ).click(),
		] );
		await expect( page ).toHaveURL( /taxonomy=category/ );
		await expect( page.locator( 'th.pwbulk-table__col-post_status' ) ).toBeVisible();
		await expect( page.getByText( 'Visible Category Filter' ) ).toBeVisible();

		// Regression: changing a filter must not reset the selected columns. The
		// published category post stays visible, so the post_status column the
		// user added above must still be present after applying the filter.
		await page.locator( '#pwbulk-post-status' ).selectOption( 'publish' );
		await Promise.all( [
			page.waitForURL( /post_status=publish/ ),
			page.getByRole( 'button', { name: 'Apply Filters' } ).click(),
		] );
		await expect( page ).toHaveURL( /fields(%5B%5D|%5B\d+%5D|\[\d*\])=post_status/ );
		await expect(
			page.locator( 'th.pwbulk-table__col-post_status' )
		).toBeVisible();
		await expect( page.getByText( 'Visible Category Filter' ) ).toBeVisible();

		await page.locator( '#pwbulk-post-status' ).selectOption( 'future' );
		await Promise.all( [
			page.waitForURL( /post_status=future/ ),
			page.getByRole( 'button', { name: 'Apply Filters' } ).click(),
		] );
		await expect( page.locator( '.pwbulk-no-results' ) ).toContainText(
			'No posts found matching your filters.'
		);
	} );

	test( 'carries column selection across a post type switch, defaulting columns new to the type', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		// Published rows so both the page and post tables render their headers.
		await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { status: 'publish', title: 'Carry Over Page' },
		} );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'Carry Over Post',
		} );

		// Start on pages and turn the (default-on) excerpt column off.
		await admin.visitAdminPage(
			'tools.php?page=pwbulk-editor&pwbulk_type=page'
		);
		await page
			.locator( '.pwbulk-field-toggle__item input[value="post_excerpt"]' )
			.uncheck();
		await Promise.all( [
			page.waitForURL( /pwbulk_type=page/ ),
			page.getByRole( 'button', { name: 'Update Columns' } ).click(),
		] );
		await expect(
			page.locator( 'th.pwbulk-table__col-post_excerpt' )
		).toHaveCount( 0 );

		// Switch to posts and apply. The excerpt the user turned off stays off,
		// while the category column — new to posts and default-on — appears.
		await page.locator( '#pwbulk-post-type' ).selectOption( 'post' );
		await Promise.all( [
			page.waitForURL( /pwbulk_type=post/ ),
			page.getByRole( 'button', { name: 'Apply Filters' } ).click(),
		] );
		await expect(
			page.locator( 'th.pwbulk-table__col-post_title' )
		).toBeVisible();
		await expect(
			page.locator( 'th.pwbulk-table__col-post_excerpt' )
		).toHaveCount( 0 );
		await expect(
			page.locator( 'th.pwbulk-table__col-category' )
		).toBeVisible();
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

		await admin.visitAdminPage(
			editorPath( 'post', [ 'post_title', 'post_excerpt' ], 'post_status=publish' )
		);

		await expect( page.locator( 'table.pwbulk-table tbody tr' ) ).toHaveCount( 100 );
		await page.getByRole( 'link', { name: /Next/ } ).first().click();
		await expect( page ).toHaveURL( /paged=2/ );
		await expect( page.locator( 'table.pwbulk-table tbody tr' ) ).toHaveCount( 1 );
		await expect( page.locator( 'th.pwbulk-table__col-post_excerpt' ) ).toBeVisible();
		await expect( page.locator( 'th.pwbulk-table__col-category' ) ).toHaveCount( 0 );
	} );

	test( 'limits author users to their editable posts in the browser', async ( {
		page,
		requestUtils,
	} ) => {
		const author = {
			username: `pwbulkauthor${ Date.now() }`,
			password: 'password',
		};
		const authorUser = await requestUtils.createUser( {
			...author,
			email: `${ author.username }@example.com`,
			roles: [ 'author' ],
		} );

		await requestUtils.createPost( {
			status: 'publish',
			title: 'Visible Author Owned Post',
			author: authorUser.id,
		} );
		await requestUtils.createPost( {
			status: 'publish',
			title: 'Hidden Other Author Post',
		} );

		await logInAs( page, author );
		await page.goto( '/wp-admin/tools.php?page=pwbulk-editor&pwbulk_type=post' );

		await expect( page.getByRole( 'heading', { name: 'Bulk Editor' } ) ).toBeVisible();
		await expect( page.getByText( 'Visible Author Owned Post' ) ).toBeVisible();
		await expect( page.getByText( 'Hidden Other Author Post' ) ).toHaveCount( 0 );
	} );

	test( 'shows cell error feedback when a registered field validation fails', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			status: 'publish',
			title: 'Validation Target',
		} );

		await admin.visitAdminPage( editorPath( 'post', [ '_pwbulk_e2e_price' ] ) );

		await saveAndExpectError( page, post.id, '_pwbulk_e2e_price', async () => {
			await fieldLocator( page, post.id, '_pwbulk_e2e_price' ).fill( '-1' );
			await fieldLocator( page, post.id, '_pwbulk_e2e_price' ).blur();
		} );

		const state = await getPostState( requestUtils, post.id );

		expect( state.meta._pwbulk_e2e_price ).toBe( '' );
	} );

	async function createPage( requestUtils, data ) {
		return requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { status: 'publish', ...data },
		} );
	}

	test( 'filters pages by parent through the parent dropdown', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const parent = await createPage( requestUtils, { title: 'Parent Page' } );
		const other = await createPage( requestUtils, { title: 'Other Parent Page' } );
		const childOne = await createPage( requestUtils, {
			title: 'Child One',
			parent: parent.id,
		} );
		const childTwo = await createPage( requestUtils, {
			title: 'Child Two',
			parent: parent.id,
		} );
		const foreignChild = await createPage( requestUtils, {
			title: 'Foreign Child',
			parent: other.id,
		} );

		await admin.visitAdminPage(
			'tools.php?page=pwbulk-editor&pwbulk_type=page&fields[]=post_title'
		);

		// The parent dropdown is present for hierarchical types; the language
		// dropdown is absent because Polylang is not installed in this env.
		const parentSelect = page.locator( '#pwbulk-parent' );
		await expect( parentSelect ).toBeVisible();
		await expect( page.locator( '#pwbulk-language' ) ).toHaveCount( 0 );
		await expect(
			parentSelect.locator( 'option', { hasText: 'All parents' } )
		).toHaveCount( 1 );
		await expect(
			parentSelect.locator( 'option', { hasText: 'Top level only' } )
		).toHaveCount( 1 );
		// Only pages that actually have children appear as options.
		await expect(
			parentSelect.locator( `option[value="${ parent.id }"]` )
		).toHaveCount( 1 );
		await expect(
			parentSelect.locator( `option[value="${ foreignChild.id }"]` )
		).toHaveCount( 0 );

		// Select the parent and apply filters via the real form submission.
		await parentSelect.selectOption( String( parent.id ) );
		await page.getByRole( 'button', { name: 'Apply Filters' } ).click();

		await expect(
			page.locator( `tr[data-post-id="${ childOne.id }"]` )
		).toBeVisible();
		await expect(
			page.locator( `tr[data-post-id="${ childTwo.id }"]` )
		).toBeVisible();
		await expect(
			page.locator( `tr[data-post-id="${ parent.id }"]` )
		).toHaveCount( 0 );
		await expect(
			page.locator( `tr[data-post-id="${ foreignChild.id }"]` )
		).toHaveCount( 0 );
	} );

	test( 'filters pages to top level only', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const parent = await createPage( requestUtils, { title: 'Top Level Parent' } );
		const child = await createPage( requestUtils, {
			title: 'Nested Child',
			parent: parent.id,
		} );

		await admin.visitAdminPage(
			'tools.php?page=pwbulk-editor&pwbulk_type=page&pwbulk_parent=top&fields[]=post_title'
		);

		await expect(
			page.locator( `tr[data-post-id="${ parent.id }"]` )
		).toBeVisible();
		await expect(
			page.locator( `tr[data-post-id="${ child.id }"]` )
		).toHaveCount( 0 );

		// The selection is reflected back in the dropdown.
		await expect( page.locator( '#pwbulk-parent' ) ).toHaveValue( 'top' );
	} );

	test( 'refreshes the filter row on post type change without reloading the table', async ( {
		page,
		admin,
		requestUtils,
	} ) => {
		const post = await requestUtils.createPost( {
			status: 'publish',
			title: 'Post Type Switch Source',
		} );
		const parent = await createPage( requestUtils, { title: 'Switch Target Parent' } );
		await createPage( requestUtils, { title: 'Switch Target Child', parent: parent.id } );

		await admin.visitAdminPage(
			'tools.php?page=pwbulk-editor&pwbulk_type=post&fields[]=post_title'
		);

		// Posts are not hierarchical: no parent dropdown, and our post row shows.
		await expect( page.locator( '#pwbulk-parent' ) ).toHaveCount( 0 );
		await expect(
			page.locator( `tr[data-post-id="${ post.id }"]` )
		).toBeVisible();

		// Changing the post type refreshes only the filter row (AJAX), so the
		// hierarchical parent dropdown appears for pages...
		await page.locator( '#pwbulk-post-type' ).selectOption( 'page' );
		await expect( page.locator( '#pwbulk-parent' ) ).toBeVisible();

		// ...while the results table still shows the previous post type's rows
		// until Apply Filters is pressed.
		await expect(
			page.locator( `tr[data-post-id="${ post.id }"]` )
		).toBeVisible();

		// Applying now loads the pages and drops the old post row.
		await Promise.all( [
			page.waitForURL( /pwbulk_type=page/ ),
			page.getByRole( 'button', { name: 'Apply Filters' } ).click(),
		] );
		await expect(
			page.locator( `tr[data-post-id="${ parent.id }"]` )
		).toBeVisible();
		await expect(
			page.locator( `tr[data-post-id="${ post.id }"]` )
		).toHaveCount( 0 );
	} );
} );
