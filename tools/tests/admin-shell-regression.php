<?php
/**
 * Newsroom shell regressions (EPIC #61, Phase 2). Run through WP-CLI:
 * wp eval-file tools/tests/admin-shell-regression.php
 *
 * Requests wp-admin over HTTP with each role's auth cookie (PGDS_PREVIEW_ORIGIN_URL, set
 * on the wpcli service), reads the rendered sidebar, and checks the menu per role, the
 * status sub-menu order and counts, the route decisions and the blocked screens. All
 * fixtures are removed on exit.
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
$posts         = array();

$create_user = static function ( $role ) use ( &$users ) {
	$id = wp_insert_user(
		array(
			'user_login' => 'pgds-shell-' . wp_generate_password( 12, false ),
			'user_email' => wp_generate_uuid4() . '@example.invalid',
			'user_pass'  => wp_generate_password(),
			'role'       => $role,
		)
	);
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	$users[] = $id;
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
 * Parse the rendered sidebar: top-level slugs, the "Bài viết" parent label and its status entries.
 *
 * @return array{slugs:string[],articles_label:string,tabs:array<string,int>}
 */
$read_menu = static function ( $html ) {
	$result = array(
		'slugs'          => array(),
		'articles_label' => '',
		'tabs'           => array(),
	);
	if ( '' === $html ) {
		return $result;
	}
	$dom      = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	$xpath = new DOMXPath( $dom );

	$slug_of = static function ( $href ) {
		$href = preg_replace( '#^.*/wp-admin/#', '', html_entity_decode( (string) $href ) );
		return 0 === strpos( $href, 'admin.php?page=' ) ? substr( $href, strlen( 'admin.php?page=' ) ) : $href;
	};

	foreach ( $xpath->query( '//ul[@id="adminmenu"]/li[contains(concat(" ", normalize-space(@class), " "), " menu-top ")]' ) as $item ) {
		$link = $xpath->query( './a', $item )->item( 0 );
		if ( ! $link ) {
			continue;
		}
		$slug               = $slug_of( $link->getAttribute( 'href' ) );
		$result['slugs'][]  = $slug;
		if ( 'pgds-articles' === $slug ) {
			$name                     = $xpath->query( './/div[contains(@class,"wp-menu-name")]', $link )->item( 0 );
			$result['articles_label'] = $name ? trim( $name->textContent ) : '';
			foreach ( $xpath->query( './ul[contains(@class,"wp-submenu")]/li/a', $item ) as $entry ) {
				$entry_slug = $slug_of( $entry->getAttribute( 'href' ) );
				if ( 0 !== strpos( $entry_slug, 'pgds-articles&status=' ) ) {
					continue;
				}
				$count = $xpath->query( './/span[contains(@class,"pgds-nav-count")]', $entry )->item( 0 );
				$result['tabs'][ substr( $entry_slug, strlen( 'pgds-articles&status=' ) ) ] = $count ? (int) preg_replace( '/\D+/', '', $count->textContent ) : -1;
			}
		}
	}

	return $result;
};

