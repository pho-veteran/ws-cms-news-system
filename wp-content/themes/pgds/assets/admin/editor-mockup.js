/*
 * Tòa soạn PGDS: the article editor in the mockup layout over WordPress's native block editor
 * (D14). Vanilla ES2020, no build step, no @wordpress/* imports: only the `window.wp` globals
 * WordPress already loads on the editor (wp.element, wp.data, wp.plugins, wp.editor).
 *
 * What it adds, all of it around native controls:
 * - the header crumb: "← Bài viết", the type tag, the stepper Viết bài → Biên tập duyệt →
 *   Xuất bản, the status name and the save time; and header copies of the PGDS review buttons
 *   ("Trả bài…", "Gỡ bài…", "Duyệt bài") that click the originals in the PGDS section;
 * - the banner above the canvas (return reason, take-down, proposed time, scheduled, live);
 * - the panel tabs Thông tin / Trang chủ / SEO / Trao đổi at the top of the document sidebar,
 *   each tab a PluginDocumentSettingPanel container. The PGDS and The SEO Framework meta boxes
 *   are moved into them. Every moved control gets the `form` attribute of Gutenberg's meta-box
 *   form, so `new FormData( form )` in the meta-box save still collects it; while a container
 *   is unmounted (Block tab, closed sidebar) the boxes wait in a hidden parking element, still
 *   in the document, so a save in that state posts them too.
 */
