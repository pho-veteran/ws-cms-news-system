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

	/* "Viết bài": choose the article type. */
	const newButton = document.querySelector( '.pgds-new > button' );
	const newMenu = document.getElementById( 'pgds-new-menu' );
	const setNewOpen = ( open, moveFocus = false ) => {
		if ( ! newButton || ! newMenu ) {
			return;
		}
		newMenu.hidden = ! open;
		newButton.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		if ( open && moveFocus ) {
			const first = newMenu.querySelector( 'a' );
			if ( first ) {
				first.focus();
			}
		}
	};
	if ( newButton && newMenu ) {
		newButton.addEventListener( 'click', () => setNewOpen( newMenu.hidden, true ) );
		document.addEventListener( 'click', ( event ) => {
			if ( ! newMenu.hidden && ! event.target.closest( '.pgds-new' ) ) {
				setNewOpen( false );
			}
		} );
	}

	document.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' !== event.key ) {
			return;
		}
		if ( newMenu && ! newMenu.hidden ) {
			setNewOpen( false );
			newButton.focus();
			return;
		}
		if ( isOpen() ) {
			setOpen( false );
		}
	} );
} )();
