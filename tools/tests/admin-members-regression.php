<?php
/**
 * "Thành viên" regressions (EPIC #61, Phase 5). Run through WP-CLI:
 * wp eval-file tools/tests/admin-members-regression.php
 *
 * Only QTV opens the members page (others get the refusal screen with HTTP 403, over
 * HTTP with each role's auth cookie); role changes; a locked account cannot sign in,
 * loses its sessions and cannot request a reset link, and unlocking restores it; adding
 * a member creates the account with its role and group and a working activation link;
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

	/* ---------- Lock ---------- */
	$login = get_userdata( $target )->user_login;
	$assert( wp_authenticate( $login, $passwords[ $target ] ) instanceof WP_User, 'an active account signs in' );
	$manager = WP_Session_Tokens::get_instance( $target );
	$manager->create( time() + HOUR_IN_SECONDS );
	$assert( true === pgds_member_set_locked( $target, true ) && pgds_member_is_locked( $target ), 'QTV locks the account' );
	$result = wp_authenticate( $login, $passwords[ $target ] );
	$assert( is_wp_error( $result ) && 'pgds_locked' === $result->get_error_code(), 'a locked account cannot sign in with its password' );
	$assert( array() === $manager->get_all(), 'locking ends every session of the account' );
	$assert( false === pgds_member_drop_locked_session( $target ), 'a locked account is never the current user' );
	$response = $request( $target, 'admin.php?page=pgds-newsroom' );
	$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	$location = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_header( $response, 'location' );
	$assert( 302 === $code && str_contains( $location, 'wp-login.php' ), sprintf( 'a fresh auth cookie of a locked account is sent to the login screen (HTTP %d %s)', $code, $location ) );
	$assert( is_wp_error( get_password_reset_key( get_userdata( $target ) ) ), 'a locked account cannot get a reset link' );
	$assert( is_wp_error( pgds_member_set_locked( $admin, true ) ) && ! pgds_member_is_locked( $admin ), 'QTV cannot lock their own account' );
	$response = $request( $admin, 'admin.php?page=pgds-members' );
	$html     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
	$assert( str_contains( $html, 'Đã khóa' ) && str_contains( $html, 'Mở khóa</button>' ) && str_contains( $html, 'class="is-locked"' ), 'the locked row shows "Đã khóa", "Mở khóa" and muted text' );
	$assert( true === pgds_member_set_locked( $target, false ) && ! pgds_member_is_locked( $target ), 'QTV unlocks the account' );
	$assert( wp_authenticate( $login, $passwords[ $target ] ) instanceof WP_User, 'the unlocked account signs in again' );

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
