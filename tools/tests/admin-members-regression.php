<?php
/**
 * "Thành viên" regressions (EPIC #61, Phase 5). Run through WP-CLI:
 * wp eval-file tools/tests/admin-members-regression.php
 *
 * Only QTV opens the members page (others get the refusal screen with HTTP 403, over
 * HTTP with each role's auth cookie); role changes; a locked account cannot sign in (password
 * or application password), loses its sessions and pending activation / reset keys, cannot
 * request a reset link, and the lost-password form answers it like any other account;
 * unlocking restores it; adding a member creates the account with its role and group and a
 * working activation link (JSON for members.js, a 60-second one-time transient without JS);
 * accounts outside the newsroom roles show "Khác (…)" and keep their role;
 * QTV's role, reset-link and lock handlers work as members.js and the plain forms post them;
 * QTV cannot change or lock their own account and the last active QTV stays QTV and
 * unlocked; the action handlers refuse non-QTV users and bad nonces. All fixtures are removed on exit.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$failures = 0;
$assert   = static function ( $condition, $message ) use ( &$failures ) {
	if ( $condition ) {
		WP_CLI::log( 'PASS: ' . $message );
	} else {
		++$failures;
		WP_CLI::warning( 'FAIL: ' . $message );
	}
};

$original_user = get_current_user_id();
$users         = array();
$users_posts   = array();
$passwords     = array();

$create_user = static function ( $role ) use ( &$users, &$passwords ) {
	$login = 'pgds-members-' . strtolower( wp_generate_password( 10, false ) );
	$pass  = wp_generate_password( 20, false );
	$id    = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $login . '@example.invalid',
			'user_pass'    => $pass,
			'role'         => $role,
			'display_name' => 'Thử ' . $login,
		)
	);
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	$users[]          = $id;
	$passwords[ $id ] = $pass;
	return $id;
};

$origin = getenv( 'PGDS_PREVIEW_ORIGIN_URL' ) ? rtrim( (string) getenv( 'PGDS_PREVIEW_ORIGIN_URL' ), '/' ) : '';
$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' );

/**
 * GET a wp-admin path as a user, without following redirects.
 *
 * @return array|WP_Error
 */
$request = static function ( $user_id, $path ) use ( $origin, $host ) {
	$expire  = time() + HOUR_IN_SECONDS;
	$cookies = array(
		AUTH_COOKIE      => wp_generate_auth_cookie( $user_id, $expire, 'auth' ),
		LOGGED_IN_COOKIE => wp_generate_auth_cookie( $user_id, $expire, 'logged_in' ),
	);
	$header  = implode( '; ', array_map( static fn( $name, $value ) => $name . '=' . rawurlencode( $value ), array_keys( $cookies ), $cookies ) );
	return wp_remote_get(
		$origin . '/wp-admin/' . $path,
		array(
			'headers'     => array(
				'Host'   => $host,
				'Cookie' => $header,
			),
			'redirection' => 0,
			'timeout'     => 30,
		)
	);
};

/**
 * Run an action handler as the current user and report how it ended: the wp_die() status
 * (0 when it did not die), the redirect it sent and any JSON it printed.
 *
 * @return array{status:int,location:string,json:array}
 */
$run_handler_full = static function ( callable $handler, array $post, $json = false ) {
	$die      = static function () {
		return static function ( $message, $title = '', $args = array() ) {
			unset( $message, $title );
			throw new RuntimeException( 'wp_die:' . (int) ( is_array( $args ) && isset( $args['response'] ) ? $args['response'] : 500 ) );
		};
	};
	$redirect = static function ( $location ) {
		throw new RuntimeException( 'redirect:' . $location );
	};
	add_filter( 'wp_die_handler', $die, 999 );
	add_filter( 'wp_die_ajax_handler', $die, 999 );
	// Ahead of WP-CLI's own wp_redirect handler (priority 10), which only warns.
	add_filter( 'wp_redirect', $redirect, 1 );
	if ( $json ) {
		// wp_send_json() ends with wp_die() under AJAX, which the handler above turns into an exception.
		add_filter( 'wp_doing_ajax', '__return_true', 999 );
		$_SERVER['HTTP_ACCEPT'] = 'application/json';
	}
	$_POST    = $post;
	$_REQUEST = $post;
	$result   = array(
		'status'   => 0,
		'location' => '',
		'json'     => array(),
	);
	ob_start();
	try {
		$handler();
	} catch ( RuntimeException $exception ) {
		$message = $exception->getMessage();
		if ( str_starts_with( $message, 'wp_die:' ) ) {
			$result['status'] = (int) substr( $message, 7 );
		} elseif ( str_starts_with( $message, 'redirect:' ) ) {
			$result['location'] = substr( $message, 9 );
		} else {
			$result['status'] = -1;
		}
	} finally {
		$output = (string) ob_get_clean();
		remove_filter( 'wp_die_handler', $die, 999 );
		remove_filter( 'wp_die_ajax_handler', $die, 999 );
		remove_filter( 'wp_redirect', $redirect, 1 );
		remove_filter( 'wp_doing_ajax', '__return_true', 999 );
		unset( $_SERVER['HTTP_ACCEPT'] );
		$_POST    = array();
		$_REQUEST = array();
	}
	$decoded        = json_decode( $output, true );
	$result['json'] = is_array( $decoded ) ? $decoded : array();
	return $result;
};
$run_handler      = static function ( callable $handler, array $post ) use ( $run_handler_full ) {
	return $run_handler_full( $handler, $post )['status'];
};

