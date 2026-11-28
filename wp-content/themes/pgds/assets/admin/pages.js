/*
 * Tòa soạn PGDS pages: list filters (auto-submit, phone toggle) and the workflow confirmation dialog.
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

	/* Duyệt, Trả bài, Gỡ bài: one dialog, filled from the button that opened it. */
	const dialog = document.getElementById( 'pgds-workflow-dialog' );
	if ( ! dialog || 'function' !== typeof dialog.showModal ) {
		return;
	}
	const form = dialog.querySelector( 'form' );
	const title = dialog.querySelector( '#pgds-workflow-title' );
	const postLine = dialog.querySelector( '[data-pgds-dialog-post]' );
	const reasonField = dialog.querySelector( '[data-pgds-field="reason"]' );
	const reason = dialog.querySelector( '#pgds-workflow-reason' );
	const dateField = dialog.querySelector( '[data-pgds-field="date"]' );
	const submit = dialog.querySelector( '[data-pgds-dialog-submit]' );
	const modes = {
		approve: { title: 'Duyệt bài', submit: 'Duyệt bài', danger: false, reason: false, date: true, placeholder: '' },
		return: { title: 'Trả bài cho tác giả', submit: 'Trả bài', danger: true, reason: true, date: false, placeholder: 'Cần sửa gì để bài được duyệt?' },
		unpublish: { title: 'Gỡ bài khỏi trang', submit: 'Gỡ bài', danger: true, reason: true, date: false, placeholder: 'Vì sao gỡ bài?' },
	};

	const syncSubmit = () => {
		submit.disabled = ! reasonField.hidden && '' === reason.value.trim();
	};

	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-pgds-workflow]' );
		if ( ! button ) {
			return;
		}
		const mode = modes[ button.dataset.pgdsWorkflow ];
		if ( ! mode ) {
			return;
		}
		form.elements.action.value = 'pgds_' + button.dataset.pgdsWorkflow;
		form.elements.post_id.value = button.dataset.post;
		form.elements._wpnonce.value = button.dataset.nonce;
		title.textContent = mode.title;
		postLine.textContent = button.dataset.title || '';
		reasonField.hidden = ! mode.reason;
		reason.required = mode.reason;
		reason.value = '';
		reason.placeholder = mode.placeholder;
		dateField.hidden = ! mode.date;
		form.elements.pgds_proposed_date.value = '';
		submit.textContent = mode.submit;
		submit.classList.toggle( 'pgds-btn-primary', ! mode.danger );
		submit.classList.toggle( 'pgds-btn-danger', mode.danger );
		syncSubmit();
		dialog.showModal();
		( mode.reason ? reason : submit ).focus();
	} );
	reason.addEventListener( 'input', syncSubmit );
} )();
