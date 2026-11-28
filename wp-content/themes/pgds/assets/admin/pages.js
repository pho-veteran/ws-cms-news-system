/*
 * Tòa soạn PGDS pages: list filters (auto-submit, phone toggle).
 * Vanilla ES2020, no build step, no @wordpress/* imports.
 */
( () => {
	'use strict';

	/* Filters: selects and "Gửi cho tôi" apply at once; on a phone "Bộ lọc" shows the stacked fields. */
	const filters = document.getElementById( 'pgds-list-filters' );
	if ( filters ) {
		filters.querySelectorAll( '[data-pgds-autosubmit]' ).forEach( ( field ) => {
			field.addEventListener( 'change', () => filters.submit() );
		} );
		const toggle = document.querySelector( '.pgds-m-tools [aria-controls="pgds-list-filters"]' );
		if ( toggle ) {
			toggle.addEventListener( 'click', () => {
				const open = ! filters.classList.contains( 'is-open' );
				filters.classList.toggle( 'is-open', open );
				toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			} );
		}
	}
} )();
