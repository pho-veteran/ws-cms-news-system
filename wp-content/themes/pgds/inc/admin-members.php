<?php
/**
 * "Thành viên": the QTV members page (plan section 6, D7, EPIC #61 Phase 5).
 *
 * Lists every account with its newsroom role, group, article count, last sign-in and
 * state. QTV changes roles, locks and unlocks accounts (locking keeps the author name on
 * old articles), adds members one at a time with the password QTV chooses, and sets a new
 * password on request. QTV hands the credentials over themselves: the newsroom sends no
 * email and creates no activation link (D7). Passwords are never stored in plain text, not
 * even for a moment: they travel only in the request QTV posts. Every change goes through
 * admin-post.php with a nonce and a capability check; the page answers 403 to everyone but QTV.
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===========================================================================
 * Roles, account state and helpers.
 * ======================================================================== */

/**
 * Newsroom roles offered on the members page, mapped to WordPress roles.
 *
 * @return array<string,array{role:string,label:string,desc:string}>
 */
function pgds_member_roles() {
	return array(
		'pv'  => array(
			'role'  => 'pgds_reporter',
			'label' => 'Phóng viên',
			'desc'  => 'Viết bài, gửi duyệt. Chỉ thấy bài của mình.',
		),
		'btv' => array(
			'role'  => 'editor',
			'label' => 'Biên tập viên',
			'desc'  => 'Duyệt nội dung, trả bài, sửa bài đang hiển thị, gỡ bài.',
		),
		'qtv' => array(
			'role'  => 'administrator',
			'label' => 'Quản trị viên',
			'desc'  => 'Xuất bản, quản lý thành viên và phần kỹ thuật.',
		),
	);
}

/**
 * Whether an account is locked.
 *
 * @param int $user_id User ID.
 * @return bool
 */
function pgds_member_is_locked( $user_id ) {
	return (bool) get_user_meta( (int) $user_id, '_pgds_locked', true );
}

/**
 * Newsroom role key (pv|btv|qtv) matching the account's actual WordPress role, or '' when
 * the account has none of them (subscriber, author, contributor, custom roles).
 *
 * @param WP_User $user User.
 * @return string
 */
function pgds_member_role_key( WP_User $user ) {
	foreach ( array( 'qtv', 'btv', 'pv' ) as $key ) {
		if ( in_array( pgds_member_roles()[ $key ]['role'], (array) $user->roles, true ) ) {
			return $key;
		}
	}

	return '';
}

/**
 * Display name of an account's WordPress roles, for the "Khác (…)" role option.
 *
 * @param WP_User $user User.
 * @return string
 */
function pgds_member_other_role_label( WP_User $user ) {
	$names = array();
	foreach ( (array) $user->roles as $role ) {
		$names[] = isset( wp_roles()->role_names[ $role ] ) ? translate_user_role( wp_roles()->role_names[ $role ] ) : $role;
	}

	return sprintf( 'Khác (%s)', $names ? implode( ', ', $names ) : 'không có vai trò' );
}

/**
 * Whether an account is the last unlocked Quản trị viên, who must stay QTV and unlocked.
 *
 * @param int $user_id User ID.
 * @return bool
 */
