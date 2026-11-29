/*
 * Tòa soạn PGDS "Thành viên": role select, lock confirmation, reset links, member drawer, toast.
 * Vanilla ES2020, no build step, no @wordpress/* imports. Every action also works as a plain form post.
 */
( () => {
	'use strict';

	const root = document.querySelector( '.pgds-toast-root' );
	let toastTimer = 0;

	const toast = ( message, isError = false ) => {
		if ( ! root ) {
			return;
		}
		const box = document.createElement( 'div' );
		box.className = 'pgds-toast' + ( isError ? ' is-error' : '' );
		box.setAttribute( 'role', 'status' );
		box.innerHTML = '<svg class="pgds-i" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' + ( isError ? 'M6 6l12 12M18 6 6 18' : 'M5 12l5 5 9-10' ) + '"/></svg>';
		const text = document.createElement( 'span' );
		text.textContent = message;
		box.append( text );
		// An open modal dialog sits in the top layer above the page, so the toast goes inside it.
		const host = document.querySelector( 'dialog[open]' ) || root;
		document.querySelectorAll( '.pgds-toast' ).forEach( ( old ) => old.remove() );
		host.append( box );
		window.clearTimeout( toastTimer );
		toastTimer = window.setTimeout( () => box.remove(), 4200 );
	};

	if ( root && root.firstElementChild ) {
		toastTimer = window.setTimeout( () => root.replaceChildren(), 4200 );
	}

	// `form.action` would return the hidden <input name="action">, so read the attribute.
	const post = async ( form ) => {
		const response = await window.fetch( form.getAttribute( 'action' ), {
			method: 'POST',
			body: new window.FormData( form ),
			credentials: 'same-origin',
			headers: { Accept: 'application/json' },
		} );
		const data = await response.json().catch( () => ( {} ) );
		if ( ! response.ok || ! data.ok ) {
			const error = new Error( data.message || 'Không lưu được thay đổi. Thử lại sau.' );
			error.field = data.field || '';
			throw error;
		}
		return data;
	};

	/* Role select: saves on change. */
	document.querySelectorAll( '[data-pgds-member-role]' ).forEach( ( select ) => {
		let previous = select.value;
		select.addEventListener( 'change', async () => {
			try {
				const data = await post( select.form );
				previous = select.value;
				toast( data.message );
			} catch ( error ) {
				select.value = previous;
				toast( error.message, true );
			}
		} );
	} );

	/* "Đặt lại MK": create the link, show it with "Sao chép" and try to copy it straight away. */
	const linkDialog = document.getElementById( 'pgds-member-link' );
	document.querySelectorAll( '[data-pgds-member-reset]' ).forEach( ( form ) => {
		form.addEventListener( 'submit', async ( event ) => {
			if ( ! linkDialog ) {
				return;
			}
			event.preventDefault();
			let data;
			try {
				data = await post( form );
			} catch ( error ) {
				toast( error.message, true );
				return;
			}
			linkDialog.querySelector( '.pgds-modal__title' ).textContent = 'Link đặt lại mật khẩu cho ' + data.name;
			linkDialog.querySelector( 'input' ).value = data.link;
			linkDialog.showModal();
			try {
				await window.navigator.clipboard.writeText( data.link );
				toast( data.message );
			} catch {
				// The link stays on screen; "Sao chép" or a manual copy still works.
			}
		} );
	} );

	/* "Khóa" asks first; "Mở khóa" posts straight away. */
	const lockDialog = document.getElementById( 'pgds-member-lock' );
	let lockForm = null;
	document.querySelectorAll( '[data-pgds-member-lock]' ).forEach( ( form ) => {
		form.addEventListener( 'submit', ( event ) => {
			if ( ! lockDialog || form.dataset.pgdsConfirmed ) {
				return;
			}
			event.preventDefault();
			lockForm = form;
			lockDialog.querySelector( '.pgds-modal__title' ).textContent = 'Khóa tài khoản ' + form.dataset.pgdsMemberLock + '?';
			lockDialog.showModal();
		} );
	} );
	if ( lockDialog ) {
		lockDialog.querySelector( '[data-pgds-lock-confirm]' ).addEventListener( 'click', () => {
			if ( lockForm ) {
				lockForm.dataset.pgdsConfirmed = '1';
				lockForm.requestSubmit();
			}
		} );
	}

	/* Member drawer. */
	const drawer = document.getElementById( 'pgds-member-drawer' );
	const openDrawer = () => {
		if ( ! drawer ) {
			return;
		}
		drawer.showModal();
		const first = drawer.querySelector( '#m-name' );
		if ( first ) {
			first.focus();
		}
	};
	const opener = document.querySelector( '[data-pgds-member-open]' );
	if ( opener ) {
		opener.addEventListener( 'click', () => {
			if ( drawer && drawer.querySelector( 'form' ) ) {
				openDrawer();
			} else {
				const url = new window.URL( window.location.href );
				url.searchParams.set( 'add', '1' );
				window.location.assign( url.toString() );
			}
		} );
	}
	if ( drawer ) {
		drawer.addEventListener( 'click', ( event ) => {
			if ( event.target === drawer ) {
				drawer.close();
			}
		} );
		const form = drawer.querySelector( '[data-pgds-member-add]' );
		const createdTemplate = document.getElementById( 'pgds-member-created' );
		let created = false;
		// The activation link travels only in the JSON response; the plain post is the no-JS fallback.
		const showCreated = ( data ) => {
			const content = createdTemplate.content.cloneNode( true );
			content.querySelector( '[data-pgds-created-name]' ).textContent = 'Đã tạo tài khoản cho ' + data.name + '.';
			if ( data.link ) {
				content.querySelector( '[data-pgds-created-failed]' ).remove();
				content.querySelector( '.pgds-linkbox input' ).value = data.link;
			} else {
				content.querySelectorAll( '[data-pgds-created-link]' ).forEach( ( node ) => node.remove() );
			}
			drawer.querySelector( '#pgds-member-drawer-title' ).textContent = 'Đã thêm thành viên';
			form.replaceWith( content );
			created = true;
			// Focus moves into the new content; "Sao chép" is the next thing to do.
			const next = drawer.querySelector( '.pgds-linkbox [data-pgds-copy]' ) || drawer.querySelector( '.pgds-drawer__foot [data-pgds-dialog-close]' );
			if ( next ) {
				next.focus();
			}
		};
		if ( form ) {
			form.addEventListener( 'submit', async ( event ) => {
				const name = form.elements.name.value.trim();
				const email = form.elements.email.value.trim();
				const emailOk = /^\S+@\S+\.\S+$/.test( email );
				form.elements.name.closest( '.pgds-field' ).classList.toggle( 'is-error', ! name );
				form.elements.email.closest( '.pgds-field' ).classList.toggle( 'is-error', ! emailOk );
				form.elements.login.closest( '.pgds-field' ).classList.remove( 'is-error' );
				if ( ! name || ! emailOk ) {
					event.preventDefault();
					toast( 'Cần nhập họ tên và email hợp lệ.', true );
					return;
				}
				if ( ! createdTemplate ) {
					return;
				}
				event.preventDefault();
				const submit = form.querySelector( '[type="submit"]' );
				submit.disabled = true;
				try {
					showCreated( await post( form ) );
				} catch ( error ) {
					if ( form.elements[ error.field ] ) {
						form.elements[ error.field ].closest( '.pgds-field' ).classList.add( 'is-error' );
					}
					toast( error.message, true );
				} finally {
					submit.disabled = false;
				}
			} );
		}
		// The table lists the new member after the drawer closes.
		drawer.addEventListener( 'close', () => {
			if ( created ) {
				const url = new window.URL( window.location.href );
				url.searchParams.delete( 'add' );
				window.location.assign( url.toString() );
			}
		} );
	}
	document.querySelectorAll( 'dialog[data-pgds-open]' ).forEach( ( dialog ) => {
		if ( dialog === drawer ) {
			openDrawer();
		} else {
			dialog.showModal();
		}
	} );

	/* "Sao chép" next to a link box. */
	document.addEventListener( 'click', async ( event ) => {
		const button = event.target.closest( '[data-pgds-copy]' );
		if ( ! button ) {
			return;
		}
		const input = button.parentElement.querySelector( 'input' );
		const done = 'Link kích hoạt' === input.getAttribute( 'aria-label' ) ? 'Đã sao chép link kích hoạt.' : 'Đã sao chép link đặt lại mật khẩu.';
		try {
			await window.navigator.clipboard.writeText( input.value );
			toast( done );
		} catch {
			input.select();
			// Older browsers and plain-http hosts have no async clipboard.
			if ( document.execCommand && document.execCommand( 'copy' ) ) {
				toast( done );
			} else {
				toast( 'Chưa sao chép được. Hãy chọn link và sao chép thủ công.', true );
			}
		}
	} );
} )();
