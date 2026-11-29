<?php
/**
 * Vietnamese-only CMS (A11).
 *
 * wp-admin, the block editor (including its REST calls), admin-ajax/admin-post and the login screen
 * always run in Vietnamese, whatever the site language option or a user's stored `locale` meta says.
 * The public site keeps following the site option: logged-out visitors and front-end page views are
 * not touched, so the English surface keeps its own language.
 *
 * WordPress loads its core translations before the theme, so the filter alone would only take effect
 * for the next string domain; pgds_admin_locale_reload() reloads what was already loaded.
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The only interface language of the CMS. */
const PGDS_ADMIN_LOCALE = 'vi';

/**
 * Whether the request is a REST/JSON request (checked from the URL, as REST_REQUEST is defined late).
 *
 * @return bool
 */
function pgds_admin_locale_is_rest_request() {
	if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || wp_is_json_request() ) {
		return true;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
	if ( isset( $_GET['rest_route'] ) ) {
		return true;
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only matched against the REST prefix.
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

	return '' !== $path && false !== strpos( $path, '/' . trim( rest_get_url_prefix(), '/' ) . '/' );
}

/**
 * Whether this request belongs to the CMS: an admin, admin-ajax or admin-post request or a REST/JSON
 * request by a logged-in user, or the login screen.
 *
 * @return bool
 */
function pgds_admin_locale_applies() {
	global $pagenow;

	if ( isset( $pagenow ) && 'wp-login.php' === $pagenow ) {
		return true;
	}
	if ( ! is_admin() && ! pgds_admin_locale_is_rest_request() ) {
		return false;
	}

	return is_user_logged_in();
}

/**
 * Filter determine_locale: Vietnamese for CMS requests.
 *
 * @param string $locale Locale WordPress decided on.
 * @return string
 */
function pgds_admin_determine_locale( $locale ) {
	return pgds_admin_locale_applies() ? PGDS_ADMIN_LOCALE : $locale;
}
add_filter( 'determine_locale', 'pgds_admin_determine_locale', 99 );

/**
 * A stored per-user language is ignored in the CMS: get_user_locale() reads Vietnamese.
 *
 * @param mixed  $value    Short-circuit value (null to read the database).
 * @param int    $user_id  User.
 * @param string $meta_key Meta key.
 * @return mixed
 */
function pgds_admin_user_locale_meta( $value, $user_id, $meta_key ) {
	if ( 'locale' !== $meta_key || ! pgds_admin_locale_applies() ) {
		return $value;
	}

	return array( PGDS_ADMIN_LOCALE );
}
add_filter( 'get_user_metadata', 'pgds_admin_user_locale_meta', 10, 3 );

/**
 * Reload the translations WordPress loaded before the theme, in Vietnamese.
 */
function pgds_admin_locale_reload() {
	if ( ! pgds_admin_locale_applies() ) {
		return;
	}
	if ( class_exists( 'WP_Translation_Controller' ) ) {
		$loaded = WP_Translation_Controller::get_instance()->get_locale();
	} else {
		remove_filter( 'determine_locale', 'pgds_admin_determine_locale', 99 );
		remove_filter( 'get_user_metadata', 'pgds_admin_user_locale_meta', 10 );
		$loaded = determine_locale();
		add_filter( 'determine_locale', 'pgds_admin_determine_locale', 99 );
		add_filter( 'get_user_metadata', 'pgds_admin_user_locale_meta', 10, 3 );
	}
	if ( PGDS_ADMIN_LOCALE === $loaded ) {
		return;
	}

	$domains = ! empty( $GLOBALS['l10n'] ) ? array_keys( (array) $GLOBALS['l10n'] ) : array();
	load_default_textdomain( PGDS_ADMIN_LOCALE );
	foreach ( $domains as $domain ) {
		if ( 'default' !== $domain ) {
			// Reloadable: the next string of the domain loads it again, now in Vietnamese.
			unload_textdomain( $domain, true );
		}
	}
	// Month and weekday names, number format, text direction.
	$GLOBALS['wp_locale'] = new WP_Locale(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- same as WP_Locale_Switcher.
	if ( class_exists( 'WP_Locale_Switcher' ) ) {
		// restore_previous_locale() (after mails sent in a user's language) must come back to Vietnamese.
		$GLOBALS['wp_locale_switcher'] = new WP_Locale_Switcher(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- same as wp-settings.php.
		$GLOBALS['wp_locale_switcher']->init();
	}
}
pgds_admin_locale_reload();

/**
 * Drop a stored interface language of the current user, so the profile screen stops offering English.
 */
function pgds_admin_locale_clear_user_meta() {
	$user_id = get_current_user_id();
	if ( $user_id ) {
		delete_user_meta( $user_id, 'locale' );
	}
}
add_action( 'admin_init', 'pgds_admin_locale_clear_user_meta' );

/**
 * The profile's language select is hidden (shell.css); a posted value is not stored either.
 *
 * @param array $meta User meta WordPress is about to save.
 * @return array
 */
function pgds_admin_locale_user_meta_on_save( $meta ) {
	if ( is_array( $meta ) && array_key_exists( 'locale', $meta ) ) {
		$meta['locale'] = '';
	}

	return $meta;
}
add_filter( 'insert_user_meta', 'pgds_admin_locale_user_meta_on_save' );

/**
 * Hide the language picker of the login screen.
 */
add_filter( 'login_display_language_dropdown', '__return_false' );

/**
 * Whether the WordPress Vietnamese language pack is installed.
 *
 * @return bool
 */
function pgds_admin_locale_pack_installed() {
	return in_array( PGDS_ADMIN_LOCALE, get_available_languages(), true );
}

/**
 * Tell QTV on PGDS screens when the Vietnamese core pack is missing (WordPress then falls back to English).
 */
function pgds_admin_locale_pack_notice() {
	global $plugin_page;

	if ( pgds_admin_locale_pack_installed() || ! function_exists( 'pgds_user_workflow_role' ) || 'qtv' !== pgds_user_workflow_role() ) {
		return;
	}
	if ( ! function_exists( 'pgds_admin_pages' ) || ! in_array( $plugin_page, wp_list_pluck( pgds_admin_pages(), 'slug' ), true ) ) {
		return;
	}
	echo '<div class="notice notice-warning pgds-notice pgds-notice-locale"><p>Chưa cài gói tiếng Việt của WordPress. Vào Kỹ thuật › Cài đặt › Tổng quát, chọn Ngôn ngữ của trang: Tiếng Việt, rồi Lưu.</p></div>';
}
add_action( 'admin_notices', 'pgds_admin_locale_pack_notice' );
