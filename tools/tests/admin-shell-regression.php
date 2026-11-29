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
			$assert( array( 'pgds-newsroom', 'pgds-articles', 'edit-comments.php', 'edit.php?post_type=pgds_teaching', 'pgds-members', 'profile.php', 'index.php' ) === array_slice( $menu_slugs, 0, 7 ), 'QTV menu starts with the newsroom items, then Kỹ thuật (wp-admin) (got ' . implode( ', ', $menu_slugs ) . ')' );
			foreach ( array( 'upload.php', 'themes.php', 'plugins.php', 'users.php', 'tools.php', 'options-general.php' ) as $native ) {
				$assert( in_array( $native, $menu_slugs, true ), 'QTV keeps the native ' . $native . ' screen' );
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
	$assert( str_contains( $html, 'pgds-bell' ) && str_contains( $html, 'Viết bài' ), 'the topbar has the bell link and the "Viết bài" button' );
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