/**
 * Treat every other administrator as locked, so the given admin is the last active QTV,
 * without writing to the real accounts.
 */
$only_admin_left = static function ( $keep ) {
	return static function ( $value, $user_id, $meta_key ) use ( $keep ) {
		if ( '_pgds_locked' !== $meta_key || (int) $user_id === (int) $keep ) {
			return $value;
		}
		$other = get_userdata( (int) $user_id );
		return $other && in_array( 'administrator', (array) $other->roles, true ) ? array( 1 ) : $value;
	};
};

try {
	$admin    = $create_user( 'administrator' );
	$editor   = $create_user( 'editor' );
	$reporter = $create_user( 'pgds_reporter' );
	$target   = $create_user( 'pgds_reporter' );

	/* ---------- Only QTV opens the page ---------- */
	$response = $request( $admin, 'admin.php?page=pgds-members' );
	$html     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
	$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	$assert( 200 === $code && str_contains( $html, 'class="pgds-tbl"' ), sprintf( 'QTV opens Thành viên with the members table (HTTP %d)', $code ) );
	$assert( str_contains( $html, esc_html( get_userdata( $target )->user_email ) ), 'the table lists the accounts with their email' );
	foreach ( array( 'Thành viên', 'Vai trò', 'Nhóm / lớp', 'Số bài', 'Hoạt động gần nhất', 'Trạng thái', 'Thao tác' ) as $heading ) {
		$assert( str_contains( $html, '<th>' . $heading . '</th>' ), 'the table has the column "' . $heading . '"' );
	}
	$assert( str_contains( $html, 'Thêm thành viên' ) && str_contains( $html, 'id="pgds-member-drawer"' ), 'QTV has "Thêm thành viên" and the member drawer' );
	$assert( str_contains( $html, 'Đặt lại MK' ) && str_contains( $html, 'Khóa</button>' ), 'rows carry "Đặt lại MK" and "Khóa"' );

	foreach ( array( $editor, $reporter ) as $user_id ) {
		$response = $request( $user_id, 'admin.php?page=pgds-members' );
		$body     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$role     = pgds_user_workflow_role( $user_id );
		$assert( 403 === $code, sprintf( '%s gets HTTP 403 on Thành viên (got %d)', strtoupper( $role ), $code ) );
		$assert( str_contains( $body, 'Bạn không có quyền vào trang này.' ) && ! str_contains( $body, 'class="pgds-tbl"' ), strtoupper( $role ) . ' sees the refusal screen, not the table' );
		$assert( str_contains( $body, 'class="pgds-topbar"' ), strtoupper( $role ) . ' keeps the newsroom shell around the refusal' );
	}

	/* ---------- Roles ---------- */
	wp_set_current_user( $admin );
	$assert( true === pgds_member_set_role( $target, 'btv' ) && 'btv' === pgds_user_workflow_role( $target ) && in_array( 'editor', get_userdata( $target )->roles, true ), 'QTV makes a PV a BTV (role editor)' );
	$assert( true === pgds_member_set_role( $target, 'qtv' ) && 'qtv' === pgds_user_workflow_role( $target ), 'QTV makes a BTV a QTV (role administrator)' );
	$assert( true === pgds_member_set_role( $target, 'pv' ) && 'pv' === pgds_user_workflow_role( $target ) && array( 'pgds_reporter' ) === array_values( get_userdata( $target )->roles ), 'QTV makes a QTV a PV again (only pgds_reporter)' );
	$assert( is_wp_error( pgds_member_set_role( $target, 'author' ) ), 'an unknown role is refused' );
	$assert( is_wp_error( pgds_member_set_role( $admin, 'pv' ) ) && 'qtv' === pgds_user_workflow_role( $admin ), 'QTV cannot change their own role' );
	$version = pgds_notifications_version();
	wp_set_current_user( $target ); // The feed is cached only for the user viewing it.
	pgds_newsroom_notifications( $target );
	wp_set_current_user( $admin );
	$assert( is_array( pgds_notifications_cache_get( 'feed', $target, $version ) ), 'the PV feed is cached before the role change' );
	pgds_member_set_role( $target, 'btv' );
	$assert( $version !== pgds_notifications_version() && null === pgds_notifications_cache_get( 'feed', $target, pgds_notifications_version() ), 'a role change invalidates the cached notifications feed' );
	$version = pgds_notifications_version();
	get_userdata( $target )->set_role( 'pgds_reporter' );
	$assert( $version !== pgds_notifications_version() && 'pv' === pgds_user_workflow_role( $target ), 'a role change made outside Thành viên also bumps the notifications version' );

	/* ---------- Lock ---------- */
	$login = get_userdata( $target )->user_login;
	$assert( wp_authenticate( $login, $passwords[ $target ] ) instanceof WP_User, 'an active account signs in' );
	$manager = WP_Session_Tokens::get_instance( $target );
	$manager->create( time() + HOUR_IN_SECONDS );
	// A link handed out before the lock, and an application password.
	$query = array();
	wp_parse_str( (string) wp_parse_url( (string) pgds_member_password_link( $target ), PHP_URL_QUERY ), $query );
	$pre_lock_key = (string) ( $query['key'] ?? '' );
	$assert( check_password_reset_key( $pre_lock_key, $login ) instanceof WP_User, 'a link issued before the lock is valid while the account is active' );
	$app_password = WP_Application_Passwords::create_new_application_password( $target, array( 'name' => 'pgds-members-test' ) );
	$app_auth     = static function () use ( $login, $app_password ) {
		add_filter( 'wp_is_application_passwords_available', '__return_true', 999 );
		add_filter( 'application_password_is_api_request', '__return_true', 999 );
		$_SERVER['PHP_AUTH_USER'] = $login;
		$_SERVER['PHP_AUTH_PW']   = is_array( $app_password ) ? $app_password[0] : '';
		try {
			return apply_filters( 'determine_current_user', false );
		} finally {
			unset( $_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'], $GLOBALS['wp_rest_application_password_uuid'] );
			remove_filter( 'wp_is_application_passwords_available', '__return_true', 999 );
			remove_filter( 'application_password_is_api_request', '__return_true', 999 );
		}
	};
	$assert( is_array( $app_password ) && $target === (int) $app_auth(), 'an active account signs in with its application password' );
	$assert( true === pgds_member_set_locked( $target, true ) && pgds_member_is_locked( $target ), 'QTV locks the account' );
	$result = wp_authenticate( $login, $passwords[ $target ] );
	$assert( is_wp_error( $result ) && 'pgds_locked' === $result->get_error_code(), 'a locked account cannot sign in with its password' );
	$assert( false === $app_auth(), 'a locked account cannot sign in with its application password' );
	$assert( array() === $manager->get_all(), 'locking ends every session of the account' );
	$assert( '' === get_userdata( $target )->user_activation_key, 'locking clears the pending activation / reset key' );
	$assert( is_wp_error( check_password_reset_key( $pre_lock_key, $login ) ), 'a link issued before the lock fails validation after the lock' );
	$errors = new WP_Error();
	do_action( 'validate_password_reset', $errors, get_userdata( $target ) );
	$assert( in_array( 'pgds_locked', $errors->get_error_codes(), true ), 'wp-login refuses to set the password of a locked account' );
	$assert( false === pgds_member_drop_locked_session( $target ), 'a locked account is never the current user' );
	$response = $request( $target, 'admin.php?page=pgds-newsroom' );
	$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	$location = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_header( $response, 'location' );
	$assert( 302 === $code && str_contains( $location, 'wp-login.php' ), sprintf( 'a fresh auth cookie of a locked account is sent to the login screen (HTTP %d %s)', $code, $location ) );
	$assert( is_wp_error( get_password_reset_key( get_userdata( $target ) ) ), 'a locked account cannot get a reset link' );
	$mails     = 0;
	$count_out = static function ( $short ) use ( &$mails ) {
		++$mails;
		return false === $short ? true : $short;
	};
	add_filter( 'pre_wp_mail', $count_out, 999 );
	$pagenow            = $GLOBALS['pagenow'] ?? null;
	$GLOBALS['pagenow'] = 'wp-login.php';
	try {
		$result = $run_handler_full( static fn() => retrieve_password( $login ), array( 'user_login' => $login ) );
	} finally {
		$GLOBALS['pagenow'] = $pagenow;
	}
	$assert( str_contains( $result['location'], 'wp-login.php?checkemail=confirm' ) && 0 === $result['status'], sprintf( 'the lost-password form answers a locked account like any other: "check your email" (%s)', $result['location'] ) );
	$assert( 0 === $mails && '' === get_userdata( $target )->user_activation_key, 'the lost-password form sends no email and creates no key for a locked account' );
	remove_filter( 'pre_wp_mail', $count_out, 999 );
	ob_start();
	pgds_render_member_row( get_userdata( $target ) );
	$row = (string) ob_get_clean();
	$assert( ! str_contains( $row, 'Đặt lại MK' ) && str_contains( $row, 'Mở khóa</button>' ), 'a locked row has "Mở khóa" and no "Đặt lại MK"' );
	$assert( is_wp_error( pgds_member_set_locked( $admin, true ) ) && ! pgds_member_is_locked( $admin ), 'QTV cannot lock their own account' );
	$response = $request( $admin, 'admin.php?page=pgds-members' );
	$html     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
	$assert( str_contains( $html, 'Đã khóa' ) && str_contains( $html, 'Mở khóa</button>' ) && str_contains( $html, 'class="is-locked"' ), 'the locked row shows "Đã khóa", "Mở khóa" and muted text' );
	$version = pgds_notifications_version();
	$assert( true === pgds_member_set_locked( $target, false ) && ! pgds_member_is_locked( $target ), 'QTV unlocks the account' );
	$assert( $version !== pgds_notifications_version(), 'unlocking bumps the notifications version' );
	$assert( wp_authenticate( $login, $passwords[ $target ] ) instanceof WP_User, 'the unlocked account signs in again' );
	$assert( is_wp_error( check_password_reset_key( $pre_lock_key, $login ) ), 'a link issued before the lock stays dead after the unlock' );

	/* ---------- Add a member ---------- */
	$email   = 'pgds-members-' . strtolower( wp_generate_password( 8, false ) ) . '@example.invalid';
	$created = pgds_member_create(
		array(
			'name'  => 'Trịnh Mai Phương',
			'email' => $email,
			'role'  => 'btv',
			'group' => 'Báo mạng điện tử K44',
		)
	);
	$assert( is_array( $created ) && $created['user_id'] > 0, 'QTV adds a member' );
	if ( is_array( $created ) ) {
		$users[] = $created['user_id'];
		$user    = get_userdata( $created['user_id'] );
		$assert( 'Trịnh Mai Phương' === $user->display_name && $email === $user->user_email && 'btv' === pgds_user_workflow_role( $user->ID ), 'the new member has the name, email and role given' );
		$assert( strtok( $email, '@' ) === $user->user_login, 'the login defaults to the email name' );
		$assert( 'Báo mạng điện tử K44' === get_user_meta( $user->ID, '_pgds_group', true ), 'the group is stored' );
		$query = array();
		wp_parse_str( (string) wp_parse_url( $created['link'], PHP_URL_QUERY ), $query );
		$key   = isset( $query['key'] ) ? (string) $query['key'] : '';
		$assert( 'rp' === ( $query['action'] ?? '' ) && $user->user_login === ( $query['login'] ?? '' ), 'the activation link opens the set-password screen for that login' );
		$assert( check_password_reset_key( $key, $user->user_login ) instanceof WP_User, 'the activation link key is valid' );
		$assert( 3 * DAY_IN_SECONDS === (int) apply_filters( 'password_reset_expiration', DAY_IN_SECONDS ), 'activation links last 72 hours' );
	}
	$again = pgds_member_create(
		array(
			'name'  => 'Người trùng email',
			'email' => $email,
			'role'  => 'pv',
		)
	);
	$assert( is_wp_error( $again ) && 'pgds_member_email' === $again->get_error_code(), 'a second account with the same email is refused' );
	$missing = pgds_member_create(
		array(
			'name'  => '',
			'email' => 'not-an-email',
		)
	);
	$assert( is_wp_error( $missing ) && 'pgds_member_required' === $missing->get_error_code(), 'name and a valid email are required' );
	$second = pgds_member_create(
		array(
			'name'  => 'Trịnh Mai Phương B',
			'email' => strtok( $email, '@' ) . '@second.example.invalid',
			'role'  => 'pv',
		)
	);
	if ( is_array( $second ) ) {
		$users[] = $second['user_id'];
	}
	$assert( is_array( $second ) && strtok( $email, '@' ) . '2' === $second['login'], 'a taken login gets a number suffix' );

	/* ---------- Add a member through the handler ---------- */
	wp_set_current_user( $admin );
	$flash_key = 'pgds_member_flash_' . $admin;
	delete_transient( $flash_key );
	$add_email = 'pgds-members-' . strtolower( wp_generate_password( 8, false ) ) . '@example.invalid';
	$add_post  = static fn( $mail ) => array(
		'action'   => 'pgds_member_add',
		'name'     => 'Lê Văn Thử',
		'email'    => $mail,
		'role'     => 'pv',
		'_wpnonce' => wp_create_nonce( 'pgds_member_add' ),
	);
	$result    = $run_handler_full( 'pgds_handle_member_add', $add_post( $add_email ), true );
	if ( email_exists( $add_email ) ) {
		$users[] = (int) email_exists( $add_email );
	}
	$assert( true === ( $result['json']['ok'] ?? null ) && str_contains( (string) ( $result['json']['link'] ?? '' ), 'action=rp' ) && 'Lê Văn Thử' === ( $result['json']['name'] ?? '' ), 'the add handler (JSON, members.js) returns the activation link in the response' );
	$assert( false === get_transient( $flash_key ), 'the add handler (JSON) stores no link in a transient' );
	$result = $run_handler_full( 'pgds_handle_member_add', $add_post( $add_email ), true );
	$assert( false === ( $result['json']['ok'] ?? null ) && 'email' === ( $result['json']['field'] ?? '' ), 'the add handler (JSON) refuses a taken email and names the field' );
	$plain_email = 'pgds-members-' . strtolower( wp_generate_password( 8, false ) ) . '@example.invalid';
	$result      = $run_handler_full( 'pgds_handle_member_add', $add_post( $plain_email ) );
	if ( email_exists( $plain_email ) ) {
		$users[] = (int) email_exists( $plain_email );
	}
	if ( ! wp_using_ext_object_cache() ) {
		$ttl = (int) get_option( '_transient_timeout_' . $flash_key ) - time();
		$assert( $ttl > 0 && $ttl <= MINUTE_IN_SECONDS, sprintf( 'the no-JS fallback keeps the link at most 60 seconds (%ds)', $ttl ) );
	}
	$flash = pgds_member_take_flash();
	$assert( str_contains( $result['location'], 'page=pgds-members' ) && str_contains( (string) ( $flash['created']['link'] ?? '' ), 'action=rp' ), 'the add handler (plain form) hands the link to the next page load' );
	$assert( array() === pgds_member_take_flash(), 'the no-JS link is deleted once displayed' );

	/* ---------- A failed activation key is explained, not an empty box ---------- */
	$fail_email = 'pgds-members-' . strtolower( wp_generate_password( 8, false ) ) . '@example.invalid';
	add_filter( 'allow_password_reset', '__return_false', 999 );
	try {
		$result = $run_handler_full( 'pgds_handle_member_add', $add_post( $fail_email ), true );
	} finally {
		remove_filter( 'allow_password_reset', '__return_false', 999 );
	}
	if ( email_exists( $fail_email ) ) {
		$users[] = (int) email_exists( $fail_email );
	}
	$assert( true === ( $result['json']['ok'] ?? null ) && '' === ( $result['json']['link'] ?? null ) && pgds_member_link_failed_text() === ( $result['json']['message'] ?? '' ), 'when the key cannot be created, the add handler says to use "Đặt lại MK"' );
	ob_start();
	pgds_render_member_created( array( 'name' => 'Lê Văn Thử', 'link' => '' ) );
	$box = (string) ob_get_clean();
	$assert( str_contains( $box, 'Không tạo được link kích hoạt. Dùng nút Đặt lại MK để tạo lại.' ) && ! str_contains( $box, 'pgds-linkbox' ), 'the drawer shows the hint instead of an empty link box' );

	/* ---------- Accounts outside the newsroom roles keep their role ---------- */
	foreach ( array( 'author', 'subscriber', 'contributor' ) as $other_role ) {
		$other = $create_user( $other_role );
		ob_start();
		pgds_render_member_row( get_userdata( $other ) );
		$row      = (string) ob_get_clean();
		$expected = 'Khác (' . translate_user_role( wp_roles()->role_names[ $other_role ] ) . ')';
		$assert( str_contains( $row, '<option value="" selected disabled>' . esc_html( $expected ) . '</option>' ) && ! preg_match( '/value="(pv|btv|qtv)" selected/', $row ), sprintf( 'an account with role %s shows "%s", not a newsroom role', $other_role, $expected ) );
		$result = $run_handler_full(
			'pgds_handle_member_role',
			array(
				'action'   => 'pgds_member_role',
				'user_id'  => $other,
				'_wpnonce' => wp_create_nonce( 'pgds_member_role_' . $other ),
			),
			true
		);
		$assert( false === ( $result['json']['ok'] ?? null ) && array( $other_role ) === array_values( get_userdata( $other )->roles ), sprintf( 'saving an account with role %s without choosing a role keeps its role', $other_role ) );
	}

	/* ---------- Last sign-in ---------- */
	pgds_member_record_login( $login, get_userdata( $target ) );
	$assert( abs( time() - (int) get_user_meta( $target, '_pgds_last_login', true ) ) < 5, 'signing in records the time' );
	$assert( 'Vừa xong' === pgds_member_last_seen( time() ) && 'Chưa đăng nhập' === pgds_member_last_seen( 0 ) && '3 ngày trước' === pgds_member_last_seen( time() - 3 * DAY_IN_SECONDS - HOUR_IN_SECONDS ), '"Hoạt động gần nhất" reads like the mockup' );

	/* ---------- QTV through the action handlers (what members.js and the plain forms post) ---------- */
	wp_set_current_user( $admin );
	$result = $run_handler_full(
		'pgds_handle_member_role',
		array(
			'action'   => 'pgds_member_role',
			'user_id'  => $target,
			'role'     => 'btv',
			'_wpnonce' => wp_create_nonce( 'pgds_member_role_' . $target ),
		),
		true
	);
	$assert( true === ( $result['json']['ok'] ?? null ) && 'btv' === pgds_user_workflow_role( $target ), 'the role handler (JSON) makes a PV a BTV' );
	$assert( str_contains( (string) ( $result['json']['message'] ?? '' ), 'thành Biên tập viên.' ), 'the role handler answers "Đã đổi … thành Biên tập viên."' );
	$result = $run_handler_full(
		'pgds_handle_member_role',
		array(
			'action'   => 'pgds_member_role',
			'user_id'  => $target,
			'role'     => 'pv',
			'_wpnonce' => wp_create_nonce( 'pgds_member_role_' . $target ),
		)
	);
	$flash  = pgds_member_take_flash();
	$assert( 'pv' === pgds_user_workflow_role( $target ) && str_contains( $result['location'], 'page=pgds-members' ) && empty( $flash['error'] ), 'the role handler (plain form) restores PV and returns to Thành viên' );
	$result = $run_handler_full(
		'pgds_handle_member_role',
		array(
			'action'   => 'pgds_member_role',
			'user_id'  => $admin,
			'role'     => 'pv',
			'_wpnonce' => wp_create_nonce( 'pgds_member_role_' . $admin ),
		),
		true
	);
	$assert( false === ( $result['json']['ok'] ?? null ) && 'qtv' === pgds_user_workflow_role( $admin ), 'the role handler refuses to change QTV\'s own role' );

	$result = $run_handler_full(
		'pgds_handle_member_reset',
		array(
			'action'   => 'pgds_member_reset',
			'user_id'  => $target,
			'_wpnonce' => wp_create_nonce( 'pgds_member_reset_' . $target ),
		),
		true
	);
	$query  = array();
	wp_parse_str( (string) wp_parse_url( (string) ( $result['json']['link'] ?? '' ), PHP_URL_QUERY ), $query );
	$assert( true === ( $result['json']['ok'] ?? null ) && 'rp' === ( $query['action'] ?? '' ) && $login === ( $query['login'] ?? '' ), 'the reset handler (JSON) returns a set-password link for the member' );
	$assert( check_password_reset_key( (string) ( $query['key'] ?? '' ), $login ) instanceof WP_User, 'the reset link key is valid' );
	$assert( get_userdata( $target )->display_name === ( $result['json']['name'] ?? '' ) && str_contains( (string) ( $result['json']['message'] ?? '' ), '72 giờ' ), 'the reset handler names the member and the 72-hour lifetime' );
	$result = $run_handler_full(
		'pgds_handle_member_reset',
		array(
			'action'   => 'pgds_member_reset',
			'user_id'  => $target,
			'_wpnonce' => wp_create_nonce( 'pgds_member_reset_' . $target ),
		)
	);
	$flash  = pgds_member_take_flash();
	$assert( str_contains( $result['location'], 'page=pgds-members' ) && str_contains( (string) ( $flash['reset']['link'] ?? '' ), 'action=rp' ), 'the reset handler (plain form) hands the link to the reset dialog' );

	$post_id = wp_insert_post(
		array(
			'post_title'  => 'Bài thử của thành viên bị khóa',
			'post_status' => 'publish',
			'post_author' => $target,
		)
	);
	$users_posts[] = $post_id;
	WP_Session_Tokens::get_instance( $target )->create( time() + HOUR_IN_SECONDS );
	$result = $run_handler_full(
		'pgds_handle_member_lock',
		array(
			'action'   => 'pgds_member_lock',
			'user_id'  => $target,
			'lock'     => '1',
			'_wpnonce' => wp_create_nonce( 'pgds_member_lock_' . $target ),
		)
	);
	$flash  = pgds_member_take_flash();
	$assert( pgds_member_is_locked( $target ) && str_contains( $result['location'], 'page=pgds-members' ), 'the lock handler locks the account' );
	$assert( str_contains( (string) ( $flash['message'] ?? '' ), 'Bài của bạn ấy vẫn giữ tên tác giả.' ), 'the lock handler says the author name stays' );
	$assert( array() === WP_Session_Tokens::get_instance( $target )->get_all(), 'the lock handler ends every session of the account' );
	$author = (int) get_post_field( 'post_author', $post_id );
	$assert( $target === $author && get_userdata( $target )->display_name === get_the_author_meta( 'display_name', $author ), 'a locked member keeps the author name on old articles' );
	$result = wp_authenticate( $login, $passwords[ $target ] );
	$assert( is_wp_error( $result ) && str_contains( $result->get_error_message(), 'Tài khoản này đã bị khóa.' ), 'wp-login shows the lock error to the locked member' );
	$result = $run_handler_full(
		'pgds_handle_member_lock',
		array(
			'action'   => 'pgds_member_lock',
			'user_id'  => $target,
			'lock'     => '0',
			'_wpnonce' => wp_create_nonce( 'pgds_member_lock_' . $target ),
		)
	);
	$flash  = pgds_member_take_flash();
	$assert( ! pgds_member_is_locked( $target ) && str_contains( (string) ( $flash['message'] ?? '' ), 'Đã mở khóa' ), 'the lock handler unlocks the account' );
	$assert( wp_authenticate( $login, $passwords[ $target ] ) instanceof WP_User, 'the member signs in again after the unlock' );
	$run_handler_full(
		'pgds_handle_member_lock',
		array(
			'action'   => 'pgds_member_lock',
			'user_id'  => $admin,
			'lock'     => '1',
			'_wpnonce' => wp_create_nonce( 'pgds_member_lock_' . $admin ),
		)
	);
	$flash = pgds_member_take_flash();
	$assert( ! pgds_member_is_locked( $admin ) && ! empty( $flash['error'] ), 'the lock handler refuses to lock QTV\'s own account' );

	/* ---------- The last active QTV stays QTV and unlocked ---------- */
	$admin2 = $create_user( 'administrator' );
	$assert( ! pgds_member_is_last_admin( $admin2 ), 'an administrator with other active administrators is not the last one' );
	$alone = $only_admin_left( $admin2 );
	add_filter( 'get_user_metadata', $alone, 5, 3 );
	try {
		$assert( pgds_member_is_last_admin( $admin2 ), 'with every other administrator locked, the account is the last active QTV' );
		$change = pgds_member_set_role( $admin2, 'btv' );
		$assert( is_wp_error( $change ) && 'pgds_member_last_admin' === $change->get_error_code() && 'qtv' === pgds_user_workflow_role( $admin2 ), 'the last active QTV cannot be made BTV' );
		$lock = pgds_member_set_locked( $admin2, true );
		$assert( is_wp_error( $lock ) && 'pgds_member_last_admin' === $lock->get_error_code(), 'the last active QTV cannot be locked' );
		$result = $run_handler_full(
			'pgds_handle_member_role',
			array(
				'action'   => 'pgds_member_role',
				'user_id'  => $admin2,
				'role'     => 'pv',
				'_wpnonce' => wp_create_nonce( 'pgds_member_role_' . $admin2 ),
			),
			true
		);
		$assert( false === ( $result['json']['ok'] ?? null ) && 'qtv' === pgds_user_workflow_role( $admin2 ), 'the role handler refuses to demote the last active QTV' );
		$assert( true === pgds_member_set_role( $admin2, 'qtv' ), 'keeping the last QTV as QTV is allowed' );
	} finally {
		remove_filter( 'get_user_metadata', $alone, 5 );
	}
	$assert( true === pgds_member_set_role( $admin2, 'btv' ) && 'btv' === pgds_user_workflow_role( $admin2 ), 'with another active QTV, an administrator can be made BTV' );

	/* ---------- Handlers refuse non-QTV users and bad nonces ---------- */
	foreach ( array( $editor, $reporter ) as $user_id ) {
		wp_set_current_user( $user_id );
		$status = $run_handler(
			'pgds_handle_member_role',
			array(
				'user_id'  => $target,
				'role'     => 'qtv',
				'_wpnonce' => wp_create_nonce( 'pgds_member_role_' . $target ),
			)
		);
		$assert( 403 === $status && 'pv' === pgds_user_workflow_role( $target ), strtoupper( pgds_user_workflow_role( $user_id ) ) . ' cannot change a role through admin-post.php (403)' );
		$status = $run_handler(
			'pgds_handle_member_lock',
			array(
				'user_id'  => $target,
				'lock'     => '1',
				'_wpnonce' => wp_create_nonce( 'pgds_member_lock_' . $target ),
			)
		);
		$assert( 403 === $status && ! pgds_member_is_locked( $target ), strtoupper( pgds_user_workflow_role( $user_id ) ) . ' cannot lock an account through admin-post.php (403)' );
		$before = get_userdata( $target )->user_activation_key;
		$status = $run_handler(
			'pgds_handle_member_reset',
			array(
				'user_id'  => $target,
				'_wpnonce' => wp_create_nonce( 'pgds_member_reset_' . $target ),
			)
		);
		$assert( 403 === $status && get_userdata( $target )->user_activation_key === $before, strtoupper( pgds_user_workflow_role( $user_id ) ) . ' cannot create a reset link through admin-post.php (403)' );
		$status = $run_handler( 'pgds_handle_member_add', array( 'name' => 'X', 'email' => 'x@example.invalid', '_wpnonce' => wp_create_nonce( 'pgds_member_add' ) ) );
		$assert( 403 === $status && ! email_exists( 'x@example.invalid' ), strtoupper( pgds_user_workflow_role( $user_id ) ) . ' cannot add a member through admin-post.php (403)' );
	}
	wp_set_current_user( $admin );
	$status = $run_handler(
		'pgds_handle_member_lock',
		array(
			'user_id'  => $target,
			'lock'     => '1',
			'_wpnonce' => 'invalid',
		)
	);
	$assert( 0 !== $status && ! pgds_member_is_locked( $target ), 'a bad nonce stops the lock handler' );

	/* ---------- Menu ---------- */
	foreach ( array( $editor, $reporter ) as $user_id ) {
		$response = $request( $user_id, 'admin.php?page=pgds-newsroom' );
		$body     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
		$assert( '' !== $body && ! str_contains( $body, 'page=pgds-members' ), strtoupper( pgds_user_workflow_role( $user_id ) ) . ' has no "Thành viên" entry' );
	}
} catch ( Throwable $exception ) {
	$assert( false, $exception->getMessage() );
} finally {
	wp_set_current_user( $original_user );
	foreach ( $users_posts as $post_id ) {
		wp_delete_post( (int) $post_id, true );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $users as $user_id ) {
		wp_delete_user( $user_id );
	}
}

if ( $failures ) {
	WP_CLI::error( sprintf( 'Members regressions: %d failure(s).', $failures ) );
}
WP_CLI::success( 'Members regressions passed.' );