function pgds_member_is_last_admin( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user || ! in_array( 'administrator', (array) $user->roles, true ) || pgds_member_is_locked( $user->ID ) ) {
		return false;
	}
	foreach ( get_users( array( 'role' => 'administrator', 'fields' => 'ID' ) ) as $other ) {
		if ( (int) $other !== (int) $user->ID && ! pgds_member_is_locked( (int) $other ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Lock or unlock an account. Locking signs the member out everywhere.
 *
 * @param int  $user_id User ID.
 * @param bool $locked  New state.
 * @return true|WP_Error
 */
function pgds_member_set_locked( $user_id, $locked ) {
	$user_id = (int) $user_id;
	if ( ! get_userdata( $user_id ) ) {
		return new WP_Error( 'pgds_member_missing', 'Không tìm thấy tài khoản.' );
	}
	if ( $user_id === get_current_user_id() ) {
		return new WP_Error( 'pgds_member_self', 'Không thể khóa tài khoản của chính bạn.' );
	}
	if ( $locked && pgds_member_is_last_admin( $user_id ) ) {
		return new WP_Error( 'pgds_member_last_admin', 'Phải còn ít nhất một Quản trị viên đang hoạt động.' );
	}

	if ( $locked ) {
		global $wpdb;

		update_user_meta( $user_id, '_pgds_locked', 1 );
		WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		// Revoke any unused reset key from core's lost-password form, so it cannot set a password that works after unlocking.
		$wpdb->update( $wpdb->users, array( 'user_activation_key' => '' ), array( 'ID' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_user_cache( $user_id );
	} else {
		delete_user_meta( $user_id, '_pgds_locked' );
	}
	pgds_member_notifications_changed();

	return true;
}

/**
 * Invalidate the cached "Thông báo" feeds and bell counts after an account change.
 *
 * Feeds are built per role (admin-newsroom.php), so a re-roled or locked account must not keep
 * a feed cached under its old state. Also runs for role changes made on the native user screens.
 */
function pgds_member_notifications_changed() {
	if ( function_exists( 'pgds_bump_notifications_version' ) ) {
		pgds_bump_notifications_version();
	}
}
add_action( 'set_user_role', 'pgds_member_notifications_changed', 10, 0 );
add_action( 'add_user_role', 'pgds_member_notifications_changed', 10, 0 );
add_action( 'remove_user_role', 'pgds_member_notifications_changed', 10, 0 );

/**
 * Give an account one of the newsroom roles.
 *
 * @param int    $user_id  User ID.
 * @param string $role_key pv|btv|qtv.
 * @return true|WP_Error
 */
function pgds_member_set_role( $user_id, $role_key ) {
	$user  = get_userdata( (int) $user_id );
	$roles = pgds_member_roles();
	if ( ! $user ) {
		return new WP_Error( 'pgds_member_missing', 'Không tìm thấy tài khoản.' );
	}
	if ( ! isset( $roles[ $role_key ] ) ) {
		return new WP_Error( 'pgds_member_role', 'Vai trò không hợp lệ.' );
	}
	if ( (int) $user->ID === get_current_user_id() ) {
		return new WP_Error( 'pgds_member_self', 'Không thể đổi vai trò của chính bạn.' );
	}
	if ( 'qtv' !== $role_key && pgds_member_is_last_admin( $user->ID ) ) {
		return new WP_Error( 'pgds_member_last_admin', 'Phải còn ít nhất một Quản trị viên đang hoạt động.' );
	}

	$user->set_role( $roles[ $role_key ]['role'] );

	return true;
}

/**
 * Shortest password QTV may give a member.
 *
 * @return int
 */
function pgds_member_min_password_length() {
	return 8;
}

/**
 * Check a password QTV typed or generated. Passwords are taken as typed (never sanitized).
 *
 * @param mixed $password Password.
 * @return true|WP_Error
 */
function pgds_member_check_password( $password ) {
	if ( ! is_string( $password ) || mb_strlen( $password ) < pgds_member_min_password_length() ) {
		return new WP_Error( 'pgds_member_password', sprintf( 'Mật khẩu cần ít nhất %d ký tự.', pgds_member_min_password_length() ) );
	}
	if ( trim( $password ) !== $password ) {
		return new WP_Error( 'pgds_member_password', 'Mật khẩu không được bắt đầu hoặc kết thúc bằng khoảng trắng.' );
	}

	return true;
}

/**
 * Password posted with an action, unslashed and otherwise untouched.
 *
 * @return string
 */
function pgds_member_posted_password() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified in pgds_member_guard(); a password must not be sanitized, it is only hashed.
	return isset( $_POST['password'] ) && is_string( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
}

/**
 * Give a member a new password and sign them out everywhere. A locked account must be
 * unlocked first.
 *
 * @param int    $user_id  User ID.
 * @param string $password New password.
 * @return true|WP_Error
 */
function pgds_member_set_password( $user_id, $password ) {
	$user_id = (int) $user_id;
	if ( ! get_userdata( $user_id ) ) {
		return new WP_Error( 'pgds_member_missing', 'Không tìm thấy tài khoản.' );
	}
	if ( pgds_member_is_locked( $user_id ) ) {
		return new WP_Error( 'pgds_member_locked', 'Tài khoản đang bị khóa. Mở khóa trước khi đặt mật khẩu mới.' );
	}
	$check = pgds_member_check_password( $password );
	if ( is_wp_error( $check ) ) {
		return $check;
	}

	wp_set_password( $password, $user_id );
	// The new hash already invalidates old auth cookies; also drop the stored sessions.
	WP_Session_Tokens::get_instance( $user_id )->destroy_all();

	return true;
}

/**
 * Create a member with the password QTV chose. No email is sent; QTV hands over the
 * login and password themselves.
 *
 * @param array $input name, email, login (optional), role (pv|btv|qtv), group (optional), password.
 * @return array{user_id:int,login:string}|WP_Error
 */
function pgds_member_create( array $input ) {
	$name     = trim( sanitize_text_field( (string) ( $input['name'] ?? '' ) ) );
	$email    = sanitize_email( (string) ( $input['email'] ?? '' ) );
	$login    = sanitize_user( (string) ( $input['login'] ?? '' ), true );
	$role     = (string) ( $input['role'] ?? 'pv' );
	$group    = trim( sanitize_text_field( (string) ( $input['group'] ?? '' ) ) );
	$password = $input['password'] ?? '';
	$roles    = pgds_member_roles();

	if ( '' === $name || ! is_email( $email ) ) {
		return new WP_Error( 'pgds_member_required', 'Cần nhập họ tên và email hợp lệ.' );
	}
	$check = pgds_member_check_password( $password );
	if ( is_wp_error( $check ) ) {
		return $check;
	}
	if ( email_exists( $email ) ) {
		return new WP_Error( 'pgds_member_email', 'Email này đã có tài khoản.' );
	}
	if ( ! isset( $roles[ $role ] ) ) {
		return new WP_Error( 'pgds_member_role', 'Vai trò không hợp lệ.' );
	}
	if ( '' === $login ) {
		$base  = sanitize_user( strtok( $email, '@' ), true );
		$base  = '' !== $base ? $base : 'thanhvien';
		$login = $base;
		for ( $i = 2; username_exists( $login ); $i++ ) {
			$login = $base . $i;
		}
	} elseif ( username_exists( $login ) ) {
		return new WP_Error( 'pgds_member_login', 'Tên đăng nhập này đã có người dùng.' );
	}

	$words   = preg_split( '/\s+/u', $name );
	$user_id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $email,
			'user_pass'    => $password,
			'display_name' => $name,
			'nickname'     => $name,
			'first_name'   => (string) end( $words ),
			'last_name'    => trim( implode( ' ', array_slice( $words, 0, -1 ) ) ),
			'role'         => $roles[ $role ]['role'],
		)
	);
	if ( is_wp_error( $user_id ) ) {
		return $user_id;
	}
	if ( '' !== $group ) {
		update_user_meta( $user_id, '_pgds_group', $group );
	}

	return array(
		'user_id' => (int) $user_id,
		'login'   => $login,
	);
}

/**
 * Initials of a display name (last two words).
 *
 * @param string $name Display name.
 * @return string
 */
function pgds_member_initials( $name ) {
	$short = '';
	foreach ( array_slice( (array) preg_split( '/\s+/u', trim( (string) $name ) ), -2 ) as $word ) {
		$short .= mb_strtoupper( mb_substr( $word, 0, 1 ) );
	}

	return $short;
}

/**
 * "Hoạt động gần nhất" in the words of the mockup.
 *
 * @param int $timestamp Last sign-in (Unix time), 0 when never.
 * @return string
 */
function pgds_member_last_seen( $timestamp ) {
	$timestamp = (int) $timestamp;
	if ( ! $timestamp ) {
		return 'Chưa đăng nhập';
	}
	$diff  = time() - $timestamp;
	$today = wp_date( 'Y-m-d' );
	$day   = wp_date( 'Y-m-d', $timestamp );
	if ( $diff < 2 * MINUTE_IN_SECONDS ) {
		return 'Vừa xong';
	}
	if ( $diff < HOUR_IN_SECONDS ) {
		return sprintf( '%d phút trước', (int) floor( $diff / MINUTE_IN_SECONDS ) );
	}
	if ( $day === $today ) {
		return 'Hôm nay ' . wp_date( 'H:i', $timestamp );
	}
	if ( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) === $day ) {
		return 'Hôm qua';
	}
	if ( $diff < MONTH_IN_SECONDS ) {
		return sprintf( '%d ngày trước', max( 2, (int) floor( $diff / DAY_IN_SECONDS ) ) );
	}
	if ( $diff < YEAR_IN_SECONDS ) {
		return sprintf( '%d tháng trước', max( 1, (int) floor( $diff / MONTH_IN_SECONDS ) ) );
	}

	return wp_date( 'd/m/Y', $timestamp );
}

/* ===========================================================================
 * Locked accounts cannot sign in; sign-ins are recorded.
 * ======================================================================== */

/**
 * Refuse the password sign-in of a locked account.
 *
 * @param WP_User|WP_Error|null $user Result so far.
 * @return WP_User|WP_Error|null
 */
function pgds_member_refuse_locked_login( $user ) {
	if ( $user instanceof WP_User && pgds_member_is_locked( $user->ID ) ) {
		return new WP_Error( 'pgds_locked', 'Tài khoản này đã bị khóa. Liên hệ Quản trị viên Tòa soạn để mở lại.' );
	}

	return $user;
}
add_filter( 'authenticate', 'pgds_member_refuse_locked_login', 100 );

/**
 * Drop any remaining cookie or application-password session of a locked account.
 *
 * @param int|false $user_id Resolved user.
 * @return int|false
 */
function pgds_member_drop_locked_session( $user_id ) {
	if ( $user_id && pgds_member_is_locked( (int) $user_id ) ) {
		return false;
	}

	return $user_id;
}
add_filter( 'determine_current_user', 'pgds_member_drop_locked_session', 100 );

/**
 * A locked account has no valid session token, so auth_redirect() and every cookie check
 * treat its cookies as signed out.
 *
 * @param mixed  $value    Short-circuit value.
 * @param int    $user_id  User ID.
 * @param string $meta_key Meta key.
 * @return mixed
 */
function pgds_member_hide_locked_sessions( $value, $user_id, $meta_key ) {
	if ( 'session_tokens' === $meta_key && pgds_member_is_locked( (int) $user_id ) ) {
		return array( array() );
	}

	return $value;
}
add_filter( 'get_user_metadata', 'pgds_member_hide_locked_sessions', 10, 3 );

/**
 * A locked account cannot request a password reset (core's lost-password form and users.php).
 * QTV's own "Đặt lại MK" is hidden on locked rows and refused by pgds_member_set_password().
 *
 * @param bool $allow   Whether the reset is allowed.
 * @param int  $user_id User ID.
 * @return bool
 */
function pgds_member_refuse_locked_reset( $allow, $user_id ) {
	return pgds_member_is_locked( (int) $user_id ) ? false : $allow;
}
add_filter( 'allow_password_reset', 'pgds_member_refuse_locked_reset', 10, 2 );

/**
 * The public lost-password form answers a locked account exactly like any other: it
 * redirects to "check your email" and sends nothing, so it does not reveal the lock.
 *
 * @param WP_Error      $errors    Errors so far.
 * @param WP_User|false $user_data Account asked for, false when none matches.
 */
function pgds_member_quiet_locked_lostpassword( $errors, $user_data ) {
	if ( 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) || ! $user_data instanceof WP_User || ! pgds_member_is_locked( $user_data->ID ) ) {
		return;
	}
	if ( is_wp_error( $errors ) && $errors->has_errors() ) {
		return;
	}
	// Same destination as wp-login.php after a successful request.
	$redirect_to = ! empty( $_REQUEST['redirect_to'] ) ? wp_unslash( $_REQUEST['redirect_to'] ) : 'wp-login.php?checkemail=confirm'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- core's own redirect_to, passed to wp_safe_redirect().
	wp_safe_redirect( $redirect_to );
	exit;
}
add_action( 'lostpassword_post', 'pgds_member_quiet_locked_lostpassword', 10, 2 );

/**
 * A locked account cannot set a password, even with a link issued before the lock.
 *
 * @param WP_Error         $errors Errors so far.
 * @param WP_User|WP_Error $user   Account of the key, or the key error.
 */
function pgds_member_refuse_locked_password_reset( $errors, $user ) {
	if ( $user instanceof WP_User && pgds_member_is_locked( $user->ID ) && is_wp_error( $errors ) ) {
		$errors->add( 'pgds_locked', 'Tài khoản này đã bị khóa. Liên hệ Quản trị viên Tòa soạn để mở lại.' );
	}
}
add_action( 'validate_password_reset', 'pgds_member_refuse_locked_password_reset', 10, 2 );

/**
 * Record the sign-in time shown as "Hoạt động gần nhất".
 *
 * @param string  $login Login name.
 * @param WP_User $user  User.
 */
function pgds_member_record_login( $login, $user ) {
	unset( $login );
	if ( $user instanceof WP_User ) {
		update_user_meta( $user->ID, '_pgds_last_login', time() );
	}
}
add_action( 'wp_login', 'pgds_member_record_login', 10, 2 );

/* ===========================================================================
 * Actions (admin-post.php).
 * ======================================================================== */

/**
 * Members page URL with an optional notice code.
 *
 * @param array $args Extra query arguments.
 * @return string
 */
function pgds_members_url( array $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=pgds-members' ) );
}

/**
 * Stop unless the current user may manage members and the nonce matches.
 *
 * @param string $action Nonce action.
 */
function pgds_member_guard( $action ) {
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_users' ) ) {
		wp_die( esc_html( 'Chỉ Quản trị viên quản lý thành viên.' ), esc_html( 'Không có quyền truy cập' ), array( 'response' => 403 ) );
	}
	check_admin_referer( $action );
}

