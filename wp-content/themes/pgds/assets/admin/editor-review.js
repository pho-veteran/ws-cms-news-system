/*
 * Tòa soạn PGDS editor: review buttons of the PGDS meta box, reason dialog, result notice,
 * trimmed editor panels. Vanilla ES2020, no build step, no @wordpress/* imports: it talks to
 * the block editor only through the `window.wp.data` global WordPress already loads.
 */
( () => {
	'use strict';

	const config = window.pgdsEditorReview || { panels: [], messages: {} };
	const data = () => ( window.wp && window.wp.data ? window.wp.data : null );

	const COPY = {
		return: {
			title: 'Trả bài cho tác giả',
			intro: 'Tác giả sẽ thấy lý do ngay đầu bài và ở tab Trao đổi.',
			confirm: 'Trả bài',
			placeholder: 'Cần sửa gì để bài được duyệt?',
			chips: [ 'Thiếu nguồn ảnh', 'Sa-pô quá dài', 'Cần kiểm tra lại số liệu', 'Tít chưa rõ ý', 'Sai chính tả' ],
		},
		unpublish: {
			title: 'Gỡ bài khỏi trang',
			intro: 'Bài rời khỏi trang chủ và chuyên mục ngay. QTV có thể xuất bản lại.',
			confirm: 'Gỡ bài',
			placeholder: 'Vì sao gỡ bài?',
			chips: [ 'Sai thông tin', 'Vi phạm bản quyền ảnh', 'Theo yêu cầu của nhân vật', 'Trùng bài' ],
		},
	};

	/* Save unsaved edits first, so leaving the editor loses nothing. */
	const saveIfDirty = async () => {
		const wpData = data();
		if ( ! wpData ) {
			return;
		}
		const editor = wpData.select( 'core/editor' );
		if ( editor && editor.isEditedPostDirty && editor.isEditedPostDirty() ) {
			await wpData.dispatch( 'core/editor' ).savePost();
		}
	};

	const submit = async ( section, action, fields ) => {
		const nonces = JSON.parse( section.dataset.nonces || '{}' );
		await saveIfDirty();
		const form = document.createElement( 'form' );
		form.method = 'post';
		form.action = section.dataset.actionUrl;
		form.hidden = true;
		const values = Object.assign(
			{
				action: 'pgds_' + action,
				post_id: section.dataset.post,
				_wpnonce: nonces[ action ] || '',
				_wp_http_referer: window.location.pathname + window.location.search.replace( /([?&])pgds_workflow(_error|_post)?=[^&]*/g, '$1' ),
			},
			fields
		);
		Object.entries( values ).forEach( ( [ name, value ] ) => {
			const input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = name;
			input.value = value;
			form.append( input );
		} );
		document.body.append( form );
		form.submit();
	};

	const bindSection = ( section ) => {
		if ( section.dataset.pgdsBound ) {
			return;
		}
		section.dataset.pgdsBound = '1';

		const at = section.querySelector( '[data-pgds-review-at]' );
		section.querySelectorAll( 'input[name="pgds_review_when"]' ).forEach( ( radio ) => {
			radio.addEventListener( 'change', () => {
				if ( at ) {
					at.hidden = 'at' !== radio.value || ! radio.checked;
				}
			} );
		} );

		section.addEventListener( 'click', ( event ) => {
			const button = event.target.closest( '[data-pgds-review-action]' );
			if ( ! button ) {
				return;
			}
			const action = button.dataset.pgdsReviewAction;
			if ( 'approve' === action ) {
				const mode = section.querySelector( 'input[name="pgds_review_when"]:checked' );
				const date = section.querySelector( '#pgds-review-proposed' );
				button.disabled = true;
				submit( section, 'approve', { pgds_proposed_date: mode && 'at' === mode.value && date ? date.value : '' } ).catch( () => {
					button.disabled = false;
				} );
				return;
			}
			openReason( section, action );
		} );
	};

	/* Reason dialog: required reason, then the danger button confirms. */
	const dialog = document.getElementById( 'pgds-review-dialog' );
	let pending = null;
	const openReason = ( section, action ) => {
		const copy = COPY[ action ];
		if ( ! dialog || ! copy ) {
			return;
		}
		pending = { section, action };
		const reason = dialog.querySelector( '#pgds-review-reason' );
		const confirm = dialog.querySelector( '[data-pgds-review-confirm]' );
		const chips = dialog.querySelector( '[data-pgds-review-chips]' );
		dialog.querySelector( '.pgds-modal__title' ).textContent = copy.title;
		dialog.querySelector( '[data-pgds-review-intro]' ).textContent = copy.intro;
		confirm.textContent = copy.confirm;
		confirm.disabled = true;
		reason.value = '';
		reason.placeholder = copy.placeholder;
		chips.replaceChildren(
			...copy.chips.map( ( text ) => {
				const chip = document.createElement( 'button' );
				chip.type = 'button';
				chip.textContent = text;
				chip.dataset.pgdsChip = text;
				return chip;
			} )
		);
		dialog.showModal();
		reason.focus();
	};
	if ( dialog ) {
		const reason = dialog.querySelector( '#pgds-review-reason' );
		const confirm = dialog.querySelector( '[data-pgds-review-confirm]' );
		reason.addEventListener( 'input', () => {
			confirm.disabled = '' === reason.value.trim();
		} );
		dialog.addEventListener( 'click', ( event ) => {
			const chip = event.target.closest( '[data-pgds-chip]' );
			if ( ! chip ) {
				return;
			}
			reason.value = reason.value.trim() ? reason.value.trim() + ' ' + chip.dataset.pgdsChip : chip.dataset.pgdsChip;
			confirm.disabled = false;
			reason.focus();
		} );
		confirm.addEventListener( 'click', () => {
			const text = reason.value.trim();
			if ( ! pending || '' === text ) {
				return;
			}
			confirm.disabled = true;
			submit( pending.section, pending.action, { pgds_reason: text } ).catch( () => {
				confirm.disabled = false;
			} );
		} );
	}

	/* The meta box can be re-rendered by the editor; bind whatever section is present. */
	const bindAll = () => document.querySelectorAll( '[data-pgds-review]' ).forEach( bindSection );
	bindAll();
	new window.MutationObserver( bindAll ).observe( document.body, { childList: true, subtree: true } );

	/* Result of the last review action, as an editor notice. */
	const params = new window.URLSearchParams( window.location.search );
	const result = params.get( 'pgds_workflow' ) || params.get( 'pgds_workflow_error' );
	let noticeShown = ! result;
	let panelsTrimmed = 0 === ( config.panels || [] ).length;
	const settle = () => {
		const wpData = data();
		if ( ! wpData ) {
			return false;
		}
		if ( ! noticeShown && wpData.dispatch( 'core/notices' ) ) {
			wpData.dispatch( 'core/notices' ).createNotice(
				params.get( 'pgds_workflow' ) ? 'success' : 'error',
				config.messages[ result ] || 'Chưa thực hiện được thao tác.',
				{ id: 'pgds-review-result', isDismissible: true }
			);
			noticeShown = true;
		}
		const editor = wpData.dispatch( 'core/editor' );
		if ( ! panelsTrimmed && editor && editor.removeEditorPanel ) {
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
