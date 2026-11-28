/*
 * Tòa soạn PGDS admin shell: navigation drawer (≤860px), "Viết bài" type menu, brand block.
 * Vanilla ES2020, no build step, no @wordpress/* imports.
 */
( () => {
	'use strict';

	const body = document.body;
	const wrap = document.getElementById( 'adminmenuwrap' );
	const menuButton = document.querySelector( '.pgds-menu-btn' );
	const scrim = document.querySelector( '.pgds-nav-scrim' );
	const narrow = window.matchMedia( '(max-width: 860px)' );

	/* Brand block above the menu. */
	if ( wrap && ! wrap.querySelector( '.pgds-brand' ) ) {
		const brand = document.createElement( 'div' );
		brand.className = 'pgds-brand';
		brand.innerHTML = '<span class="pgds-brand__mark" aria-hidden="true">PG</span><span><span class="pgds-brand__name">Tòa soạn PGDS</span><span class="pgds-brand__sub">Phật giáo và Đời sống</span></span>';
		wrap.insertBefore( brand, wrap.firstChild );
	}

	if ( wrap ) {
		wrap.setAttribute( 'aria-label', 'Điều hướng chính' );
	}

	const isOpen = () => body.classList.contains( 'pgds-nav-open' );

	/* Closed on a narrow screen, the drawer is inert so Tab never reaches it. */
	const syncInert = () => {
		if ( ! wrap ) {
			return;
		}
		if ( narrow.matches && ! isOpen() ) {
			wrap.setAttribute( 'inert', '' );
		} else {
			wrap.removeAttribute( 'inert' );
		}
	};

	const setOpen = ( open, moveFocus = true ) => {
		body.classList.toggle( 'pgds-nav-open', open );
		if ( menuButton ) {
			menuButton.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			menuButton.setAttribute( 'aria-label', open ? 'Đóng menu' : 'Mở menu' );
		}
		if ( scrim ) {
			scrim.hidden = ! open;
		}
		syncInert();
		if ( ! moveFocus ) {
			return;
		}
		if ( open && wrap ) {
			const first = wrap.querySelector( '#adminmenu a' );
			if ( first ) {
				first.focus();
			}
		} else if ( ! open && menuButton ) {
			menuButton.focus();
		}
	};

	if ( menuButton ) {
		menuButton.addEventListener( 'click', () => setOpen( ! isOpen() ) );
	}
	if ( scrim ) {
		scrim.addEventListener( 'click', () => setOpen( false ) );
	}
	if ( wrap ) {
		wrap.addEventListener( 'click', ( event ) => {
			if ( narrow.matches && event.target.closest( 'a' ) ) {
				setOpen( false, false );
			}
		} );
	}
	narrow.addEventListener( 'change', () => {
		if ( ! narrow.matches && isOpen() ) {
			setOpen( false, false );
		}
		syncInert();
	} );
	syncInert();

	/* "Viết bài" opens the article-type dialog; every PGDS dialog closes on its close button or backdrop. */
	const newButton = document.querySelector( '.pgds-new-btn' );
	const newDialog = document.getElementById( 'pgds-new-dialog' );
	if ( newButton && newDialog && 'function' === typeof newDialog.showModal ) {
		newButton.addEventListener( 'click', () => newDialog.showModal() );
	}
	document.addEventListener( 'click', ( event ) => {
		const close = event.target.closest( '[data-pgds-dialog-close]' );
		if ( close && close.closest( 'dialog' ) ) {
			close.closest( 'dialog' ).close();
			return;
		}
		if ( 'DIALOG' === event.target.tagName && event.target.classList.contains( 'pgds-modal' ) ) {
			const box = event.target.getBoundingClientRect();
			const inside = event.clientX >= box.left && event.clientX <= box.right && event.clientY >= box.top && event.clientY <= box.bottom;
			if ( ! inside ) {
				event.target.close();
			}
		}
	} );

	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key && isOpen() ) {
			setOpen( false );
		}
	} );
} )();