/**
 * Hand a one-time result (message, form values, or the login of a member created by a no-JS
 * post) to the next page load. It never holds a password. Lives 60 seconds and is deleted
 * when first displayed.
 *
 * @param array $data Data.
 */
function pgds_member_flash( array $data ) {
	set_transient( 'pgds_member_flash_' . get_current_user_id(), $data, MINUTE_IN_SECONDS );
}

/**
 * Read and clear the one-time result.
 *
 * @return array
 */
function pgds_member_take_flash() {
	$key  = 'pgds_member_flash_' . get_current_user_id();
	$data = get_transient( $key );
	delete_transient( $key );

	return is_array( $data ) ? $data : array();
}

/**
 * Target user ID posted with an action.
 *
 * @return int
 */
function pgds_member_posted_user() {
	return isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in pgds_member_guard().
}

/**
 * Whether the request expects JSON (fetch from members.js).
 *
 * @return bool
 */
function pgds_member_wants_json() {
	return isset( $_SERVER['HTTP_ACCEPT'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ), 'application/json' );
}

/**
 * Change a member's role.
 */
function pgds_handle_member_role() {
	$user_id = pgds_member_posted_user();
	pgds_member_guard( 'pgds_member_role_' . $user_id );
	if ( ! current_user_can( 'promote_user', $user_id ) ) {
		wp_die( esc_html( 'Không có quyền đổi vai trò tài khoản này.' ), '', array( 'response' => 403 ) );
	}
	$role   = isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in pgds_member_guard().
	$result = pgds_member_set_role( $user_id, $role );
	$name   = get_userdata( $user_id ) ? get_userdata( $user_id )->display_name : '';
	$roles  = pgds_member_roles();
	$text   = is_wp_error( $result ) ? $result->get_error_message() : sprintf( 'Đã đổi %1$s thành %2$s.', $name, $roles[ $role ]['label'] );

	if ( pgds_member_wants_json() ) {
		wp_send_json( array( 'ok' => ! is_wp_error( $result ), 'message' => $text ), is_wp_error( $result ) ? 400 : 200 );
	}
	pgds_member_flash( array( 'message' => $text, 'error' => is_wp_error( $result ) ) );
	wp_safe_redirect( pgds_members_url() );
	exit;
}
add_action( 'admin_post_pgds_member_role', 'pgds_handle_member_role' );

