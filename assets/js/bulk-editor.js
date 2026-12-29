/**
 * PressWOW Bulk Edit - Vanilla ES inline auto-save & editor interactions.
 */

( function () {
	'use strict';

	const cfg = window.pwbulkSettings || {};
	const i18n = cfg.i18n || {};
	const BLUR_TYPES = new Set( [ 'text', 'url', 'email', 'number' ] );
	const CHANGE_TYPES = new Set( [
		'datetime-local',
		'date',
		'time',
		'checkbox',
	] );
	const needsJsResize = ! window.CSS?.supports?.( 'field-sizing', 'content' );

	const inFlight = new Map();
	const origVals = new WeakMap();
	const curVals = new WeakMap();
	const recCache = new WeakMap();
	let filterAc = null;
	let openPanel = null;
	let openScrollX = null;

	window.__pwbulkController?.abort();
	const ac = new AbortController();
	window.__pwbulkController = ac;
	const { signal } = ac;

	const on = ( type, fn, opts ) =>
		document.addEventListener( type, fn, { signal, ...opts } );
	const q = ( root, sel ) => root.querySelector( sel );
	const qa = ( root, sel ) => Array.from( root.querySelectorAll( sel ) );
	const cls = ( node, name ) => node?.classList?.contains( name );

	const isField = ( node ) => cls( node, 'pwbulk-field' );
	const isBlurField = ( node ) =>
		isField( node ) &&
		( node.tagName === 'TEXTAREA' || BLUR_TYPES.has( node.type ) );
	const isChangeField = ( node ) =>
		isField( node ) &&
		( node.tagName === 'SELECT' || CHANGE_TYPES.has( node.type ) );

	const cached = ( map, key, init ) => {
		if ( ! map.has( key ) ) {
			map.set( key, init() );
		}
		return map.get( key );
	};

	const parseJson = ( raw, fallback = null ) => {
		try {
			return JSON.parse( raw );
		} catch {
			return fallback;
		}
	};

	const eq = ( a, b ) =>
		Array.isArray( a ) &&
		Array.isArray( b ) &&
		a.length === b.length &&
		a.every( ( v, i ) => v === b[ i ] );

	const uniq = ( list ) => [
		...new Set(
			( list || [] ).map( ( v ) => String( v || '' ) ).filter( Boolean )
		),
	];

	const el = ( tag, className, ...kids ) => {
		const node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( kids.length ) {
			node.append( ...kids );
		}
		return node;
	};

	const hidden = ( name, value ) =>
		Object.assign( el( 'input' ), { type: 'hidden', name, value } );

	const labelOf = ( input ) =>
		input.closest( 'label' )?.textContent.trim() || input.value;

	const fieldVal = ( node, initial ) => {
		if ( node.type === 'checkbox' ) {
			const checked = initial ? node.defaultChecked : node.checked;
			return checked ? '1' : '0';
		}
		if ( initial && node.tagName === 'SELECT' ) {
			const def = Array.from( node.options ).find(
				( o ) => o.defaultSelected
			);
			return def ? def.value : ( node.options[ 0 ]?.value ?? '' );
		}
		return initial ? node.defaultValue : node.value;
	};

	async function api( path, opts = {} ) {
		const res = await fetch( cfg.restUrl + path, {
			...opts,
			headers: { 'X-WP-Nonce': cfg.nonce || '', ...opts.headers },
		} );
		if ( ! res.ok ) {
			throw new Error( String( res.status ) );
		}
		return res.json();
	}

	function flash( td, name, ms ) {
		if ( td ) {
			td.classList.add( name );
			setTimeout( () => td.classList.remove( name ), ms );
		}
	}

	async function save( node, value, onOk, extra ) {
		const { postId, fieldKey, fieldType } = node.dataset;
		const key = `${ postId }_${ fieldKey }`;
		const td = node.closest( 'td' );

		inFlight.get( key )?.abort();
		const ctrl = new AbortController();
		inFlight.set( key, ctrl );
		td?.classList.remove( 'pwbulk-field--success', 'pwbulk-field--error' );

		try {
			await api( 'update', {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( {
					post_id: Number( postId ),
					field_key: fieldKey,
					field_type: fieldType,
					value,
					...extra,
				} ),
				signal: ctrl.signal,
			} );
			onOk();
			flash( td, 'pwbulk-field--success', 1500 );
		} catch ( err ) {
			if ( err?.name !== 'AbortError' ) {
				flash( td, 'pwbulk-field--error', 3000 );
			}
		} finally {
			if ( inFlight.get( key ) === ctrl ) {
				inFlight.delete( key );
			}
		}
	}

	function updateCharRec( node ) {
		const rec = q(
			node.parentElement || document,
			'.pwbulk-field__extras .pwbulk-character-recommendation'
		);
		const buckets = rec
			? cached( recCache, node, () =>
					parseJson( node.dataset.characterRecommendations )
				)
			: null;
		if ( ! buckets ) {
			return;
		}

		const n = String( node.value || '' ).length;
		const hit = Object.entries( buckets ).find(
			( [ , ranges ] ) =>
				Array.isArray( ranges ) &&
				ranges.some(
					( [ lo, hi ] ) => n >= lo && ( hi === null || n <= hi )
				)
		)?.[ 0 ];

		rec.classList.remove(
			'pwbulk-character-recommendation--red',
			'pwbulk-character-recommendation--yellow',
			'pwbulk-character-recommendation--green'
		);
		const cur = q( rec, '.pwbulk-character-recommendation__current' );
		if ( cur ) {
			cur.textContent = String( n );
		}
		if ( hit ) {
			rec.classList.add( 'pwbulk-character-recommendation--' + hit );
		}
	}

	function onFieldInput( node ) {
		if ( needsJsResize && node.tagName === 'TEXTAREA' ) {
			node.style.height = 'auto';
			node.style.height = node.scrollHeight + 'px';
		}
		if ( node.hasAttribute( 'data-character-recommendations' ) ) {
			updateCharRec( node );
		}
	}

	function saveField( node ) {
		let value = fieldVal( node, false );
		if ( cls( node, 'pwbulk-field--singleline' ) ) {
			value = value
				.replace( /[\r\n]+/g, ' ' )
				.replace( /\s{2,}/g, ' ' )
				.trim();
			if ( value !== node.value ) {
				node.value = value;
				onFieldInput( node );
			}
		}
		if (
			cached( origVals, node, () => fieldVal( node, true ) ) === value
		) {
			return;
		}
		save( node, value, () => origVals.set( node, value ) );
	}

	function onFieldChange( node ) {
		onFieldInput( node );
		if ( isChangeField( node ) ) {
			saveField( node );
		}
	}

	// Unified Popover Dropdowns (Taxonomy & Multi-Select)

	const ddInputs = ( dd ) =>
		qa( dd, '.pwbulk-dropdown__item input[type="checkbox"]' );

	const ddOp = ( dd ) =>
		q( dd, '.pwbulk-dropdown__operation' )?.value ||
		dd.dataset.operation ||
		'set';

	const ddCurrent = ( dd ) =>
		cached( curVals, dd, () =>
			uniq(
				ddInputs( dd )
					.filter( ( i ) => i.defaultChecked )
					.map( ( i ) => i.value )
			)
		);

	function setTriggerLabel( dd, labels ) {
		const text = labels.length
			? labels.join( ', ' )
			: dd.dataset.emptyLabel || '\u2014';
		const lbl = q( dd, '.pwbulk-dropdown__label' );
		const btn = q( dd, '.pwbulk-dropdown__trigger' );
		if ( lbl ) {
			lbl.textContent = text;
		}
		if ( btn ) {
			btn.title = text;
		}
	}

	function resetMultiSelect( dd ) {
		const op = ddOp( dd );
		const cur = ddCurrent( dd );
		const checked = new Set( op === 'set' ? cur : [] );

		origVals.set( dd, op === 'set' ? cur.slice() : [] );
		ddInputs( dd ).forEach( ( i ) => {
			const has = cur.includes( i.value );
			const dis = ( op === 'add' && has ) || ( op === 'remove' && ! has );
			i.disabled = dis;
			i.checked = ! dis && checked.has( i.value );
		} );
	}

	function saveDropdown( box ) {
		const dd = box.closest( '.pwbulk-dropdown' );
		if ( ! dd ) {
			return;
		}
		const inputs = ddInputs( dd );
		const checked = inputs.filter( ( i ) => i.checked );

		if ( dd.dataset.fieldType === 'taxonomy' ) {
			const toIds = ( list ) =>
				list.map( ( i ) => Number.parseInt( i.value, 10 ) );
			const ids = toIds( checked );
			const prev = cached( origVals, dd, () =>
				toIds( inputs.filter( ( i ) => i.defaultChecked ) )
			);
			setTriggerLabel( dd, checked.map( labelOf ) );
			if ( ! eq( prev, ids ) ) {
				save( dd, ids, () => origVals.set( dd, ids ) );
			}
			return;
		}

		const op = ddOp( dd );
		const sel = uniq( checked.map( ( i ) => i.value ) );
		const cur = ddCurrent( dd ).slice();
		const orig = cached( origVals, dd, () =>
			op === 'set' ? cur.slice() : []
		);
		if ( eq( orig, sel ) || ( op !== 'set' && ! sel.length ) ) {
			return;
		}

		save(
			dd,
			sel,
			() => {
				let next = cur.filter( ( v ) => ! sel.includes( v ) );
				if ( op === 'set' ) {
					next = sel;
				} else if ( op === 'add' ) {
					next = uniq( cur.concat( sel ) );
				}
				curVals.set( dd, next );
				const map = Object.fromEntries(
					inputs.map( ( i ) => [ i.value, labelOf( i ) ] )
				);
				setTriggerLabel(
					dd,
					next.map( ( v ) => map[ v ] || v )
				);
				resetMultiSelect( dd );
			},
			{ operation: op }
		);
	}

	function positionPopover( panel ) {
		const rect = q(
			panel.closest( '.pwbulk-dropdown' ) || panel,
			'.pwbulk-dropdown__trigger'
		)?.getBoundingClientRect();
		if ( ! rect || rect.width <= 0 || rect.height <= 0 ) {
			return;
		}
		const minW = Math.max( 200, Math.round( rect.width ) );
		const w = Math.max( minW, panel.offsetWidth || 0 );
		const below = window.innerHeight - rect.bottom;
		const flip = below < 220 && rect.top > below;
		const left = Math.max(
			8,
			Math.min( Math.round( rect.left ), window.innerWidth - w - 8 )
		);

		Object.assign( panel.style, {
			left: left + 'px',
			minWidth: minW + 'px',
			top: flip ? 'auto' : Math.round( rect.bottom + 2 ) + 'px',
			bottom: flip
				? Math.round( window.innerHeight - rect.top + 2 ) + 'px'
				: 'auto',
		} );
	}

	// Filters & Quick View

	function onTaxFilter( sel ) {
		const form = sel.closest( 'form' );
		if ( ! form ) {
			return;
		}
		qa( form, 'input[name="taxonomy"], input[name="term"]' ).forEach(
			( n ) => n.remove()
		);

		if ( sel.value ) {
			qa( form, '.pwbulk-filters__taxonomy-select' ).forEach( ( o ) => {
				if ( o !== sel ) {
					o.value = '';
					o.removeAttribute( 'name' );
				}
			} );
			sel.setAttribute( 'name', 'term' );
			form.append( hidden( 'taxonomy', sel.dataset.taxonomy || '' ) );
		} else {
			sel.removeAttribute( 'name' );
		}
	}

	async function onPostTypeChange( sel ) {
		const filters = sel.closest( '.pwbulk-filters' );
		const form = sel.closest( 'form' );
		if ( ! filters || ! form ) {
			return;
		}

		const fd = new FormData( form );
		const known = fd.getAll( 'known_fields[]' ).map( String );
		const toggleForm = q( document, '.pwbulk-field-toggle__form' );

		if ( toggleForm ) {
			const typeIn = q( toggleForm, 'input[name="pwbulk_type"]' );
			if ( typeIn ) {
				typeIn.value = sel.value;
			}
			qa( toggleForm, 'input[name="known_fields[]"]' ).forEach( ( n ) =>
				n.remove()
			);
			toggleForm.append(
				...known.map( ( v ) => hidden( 'known_fields[]', v ) )
			);
		}

		filterAc?.abort();
		const ctrl = new AbortController();
		filterAc = ctrl;
		filters.classList.add( 'pwbulk-filters--loading' );

		const params = new URLSearchParams( {
			pwbulk_type: sel.value,
			post_status: String( fd.get( 'post_status' ) || '' ),
			pwbulk_lang: String( fd.get( 'pwbulk_lang' ) || '' ),
		} );
		fd.getAll( 'fields[]' ).forEach( ( f ) =>
			params.append( 'fields[]', String( f ) )
		);
		known.forEach( ( f ) => params.append( 'known_fields[]', f ) );

		try {
			const data = await api( `filters?${ params }`, {
				signal: ctrl.signal,
			} );
			if ( filterAc === ctrl && typeof data?.html === 'string' ) {
				filters.innerHTML = data.html;
				q( filters, '#pwbulk-post-type' )?.focus();
			}
		} catch {
			// Existing controls remain usable on abort or failure.
		} finally {
			if ( filterAc === ctrl ) {
				filterAc = null;
				filters.classList.remove( 'pwbulk-filters--loading' );
			}
		}
	}

	function quickViewCloseBtn() {
		const btn = el( 'button', 'pwbulk-quick-view__close', '\u00d7' );
		btn.type = 'button';
		btn.setAttribute( 'aria-label', String( i18n.quickViewClose || '' ) );
		return btn;
	}

	async function toggleQuickView( link ) {
		const row = link.closest( 'tr' );
		if ( ! row ) {
			return;
		}
		const postId = String( link.dataset.postId || '' );
		const next = row.nextElementSibling;
		if (
			cls( next, 'pwbulk-quick-view-row' ) &&
			next.dataset.postId === postId
		) {
			next.remove();
			return;
		}

		const active = parseJson(
			row.closest( '.pwbulk-table' )?.dataset.activeFields || '[]',
			[]
		);
		const body = el(
			'div',
			'pwbulk-quick-view',
			el(
				'div',
				'pwbulk-quick-view__loading',
				String( i18n.quickViewLoading || '' )
			)
		);
		const td = el( 'td', '', body );
		td.colSpan = row.cells.length;
		const viewRow = el( 'tr', 'pwbulk-quick-view-row', td );
		viewRow.dataset.postId = postId;
		row.after( viewRow );

		try {
			const data = await api(
				`quick-view/${ encodeURIComponent( postId ) }`
			);
			const kids = [ quickViewCloseBtn() ];
			if ( ! active.includes( 'post_title' ) && data?.title ) {
				kids.push(
					el(
						'p',
						'pwbulk-quick-view__title',
						el( 'strong', '', String( data.title ) )
					)
				);
			}
			const content = el( 'div', 'pwbulk-quick-view__content' );
			content.innerHTML =
				typeof data?.content === 'string' ? data.content : '';
			body.replaceChildren( ...kids, content );
		} catch {
			body.replaceChildren(
				quickViewCloseBtn(),
				el(
					'p',
					'pwbulk-quick-view__error',
					String( i18n.quickViewError || '' )
				)
			);
		}
	}

	// Delegated Events

	on(
		'blur',
		( e ) => {
			if ( isBlurField( e.target ) ) {
				saveField( e.target );
			}
		},
		{ capture: true }
	);

	on( 'input', ( e ) => {
		if ( isField( e.target ) ) {
			onFieldInput( e.target );
		}
	} );

	on( 'change', ( e ) => {
		const t = e.target;
		if ( ! t?.matches ) {
			return;
		}
		if ( isField( t ) ) {
			onFieldChange( t );
		} else if (
			t.matches( '.pwbulk-dropdown__item input[type="checkbox"]' )
		) {
			saveDropdown( t );
		} else if ( cls( t, 'pwbulk-dropdown__operation' ) ) {
			const dd = t.closest( '.pwbulk-dropdown' );
			if ( dd ) {
				resetMultiSelect( dd );
			}
		} else if ( cls( t, 'pwbulk-filters__taxonomy-select' ) ) {
			onTaxFilter( t );
		} else if ( t.id === 'pwbulk-post-type' ) {
			onPostTypeChange( t );
		}
	} );

	on( 'keydown', ( e ) => {
		if (
			e.key === 'Enter' &&
			cls( e.target, 'pwbulk-field--singleline' )
		) {
			e.preventDefault();
			e.target.blur();
		}
	} );

	on( 'click', ( e ) => {
		const link = e.target?.closest?.( '.pwbulk-quick-view-trigger' );
		if ( link ) {
			e.preventDefault();
			toggleQuickView( link );
			return;
		}
		e.target
			?.closest?.( '.pwbulk-quick-view__close' )
			?.closest( '.pwbulk-quick-view-row' )
			?.remove();
	} );

	on(
		'toggle',
		( e ) => {
			const p = e.target;
			if ( ! cls( p, 'pwbulk-dropdown__panel' ) ) {
				return;
			}
			if ( e.newState === 'open' ) {
				const dd = p.closest( '.pwbulk-dropdown' );
				if (
					dd &&
					dd.dataset.fieldType !== 'taxonomy' &&
					! origVals.has( dd ) &&
					ddOp( dd ) !== 'set'
				) {
					ddCurrent( dd );
					resetMultiSelect( dd );
				}
				openPanel = p;
				openScrollX =
					p.closest( '.pwbulk-table-wrap' )?.scrollLeft ?? null;
				positionPopover( p );
			} else {
				if ( openPanel === p ) {
					openPanel = null;
					openScrollX = null;
				}
				Object.assign( p.style, {
					top: '',
					bottom: '',
					left: '',
					minWidth: '',
				} );
			}
		},
		{ capture: true }
	);

	on(
		'scroll',
		( e ) => {
			if (
				openPanel &&
				cls( e.target, 'pwbulk-table-wrap' ) &&
				( openScrollX === null ||
					Math.abs( e.target.scrollLeft - openScrollX ) > 4 )
			) {
				openPanel.hidePopover?.();
			}
		},
		{ capture: true, passive: true }
	);

	window.addEventListener( 'resize', () => openPanel?.hidePopover?.(), {
		signal,
	} );

	// Minimal jQuery compatibility bridge for external plugins (e.g. presswow-ai).
	if ( typeof window.jQuery === 'function' ) {
		window
			.jQuery( document )
			.off( '.pwbulkCompat' )
			.on(
				'change.pwbulkCompat blur.pwbulkCompat',
				'.pwbulk-field',
				function ( e ) {
					if ( e.originalEvent ) {
						return;
					}
					if ( e.type === 'change' ) {
						onFieldChange( this );
					} else if ( isBlurField( this ) ) {
						saveField( this );
					}
				}
			);
	}

	// Batched fallback auto-resize only for browsers lacking CSS `field-sizing: content`.
	if ( needsJsResize ) {
		const resizeAll = () => {
			const areas = qa( document, 'textarea.pwbulk-field' );
			areas.forEach( ( a ) => {
				a.style.height = 'auto';
			} );
			const hs = areas.map( ( a ) => a.scrollHeight );
			areas.forEach( ( a, i ) => {
				a.style.height = hs[ i ] + 'px';
			} );
		};
		if ( document.readyState === 'loading' ) {
			on( 'DOMContentLoaded', resizeAll, { once: true } );
		} else {
			resizeAll();
		}
	}
} )();
