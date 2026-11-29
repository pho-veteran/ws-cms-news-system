<?php
/**
 * "Thành viên": the QTV members page (plan section 6, D7, EPIC #61 Phase 5).
 *
 * Lists every account with its newsroom role, group, article count, last sign-in and
 * state. QTV changes roles, locks and unlocks accounts (locking keeps the author name on
 * old articles), adds members one at a time and hands out activation / reset links
 * themselves: the newsroom sends no email. Every change goes through admin-post.php with
 * a nonce and a capability check; the page answers 403 to everyone but QTV.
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
		// Revoke any unused activation or reset link, so it cannot set a password that works after unlocking.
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
 * One-time link that lets a member set their password (activation or reset).
 *
 * @param int $user_id User ID.
 * @return string|WP_Error
 */
function pgds_member_password_link( $user_id ) {
	$user = get_userdata( (int) $user_id );
	if ( ! $user ) {
		return new WP_Error( 'pgds_member_missing', 'Không tìm thấy tài khoản.' );
	}
	$key = get_password_reset_key( $user );
	if ( is_wp_error( $key ) ) {
		return $key;
	}

	return network_site_url( 'wp-login.php?action=rp&key=' . rawurlencode( $key ) . '&login=' . rawurlencode( $user->user_login ), 'login' );
}

/**
 * Shown instead of an empty link box when the activation key could not be created.
 *
 * @return string
 */
function pgds_member_link_failed_text() {
	return 'Không tạo được link kích hoạt. Dùng nút Đặt lại MK để tạo lại.';
}

/**
 * Create a member. No email is sent; the caller hands out the activation link.
 *
 * @param array $input name, email, login (optional), role (pv|btv|qtv), group (optional).
 * @return array{user_id:int,login:string,link:string}|WP_Error
 */