try {
	if ( '' === $origin ) {
		throw new RuntimeException( 'PGDS_PREVIEW_ORIGIN_URL is required: run this test from the wpcli service.' );
	}

	$reporter = $create_user( 'pgds_reporter' );
	$editor   = $create_user( 'editor' );
	$admins   = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ids',
		)
	);
	$admin    = (int) $admins[0];
	$term_id  = (int) pgds_category_term( 'tin-phat-su' )->term_id;
	foreach ( array( 'draft', 'pending', 'publish' ) as $status ) {
		$posts[] = wp_insert_post(
			array(
				'post_title'    => 'PGDS shell ' . $status,
				'post_status'   => $status,
				'post_author'   => $reporter,
				'post_content'  => '<p>Nội dung.</p>',
				'post_category' => array( $term_id ),
				'meta_input'    => array(
					'_pgds_primary_cat' => $term_id,
					'_pgds_sapo'        => 'Sa-pô.',
				),
			)
		);
	}

	/* Menus per role (plan section 5), read from the rendered sidebar. */
	$expected      = array(
		'pv'  => array( 'pgds-newsroom', 'pgds-articles', 'profile.php' ),
		'btv' => array( 'pgds-newsroom', 'pgds-articles', 'edit-comments.php', 'edit.php?post_type=pgds_teaching', 'profile.php' ),
	);
	$users_by_role = array(
		'pv'  => $reporter,
		'btv' => $editor,
		'qtv' => $admin,
	);
	foreach ( $users_by_role as $role => $user_id ) {
		$response = $request( $user_id, 'admin.php?page=pgds-newsroom' );
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$assert( 200 === $code, strtoupper( $role ) . ' opens Tòa soạn (HTTP ' . $code . ')' );
		$parsed     = $read_menu( is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response ) );
		$menu_slugs = $parsed['slugs'];

		if ( isset( $expected[ $role ] ) ) {
			$assert( $expected[ $role ] === $menu_slugs, strtoupper( $role ) . ' menu is exactly ' . implode( ', ', $expected[ $role ] ) . ' (got ' . implode( ', ', $menu_slugs ) . ')' );
		} else {
			$assert( array( 'pgds-newsroom', 'pgds-articles', 'edit-comments.php', 'edit.php?post_type=pgds_teaching', 'pgds-members', 'profile.php', 'index.php' ) === $menu_slugs, 'QTV menu is exactly the newsroom items, Tài khoản của tôi and Kỹ thuật (wp-admin) (got ' . implode( ', ', $menu_slugs ) . ')' );
			foreach ( array( 'upload.php', 'themes.php', 'plugins.php', 'users.php', 'tools.php', 'options-general.php', 'edit.php?post_type=page' ) as $native ) {
				$assert( ! in_array( $native, $menu_slugs, true ), 'QTV: the native ' . $native . ' screen is not a top-level item' );
			}
		}
		$assert( ! in_array( 'edit.php', $menu_slugs, true ) && ! preg_grep( '/^edit\.php\?post_type=post/', $menu_slugs ), strtoupper( $role ) . ' menu has no native Posts menu or surface menus' );
		$assert( 'Bài viết' === $parsed['articles_label'], strtoupper( $role ) . ': the "Bài viết" parent carries no count (D10, got "' . $parsed['articles_label'] . '")' );
		$assert( pgds_status_tabs( $role ) === array_keys( $parsed['tabs'] ), strtoupper( $role ) . ' status sub-menu follows the fixed workflow order (got ' . implode( ', ', array_keys( $parsed['tabs'] ) ) . ')' );

		$real         = pgds_article_status_counts( $user_id );
		$match_counts = true;
		foreach ( $parsed['tabs'] as $tab => $shown ) {
			$query = new WP_Query(
				array_merge(
					pgds_article_status_query_args( $tab ),
					array(
						'post_type'      => 'post',
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'author'         => user_can( $user_id, 'edit_others_posts' ) ? '' : $user_id,
					)
				)
			);
			if ( $shown !== $real[ $tab ] || (int) $query->found_posts !== $real[ $tab ] ) {
				$match_counts = false;
				WP_CLI::log( sprintf( '  %s/%s: menu %d, counts %d, query %d', $role, $tab, $shown, $real[ $tab ], $query->found_posts ) );
			}
		}
		$assert( $match_counts, strtoupper( $role ) . ' sub-menu counts match the rows of each status query' );
	}
	$reporter_counts = pgds_article_status_counts( $reporter );
	$assert( 1 === $reporter_counts['draft'] && 1 === $reporter_counts['pending'] && 1 === $reporter_counts['publish'], 'PV counts only their own articles' );

	/* "Kỹ thuật (wp-admin)": QTV's native screens, nested, open only on a native screen. */
	$read_tech = static function ( $html ) {
		$out = array(
			'found'   => false,
			'open'    => false,
			'current' => false,
			'entries' => array(),
		);
		if ( '' === $html ) {
			return $out;
		}
		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$xpath = new DOMXPath( $dom );
		$item  = $xpath->query( '//ul[@id="adminmenu"]/li[contains(concat(" ", normalize-space(@class), " "), " pgds-menu-tech ")]' )->item( 0 );
		if ( ! $item ) {
			return $out;
		}
		$class          = ' ' . $item->getAttribute( 'class' ) . ' ';
		$out['found']   = true;
		$out['open']    = str_contains( $class, ' pgds-tech-open ' );
		$out['current'] = str_contains( $class, ' wp-has-current-submenu ' );
		foreach ( $xpath->query( './ul[contains(@class,"wp-submenu")]/li[not(contains(@class,"wp-submenu-head")) and not(contains(@class,"wp-first-item"))]', $item ) as $entry ) {
			$link             = $xpath->query( './a', $entry )->item( 0 );
			$entry_class      = ' ' . $entry->getAttribute( 'class' ) . ' ';
			$out['entries'][] = array(
				'href'    => preg_replace( '#^.*/wp-admin/#', '', html_entity_decode( $link ? $link->getAttribute( 'href' ) : '' ) ),
				'label'   => trim( $entry->textContent ),
				'depth'   => str_contains( $entry_class, ' pgds-sub-2 ' ) ? 2 : 1,
				'open'    => str_contains( $entry_class, ' pgds-native-open ' ),
				'current' => str_contains( $entry_class, ' current ' ),
			);
		}
		return $out;
	};
	$tech_of = static function ( $path ) use ( $request, $admin, $read_tech ) {
		$response = $request( $admin, $path );
		return $read_tech( is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response ) );
	};

	$tech  = $tech_of( 'admin.php?page=pgds-newsroom' );
	$hrefs = wp_list_pluck( $tech['entries'], 'href' );
	$assert( $tech['found'] && ! $tech['open'] && ! $tech['current'], 'QTV on Tòa soạn: Kỹ thuật (wp-admin) is a closed item' );
	foreach ( array( 'upload.php', 'edit.php?post_type=page', 'themes.php', 'plugins.php', 'users.php', 'tools.php', 'options-general.php' ) as $native ) {
		$assert( in_array( $native, $hrefs, true ), 'Kỹ thuật (wp-admin) lists the native ' . $native . ' screen' );
	}
	if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
		$assert( in_array( 'admin.php?page=theseoframework-settings', $hrefs, true ), 'Kỹ thuật (wp-admin) lists the SEO plugin screen' );
	}
	$assert( array( 1 ) === array_values( array_unique( wp_list_pluck( $tech['entries'], 'depth' ) ) ), 'closed Kỹ thuật lists only native top-level screens (no nested pages)' );
	$assert( ! preg_grep( '/pgds-nav-count|awaiting-mod|update-plugins/', wp_list_pluck( $tech['entries'], 'label' ) ) && ! preg_grep( '/\d+\s*$/', wp_list_pluck( $tech['entries'], 'label' ) ), 'Kỹ thuật entries carry no counts' );

	$tech = $tech_of( 'themes.php' );
	$open = array_values( array_filter( $tech['entries'], static fn( $e ) => $e['open'] ) );
	$deep = array_values( array_filter( $tech['entries'], static fn( $e ) => 2 === $e['depth'] ) );
	$cur  = array_values( array_filter( $tech['entries'], static fn( $e ) => $e['current'] ) );
	$assert( $tech['open'] && $tech['current'], 'QTV on themes.php: Kỹ thuật (wp-admin) is current and open' );
	$assert( 1 === count( $open ) && 'themes.php' === $open[0]['href'], 'themes.php opens the Appearance entry (got ' . wp_json_encode( wp_list_pluck( $open, 'href' ) ) . ')' );
	$assert( (bool) preg_grep( '/^customize\.php/', wp_list_pluck( $deep, 'href' ) ) && in_array( 'themes.php', wp_list_pluck( $deep, 'href' ), true ), 'Appearance pages (Themes, Customize) are listed one level deeper' );
	$assert( 1 === count( $cur ) && 2 === $cur[0]['depth'] && 'themes.php' === $cur[0]['href'], 'the current entry is Appearance › Themes (got ' . wp_json_encode( $cur ) . ')' );
	$first_deep = array_search( $deep[0] ?? null, $tech['entries'], true );
	$open_at    = array_search( $open[0] ?? null, $tech['entries'], true );
	$assert( false !== $first_deep && $first_deep === $open_at + 1, 'the nested pages follow their parent entry' );

	$tech = $tech_of( 'upload.php' );
	$cur  = array_values( array_filter( $tech['entries'], static fn( $e ) => $e['current'] ) );
	$assert( $tech['open'] && 1 === count( $cur ) && 'upload.php' === $cur[0]['href'] && 2 === $cur[0]['depth'], 'QTV on upload.php: Media › Library is current' );
	$assert( 1 === count( array_filter( $tech['entries'], static fn( $e ) => $e['open'] ) ) && 'upload.php' === array_values( array_filter( $tech['entries'], static fn( $e ) => $e['open'] ) )[0]['href'], 'only the Media entry is open on upload.php' );

	$tech = $tech_of( 'index.php' );
	$assert( $tech['current'] && ! $tech['open'], 'QTV on the native Dashboard: Kỹ thuật is current, its sub-menu stays closed' );

	/* The account block sits after the scrolling list. */
	$response = $request( $editor, 'admin.php?page=pgds-newsroom' );
	$html     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
	$dom      = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );
	$xpath = new DOMXPath( $dom );
	$assert( 0 === $xpath->query( '//ul[@id="adminmenu"]//*[contains(concat(" ", normalize-space(@class), " "), " pgds-me ")]' )->length, 'the account block is not inside the scrolling menu list' );
	$assert( 1 === $xpath->query( '//div[@id="adminmenuwrap"]/ul[@id="adminmenu"]/following-sibling::div[contains(concat(" ", normalize-space(@class), " "), " pgds-me ")]' )->length, 'the account block follows #adminmenu inside #adminmenuwrap' );
	$assert( 0 === $xpath->query( '//form[contains(@class,"pgds-locale")]' )->length && 0 === $xpath->query( '//*[contains(concat(" ", normalize-space(@class), " "), " pgds-bell ")]' )->length, 'no language switch anywhere and no bell in the topbar (A11)' );

	/* Vietnamese-only CMS (A11): no switch handler; admin, editor REST and login run in Vietnamese. */
	$assert( ! function_exists( 'pgds_handle_set_locale' ) && ! has_action( 'admin_post_pgds_set_locale' ), 'the VI / EN handler is gone' );
	$assert( 99 === has_filter( 'determine_locale', 'pgds_admin_determine_locale' ), 'determine_locale is filtered' );
	$locale_user = $create_user( 'pgds_reporter' );
	update_user_meta( $locale_user, 'locale', 'en_US' );
	$saved_uri = $_SERVER['REQUEST_URI'] ?? null;
	$saved_now = $GLOBALS['pagenow'] ?? null;
	$_SERVER['REQUEST_URI'] = '/';
	$assert( 'en_US' === pgds_admin_determine_locale( 'en_US' ) && 'en_US' === get_user_meta( $locale_user, 'locale', true ), 'the public site keeps its own language (no filter outside the CMS)' );
	$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts/1?_locale=user';
	$assert( 'en_US' === pgds_admin_determine_locale( 'en_US' ), 'a logged-out REST request keeps the site language' );
	wp_set_current_user( $locale_user );
	$assert( 'vi' === pgds_admin_determine_locale( 'en_US' ) && 'vi' === get_user_locale( $locale_user ), 'a logged-in REST request (the editor) is Vietnamese, the stored en_US is ignored' );
	$_SERVER['REQUEST_URI'] = '/index.php?rest_route=/wp/v2/types';
	$_GET['rest_route']     = '/wp/v2/types';
	$assert( 'vi' === pgds_admin_determine_locale( 'en_US' ), 'plain-permalink REST (?rest_route=) is Vietnamese too' );
	unset( $_GET['rest_route'] );
	$_SERVER['REQUEST_URI'] = '/';
	$assert( 'en_US' === pgds_admin_determine_locale( 'en_US' ), 'a logged-in front-end page view keeps the site language' );
	pgds_admin_locale_clear_user_meta();
	wp_cache_delete( $locale_user, 'user_meta' );
	$assert( '' === get_user_meta( $locale_user, 'locale', true ), 'admin_init drops the current user\'s stored language' );
	$meta = pgds_admin_locale_user_meta_on_save( array( 'locale' => 'en_US', 'nickname' => 'x' ) );
	$assert( '' === $meta['locale'] && 'x' === $meta['nickname'], 'saving the profile cannot store a language again' );
	wp_set_current_user( $original_user );
	$GLOBALS['pagenow'] = 'wp-login.php';
	$assert( 'vi' === pgds_admin_determine_locale( 'en_US' ) && false === apply_filters( 'login_display_language_dropdown', true ), 'the login screen is Vietnamese and has no language picker' );
	$GLOBALS['pagenow'] = $saved_now;
	if ( null === $saved_uri ) {
		unset( $_SERVER['REQUEST_URI'] );
	} else {
		$_SERVER['REQUEST_URI'] = $saved_uri;
	}

	// Missing core pack: QTV gets the PGDS notice on PGDS screens only.
	global $plugin_page;
	$saved_page  = $plugin_page;
	$no_vi       = static fn( $languages ) => array_values( array_diff( (array) $languages, array( 'vi' ) ) );
	$notice_html = static function () {
		ob_start();
		pgds_admin_locale_pack_notice();
		return (string) ob_get_clean();
	};
	add_filter( 'get_available_languages', $no_vi );
	wp_set_current_user( $admin );
	$plugin_page = 'pgds-newsroom'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	$assert( str_contains( $notice_html(), 'Chưa cài gói tiếng Việt của WordPress. Vào Kỹ thuật › Cài đặt › Tổng quát, chọn Ngôn ngữ của trang: Tiếng Việt, rồi Lưu.' ), 'QTV: missing vi pack → PGDS notice on Tòa soạn' );
	$plugin_page = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	$assert( '' === $notice_html(), 'the notice stays off native screens' );
	$plugin_page = 'pgds-newsroom'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	wp_set_current_user( $reporter );
	$assert( '' === $notice_html(), 'PV never gets the language-pack notice' );
	remove_filter( 'get_available_languages', $no_vi );
	wp_set_current_user( $admin );
	$assert( ! in_array( 'vi', get_available_languages(), true ) || '' === $notice_html(), 'with the pack installed there is no notice' );
	$plugin_page = $saved_page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	wp_set_current_user( $original_user );

	// Over HTTP with a stored English choice: the admin is Vietnamese and the choice is dropped.
	update_user_meta( $locale_user, 'locale', 'en_US' );
	$response = $request( $locale_user, 'admin.php?page=pgds-newsroom' );
	$body     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
	wp_cache_delete( $locale_user, 'user_meta' );
	$assert( 1 === preg_match( '/<html[^>]*\blang="vi"/', $body ) && '' === get_user_meta( $locale_user, 'locale', true ), 'HTTP Tòa soạn: <html lang="vi"> and the stored en_US is deleted' );
	if ( in_array( 'vi', get_available_languages(), true ) ) {
		$assert( str_contains( $body, 'Đăng xuất' ) && ! str_contains( $body, '>Log Out<' ), 'HTTP Tòa soạn shows Vietnamese core strings (Đăng xuất)' );
	}

	/* Route decisions. */
	$cases = array(
		array( 'pv', 'index.php', array(), 'redirect', 'page=pgds-newsroom' ),
		array( 'btv', 'index.php', array(), 'redirect', 'page=pgds-newsroom' ),
		array( 'qtv', 'index.php', array(), 'allow', '' ),
		array( 'pv', 'edit.php', array(), 'redirect', 'page=pgds-articles' ),
		array( 'qtv', 'edit.php', array( 'post_type' => 'post', 'post_status' => 'pending' ), 'redirect', 'status=pending' ),
		array( 'btv', 'edit.php', array( 'post_type' => 'post', 'trashed' => '1' ), 'redirect', 'page=pgds-articles' ),
		array( 'btv', 'edit.php', array( 'post_type' => 'post', 'pgds_surface' => 'video' ), 'redirect', 'type=video' ),
		array( 'pv', 'edit.php', array( 'post_type' => 'post', 'post_status' => 'draft', 'pgds_surface' => 'emagazine' ), 'redirect', 'status=draft&type=emagazine' ),
		array( 'btv', 'edit.php', array( 'post_type' => 'page' ), 'deny', '' ),
		array( 'btv', 'post-new.php', array( 'post_type' => 'page' ), 'deny', '' ),
		array( 'btv', 'edit.php', array( 'post_type' => 'pgds_teaching' ), 'allow', '' ),
		array( 'pv', 'edit.php', array( 'post_type' => 'pgds_teaching' ), 'deny', '' ),
		array( 'pv', 'upload.php', array(), 'deny', '' ),
		array( 'btv', 'upload.php', array(), 'deny', '' ),
		array( 'btv', 'themes.php', array(), 'deny', '' ),
		array( 'btv', 'plugins.php', array(), 'deny', '' ),
		array( 'btv', 'tools.php', array(), 'deny', '' ),
		array( 'btv', 'options-general.php', array(), 'deny', '' ),
		array( 'btv', 'update-core.php', array(), 'deny', '' ),
		array( 'btv', 'admin.php', array( 'page' => 'redis-cache' ), 'deny', '' ),
		array( 'pv', 'admin.php', array( 'page' => 'pgds-articles' ), 'allow', '' ),
		array( 'pv', 'post-new.php', array( 'post_type' => 'post' ), 'allow', '' ),
		array( 'pv', 'edit-comments.php', array(), 'deny', '' ),
		array( 'btv', 'edit-comments.php', array(), 'allow', '' ),
		array( 'pv', 'profile.php', array(), 'allow', '' ),
		array( 'qtv', 'upload.php', array(), 'allow', '' ),
		array( 'qtv', 'plugins.php', array(), 'allow', '' ),
	);
	foreach ( $cases as $case ) {
		list( $role, $file, $query, $want, $needle ) = $case;
		$decision = pgds_admin_route_decision( $file, $query, $role );
		$ok       = $want === $decision[0] && ( '' === $needle || str_contains( (string) ( $decision[1] ?? '' ), $needle ) );
		$assert( $ok, sprintf( 'route %s %s?%s → %s', strtoupper( $role ), $file, http_build_query( $query ), $want ) );
	}

	/* Classic-editor saves POST to post.php with the ID in the body (post_ID), not in the URL. */
	$teaching = wp_insert_post(
		array(
			'post_type'   => 'pgds_teaching',
			'post_title'  => 'PGDS shell teaching',
			'post_status' => 'draft',
		)
	);
	$posts[]  = $teaching;
	$saved    = pgds_admin_route_query( 'post.php', array(), array( 'post_ID' => (string) $teaching, 'action' => 'editpost' ) );
	$assert( (int) ( $saved['post'] ?? 0 ) === (int) $teaching, 'a classic post.php save routes on the post_ID from the form body' );
	$assert( 'allow' === pgds_admin_route_decision( 'post.php', $saved, 'btv' )[0], 'BTV may save a Lời Phật dạy through the classic post.php form' );
	$assert( 'deny' === pgds_admin_route_decision( 'post.php', $saved, 'pv' )[0], 'PV still may not save a Lời Phật dạy through post.php' );
	$kept = pgds_admin_route_query( 'post.php', array( 'post' => '5' ), array( 'post_ID' => '9' ) );
	$assert( '5' === (string) $kept['post'], 'the post ID in the URL wins over the form body' );
	$assert( array() === pgds_admin_route_query( 'edit.php', array(), array( 'post_ID' => '9' ) ), 'other screens ignore the form body' );

	/* Over HTTP with real auth cookies: blocked URLs answer 403 or redirect. */
	foreach ( array(
		array( $reporter, 'upload.php', 403, '' ),
		array( $editor, 'plugins.php', 403, '' ),
		array( $editor, 'options-general.php', 403, '' ),
		array( $editor, 'edit.php?post_type=page', 403, '' ),
		array( $reporter, 'index.php', 302, 'page=pgds-newsroom' ),
		array( $editor, 'edit.php?post_type=post', 302, 'page=pgds-articles' ),
		array( $reporter, 'admin.php?page=pgds-articles', 200, '' ),
		array( $admin, 'plugins.php', 200, '' ),
	) as $case ) {
		list( $user_id, $path, $status, $needle ) = $case;
		$response = $request( $user_id, $path );
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$location = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_header( $response, 'location' );
		$assert( $status === $code && ( '' === $needle || str_contains( $location, $needle ) ), sprintf( 'HTTP %s as %s → %d (got %d %s)', $path, pgds_user_workflow_role( $user_id ), $status, $code, $location ) );
	}
	// Screens WordPress itself refuses in wp-admin/menu.php still get the PGDS 403 page.
	foreach ( array( $reporter, $editor ) as $user_id ) {
		foreach ( array( 'plugins.php', 'options-general.php' ) as $path ) {
			$response = $request( $user_id, $path );
			$body     = is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
			$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			$assert( 403 === $code && str_contains( $body, 'Về Tòa soạn' ) && str_contains( $body, 'Trang này không dành cho tài khoản của bạn' ), sprintf( 'HTTP %s as %s shows the PGDS 403 page with "Về Tòa soạn"', $path, pgds_user_workflow_role( $user_id ) ) );
		}
	}
	$response = $request( $reporter, 'admin.php?page=pgds-newsroom' );
	$html     = is_wp_error( $response ) ? '' : wp_remote_retrieve_body( $response );
	$assert( str_contains( $html, 'class="pgds-topbar"' ) && str_contains( $html, 'aria-controls="adminmenuwrap"' ) && str_contains( $html, 'aria-expanded="false"' ), 'the topbar renders with a drawer button carrying aria-controls and aria-expanded' );
	$assert( ! str_contains( $html, 'pgds-locale' ) && ! str_contains( $html, 'pgds_set_locale' ) && ! str_contains( $html, 'pgds-bell' ) && str_contains( $html, 'Viết bài' ), 'the topbar has no language switch and no bell, and has the "Viết bài" button (A11)' );
	$assert( preg_match( '/<html[^>]*\blang="vi"/', $html ) === 1, 'HTTP: the admin page is served in Vietnamese (<html lang="vi">)' );
	$assert( ! str_contains( $html, 'update-nag' ), 'PV sees no update nag' );
} catch ( Throwable $exception ) {
	$assert( false, $exception->getMessage() );
} finally {
	wp_set_current_user( $original_user );
	foreach ( $posts as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $users as $user_id ) {
		wp_delete_user( $user_id );
	}
}

if ( $failures ) {
	WP_CLI::error( sprintf( 'Admin shell regressions: %d failure(s).', $failures ) );
}
WP_CLI::success( 'Admin shell regressions passed.' );
