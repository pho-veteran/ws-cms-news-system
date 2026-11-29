/*
 * Tòa soạn PGDS editor: review buttons of the PGDS meta box, reason dialog, result notice,
 * trimmed editor panels. Vanilla ES2020, no build step, no @wordpress/* imports: it talks to
 * the block editor only through the `window.wp.data` global WordPress already loads.
 *
 * The forms the buttons submit are printed in the admin footer (editor-review.php), outside
 * Gutenberg's meta-box form, and looked up when used: the meta box can be re-rendered.
 */
( () => {
	'use strict';

	const config = window.pgdsEditorReview || { panels: [], messages: {} };
	const data = () => ( window.wp && window.wp.data ? window.wp.data : null );
	const dialog = () => document.getElementById( 'pgds-review-dialog' );

	/*
	 * PGDS meta-box fields that are not bridged into the editor store (display author, source,
	 * ranks…) do not make the post dirty: remember that one changed, so the pre-save runs
	 * (savePost() also posts the meta boxes). The review section itself is excluded.
	 */
	let metaBoxChanged = false;
	const trackMetaBox = ( event ) => {
		const target = event.target instanceof window.Element ? event.target : null;
		// The mockup layout (editor-mockup.js) moves the homepage group and "Gửi cho" out of the box into the panel tabs.
		if ( target && target.closest( '#pgds_article_meta, [data-pgds-moved]' ) && ! target.closest( '[data-pgds-review]' ) ) {
			metaBoxChanged = true;
		}
	};
	document.addEventListener( 'input', trackMetaBox, true );
	document.addEventListener( 'change', trackMetaBox, true );

	/*
	 * A returned draft gets no publication date: drop the date edit (QTV's editor pre-fills
	 * the proposed time, window.pgdsProposedDatePrefill) so the pre-save cannot write it to
	 * post_date. Core-data removes an edit equal to the stored value.
	 */
	const revertDateEdit = ( wpData ) => {
		const editor = wpData.select( 'core/editor' );
		if ( ! editor || ! editor.getCurrentPostAttribute ) {
			return;
		}
		if ( window.pgdsProposedDatePrefill || editor.getEditedPostAttribute( 'date' ) !== editor.getCurrentPostAttribute( 'date' ) ) {
			wpData.dispatch( 'core/editor' ).editPost( { date: editor.getCurrentPostAttribute( 'date' ) } );
		}
		window.pgdsProposedDatePrefill = '';
	};

	/* Take-down: unsaved edits must not go live just before the article comes down. Drop them, so leaving the editor does not prompt either. */
	const discardEdits = ( wpData ) => {
		const core = wpData.select( 'core' );
		const coreDispatch = wpData.dispatch( 'core' );
		if ( core && core.__experimentalGetDirtyEntityRecords && coreDispatch && coreDispatch.clearEntityRecordEdits ) {
			core.__experimentalGetDirtyEntityRecords().forEach( ( record ) => {
				coreDispatch.clearEntityRecordEdits( record.kind, record.name, record.key );
			} );
		}
		const editor = wpData.select( 'core/editor' );
		if ( editor && editor.isEditedPostDirty && editor.isEditedPostDirty() ) {
			// Fallback when the edits could not be cleared: silence the editor's "leave site?" prompt for this navigation only.
			window.addEventListener( 'beforeunload', ( event ) => event.stopImmediatePropagation(), { capture: true, once: true } );
		}
		metaBoxChanged = false;
	};

	/*
	 * Save unsaved edits first, so leaving the editor loses nothing. Resolves false when the
	 * save failed or left edits unsaved: savePost() reports errors as notices and resolves anyway.
	 */
	const saveFirst = async ( wpData ) => {
		const editor = wpData.select( 'core/editor' );
		if ( ! editor || ! editor.isEditedPostDirty ) {
			return true;
		}
		if ( ! editor.isEditedPostDirty() && ! metaBoxChanged ) {
			return true;
		}
		try {
			await wpData.dispatch( 'core/editor' ).savePost();
		} catch {
			return false;
		}
		if ( ( editor.didPostSaveRequestFail && editor.didPostSaveRequestFail() ) || editor.isEditedPostDirty() ) {
			return false;
		}
		metaBoxChanged = false;
		return true;
	};

	const send = async ( form, button, action ) => {
		if ( button ) {
			button.disabled = true;
		}
		const wpData = data();
		if ( wpData ) {
			if ( 'unpublish' === action ) {
				discardEdits( wpData );
			} else {
				if ( 'return' === action ) {
					revertDateEdit( wpData );
				}
				if ( ! ( await saveFirst( wpData ) ) ) {
					if ( button ) {
						button.disabled = false;
					}
					const box = dialog();
					if ( box && box.open ) {
						box.close();
					}
					const notices = wpData.dispatch( 'core/notices' );
					if ( notices ) {
						notices.createNotice( 'error', config.messages.save_failed || 'Chưa lưu được bài nên thao tác chưa được thực hiện.', { id: 'pgds-review-save-failed', isDismissible: true } );
					}
					return;
				}
			}
		}
		window.HTMLFormElement.prototype.submit.call( form );
	};

	/* Reason dialog: a quick reason or a typed one enables the danger button. */
	const syncConfirm = ( box ) => {
		const confirm = box.querySelector( '[data-pgds-review-confirm]' );
		const reason = box.querySelector( '#pgds-review-reason' );
		if ( confirm && reason ) {
			confirm.disabled = '' === reason.value.trim();
		}
	};

	const openReason = () => {
		const box = dialog();
		if ( ! box || 'function' !== typeof box.showModal ) {
			return;
		}
		const reason = box.querySelector( '#pgds-review-reason' );
		const form = box.querySelector( 'form' );
		if ( form ) {
			form.reset();
		}
		syncConfirm( box );
		if ( ! box.open ) {
			box.showModal();
		}
		if ( reason ) {
			reason.focus();
		}
	};

	document.addEventListener( 'click', ( event ) => {
		const target = event.target instanceof window.Element ? event.target : null;
		if ( ! target ) {
			return;
		}

		/* Read-only time choice (QTV, approved articles): the radios keep their look but do not change. */
		const radio = target.closest( '[data-pgds-readonly] input[type="radio"]' );
		if ( radio ) {
			event.preventDefault();
			return;
		}

		const chip = target.closest( '#pgds-review-dialog [data-pgds-chip]' );
		if ( chip ) {
			const box = dialog();
			const reason = box.querySelector( '#pgds-review-reason' );
			const text = chip.dataset.pgdsChip + '.';
			reason.value = reason.value ? reason.value.replace( /\s*$/, '' ) + ' ' + text : text;
			syncConfirm( box );
			reason.focus();
			return;
		}

		const button = target.closest( '[data-pgds-review-action]' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		if ( 'approve' !== button.dataset.pgdsReviewAction ) {
			openReason();
			return;
		}
		const form = document.getElementById( 'pgds-review-approve-form' );
		const section = button.closest( '[data-pgds-review]' );
		if ( ! form || ! section ) {
			return;
		}
		const mode = section.querySelector( 'input[name="pgds_review_when"]:checked' );
		const date = section.querySelector( '#pgds-review-proposed' );
		form.elements.pgds_proposed_date.value = mode && 'at' === mode.value && date ? date.value : '';
		send( form, button, 'approve' );
	} );

	document.addEventListener( 'keydown', ( event ) => {
		const target = event.target instanceof window.Element ? event.target : null;
		if ( target && target.matches( '[data-pgds-readonly] input[type="radio"]' ) && [ 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', ' ' ].includes( event.key ) ) {
			event.preventDefault();
		}
	} );

	document.addEventListener( 'change', ( event ) => {
		const radio = event.target instanceof window.Element ? event.target.closest( '[data-pgds-review] input[name="pgds_review_when"]' ) : null;
		if ( ! radio ) {
			return;
		}
		const at = radio.closest( '[data-pgds-review]' ).querySelector( '[data-pgds-review-at]' );
		if ( at ) {
			at.hidden = ! ( 'at' === radio.value && radio.checked );
		}
	} );

	document.addEventListener( 'input', ( event ) => {
		if ( event.target instanceof window.Element && event.target.matches( '#pgds-review-reason' ) ) {
			syncConfirm( dialog() );
		}
	} );

	document.addEventListener( 'submit', ( event ) => {
		const form = event.target instanceof window.HTMLFormElement && event.target.matches( '[data-pgds-review-form]' ) ? event.target : null;
		if ( ! form ) {
			return;
		}
		event.preventDefault();
		const reason = form.elements.pgds_reason;
		if ( ! reason || '' === reason.value.trim() ) {
			syncConfirm( dialog() );
			return;
		}
		send( form, form.querySelector( '[data-pgds-review-confirm]' ), form.dataset.pgdsReviewForm );
	} );

	/* Result of the last review action, as an editor notice; the query args go once shown. */
	const params = new window.URLSearchParams( window.location.search );
	const result = params.get( 'pgds_workflow' ) || params.get( 'pgds_workflow_error' );
	let noticeShown = ! result;
	let panelsTrimmed = 0 === ( config.panels || [] ).length;
	const settle = () => {
		const wpData = data();
		if ( ! wpData ) {
			return false;
		}
		const notices = wpData.dispatch( 'core/notices' );
		if ( ! noticeShown && notices ) {
			notices.createNotice(
				params.get( 'pgds_workflow' ) ? 'success' : 'error',
				config.messages[ result ] || 'Chưa thực hiện được thao tác.',
				{ id: 'pgds-review-result', isDismissible: true }
			);
			noticeShown = true;
			[ 'pgds_workflow', 'pgds_workflow_error', 'pgds_workflow_post' ].forEach( ( key ) => params.delete( key ) );
			const query = params.toString();
			window.history.replaceState( window.history.state, '', window.location.pathname + ( query ? '?' + query : '' ) + window.location.hash );
		}
		// core/editor owns the panels since WordPress 6.5; older builds only had core/edit-post.
		const editor = [ 'core/editor', 'core/edit-post' ]
			.map( ( name ) => {
				try {
					return wpData.dispatch( name );
				} catch {
					return null;
				}
			} )
			.find( ( store ) => store && 'function' === typeof store.removeEditorPanel );
		if ( ! panelsTrimmed && editor ) {
			config.panels.forEach( ( panel ) => editor.removeEditorPanel( panel ) );
			panelsTrimmed = true;
		}
		return noticeShown && panelsTrimmed;
	};
	let tries = 0;
	const retry = () => {
		if ( ! settle() && tries++ < 40 ) {
			window.setTimeout( retry, 250 );
		}
	};
	retry();
} )();