function pgds_member_create( array $input ) {
	$name  = trim( sanitize_text_field( (string) ( $input['name'] ?? '' ) ) );
	$email = sanitize_email( (string) ( $input['email'] ?? '' ) );
	$login = sanitize_user( (string) ( $input['login'] ?? '' ), true );
	$role  = (string) ( $input['role'] ?? 'pv' );
	$group = trim( sanitize_text_field( (string) ( $input['group'] ?? '' ) ) );
	$roles = pgds_member_roles();

	if ( '' === $name || ! is_email( $email ) ) {
		return new WP_Error( 'pgds_member_required', 'Cần nhập họ tên và email hợp lệ.' );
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
			'user_pass'    => wp_generate_password( 24 ),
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

	$link = pgds_member_password_link( $user_id );

	return array(
		'user_id' => (int) $user_id,
		'login'   => $login,
		'link'    => is_wp_error( $link ) ? '' : $link,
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
 * A locked account cannot request a password reset (core's lost-password form, users.php
 * and QTV's own "Đặt lại MK", which is hidden on locked rows).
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
 * Activation and reset links stay valid 72 hours (mockup: "hết hạn sau 72 giờ", D7).
 * The filter has no user context, so it is site-wide: the self-service lost-password
 * emails sent on origin also last 72 hours (recorded in docs/plans/admin-cms-redesign.md, D7).
 *
 * @return int
 */
function pgds_member_link_lifetime() {
	return 3 * DAY_IN_SECONDS;
}
add_filter( 'password_reset_expiration', 'pgds_member_link_lifetime' );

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
 * Hand a one-time result (message, form values, or a link after a no-JS post) to the next
 * page load. With JS the links travel only in the JSON response; this transient is the
 * no-JS fallback, lives 60 seconds and is deleted when first displayed.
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
 * Create a password reset link for a member to receive from QTV.
 */
function pgds_handle_member_reset() {
	$user_id = pgds_member_posted_user();
	pgds_member_guard( 'pgds_member_reset_' . $user_id );
	if ( ! current_user_can( 'edit_user', $user_id ) ) {
		wp_die( esc_html( 'Không có quyền với tài khoản này.' ), '', array( 'response' => 403 ) );
	}
	$link = pgds_member_password_link( $user_id );
	$name = get_userdata( $user_id ) ? get_userdata( $user_id )->display_name : '';

	if ( pgds_member_wants_json() ) {
		if ( is_wp_error( $link ) ) {
			wp_send_json( array( 'ok' => false, 'message' => $link->get_error_message() ), 400 );
		}
		wp_send_json(
			array(
				'ok'      => true,
				'link'    => $link,
				'name'    => $name,
				'message' => sprintf( 'Đã tạo và sao chép link đặt lại mật khẩu cho %s. Link hết hạn sau 72 giờ.', $name ),
			)
		);
	}
	pgds_member_flash(
		is_wp_error( $link )
			? array( 'message' => $link->get_error_message(), 'error' => true )
			: array( 'reset' => array( 'name' => $name, 'link' => $link ) )
	);
	wp_safe_redirect( pgds_members_url() );
	exit;
}
add_action( 'admin_post_pgds_member_reset', 'pgds_handle_member_reset' );

/**
 * Add a member, then show the activation link ("Thêm người tiếp theo" opens a new form).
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
	$result = pgds_member_create( $input );

	if ( is_wp_error( $result ) ) {
		$field = 'pgds_member_email' === $result->get_error_code() ? 'email' : ( 'pgds_member_login' === $result->get_error_code() ? 'login' : '' );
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
					'ok'      => true,
					'name'    => $input['name'],
					'login'   => $result['login'],
					'link'    => $result['link'],
					'message' => '' !== $result['link'] ? sprintf( 'Đã tạo tài khoản cho %s.', $input['name'] ) : pgds_member_link_failed_text(),
				)
			);
		}
		pgds_member_flash(
			array(
				'created' => array(
					'name'  => $input['name'],
					'login' => $result['login'],
					'link'  => $result['link'],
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
				<?php if ( ! $locked ) : // A locked account gets a new link after unlocking. ?>
					<form method="post" action="<?php echo esc_url( $action ); ?>" data-pgds-member-reset>
						<?php pgds_member_form_fields( 'pgds_member_reset', 'pgds_member_reset_' . $user->ID, $user->ID ); ?>
						<button type="submit" class="pgds-btn pgds-btn-sm" title="Tạo link đặt lại mật khẩu để gửi cho thành viên"><?php echo pgds_shell_icon( 'link', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?> Đặt lại MK</button>
					</form>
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
 * Body and footer of the drawer once a member is created: the activation link to hand out,
 * or a hint to use "Đặt lại MK" when the key could not be created. As a <template>, it holds
 * both parts and members.js keeps the one that applies.
 *
 * @param array $created  name, link.
 * @param bool  $template Render both the link and the failure hint.
 */
function pgds_render_member_created( array $created, $template = false ) {
	$link = (string) ( $created['link'] ?? '' );
	?>
	<div class="pgds-drawer__body">
		<div class="pgds-success-box">
			<strong data-pgds-created-name><?php echo esc_html( 'Đã tạo tài khoản cho ' . ( $created['name'] ?? '' ) . '.' ); ?></strong>
			<?php if ( $template || '' !== $link ) : ?>
				<p class="pgds-help" data-pgds-created-link>Gửi link kích hoạt này cho bạn ấy qua Zalo hoặc Messenger. Link dùng một lần, hết hạn sau 72 giờ. Tòa soạn không gửi email.</p>
				<div class="pgds-linkbox" data-pgds-created-link><input class="pgds-input" readonly value="<?php echo esc_attr( $link ); ?>" aria-label="Link kích hoạt"><button type="button" class="pgds-btn" data-pgds-copy>Sao chép</button></div>
			<?php endif; ?>
			<?php if ( $template || '' === $link ) : ?>
				<p class="pgds-help pgds-link-failed" role="alert" data-pgds-created-failed><?php echo esc_html( pgds_member_link_failed_text() ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<div class="pgds-drawer__foot">
		<button type="button" class="pgds-btn" data-pgds-dialog-close>Xong</button>
		<a class="pgds-btn pgds-btn-primary" href="<?php echo esc_url( pgds_members_url( array( 'add' => 1 ) ) ); ?>">Thêm người tiếp theo</a>
	</div>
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

	<dialog id="pgds-member-link" class="pgds-modal" aria-labelledby="pgds-member-link-title"<?php echo ! empty( $flash['reset'] ) ? ' data-pgds-open' : ''; ?>>
		<h2 id="pgds-member-link-title" class="pgds-modal__title"><?php echo esc_html( ! empty( $flash['reset'] ) ? 'Link đặt lại mật khẩu cho ' . $flash['reset']['name'] : 'Link đặt lại mật khẩu' ); ?></h2>
		<p class="pgds-muted">Gửi link này cho thành viên qua Zalo hoặc Messenger. Link dùng một lần, hết hạn sau 72 giờ.</p>
		<div class="pgds-linkbox"><input class="pgds-input" readonly value="<?php echo esc_attr( $flash['reset']['link'] ?? '' ); ?>" aria-label="Link đặt lại mật khẩu"><button type="button" class="pgds-btn" data-pgds-copy>Sao chép</button></div>
		<div class="pgds-modal__foot"><button type="button" class="pgds-btn" data-pgds-dialog-close>Xong</button></div>
	</dialog>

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
