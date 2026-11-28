<?php
/**
 * "Thành viên" regressions (EPIC #61, Phase 5). Run through WP-CLI:
 * wp eval-file tools/tests/admin-members-regression.php
 *
 * Only QTV opens the members page (others get the refusal screen with HTTP 403, over
 * HTTP with each role's auth cookie); role changes; a locked account cannot sign in,
 * loses its sessions and cannot request a reset link, and unlocking restores it; adding
 * a member creates the account with its role and group and a working activation link;
 * the action handlers refuse non-QTV users and bad nonces. All fixtures are removed on exit.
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
 * Run an action handler and return the wp_die() status it ended with (0 when it did not die).
 */
$run_handler = static function ( callable $handler, array $post ) {
	$die = static function () {
		return static function ( $message, $title = '', $args = array() ) {
			unset( $message, $title );
			throw new RuntimeException( 'wp_die:' . (int) ( is_array( $args ) && isset( $args['response'] ) ? $args['response'] : 500 ) );
		};
	};
	add_filter( 'wp_die_handler', $die, 999 );
	add_filter( 'wp_die_ajax_handler', $die, 999 );
	$_POST    = $post;
	$_REQUEST = $post;
	$status   = 0;
	try {
		$handler();
	} catch ( RuntimeException $exception ) {
		$status = str_starts_with( $exception->getMessage(), 'wp_die:' ) ? (int) substr( $exception->getMessage(), 7 ) : -1;
	} finally {
		remove_filter( 'wp_die_handler', $die, 999 );
		remove_filter( 'wp_die_ajax_handler', $die, 999 );
		$_POST    = array();
		$_REQUEST = array();
	}
	return $status;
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
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $users as $user_id ) {
		wp_delete_user( $user_id );
	}
}

if ( $failures ) {
	WP_CLI::error( sprintf( 'Members regressions: %d failure(s).', $failures ) );
}
WP_CLI::success( 'Members regressions passed.' );