( () => {
	'use strict';

	const wp = window.wp;
	const config = window.pgdsEditorMockup;
	if ( ! wp || ! config || ! wp.element || ! wp.data || ! wp.plugins || ! wp.editor ) {
		return;
	}
	const { createElement: el, Fragment, useState, useEffect, createRoot } = wp.element;
	const { useSelect } = wp.data;
	const PluginDocumentSettingPanel = wp.editor.PluginDocumentSettingPanel || ( wp.editPost && wp.editPost.PluginDocumentSettingPanel );
	if ( ! PluginDocumentSettingPanel || ! createRoot ) {
		return;
	}

	const ALL_NOTES = 'edit-post/collab-history-sidebar';
	const PANEL_NAMES = [ 'tabs', 'review', 'fields', 'home', 'seo', 'talk' ];
	const PLUGIN = 'pgds-editor-mockup';

	/* ---------- Icons (mockup line icons) ---------- */
	const PATHS = {
		back: 'M15 6l-6 6 6 6',
		check: 'M5 12l5 5 9-10',
		x: 'M6 6l12 12M18 6L6 18',
		message: 'M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z',
		lock: 'M7 11V8a5 5 0 0 1 10 0v3M5 11h14v10H5z',
		clock: 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
		globe: 'M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z',
	};
	const icon = ( name, size = 16 ) => el(
		'svg',
		{ className: 'pgds-i', width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': 'true', focusable: 'false' },
		el( 'path', { d: PATHS[ name ] } )
	);

	/* ---------- Shared state: the open panel tab ---------- */
	let currentTab = 'info';
	const tabListeners = new Set();
	const setTab = ( tab ) => {
		currentTab = tab;
		document.body.dataset.pgdsTab = tab;
		tabListeners.forEach( ( listener ) => listener( tab ) );
	};
	document.body.dataset.pgdsTab = currentTab;

	/* Status of the article now: the stored display status, or the one a native save moved it to. */
	const displayStatus = ( raw ) => {
		if ( ! raw || raw === config.rawStatus || 'auto-draft' === raw ) {
			return config.status;
		}
		return { pending: 'pending', future: 'future', publish: 'publish', private: 'publish', draft: 'draft', trash: 'trash' }[ raw ] || 'draft';
	};
	const shortTime = ( value ) => {
		const m = /^(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d)/.exec( String( value || '' ) );
		return m ? `${ m[ 4 ] }:${ m[ 5 ] } · ${ m[ 3 ] }/${ m[ 2 ] }` : '';
	};
	const useSurface = () => {
		const read = () => {
			const select = document.querySelector( '[data-pgds="surface-select"]' );
			return select && config.types[ select.value ] ? select.value : config.surface;
		};
		const [ surface, setSurface ] = useState( read );
		useEffect( () => {
			const onChange = ( event ) => {
				if ( event.target instanceof window.Element && event.target.matches( '[data-pgds="surface-select"]' ) ) {
					setSurface( read() );
				}
			};
			document.addEventListener( 'change', onChange );
			return () => document.removeEventListener( 'change', onChange );
		}, [] );
		return surface;
	};
	const usePost = () => useSelect( ( select ) => {
		const editor = select( 'core/editor' );
		return {
			raw: editor.getCurrentPostAttribute( 'status' ),
			modified: editor.getCurrentPostAttribute( 'modified' ),
			date: editor.getEditedPostAttribute( 'date' ),
			isNew: editor.isEditedPostNew(),
			isSaving: editor.isSavingPost() && ! editor.isAutosavingPost(),
		};
	}, [] );

	/* ---------- Header ---------- */
	const Stepper = ( { status } ) => {
		const entry = config.statuses[ status ] || config.statuses.draft;
		const labels = config.steps;
		const current = entry.steps.indexOf( 'cur' );
		const bad = entry.steps.indexOf( 'bad' );
		const aria = 'Tiến độ bài: ' + entry.label + ( current >= 0 ? `, bước ${ current + 1 } trên 3 (${ labels[ current ] })` : '' ) + ( bad >= 0 ? `, ${ labels[ bad ] } trả lại` : '' );
		// The step whose label stays visible in the compact stepper: the current one, else the returned one, else the last done.
		let focus = current >= 0 ? current : bad;
		if ( focus < 0 ) {
			focus = Math.max( 0, entry.steps.lastIndexOf( 'done' ) );
		}
		return el(
			'ol',
			{ className: 'pgds-stepper' + ( entry.tone ? ' is-' + entry.tone : '' ), 'aria-label': aria },
			entry.steps.map( ( state, index ) => el(
				'li',
				{ key: index, className: [ state, index === focus ? 'is-focus' : '' ].filter( Boolean ).join( ' ' ) || undefined },
				el( 'span', { className: 'pgds-stepper__dot' }, 'done' === state ? icon( 'check', 12 ) : 'bad' === state ? icon( 'x', 12 ) : String( index + 1 ) ),
				el( 'span', { className: 'pgds-stepper__label' }, labels[ index ] )
			) )
		);
	};

	const Crumb = () => {
		const post = usePost();
		const surface = useSurface();
		const status = displayStatus( post.raw );
		const label = ( config.statuses[ status ] || config.statuses.draft ).label;
		let saved = 'Chưa lưu';
		if ( post.isSaving ) {
			saved = 'Đang lưu…';
		} else if ( ! post.isNew && post.modified ) {
			saved = 'Đã lưu ' + shortTime( post.modified );
		}
		const text = saved + ( config.author ? ' · ' + config.author : '' );
		return el(
			Fragment,
			null,
			el( 'a', { className: 'pgds-btn pgds-btn-ghost pgds-btn-sm pgds-ed-back', href: config.listUrl, 'aria-label': 'Bài viết' }, icon( 'back' ), el( 'span', { className: 'pgds-ed-back__text' }, 'Bài viết' ) ),
			el(
				'div',
				{ className: 'pgds-ed-crumb' },
				el( 'span', { className: 'pgds-ed-tag' }, config.types[ surface ] || config.types.article ),
				el( Stepper, { status } ),
				// On narrower screens the save time is hidden and lives in this tooltip.
				el( 'b', { className: 'pgds-ed-status', title: text }, label ),
				el( 'span', { className: 'pgds-ed-saved', title: text }, text )
			)
		);
	};

	/* Header copies of the PGDS review buttons: they click the originals in the PGDS section. */
	const REVIEW_LABELS = { return: 'Trả bài…', unpublish: 'Gỡ bài…', approve: 'Duyệt bài' };
	const ReviewActions = () => {
		const [ actions, setActions ] = useState( [] );
		useEffect( () => {
			const read = () => {
				const found = [ ...document.querySelectorAll( '[data-pgds-review] [data-pgds-review-action]' ) ].map( ( button ) => button.dataset.pgdsReviewAction );
				setActions( ( prev ) => ( prev.join() === found.join() ? prev : found ) );
			};
			read();
			const timer = window.setInterval( read, 1000 );
			return () => window.clearInterval( timer );
		}, [] );
		if ( ! actions.length ) {
			return null;
		}
		return el(
			Fragment,
			null,
			actions.map( ( action ) => el(
				'button',
				{
					key: action,
					type: 'button',
					className: 'pgds-btn ' + ( 'approve' === action ? 'pgds-btn-primary' : 'pgds-btn-danger' ),
					'data-pgds-proxy': action,
					'aria-haspopup': 'approve' === action ? undefined : 'dialog',
					onClick: () => {
						const original = document.querySelector( `[data-pgds-review] [data-pgds-review-action="${ action }"]` );
						if ( original && ! original.disabled ) {
							original.click();
						}
					},
				},
				'approve' === action ? icon( 'check' ) : null,
				REVIEW_LABELS[ action ] || action
			) )
		);
	};

	/* ---------- Banner above the canvas ---------- */
	const Banner = () => {
		const post = usePost();
		const status = displayStatus( post.raw );
		let banner = status === config.status ? config.banner : null;
		if ( 'future' === status ) {
			const when = shortTime( post.date );
			banner = { tone: 'violet', icon: 'clock', parts: [ { t: 'Bài sẽ tự xuất bản lúc ' }, { b: true, t: when || 'đã hẹn' }, { t: '.' } ] };
		} else if ( 'publish' === status && 'pv' !== config.role ) {
			banner = { tone: 'info', icon: 'globe', parts: [ { t: 'Bạn đang sửa bài ' }, { b: true, t: 'đang hiển thị trên trang' }, { t: '. Bấm “Cập nhật” để thay đổi có hiệu lực ngay.' } ] };
		}
		document.body.classList.toggle( 'pgds-ed-has-banner', !! banner );
		useEffect( () => {
			// The banner sits above the canvas iframe; the canvas then keeps only the mockup's 24px gap under it.
			const apply = () => {
				const frame = document.querySelector( 'iframe[name="editor-canvas"]' );
				const body = frame && frame.contentDocument ? frame.contentDocument.body : null;
				if ( body && body.classList.contains( 'editor-styles-wrapper' ) ) {
					body.style.paddingTop = banner ? '24px' : '';
				}
			};
			apply();
			const timer = window.setInterval( apply, 1000 );
			return () => window.clearInterval( timer );
		}, [ !! banner ] );
		if ( ! banner ) {
			return null;
		}
		return el(
			'div',
			{ className: 'pgds-banner pgds-banner--' + banner.tone, role: 'status' },
			icon( banner.icon ),
			el( 'div', null, banner.parts.map( ( part, index ) => ( part.b ? el( 'b', { key: index }, part.t ) : el( Fragment, { key: index }, part.t ) ) ) )
		);
	};

	/* ---------- Panel tabs ---------- */
	const useNoteCount = () => useSelect( ( select ) => {
		const records = select( 'core' ).getEntityRecords( 'root', 'comment', { post: config.postId, type: 'note', status: 'all', per_page: -1 } );
		return Array.isArray( records ) ? records.filter( ( note ) => ! note.parent ).length : 0;
	}, [] );
	const openNotes = () => wp.data.dispatch( 'core/interface' ).enableComplementaryArea( 'core', ALL_NOTES );

	const Tabs = () => {
		const [ tab, setLocal ] = useState( currentTab );
		const [ available, setAvailable ] = useState( { home: false, seo: false } );
		const notes = useNoteCount();
		useEffect( () => {
			tabListeners.add( setLocal );
			const read = () => {
				const home = document.querySelector( '[data-pgds-group="homepage"]' );
				const next = { home: !! home && ! home.hidden, seo: !! document.getElementById( 'tsf-inpost-box' ) };
				setAvailable( ( prev ) => ( prev.home === next.home && prev.seo === next.seo ? prev : next ) );
			};
			read();
			const timer = window.setInterval( read, 1000 );
			return () => {
				tabListeners.delete( setLocal );
				window.clearInterval( timer );
			};
		}, [] );
		const tabs = [ [ 'info', 'Thông tin' ] ];
		if ( available.home ) {
			tabs.push( [ 'home', 'Trang chủ' ] );
		}
		if ( available.seo ) {
			tabs.push( [ 'seo', 'SEO' ] );
		}
		tabs.push( [ 'talk', 'Trao đổi' ] );
		if ( ! tabs.some( ( entry ) => entry[ 0 ] === tab ) ) {
			window.setTimeout( () => setTab( 'info' ), 0 );
		}
		const onKeyDown = ( event ) => {
			const keys = { ArrowRight: 1, ArrowLeft: -1 };
			if ( ! keys[ event.key ] ) {
				return;
			}
			event.preventDefault();
			const index = tabs.findIndex( ( entry ) => entry[ 0 ] === tab );
			const next = tabs[ ( index + keys[ event.key ] + tabs.length ) % tabs.length ][ 0 ];
			setTab( next );
			window.setTimeout( () => {
				const button = document.querySelector( `.pgds-ptab[data-tab="${ next }"]` );
				if ( button ) {
					button.focus();
				}
			}, 0 );
		};
		return el(
			'div',
			{ className: 'pgds-ptabs', role: 'tablist', 'aria-label': 'Thông tin bài', onKeyDown },
			tabs.map( ( [ key, label ] ) => el(
				'button',
				{
					key,
					type: 'button',
					role: 'tab',
					className: 'pgds-ptab',
					'data-tab': key,
					'aria-selected': tab === key ? 'true' : 'false',
					tabIndex: tab === key ? 0 : -1,
					onClick: () => {
						setTab( key );
						if ( 'talk' === key && notes > 0 ) {
							openNotes();
						}
					},
				},
				label,
				'talk' === key && notes > 0 ? el( 'span', { className: 'pgds-ptab__count', 'aria-label': `${ notes } ghi chú` }, String( notes ) ) : null
			) )
		);
	};

	const Talk = () => {
		const notes = useNoteCount();
		return el(
			'div',
			{ className: 'pgds-ed-talk' },
			el( 'p', { className: 'pgds-ed-help' }, 'Trao đổi nội bộ của tòa soạn dùng Notes của WordPress: ghi chú gắn vào từng khối, trả lời và đánh dấu đã xử lý. Độc giả không bao giờ thấy.' ),
			notes > 0
				? el( 'button', { type: 'button', className: 'pgds-btn pgds-btn-primary pgds-btn-sm', onClick: openNotes }, `Mở tất cả ghi chú (${ notes })` )
				: el( 'p', { className: 'pgds-ed-help' }, 'Chưa có ghi chú. Chọn một khối trong bài, bấm nút ⋮ trên thanh công cụ của khối rồi chọn “Thêm ghi chú”.' )
		);
	};

	/* ---------- Moving the meta boxes into the panel ---------- */
	const parking = document.createElement( 'div' );
	parking.id = 'pgds-ed-parking';
	parking.hidden = true;

	const FORM_CONTROLS = 'input, select, textarea, button, fieldset, output, object';
	const moved = []; // { node, slot }
	const track = ( node, slot ) => {
		if ( node && ! moved.some( ( entry ) => entry.node === node ) ) {
			node.setAttribute( 'data-pgds-moved', slot );
			moved.push( { node, slot } );
		}
	};
	const formFor = () => {
		const form = document.querySelector( '.metabox-location-normal' );
		if ( form && ! form.id ) {
			form.id = 'pgds-metabox-form-normal';
		}
		return form;
	};
	const collect = () => {
		const box = document.getElementById( 'pgds_article_meta' );
		if ( box ) {
			box.classList.remove( 'closed' );
			box.querySelectorAll( '[data-pgds-review], [data-pgds-assignee]' ).forEach( ( section ) => track( section, 'review' ) );
			track( box.querySelector( '[data-pgds-group="homepage"]' ), 'home' );
			track( box, 'fields' );
		}
		const seo = document.getElementById( 'tsf-inpost-box' );
		if ( seo ) {
			seo.classList.remove( 'closed' );
			track( seo, 'seo' );
		}
		// Any other box in the main column follows the PGDS fields.
		document.querySelectorAll( '.metabox-location-normal .postbox, .metabox-location-advanced .postbox' ).forEach( ( other ) => track( other, 'fields' ) );
	};

	let scheduled = false;
	const place = () => {
		scheduled = false;
		const form = formFor();
		if ( ! form ) {
			return;
		}
		if ( ! parking.isConnected ) {
			document.body.appendChild( parking );
		}
		collect();
		moved.forEach( ( { node, slot } ) => {
			const target = document.querySelector( `.pgds-ed-slot[data-pgds-slot="${ slot }"]` ) || parking;
			if ( node.parentNode !== target ) {
				target.appendChild( node );
			}
			node.querySelectorAll( FORM_CONTROLS ).forEach( ( control ) => {
				if ( control.getAttribute( 'form' ) !== form.id ) {
					control.setAttribute( 'form', form.id );
				}
			} );
			if ( node.matches( FORM_CONTROLS ) && node.getAttribute( 'form' ) !== form.id ) {
				node.setAttribute( 'form', form.id );
			}
		} );
	};
	const schedule = () => {
		if ( ! scheduled ) {
			scheduled = true;
			window.queueMicrotask( place );
		}
	};

	const Slot = ( { name } ) => {
		useEffect( () => {
			place();
		}, [] );
		return el( 'div', { className: 'pgds-ed-slot', 'data-pgds-slot': name } );
	};

	/* ---------- Header and banner mounts (outside the React tree of the editor) ---------- */
	const mounts = {
		// First in the header, so the keyboard reaches the back link before the document tools.
		crumb: { className: 'pgds-ed-head', component: Crumb, parent: () => document.querySelector( '.editor-header' ), first: true },
		actions: { className: 'pgds-ed-actions', component: ReviewActions, parent: () => document.querySelector( '.editor-header__settings' ) },
		banner: { className: 'pgds-ed-banner', component: Banner, parent: () => document.querySelector( '.interface-interface-skeleton__content' ), first: true },
	};
	const mountAll = () => {
		Object.values( mounts ).forEach( ( mount ) => {
			const parent = mount.parent();
			if ( ! parent ) {
				return;
			}
			if ( ! mount.node ) {
				mount.node = document.createElement( 'div' );
				mount.node.className = mount.className;
				mount.root = createRoot( mount.node );
				mount.root.render( el( mount.component ) );
			}
			if ( mount.node.parentNode !== parent ) {
				if ( mount.first ) {
					parent.insertBefore( mount.node, parent.firstChild );
				} else {
					parent.appendChild( mount.node );
				}
			}
		} );
	};

	const observer = new window.MutationObserver( () => {
		mountAll();
		const stray = moved.some( ( { node, slot } ) => ! node.isConnected || ( node.parentNode === parking && document.querySelector( `.pgds-ed-slot[data-pgds-slot="${ slot }"]` ) ) || ( node.parentNode !== parking && ! node.parentNode.matches( `.pgds-ed-slot[data-pgds-slot="${ slot }"]` ) ) );
		if ( stray || ! moved.length ) {
			schedule();
		}
	} );
	observer.observe( document.body, { childList: true, subtree: true } );

	/* ---------- Panels in the document sidebar ---------- */
	const Panels = () => el(
		Fragment,
		null,
		el( PluginDocumentSettingPanel, { name: 'tabs', className: 'pgds-ed-panel pgds-ed-panel--tabs' }, el( Tabs ) ),
		el( PluginDocumentSettingPanel, { name: 'review', className: 'pgds-ed-panel pgds-ed-panel--info pgds-ed-panel--review' }, el( Slot, { name: 'review' } ) ),
		el( PluginDocumentSettingPanel, { name: 'fields', className: 'pgds-ed-panel pgds-ed-panel--info pgds-ed-panel--fields' }, el( Slot, { name: 'fields' } ) ),
		el( PluginDocumentSettingPanel, { name: 'home', className: 'pgds-ed-panel pgds-ed-panel--home' }, el( Slot, { name: 'home' } ) ),
		el( PluginDocumentSettingPanel, { name: 'seo', className: 'pgds-ed-panel pgds-ed-panel--seo' }, el( Slot, { name: 'seo' } ) ),
		el( PluginDocumentSettingPanel, { name: 'talk', className: 'pgds-ed-panel pgds-ed-panel--talk' }, el( Talk ) )
	);
	wp.plugins.registerPlugin( PLUGIN, { render: Panels } );

	/* The panels have no title row, so they must stay open (the editor stores that per user). */
	const openPanels = () => {
		const select = wp.data.select( 'core/editor' );
		const dispatch = wp.data.dispatch( 'core/editor' );
		if ( ! select || ! select.isEditorPanelOpened || ! dispatch.toggleEditorPanelOpened ) {
			return false;
		}
		PANEL_NAMES.forEach( ( name ) => {
			const id = `${ PLUGIN }/${ name }`;
			if ( ! select.isEditorPanelOpened( id ) ) {
				dispatch.toggleEditorPanelOpened( id );
			}
		} );
		return true;
	};
	let tries = 0;
	let sidebarChecked = false;
	const boot = () => {
		mountAll();
		schedule();
		// The settings panel is half of the mockup layout: open it once on wide screens if it was left closed (it can still be closed).
		const ui = wp.data.select( 'core/interface' );
		if ( ! sidebarChecked && ui && ui.getActiveComplementaryArea && wp.data.select( 'core/editor' ).getCurrentPostId() && window.matchMedia( '(min-width: 782px)' ).matches ) {
			sidebarChecked = true;
			if ( ! ui.getActiveComplementaryArea( 'core' ) ) {
				wp.data.dispatch( 'core/interface' ).enableComplementaryArea( 'core', 'edit-post/document' );
			}
		}
		if ( ( ! openPanels() || ! sidebarChecked ) && tries++ < 40 ) {
			window.setTimeout( boot, 250 );
		}
	};
	boot();
} )();
