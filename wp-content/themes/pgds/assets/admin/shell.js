/*
 * Tòa soạn PGDS admin shell: navigation drawer (≤960px), "Viết bài" type menu, brand block.
 * Vanilla ES2020, no build step, no @wordpress/* imports.
 */
( () => {
	'use strict';

	const body = document.body;
	const wrap = document.getElementById( 'adminmenuwrap' );
	const menuButton = document.querySelector( '.pgds-menu-btn' );
	const scrim = document.querySelector( '.pgds-nav-scrim' );
	// 960px is WordPress's fold breakpoint: at or below it the rail is the off-canvas drawer.
	const narrow = window.matchMedia( '(max-width: 960px)' );
	const phone = window.matchMedia( '(max-width: 782px)' );

	/*
	 * WordPress's icon rail never applies to the PGDS shell. Its script adds `auto-fold` on the body when the
	 * screen reaches its ≤782px responsive mode and leaves it there after a resize, which folds the 240px rail
	 * (or the drawer) to icons at 783–960px; `folded` comes from the hidden collapse button. Both go, except
	 * `auto-fold` at ≤782px where WordPress's own responsive menu rules expect it.
	 */
	const unfold = () => {
		if ( body.classList.contains( 'folded' ) ) {
			body.classList.remove( 'folded' );
		}
		if ( ! phone.matches && body.classList.contains( 'auto-fold' ) ) {
			body.classList.remove( 'auto-fold' );
		}
	};
	if ( ! body.classList.contains( 'block-editor-page' ) ) {
		unfold();
		new window.MutationObserver( unfold ).observe( body, { attributes: true, attributeFilter: [ 'class' ] } );
		phone.addEventListener( 'change', unfold );
	}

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

	/*
	 * The rail is fixed by shell.css; only #adminmenu scrolls. WordPress's sticky-menu script still writes
	 * position/top/bottom on #adminmenuwrap while the page scrolls, and focus or scrollIntoView can scroll the
	 * wrapper itself (overflow: hidden still scrolls by script), pushing the brand off screen. Undo both.
	 */
	const menu = document.getElementById( 'adminmenu' );
	if ( wrap ) {
		const unpin = () => [ 'position', 'top', 'bottom' ].forEach( ( prop ) => wrap.style.removeProperty( prop ) );
		unpin();
		new window.MutationObserver( unpin ).observe( wrap, { attributes: true, attributeFilter: [ 'style' ] } );
		wrap.addEventListener( 'scroll', () => {
			if ( wrap.scrollTop ) {
				wrap.scrollTop = 0;
			}
		} );
	}

	/* Bring the current entry into the list's view only when it is outside it (block: nearest), never the page. */
	const revealCurrent = () => {
		if ( ! menu || menu.scrollHeight <= menu.clientHeight ) {
			return;
		}
		const shown = ( el ) => el && el.getClientRects().length > 0;
		const current = [ ...menu.querySelectorAll( '.wp-submenu li.current > a' ) ].find( shown ) || [ ...menu.querySelectorAll( 'li.current > a.menu-top, li.wp-has-current-submenu > a.menu-top' ) ].find( shown );
		if ( ! current ) {
			return;
		}
		const box = menu.getBoundingClientRect();
		const item = current.getBoundingClientRect();
		if ( item.top < box.top ) {
			menu.scrollTop -= box.top - item.top + 4;
		} else if ( item.bottom > box.bottom ) {
			menu.scrollTop += item.bottom - box.bottom + 4;
		}
	};
	revealCurrent();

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
		if ( open ) {
			revealCurrent();
		}
		if ( ! moveFocus ) {
			return;
		}
		if ( open && wrap ) {
			const first = wrap.querySelector( '#adminmenu a' );
			if ( first ) {
				first.focus( { preventScroll: true } );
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
		// Capture phase, ahead of WordPress: on touch screens and at ≤782px its menu script turns a tap on an
		// item with a sub-menu into "open the fly-out" or "toggle the item" and cancels the link. The rail has
		// no fly-outs, so the link is followed (stopping propagation keeps the default action).
		wrap.addEventListener( 'click', ( event ) => {
			const link = event.target.closest( 'a' );
			if ( ! link ) {
				return;
			}
			if ( link.matches( '#adminmenu li.wp-has-submenu > a' ) ) {
				event.stopPropagation();
			}
			if ( narrow.matches ) {
				setOpen( false, false );
			}
		}, true );
	}
	narrow.addEventListener( 'change', () => {
		if ( ! narrow.matches && isOpen() ) {
			setOpen( false, false );
		}
		syncInert();
	} );
	syncInert();

	/*
	 * "Viết bài" opens the article-type dialog; every PGDS dialog closes on its close button or backdrop.
	 * showModal() focuses the first type card, which drew it as selected after a mouse click. The first card
	 * takes focus only when the dialog is opened from the keyboard (Enter/Space give a click with detail 0,
	 * ArrowDown opens it too); a pointer opening focuses the dialog itself, with nothing highlighted.
	 */
	const newButton = document.querySelector( '.pgds-new-btn' );
	const newDialog = document.getElementById( 'pgds-new-dialog' );
	if ( newButton && newDialog && 'function' === typeof newDialog.showModal ) {
		newDialog.tabIndex = -1;
		const openNew = ( fromKeyboard ) => {
			if ( newDialog.open ) {
				return;
			}
			newDialog.showModal();
			const first = newDialog.querySelector( '.pgds-type-card' );
			if ( fromKeyboard && first ) {
				first.focus();
			} else {
				newDialog.focus( { preventScroll: true } );
			}
		};
		newButton.addEventListener( 'click', ( event ) => openNew( 0 === event.detail ) );
		newButton.addEventListener( 'keydown', ( event ) => {
			if ( 'ArrowDown' === event.key ) {
				event.preventDefault();
				openNew( true );
			}
		} );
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