/**
 * Lock or unlock a member.
 */
function pgds_handle_member_lock() {
	$user_id = pgds_member_posted_user();
	pgds_member_guard( 'pgds_member_lock_' . $user_id );
	if ( ! current_user_can( 'edit_user', $user_id ) ) {
		wp_die( esc_html( 'Không có quyền khóa tài khoản này.' ), '', array( 'response' => 403 ) );
	}
	$lock   = ! empty( $_POST['lock'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in pgds_member_guard().
	$result = pgds_member_set_locked( $user_id, $lock );
	$name   = get_userdata( $user_id ) ? get_userdata( $user_id )->display_name : '';
	if ( is_wp_error( $result ) ) {
		$text = $result->get_error_message();
	} else {
		$text = $lock ? sprintf( 'Đã khóa %s. Bài của bạn ấy vẫn giữ tên tác giả.', $name ) : sprintf( 'Đã mở khóa %s.', $name );
	}

	pgds_member_flash( array( 'message' => $text, 'error' => is_wp_error( $result ) ) );
	wp_safe_redirect( pgds_members_url() );
	exit;
}
add_action( 'admin_post_pgds_member_lock', 'pgds_handle_member_lock' );

/**
 * Set the new password QTV chose for a member ("Đặt lại MK"). Ends every session of the
 * account; QTV may also change their own password here and then signs in again.
 */
function pgds_handle_member_reset() {
	$user_id = pgds_member_posted_user();
	pgds_member_guard( 'pgds_member_reset_' . $user_id );
	if ( ! current_user_can( 'edit_user', $user_id ) ) {
		wp_die( esc_html( 'Không có quyền với tài khoản này.' ), '', array( 'response' => 403 ) );
	}
	$self   = get_current_user_id() === $user_id;
	$result = pgds_member_set_password( $user_id, pgds_member_posted_password() );
	$name   = get_userdata( $user_id ) ? get_userdata( $user_id )->display_name : '';
	if ( is_wp_error( $result ) ) {
		$text = $result->get_error_message();
	} else {
		$text = sprintf( 'Đã đặt mật khẩu mới cho %s.', $name ) . ( $self ? ' Bạn cần đăng nhập lại bằng mật khẩu mới.' : '' );
	}

	if ( pgds_member_wants_json() ) {
		// The password is not echoed back: members.js shows the one QTV just sent.
		wp_send_json(
			array(
				'ok'        => ! is_wp_error( $result ),
				'name'      => $name,
				'self'      => $self,
				'login_url' => wp_login_url( pgds_members_url() ),
				'message'   => $text,
				'field'     => is_wp_error( $result ) && 'pgds_member_password' === $result->get_error_code() ? 'password' : '',
			),
			is_wp_error( $result ) ? 400 : 200
		);
	}
	pgds_member_flash( array( 'message' => is_wp_error( $result ) ? $text : $text . ' Mật khẩu mới là mật khẩu bạn vừa nhập.', 'error' => is_wp_error( $result ) ) );
	wp_safe_redirect( $self && ! is_wp_error( $result ) ? wp_login_url( pgds_members_url() ) : pgds_members_url() );
	exit;
}
add_action( 'admin_post_pgds_member_reset', 'pgds_handle_member_reset' );

/**
 * Add a member with the password QTV chose, then show the login details to hand over
 * ("Thêm người tiếp theo" opens a new form).
 */
function pgds_handle_member_add() {
	pgds_member_guard( 'pgds_member_add' );
	if ( ! current_user_can( 'create_users' ) ) {
		wp_die( esc_html( 'Không có quyền tạo tài khoản.' ), '', array( 'response' => 403 ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in pgds_member_guard().
	$input = array(
		'name'  => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
		'email' => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
		'login' => isset( $_POST['login'] ) ? sanitize_user( wp_unslash( $_POST['login'] ), true ) : '',
		'role'  => isset( $_POST['role'] ) ? sanitize_key( wp_unslash( $_POST['role'] ) ) : 'pv',
		'group' => isset( $_POST['group'] ) ? sanitize_text_field( wp_unslash( $_POST['group'] ) ) : '',
	);
	// phpcs:enable
	// The password goes only to wp_insert_user(); $input (which may be flashed back to the form) never holds it.
	$result = pgds_member_create( $input + array( 'password' => pgds_member_posted_password() ) );

	if ( is_wp_error( $result ) ) {
		$fields = array(
			'pgds_member_email'    => 'email',
			'pgds_member_login'    => 'login',
			'pgds_member_password' => 'password',
		);
		$field  = $fields[ $result->get_error_code() ] ?? '';
		if ( pgds_member_wants_json() ) {
			wp_send_json(
				array(
					'ok'      => false,
					'message' => $result->get_error_message(),
					'field'   => $field,
				),
				400
			);
		}
		pgds_member_flash(
			array(
				'message' => $result->get_error_message(),
				'error'   => true,
				'form'    => $input,
				'field'   => $field,
			)
		);
	} else {
		if ( pgds_member_wants_json() ) {
			wp_send_json(
				array(
					'ok'        => true,
					'name'      => $input['name'],
					'login'     => $result['login'],
					'login_url' => wp_login_url(),
					'message'   => sprintf( 'Đã tạo tài khoản cho %s.', $input['name'] ),
				)
			);
		}
		pgds_member_flash(
			array(
				'created' => array(
					'name'  => $input['name'],
					'login' => $result['login'],
				),
			)
		);
	}
	wp_safe_redirect( pgds_members_url() );
	exit;
}
add_action( 'admin_post_pgds_member_add', 'pgds_handle_member_add' );

/* ===========================================================================
 * Page.
 * ======================================================================== */

/**
 * Only QTV may open the page; others get the refusal screen with a 403 status.
 */
function pgds_members_page_status() {
	if ( ! current_user_can( 'manage_options' ) ) {
		status_header( 403 );
	}
}
add_action( 'load-toplevel_page_pgds-members', 'pgds_members_page_status' );

/**
 * Every account, QTV first, then BTV, then PV, by name.
 *
 * @return WP_User[]
 */
function pgds_members_list() {
	$order = array(
		'qtv' => 0,
		'btv' => 1,
		'pv'  => 2,
	);
	$users = get_users(
		array(
			'orderby' => 'display_name',
			'order'   => 'ASC',
		)
	);
	usort(
		$users,
		static function ( $a, $b ) use ( $order ) {
			$by_role = $order[ pgds_user_workflow_role( $a->ID ) ] <=> $order[ pgds_user_workflow_role( $b->ID ) ];
			return 0 !== $by_role ? $by_role : strcoll( $a->display_name, $b->display_name );
		}
	);

	return $users;
}

/**
 * Groups already in use, offered in the "Nhóm / lớp" field.
 *
 * @return string[]
 */
function pgds_member_groups() {
	global $wpdb;

	$groups = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> '' ORDER BY meta_value", '_pgds_group' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	return array_map( 'strval', (array) $groups );
}

/**
 * Hidden fields of an admin-post form.
 *
 * @param string $action  Action name.
 * @param string $nonce   Nonce action.
 * @param int    $user_id Target user (0 for none).
 */
function pgds_member_form_fields( $action, $nonce, $user_id = 0 ) {
	printf( '<input type="hidden" name="action" value="%s">', esc_attr( $action ) );
	if ( $user_id ) {
		printf( '<input type="hidden" name="user_id" value="%d">', (int) $user_id );
	}
	wp_nonce_field( $nonce );
}

/**
 * One table row.
 *
 * @param WP_User $user User.
 */
function pgds_render_member_row( WP_User $user ) {
	$self   = (int) $user->ID === get_current_user_id();
	$locked = pgds_member_is_locked( $user->ID );
	$role   = pgds_member_role_key( $user );
	$group  = (string) get_user_meta( $user->ID, '_pgds_group', true );
	$action = admin_url( 'admin-post.php' );
	$name   = $user->display_name;
	?>
	<tr class="<?php echo $locked ? 'is-locked' : ''; ?>">
		<td>
			<div class="pgds-who">
				<span class="pgds-avatar" aria-hidden="true"><?php echo esc_html( pgds_member_initials( $name ) ); ?></span>
				<div><b><?php echo esc_html( $name . ( $self ? ' (bạn)' : '' ) ); ?></b><small><?php echo esc_html( $user->user_email ); ?></small></div>
			</div>
		</td>
		<td>
			<form method="post" action="<?php echo esc_url( $action ); ?>" class="pgds-member-role">
				<?php pgds_member_form_fields( 'pgds_member_role', 'pgds_member_role_' . $user->ID, $user->ID ); ?>
				<select class="pgds-select" name="role" style="width:136px" aria-label="<?php echo esc_attr( 'Vai trò của ' . $name ); ?>"<?php disabled( $self ); ?> data-pgds-member-role>
					<?php if ( '' === $role ) : // Not a newsroom role: show it as is; a disabled option posts no role, so saving leaves it alone. ?>
						<option value="" selected disabled><?php echo esc_html( pgds_member_other_role_label( $user ) ); ?></option>
					<?php endif; ?>
					<?php foreach ( pgds_member_roles() as $key => $definition ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>"<?php selected( $role, $key ); ?>><?php echo esc_html( $definition['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<noscript><button type="submit" class="pgds-btn pgds-btn-sm">Lưu</button></noscript>
			</form>
		</td>
		<td data-label="Nhóm / lớp"><?php echo esc_html( '' !== $group ? $group : '—' ); ?></td>
		<td data-label="Số bài"><?php echo esc_html( number_format_i18n( (int) count_user_posts( $user->ID, 'post' ) ) ); ?></td>
		<td data-label="Hoạt động gần nhất"><?php echo esc_html( pgds_member_last_seen( (int) get_user_meta( $user->ID, '_pgds_last_login', true ) ) ); ?></td>
		<td><?php echo $locked ? '<span class="pgds-pill pgds-st-unpublished">Đã khóa</span>' : '<span class="pgds-pill pgds-st-publish">Đang hoạt động</span>'; ?></td>
		<td>
			<div class="pgds-row-actions">
				<?php if ( ! $locked ) : // A locked account is unlocked first, then gets a new password. ?>
					<a class="pgds-btn pgds-btn-sm" href="<?php echo esc_url( pgds_members_url( array( 'reset' => $user->ID ) ) ); ?>" title="Đặt mật khẩu mới cho thành viên" data-pgds-member-reset data-user="<?php echo (int) $user->ID; ?>" data-name="<?php echo esc_attr( $name ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'pgds_member_reset_' . $user->ID ) ); ?>"<?php echo $self ? ' data-self' : ''; ?>>Đặt lại MK</a>
				<?php endif; ?>
				<?php if ( ! $self ) : ?>
					<form method="post" action="<?php echo esc_url( $action ); ?>"<?php echo $locked ? '' : ' data-pgds-member-lock="' . esc_attr( $name ) . '"'; ?>>
						<?php pgds_member_form_fields( 'pgds_member_lock', 'pgds_member_lock_' . $user->ID, $user->ID ); ?>
						<input type="hidden" name="lock" value="<?php echo $locked ? '0' : '1'; ?>">
						<button type="submit" class="pgds-btn pgds-btn-sm<?php echo $locked ? '' : ' pgds-btn-danger'; ?>"><?php echo esc_html( $locked ? 'Mở khóa' : 'Khóa' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</td>
	</tr>
	<?php
}

/**
 * Password input with "Tạo ngẫu nhiên" and "Sao chép". type=text on purpose: QTV reads the
 * password and hands it over.
 *
 * @param string $id    Input id.
 * @param string $label Label.
 * @param string $help  Help text.
 * @param bool   $error Whether the last post was refused because of this password.
 */
function pgds_member_password_field( $id, $label, $help, $error = false ) {
	?>
	<div class="pgds-field<?php echo $error ? ' is-error' : ''; ?>">
		<label class="pgds-label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?> <span class="pgds-req">*</span></label>
		<div class="pgds-linkbox pgds-passbox">
			<input class="pgds-input" id="<?php echo esc_attr( $id ); ?>" name="password" type="text" autocomplete="new-password" autocapitalize="off" spellcheck="false" minlength="<?php echo (int) pgds_member_min_password_length(); ?>" required data-pgds-password>
			<button type="button" class="pgds-btn" data-pgds-password-generate>Tạo ngẫu nhiên</button>
			<button type="button" class="pgds-btn" data-pgds-copy="Đã sao chép mật khẩu.">Sao chép</button>
		</div>
		<p class="pgds-help"><?php echo esc_html( $help ); ?></p>
	</div>
	<?php
}

/**
 * One read-only value with "Sao chép" in the box shown after creating a member.
 *
 * @param string $label Label.
 * @param string $value Value.
 * @param string $key   data-pgds-created-* key members.js fills in.
 * @param string $done  Toast after copying.
 */
function pgds_member_credential( $label, $value, $key, $done ) {
	?>
	<div class="pgds-cred" data-pgds-created-<?php echo esc_attr( $key ); ?>>
		<span class="pgds-cred__label"><?php echo esc_html( $label ); ?></span>
		<div class="pgds-linkbox"><input class="pgds-input" readonly value="<?php echo esc_attr( $value ); ?>" aria-label="<?php echo esc_attr( $label ); ?>"><button type="button" class="pgds-btn" data-pgds-copy="<?php echo esc_attr( $done ); ?>">Sao chép</button></div>
	</div>
	<?php
}

/**
 * Body and footer of the drawer once a member is created: login, password and sign-in
 * address to hand over. After a JSON post members.js fills the password QTV just typed;
 * after a no-JS post the page no longer knows the password, so it says so instead.
 *
 * @param array $created  name, login.
 * @param bool  $template Rendered as the <template> members.js fills in.
 */
function pgds_render_member_created( array $created, $template = false ) {
	?>
	<div class="pgds-drawer__body">
		<div class="pgds-success-box">
			<strong data-pgds-created-name><?php echo esc_html( 'Đã tạo tài khoản cho ' . ( $created['name'] ?? '' ) . '.' ); ?></strong>
			<div class="pgds-creds">
				<?php pgds_member_credential( 'Tên đăng nhập', (string) ( $created['login'] ?? '' ), 'login', 'Đã sao chép tên đăng nhập.' ); ?>
				<?php if ( $template ) : ?>
					<?php pgds_member_credential( 'Mật khẩu', '', 'password', 'Đã sao chép mật khẩu.' ); ?>
				<?php else : ?>
					<div class="pgds-cred"><span class="pgds-cred__label">Mật khẩu</span><p class="pgds-cred__note">Mật khẩu bạn vừa nhập ở bước trước.</p></div>
				<?php endif; ?>
				<?php pgds_member_credential( 'Địa chỉ đăng nhập', wp_login_url(), 'url', 'Đã sao chép địa chỉ đăng nhập.' ); ?>
			</div>
			<p class="pgds-help">Gửi tên đăng nhập và mật khẩu này cho thành viên. Mật khẩu chỉ hiện một lần.</p>
		</div>
	</div>
	<div class="pgds-drawer__foot">
		<button type="button" class="pgds-btn" data-pgds-dialog-close>Xong</button>
		<a class="pgds-btn pgds-btn-primary" href="<?php echo esc_url( pgds_members_url( array( 'add' => 1 ) ) ); ?>">Thêm người tiếp theo</a>
	</div>
	<?php
}

/**
 * "Đặt lại MK": set a new password for one member, then show it once with "Sao chép".
 * members.js fills in the member of the row; ?reset=<id> pre-fills it for a page load.
 *
 * @param WP_User|null $user Member chosen by ?reset=, or null.
 */
function pgds_render_member_password_dialog( $user ) {
	$name = $user ? $user->display_name : '';
	$self = $user && (int) $user->ID === get_current_user_id();
	?>
	<dialog id="pgds-member-password" class="pgds-modal" aria-labelledby="pgds-member-password-title"<?php echo $user ? ' data-pgds-open' : ''; ?>>
		<h2 id="pgds-member-password-title" class="pgds-modal__title"><?php echo esc_html( 'Đặt mật khẩu mới cho ' . $name ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate data-pgds-password-form>
			<input type="hidden" name="action" value="pgds_member_reset">
			<input type="hidden" name="user_id" value="<?php echo (int) ( $user ? $user->ID : 0 ); ?>">
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $user ? wp_create_nonce( 'pgds_member_reset_' . $user->ID ) : '' ); ?>">
			<?php pgds_member_password_field( 'm-new-password', 'Mật khẩu mới', sprintf( 'Ít nhất %d ký tự. Mọi phiên đăng nhập của tài khoản này sẽ bị đăng xuất.', pgds_member_min_password_length() ) ); ?>
			<p class="pgds-help pgds-self-note" data-pgds-password-self<?php echo $self ? '' : ' hidden'; ?>>Đây là tài khoản của bạn. Sau khi lưu, bạn phải đăng nhập lại bằng mật khẩu mới.</p>
			<div class="pgds-modal__foot"><button type="button" class="pgds-btn" data-pgds-dialog-close>Hủy</button><button type="submit" class="pgds-btn pgds-btn-primary">Lưu mật khẩu</button></div>
		</form>
		<div data-pgds-password-done hidden>
			<div class="pgds-success-box">
				<strong data-pgds-password-done-title></strong>
				<div class="pgds-creds"><?php pgds_member_credential( 'Mật khẩu mới', '', 'new-password', 'Đã sao chép mật khẩu.' ); ?></div>
				<p class="pgds-help">Gửi mật khẩu này cho thành viên. Mật khẩu chỉ hiện một lần.</p>
				<p class="pgds-help pgds-self-note" data-pgds-password-self hidden>Bạn đã bị đăng xuất. Đăng nhập lại bằng mật khẩu mới.</p>
			</div>
			<div class="pgds-modal__foot"><button type="button" class="pgds-btn" data-pgds-dialog-close>Xong</button></div>
		</div>
	</dialog>
	<?php
}

/**
 * The "Thêm thành viên" drawer: the form, or the activation link of the member just created.
 *
 * @param array $flash One-time result of the last action.
 */
function pgds_render_member_drawer( array $flash ) {
	$created = $flash['created'] ?? null;
	$form    = $flash['form'] ?? array();
	$field   = $flash['field'] ?? '';
	$open    = $created || $form;
	$value   = static fn( $key, $fallback = '' ) => (string) ( $form[ $key ] ?? $fallback );
	?>
	<dialog id="pgds-member-drawer" class="pgds-drawer" aria-labelledby="pgds-member-drawer-title"<?php echo $open ? ' data-pgds-open' : ''; ?>>
		<div class="pgds-drawer__head">
			<h2 id="pgds-member-drawer-title"><?php echo esc_html( $created ? 'Đã thêm thành viên' : 'Thêm thành viên' ); ?></h2>
			<button type="button" class="pgds-icon-btn" data-pgds-dialog-close aria-label="Đóng"><?php echo pgds_shell_icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></button>
		</div>
		<?php if ( $created ) : ?>
			<?php pgds_render_member_created( $created ); ?>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="pgds-drawer__form" novalidate data-pgds-member-add>
				<div class="pgds-drawer__body">
					<?php pgds_member_form_fields( 'pgds_member_add', 'pgds_member_add' ); ?>
					<div class="pgds-field"><label class="pgds-label" for="m-name">Họ và tên <span class="pgds-req">*</span></label><input class="pgds-input" id="m-name" name="name" autocomplete="off" required value="<?php echo esc_attr( $value( 'name' ) ); ?>"></div>
					<div class="pgds-field<?php echo 'email' === $field ? ' is-error' : ''; ?>"><label class="pgds-label" for="m-email">Email <span class="pgds-req">*</span></label><input class="pgds-input" id="m-email" name="email" type="email" autocomplete="off" required value="<?php echo esc_attr( $value( 'email' ) ); ?>"><p class="pgds-help">Dùng để đăng nhập và đặt lại mật khẩu. Hệ thống không gửi thư.</p></div>
					<div class="pgds-field<?php echo 'login' === $field ? ' is-error' : ''; ?>"><label class="pgds-label" for="m-login">Tên đăng nhập</label><input class="pgds-input" id="m-login" name="login" placeholder="Tự tạo từ email" autocomplete="off" value="<?php echo esc_attr( $value( 'login' ) ); ?>"></div>
					<fieldset class="pgds-field pgds-fieldset"><legend class="pgds-label">Vai trò <span class="pgds-req">*</span></legend><div class="pgds-role-cards">
						<?php foreach ( pgds_member_roles() as $key => $definition ) : ?>
							<label class="pgds-role-card"><input type="radio" name="role" value="<?php echo esc_attr( $key ); ?>"<?php checked( $value( 'role', 'pv' ), $key ); ?>><span><b><?php echo esc_html( $definition['label'] ); ?></b><small><?php echo esc_html( $definition['desc'] ); ?></small></span></label>
						<?php endforeach; ?>
					</div></fieldset>
					<div class="pgds-field"><label class="pgds-label" for="m-group">Nhóm / lớp <span class="pgds-counter">không bắt buộc</span></label><input class="pgds-input" id="m-group" name="group" list="m-groups" autocomplete="off" value="<?php echo esc_attr( $value( 'group' ) ); ?>"><datalist id="m-groups">
						<?php foreach ( pgds_member_groups() as $group ) : ?>
							<option value="<?php echo esc_attr( $group ); ?>">
						<?php endforeach; ?>
					</datalist></div>
					<?php pgds_member_password_field( 'm-password', 'Mật khẩu', sprintf( 'Ít nhất %d ký tự. Bạn tự gửi mật khẩu cho thành viên; hệ thống không gửi thư.', pgds_member_min_password_length() ), 'password' === $field ); ?>
				</div>
				<div class="pgds-drawer__foot">
					<button type="button" class="pgds-btn" data-pgds-dialog-close>Hủy</button>
					<button type="submit" class="pgds-btn pgds-btn-primary">Tạo tài khoản</button>
				</div>
			</form>
		<?php endif; ?>
		<?php if ( ! $created ) : ?>
			<template id="pgds-member-created"><?php pgds_render_member_created( array(), true ); ?></template>
		<?php endif; ?>
	</dialog>
	<?php
}

/**
 * Render "Thành viên".
 */
function pgds_render_members_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		echo '<div class="pgds-empty"><strong>Bạn không có quyền vào trang này.</strong>Chỉ Quản trị viên quản lý thành viên. Server cũng chặn trang này, không chỉ ẩn menu.</div>';
		return;
	}

	$flash = pgds_member_take_flash();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opens an empty form only.
	if ( ! empty( $_GET['add'] ) && empty( $flash['form'] ) && empty( $flash['created'] ) ) {
		$flash['form'] = array( 'role' => 'pv' );
	}
	$users = pgds_members_list();
	?>
	<div class="pgds-members">
		<div class="pgds-page-head">
			<div>
				<h1 class="pgds-page__title"><?php echo esc_html( 'Thành viên' ); ?></h1>
				<p class="pgds-page-sub"><?php echo esc_html( sprintf( '%d tài khoản. Khóa tài khoản thay vì xóa, để giữ tên tác giả trên các bài đã đăng.', count( $users ) ) ); ?></p>
			</div>
			<div class="pgds-page-actions">
				<button type="button" class="pgds-btn pgds-btn-primary" aria-haspopup="dialog" aria-controls="pgds-member-drawer" data-pgds-member-open><?php echo pgds_shell_icon( 'plus', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?> Thêm thành viên</button>
			</div>
		</div>

		<div class="pgds-tbl-wrap">
			<table class="pgds-tbl">
				<thead><tr><th>Thành viên</th><th>Vai trò</th><th>Nhóm / lớp</th><th>Số bài</th><th>Hoạt động gần nhất</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
				<tbody>
					<?php
					foreach ( $users as $user ) {
						pgds_render_member_row( $user );
					}
					?>
				</tbody>
			</table>
		</div>
	</div>

	<?php pgds_render_member_drawer( $flash ); ?>

	<dialog id="pgds-member-lock" class="pgds-modal" aria-labelledby="pgds-member-lock-title">
		<h2 id="pgds-member-lock-title" class="pgds-modal__title"></h2>
		<p class="pgds-muted">Bạn ấy sẽ không đăng nhập được. Bài đã viết vẫn giữ nguyên tên tác giả. Có thể mở khóa lại bất cứ lúc nào.</p>
		<div class="pgds-modal__foot"><button type="button" class="pgds-btn" data-pgds-dialog-close>Hủy</button><button type="button" class="pgds-btn pgds-btn-danger" data-pgds-lock-confirm>Khóa tài khoản</button></div>
	</dialog>

	<?php
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opens the dialog only; saving checks the nonce.
	$reset_user = isset( $_GET['reset'] ) ? get_userdata( absint( wp_unslash( $_GET['reset'] ) ) ) : false;
	pgds_render_member_password_dialog( $reset_user && ! pgds_member_is_locked( $reset_user->ID ) && current_user_can( 'edit_user', $reset_user->ID ) ? $reset_user : null );
	?>

	<div class="pgds-toast-root" aria-live="polite">
		<?php if ( ! empty( $flash['message'] ) ) : ?>
			<div class="pgds-toast<?php echo ! empty( $flash['error'] ) ? ' is-error' : ''; ?>" role="status"><?php echo pgds_shell_icon( ! empty( $flash['error'] ) ? 'x' : 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?><span><?php echo esc_html( $flash['message'] ); ?></span></div>
		<?php endif; ?>
	</div>
	<?php
}
add_action( 'pgds_admin_page_members', 'pgds_render_members_page' );

/**
 * Members page styles and script.
 */
function pgds_enqueue_members_page() {
	global $plugin_page;

	if ( 'pgds-members' !== $plugin_page ) {
		return;
	}

	$base = get_template_directory() . '/assets/admin/';
	$uri  = get_template_directory_uri() . '/assets/admin/';
	wp_enqueue_style( 'pgds-admin-members', $uri . 'members.css', array( 'pgds-admin-shell' ), (string) filemtime( $base . 'members.css' ) );
	if ( current_user_can( 'manage_options' ) ) {
		wp_enqueue_script( 'pgds-admin-members', $uri . 'members.js', array(), (string) filemtime( $base . 'members.js' ), array( 'in_footer' => true ) );
	}
}
add_action( 'admin_enqueue_scripts', 'pgds_enqueue_members_page', 20 );
