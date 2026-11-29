/*
 * Tòa soạn PGDS "Thành viên": role select, lock confirmation, passwords set by QTV, member drawer, toast.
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

	/* Passwords: "Tạo ngẫu nhiên" fills 16 letters and digits from the crypto RNG. */
	const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
	const MIN_PASSWORD = 8;
	const randomPassword = ( length = 16 ) => {
		// Rejection sampling keeps every character equally likely.
		const limit = 256 - ( 256 % ALPHABET.length );
		let out = '';
		while ( out.length < length ) {
			const bytes = window.crypto.getRandomValues( new Uint8Array( length * 2 ) );
			for ( const byte of bytes ) {
				if ( byte < limit && out.length < length ) {
					out += ALPHABET[ byte % ALPHABET.length ];
				}
			}
		}
		return /[A-Za-z]/.test( out ) && /\d/.test( out ) ? out : randomPassword( length );
	};
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-pgds-password-generate]' );
		if ( ! button ) {
			return;
		}
		const input = button.parentElement.querySelector( '[data-pgds-password]' );
		input.value = randomPassword();
		input.closest( '.pgds-field' ).classList.remove( 'is-error' );
		input.focus();
		input.select();
	} );
	// Same rule as pgds_member_check_password(); the server checks again.
	const passwordError = ( value ) => {
		if ( value.length < MIN_PASSWORD ) {
			return 'Mật khẩu cần ít nhất ' + MIN_PASSWORD + ' ký tự.';
		}
		if ( value.trim() !== value ) {
			return 'Mật khẩu không được bắt đầu hoặc kết thúc bằng khoảng trắng.';
		}
		return '';
	};

	/* "Đặt lại MK": QTV types or generates the new password; it is shown once after saving. */
	const passDialog = document.getElementById( 'pgds-member-password' );
	if ( passDialog ) {
		const passForm = passDialog.querySelector( '[data-pgds-password-form]' );
		const passDone = passDialog.querySelector( '[data-pgds-password-done]' );
		const passInput = passForm.querySelector( '[data-pgds-password]' );
		let selfDone = false;
		const showSelf = ( self ) => passDialog.querySelectorAll( '[data-pgds-password-self]' ).forEach( ( note ) => {
			note.hidden = ! self;
		} );
		document.querySelectorAll( '[data-pgds-member-reset]' ).forEach( ( link ) => {
			link.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				passDialog.querySelector( '.pgds-modal__title' ).textContent = 'Đặt mật khẩu mới cho ' + link.dataset.name;
				passForm.elements.user_id.value = link.dataset.user;
				passForm.elements._wpnonce.value = link.dataset.nonce;
				passInput.value = '';
				passInput.closest( '.pgds-field' ).classList.remove( 'is-error' );
				showSelf( 'self' in link.dataset );
				passForm.hidden = false;
				passDone.hidden = true;
				passDialog.showModal();
				passInput.focus();
			} );
		} );
		passForm.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			const password = passInput.value;
			const problem = passwordError( password );
			passInput.closest( '.pgds-field' ).classList.toggle( 'is-error', !! problem );
			if ( problem ) {
				toast( problem, true );
				passInput.focus();
				return;
			}
			const submit = passForm.querySelector( '[type="submit"]' );
			submit.disabled = true;
			let data;
			try {
				data = await post( passForm );
			} catch ( error ) {
				passInput.closest( '.pgds-field' ).classList.toggle( 'is-error', 'password' === error.field );
				toast( error.message, true );
				return;
			} finally {
				submit.disabled = false;
			}
			passInput.value = '';
			passDialog.querySelector( '.pgds-modal__title' ).textContent = 'Đã đặt mật khẩu mới';
			passDone.querySelector( '[data-pgds-password-done-title]' ).textContent = 'Đã đặt mật khẩu mới cho ' + data.name + '.';
			passDone.querySelector( '[data-pgds-created-new-password] input' ).value = password;
			showSelf( data.self );
			selfDone = !! data.self;
			passForm.hidden = true;
			passDone.hidden = false;
			passDone.querySelector( '[data-pgds-copy]' ).focus();
			toast( data.message );
		} );
		// The password is shown once: closing clears it. QTV who changed their own password signs in again.
		passDialog.addEventListener( 'close', () => {
			passDone.querySelector( '[data-pgds-created-new-password] input' ).value = '';
			if ( selfDone ) {
				window.location.reload();
			}
		} );
	}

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
		// The password never leaves this page except in the POST to admin-post.php; the JSON answer does not echo it.
		const showCreated = ( data, password ) => {
			const content = createdTemplate.content.cloneNode( true );
			content.querySelector( '[data-pgds-created-name]' ).textContent = 'Đã tạo tài khoản cho ' + data.name + '.';
			content.querySelector( '[data-pgds-created-login] input' ).value = data.login;
			content.querySelector( '[data-pgds-created-password] input' ).value = password;
			if ( data.login_url ) {
				content.querySelector( '[data-pgds-created-url] input' ).value = data.login_url;
			}
			drawer.querySelector( '#pgds-member-drawer-title' ).textContent = 'Đã thêm thành viên';
			form.replaceWith( content );
			created = true;
			// Focus moves into the new content; "Sao chép" is the next thing to do.
			const next = drawer.querySelector( '[data-pgds-created-login] [data-pgds-copy]' ) || drawer.querySelector( '.pgds-drawer__foot [data-pgds-dialog-close]' );
			if ( next ) {
				next.focus();
			}
		};
		if ( form ) {
			form.addEventListener( 'submit', async ( event ) => {
				const name = form.elements.name.value.trim();
				const email = form.elements.email.value.trim();
				const emailOk = /^\S+@\S+\.\S+$/.test( email );
				const password = form.elements.password.value;
				const problem = passwordError( password );
				form.elements.name.closest( '.pgds-field' ).classList.toggle( 'is-error', ! name );
				form.elements.email.closest( '.pgds-field' ).classList.toggle( 'is-error', ! emailOk );
				form.elements.password.closest( '.pgds-field' ).classList.toggle( 'is-error', !! problem );
				form.elements.login.closest( '.pgds-field' ).classList.remove( 'is-error' );
				if ( ! name || ! emailOk || problem ) {
					event.preventDefault();
					toast( ! name || ! emailOk ? 'Cần nhập họ tên và email hợp lệ.' : problem, true );
					return;
				}
				if ( ! createdTemplate ) {
					return;
				}
				event.preventDefault();
				const submit = form.querySelector( '[type="submit"]' );
				submit.disabled = true;
				try {
					showCreated( await post( form ), password );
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

	/* "Sao chép" next to a read-only value or the password field. */
	document.addEventListener( 'click', async ( event ) => {
		const button = event.target.closest( '[data-pgds-copy]' );
		if ( ! button ) {
			return;
		}
		const input = button.parentElement.querySelector( 'input' );
		if ( ! input.value ) {
			toast( 'Chưa có gì để sao chép.', true );
			return;
		}
		const done = button.dataset.pgdsCopy || 'Đã sao chép.';
		try {
			await window.navigator.clipboard.writeText( input.value );
			toast( done );
		} catch {
			input.select();
			// Older browsers and plain-http hosts have no async clipboard.
			if ( document.execCommand && document.execCommand( 'copy' ) ) {
				toast( done );
			} else {
				toast( 'Chưa sao chép được. Hãy chọn nội dung và sao chép thủ công.', true );
			}
		}
	} );
} )();
