<?php
/**
 * Newsroom shell regressions (EPIC #61, Phase 2). Run through WP-CLI:
 * wp eval-file tools/tests/admin-shell-regression.php
 *
 * Builds the real admin menu for PV, BTV and QTV, checks the status sub-menu order and
 * counts, the route decisions, and requests blocked screens over HTTP with each role's
 * auth cookie. All fixtures are removed on exit.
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

/**
 * Build the admin menu the way wp-admin does for the current user.
 *
 * @return array{0:array,1:array}
 */
$build_menu = static function () {
	global $menu, $submenu, $_wp_menu_nopriv, $_wp_submenu_nopriv, $_registered_pages, $_parent_pages, $admin_page_hooks, $_wp_real_parent_file, $pagenow, $plugin_page, $typenow;
	$menu                 = array();
	$submenu              = array();
	$_wp_menu_nopriv      = array();
	$_wp_submenu_nopriv   = array();
	$_registered_pages    = array();
	$_parent_pages        = array();
	$admin_page_hooks     = array();
	$_wp_real_parent_file = array();
	$pagenow              = 'index.php';
	$plugin_page          = null;
	$typenow              = '';
	require ABSPATH . 'wp-admin/menu.php';
	return array( $menu, $submenu );
};

$slugs = static function ( array $menu ) {
	$result = array();
	foreach ( $menu as $item ) {
		if ( false !== strpos( (string) ( $item[4] ?? '' ), 'wp-menu-separator' ) ) {
			continue;
		}
		$result[] = $item[2];
	}
	return $result;
};

try {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	if ( ! defined( 'WP_ADMIN' ) ) {
		define( 'WP_ADMIN', true );
	}

	$reporter = $create_user( 'pgds_reporter' );
	$editor   = $create_user( 'editor' );
	$admins   = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) );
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

	/* Menus per role (plan section 5). */
	$expected = array(
		'pv'  => array( 'pgds-newsroom', 'pgds-articles', 'profile.php' ),
		'btv' => array( 'pgds-newsroom', 'pgds-articles', 'edit-comments.php', 'edit.php?post_type=pgds_teaching', 'profile.php' ),
	);
	$users_by_role = array(
		'pv'  => $reporter,
		'btv' => $editor,
		'qtv' => $admin,
	);
	foreach ( $users_by_role as $role => $user_id ) {
		wp_set_current_user( $user_id );
		list( $menu_items, $submenu_items ) = $build_menu();
		$menu_slugs = $slugs( $menu_items );

		if ( isset( $expected[ $role ] ) ) {
			$assert( $expected[ $role ] === $menu_slugs, strtoupper( $role ) . ' menu is exactly ' . implode( ', ', $expected[ $role ] ) . ' (got ' . implode( ', ', $menu_slugs ) . ')' );
		} else {
			$assert( array( 'pgds-newsroom', 'pgds-articles', 'edit-comments.php', 'edit.php?post_type=pgds_teaching', 'pgds-members', 'profile.php', 'index.php' ) === array_slice( $menu_slugs, 0, 7 ), 'QTV menu starts with the newsroom items, then Kỹ thuật (wp-admin)' );
			foreach ( array( 'upload.php', 'themes.php', 'plugins.php', 'users.php', 'tools.php', 'options-general.php' ) as $native ) {
				$assert( in_array( $native, $menu_slugs, true ), 'QTV keeps the native ' . $native . ' screen' );
			}
		}
		$assert( ! in_array( 'edit.php', $menu_slugs, true ) && ! array_filter( $menu_items, static fn( $item ) => 0 === strpos( (string) ( $item[5] ?? '' ), 'menu-posts-' ) ), strtoupper( $role ) . ' menu has no native Posts menu or surface menus' );

		$articles = array_values( array_filter( $menu_items, static fn( $item ) => 'pgds-articles' === $item[2] ) )[0] ?? array();
		$assert( $articles && 'Bài viết' === $articles[0], strtoupper( $role ) . ': the "Bài viết" parent carries no count (D10)' );

		$tabs    = array();
		$counts  = array();
		foreach ( $submenu_items['pgds-articles'] ?? array() as $entry ) {
			if ( 0 === strpos( $entry[2], 'pgds-articles&status=' ) ) {
				$tabs[] = substr( $entry[2], strlen( 'pgds-articles&status=' ) );
				$counts[ end( $tabs ) ] = preg_match( '/pgds-nav-count">([\d.,]+)</', $entry[0], $match ) ? (int) str_replace( array( '.', ',' ), '', $match[1] ) : -1;
			}
		}
		$assert( pgds_status_tabs( $role ) === $tabs, strtoupper( $role ) . ' status sub-menu follows the fixed workflow order' );
		$real = pgds_article_status_counts( $user_id );
		$match_counts = true;
		foreach ( $tabs as $tab ) {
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
			if ( $counts[ $tab ] !== $real[ $tab ] || (int) $query->found_posts !== $real[ $tab ] ) {
				$match_counts = false;
				WP_CLI::log( sprintf( '  %s/%s: menu %d, counts %d, query %d', $role, $tab, $counts[ $tab ], $real[ $tab ], $query->found_posts ) );
			}
		}
		$assert( $match_counts, strtoupper( $role ) . ' sub-menu counts match the rows of each status query' );
	}
	$assert( 1 === pgds_article_status_counts( $reporter )['draft'] && 1 === pgds_article_status_counts( $reporter )['pending'] && 1 === pgds_article_status_counts( $reporter )['publish'], 'PV counts only their own articles' );

	/* Route decisions. */
	$cases = array(
		array( 'pv', 'index.php', array(), 'redirect', 'page=pgds-newsroom' ),
		array( 'btv', 'index.php', array(), 'redirect', 'page=pgds-newsroom' ),
		array( 'qtv', 'index.php', array(), 'allow', '' ),
		array( 'pv', 'edit.php', array(), 'redirect', 'page=pgds-articles' ),
		array( 'qtv', 'edit.php', array( 'post_type' => 'post', 'post_status' => 'pending' ), 'redirect', 'status=pending' ),
		array( 'btv', 'edit.php', array( 'post_type' => 'post', 'trashed' => '1' ), 'redirect', 'page=pgds-articles' ),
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

	/* Over HTTP with real auth cookies: blocked URLs answer 403 or redirect. */
	$origin = getenv( 'PGDS_PREVIEW_ORIGIN_URL' ) ? rtrim( (string) getenv( 'PGDS_PREVIEW_ORIGIN_URL' ), '/' ) : '';
	if ( $origin ) {
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' );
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
					'timeout'     => 20,
				)
			);
		};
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
		$response = $request( $reporter, 'admin.php?page=pgds-newsroom' );
		$html     = is_wp_error( $response ) ? '' : wp_remote_retrieve_body( $response );
		$assert( str_contains( $html, 'class="pgds-topbar"' ) && str_contains( $html, 'aria-controls="adminmenuwrap"' ) && str_contains( $html, 'aria-expanded="false"' ), 'the topbar renders with a drawer button carrying aria-controls and aria-expanded' );
		$assert( str_contains( $html, 'pgds-bell' ) && str_contains( $html, 'Viết bài' ), 'the topbar has the bell link and the "Viết bài" button' );
		$assert( ! str_contains( $html, 'update-nag' ), 'PV sees no update nag' );
	} else {
		WP_CLI::log( 'SKIP: HTTP checks need PGDS_PREVIEW_ORIGIN_URL.' );
	}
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
