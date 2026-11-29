<?php
/**
 * Newsroom admin shell: role menus, status sub-menu, route guard, topbar and drawer.
 *
 * The sidebar is WordPress's own admin menu, rebuilt per role (plan section 5, D1, D10)
 * and restyled with the neutral tokens from DESIGN.md (assets/admin/shell.css). The PGDS
 * pages are registered here; their screens hook `pgds_admin_page_{key}` (newsroom,
 * articles, members) from their own modules.
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PGDS admin pages.
 *
 * @return array<string,array{slug:string,title:string,capability:string,icon:string,position:int}>
 */
function pgds_admin_pages() {
	return array(
		'newsroom' => array(
			'slug'       => 'pgds-newsroom',
			'title'      => 'Tòa soạn',
			'capability' => 'edit_posts',
			'icon'       => 'dashicons-admin-home',
			'position'   => 2,
		),
		'articles' => array(
			'slug'       => 'pgds-articles',
			'title'      => 'Bài viết',
			'capability' => 'edit_posts',
			'icon'       => 'dashicons-media-document',
			'position'   => 3,
		),
		'members'  => array(
			'slug'       => 'pgds-members',
			'title'      => 'Thành viên',
			// Everyone may load the page: non-QTV accounts get its refusal screen (HTTP 403).
			'capability' => 'edit_posts',
			'icon'       => 'dashicons-groups',
			'position'   => 72,
		),
	);
}

/**
 * Register the PGDS pages and the status sub-menu under "Bài viết".
 */
function pgds_register_admin_pages() {
	foreach ( pgds_admin_pages() as $page ) {
		add_menu_page( $page['title'], $page['title'], $page['capability'], $page['slug'], 'pgds_render_admin_page', $page['icon'], $page['position'] );
	}

	// The parent link opens the role's default queue; this first entry is hidden by CSS.
	add_submenu_page( 'pgds-articles', 'Bài viết', 'Bài viết', 'edit_posts', 'pgds-articles', 'pgds_render_admin_page' );
	foreach ( pgds_status_tabs( pgds_user_workflow_role() ) as $status ) {
		$label = pgds_article_statuses()[ $status ]['label'];
		add_submenu_page( 'pgds-articles', $label, esc_html( $label ), 'edit_posts', 'pgds-articles&status=' . $status, '__return_null' );
	}
}
add_action( 'admin_menu', 'pgds_register_admin_pages', 9 );

/**
 * Render a PGDS page: the module that owns it hooks `pgds_admin_page_{key}`.
 */
function pgds_render_admin_page() {
	$slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	$key  = '';
	foreach ( pgds_admin_pages() as $page_key => $page ) {
		if ( $page['slug'] === $slug ) {
			$key = $page_key;
		}
	}

	echo '<div class="wrap pgds-page">';
	if ( $key && has_action( 'pgds_admin_page_' . $key ) ) {
		do_action( 'pgds_admin_page_' . $key );
	} else {
		printf( '<h1 class="pgds-page__title">%s</h1>', esc_html( $key ? pgds_admin_pages()[ $key ]['title'] : 'Tòa soạn PGDS' ) );
		echo '<p class="pgds-muted">Màn hình này đang được hoàn thiện.</p>';
	}
	echo '</div>';
}

/**
 * Rebuild the sidebar for the current role (plan section 5).
 *
 * PV: Tòa soạn, Bài viết, Tài khoản. BTV adds Bình luận and Lời Phật dạy. QTV adds
 * Thành viên and keeps every native screen below "Kỹ thuật (wp-admin)".
 */
function pgds_arrange_admin_menu() {
	global $menu, $submenu;

	if ( ! is_array( $menu ) ) {
		return;
	}

	$role   = pgds_user_workflow_role();
	$counts = pgds_article_status_counts();
	$byslug = array();
	foreach ( $menu as $item ) {
		if ( isset( $item[2] ) ) {
			$byslug[ $item[2] ] = $item;
		}
	}

	$ordered = array();
	foreach ( array( 'pgds-newsroom', 'pgds-articles' ) as $slug ) {
		if ( isset( $byslug[ $slug ] ) ) {
			$ordered[] = $byslug[ $slug ];
		}
	}
	if ( isset( $byslug['edit-comments.php'] ) && current_user_can( 'moderate_comments' ) ) {
		$comments    = $byslug['edit-comments.php'];
		$comments[0] = 'Bình luận';
		$ordered[]   = $comments;
	}
	if ( isset( $byslug['edit.php?post_type=pgds_teaching'] ) ) {
		$ordered[] = $byslug['edit.php?post_type=pgds_teaching'];
	}
	if ( isset( $byslug['pgds-members'] ) && 'qtv' === $role ) {
		$ordered[] = $byslug['pgds-members'];
	}
	// The bottom group, as in the mockup: account, then QTV's way into native wp-admin.
	$ordered[] = array( 'Tài khoản của tôi', 'read', 'profile.php', 'Tài khoản của tôi', 'menu-top pgds-menu-account', 'menu-pgds-account', 'none' );

	if ( 'qtv' === $role ) {
		$placed = array( 'pgds-newsroom', 'pgds-articles', 'edit-comments.php', 'edit.php?post_type=pgds_teaching', 'pgds-members', 'profile.php', 'edit.php', 'index.php' );
		// Every other top-level screen (core and plugins) moves under "Kỹ thuật (wp-admin)".
		$native = array();
		foreach ( $menu as $item ) {
			$slug = (string) ( $item[2] ?? '' );
			if ( '' === $slug || in_array( $slug, $placed, true ) || false !== strpos( (string) ( $item[4] ?? '' ), 'wp-menu-separator' ) ) {
				continue;
			}
			$native[ $slug ] = $item;
		}
		if ( isset( $byslug['index.php'] ) ) {
			$technical     = $byslug['index.php'];
			$technical[0]  = 'Kỹ thuật (wp-admin)';
			$technical[4] .= ' pgds-menu-tech';
			$ordered[]     = $technical;

			$groups = pgds_shell_native_groups( $native, (array) $submenu );
			pgds_shell_native_registry( $groups );
			// The first entry carries the parent link (the native Dashboard) and is hidden by CSS, as under "Bài viết".
			$entries = array( array( 'Kỹ thuật (wp-admin)', 'read', 'index.php', 'Kỹ thuật (wp-admin)' ) );
			foreach ( $groups as $group ) {
				$entries[] = array( esc_html( $group['label'] ), $group['cap'], $group['url'], $group['label'], 'pgds-native-item' );
			}
			// Kept last, so WordPress still finds each screen's own native parent before this list.
			unset( $submenu['index.php'] );
			$submenu['index.php'] = $entries;
		}
	} else {
		foreach ( array_keys( (array) $submenu ) as $parent ) {
			if ( ! in_array( $parent, array( 'pgds-articles', 'edit.php?post_type=pgds_teaching' ), true ) ) {
				unset( $submenu[ $parent ] );
			}
		}
	}

	// Line icons from the mockup replace the Dashicons of the newsroom items (shell.css).
	$icons = array(
		'pgds-newsroom'                    => 'home',
		'pgds-articles'                    => 'file',
		'edit-comments.php'                => 'message',
		'edit.php?post_type=pgds_teaching' => 'quote',
		'pgds-members'                     => 'users',
		'profile.php'                      => 'user',
		'index.php'                        => 'tool',
	);
	foreach ( $ordered as $index => $item ) {
		$slug = $item[2] ?? '';
		if ( isset( $icons[ $slug ] ) ) {
			$ordered[ $index ][4] = ( $item[4] ?? '' ) . ' pgds-ic pgds-ic-' . $icons[ $slug ];
			$ordered[ $index ][6] = 'none';
		}
	}

	// Counts belong to the status entries only; the parent stays bare (D10).
	if ( isset( $submenu['pgds-articles'] ) ) {
		foreach ( $submenu['pgds-articles'] as $index => $entry ) {
			if ( 0 !== strpos( $entry[2], 'pgds-articles&status=' ) ) {
				continue;
			}
			$status = substr( $entry[2], strlen( 'pgds-articles&status=' ) );
			$submenu['pgds-articles'][ $index ][0] = sprintf(
				'<span class="pgds-nav-label">%1$s</span><span class="pgds-nav-count">%2$s</span>',
				esc_html( pgds_article_statuses()[ $status ]['label'] ),
				esc_html( number_format_i18n( $counts[ $status ] ?? 0 ) )
			);
		}
	}

	$menu = array();
	foreach ( array_values( $ordered ) as $position => $item ) {
		$menu[ $position + 1 ] = $item;
	}
}
add_action( 'admin_menu', 'pgds_arrange_admin_menu', 1000 );

/**
 * Link of a native menu entry, resolved the way WordPress's menu output resolves it.
 *
 * @param string $slug   Menu slug (a file, a file with a query, or a plugin page).
 * @param string $parent Parent slug for a sub-page, '' for a top-level item.
 * @return string Relative admin URL.
 */
function pgds_shell_native_url( $slug, $parent = '' ) {
	if ( '' === $parent ) {
		return get_plugin_page_hook( $slug, 'admin.php' ) ? add_query_arg( 'page', $slug, 'admin.php' ) : $slug;
	}
	if ( ! get_plugin_page_hook( $slug, $parent ) ) {
		return $slug;
	}
	$file = explode( '?', $parent )[0];

	return 'admin.php' !== $file && file_exists( ABSPATH . 'wp-admin/' . $file ) ? add_query_arg( 'page', $slug, $parent ) : add_query_arg( 'page', $slug, 'admin.php' );
}

/**
 * Plain label of a native menu entry, without the count bubbles WordPress appends.
 *
 * @param string $label Menu title (may hold HTML).
 * @return string
 */
function pgds_shell_menu_label( $label ) {
	$label = (string) $label;
	$text  = trim( wp_strip_all_tags( (string) preg_replace( '/<span\b.*$/s', '', $label ) ) );

	return '' !== $text ? $text : trim( wp_strip_all_tags( $label ) );
}

/**
 * The native top-level screens QTV reaches through "Kỹ thuật (wp-admin)", with their own pages.
 *
 * @param array $native  Top-level menu items keyed by slug.
 * @param array $submenu The global sub-menu.
 * @return array<string,array{label:string,cap:string,url:string,children:array}>
 */
function pgds_shell_native_groups( array $native, array $submenu ) {
	$groups = array();
	foreach ( $native as $slug => $item ) {
		$children = array();
		foreach ( (array) ( $submenu[ $slug ] ?? array() ) as $entry ) {
			if ( empty( $entry[2] ) ) {
				continue;
			}
			$relative   = pgds_shell_native_url( (string) $entry[2], $slug );
			$children[] = array(
				'slug'  => (string) $entry[2],
				'label' => pgds_shell_menu_label( $entry[0] ?? '' ),
				'cap'   => (string) ( $entry[1] ?? 'manage_options' ),
				'rel'   => $relative,
				// Absolute, so the string differs from the parent entry's relative link to the same page
				// (WordPress marks the current entry by comparing these strings).
				'url'   => esc_url( admin_url( $relative ) ),
			);
		}
		// Like WordPress, a parent with pages links to its first page.
		$url             = $children ? esc_url( get_plugin_page_hook( $children[0]['slug'], $slug ) ? add_query_arg( 'page', $children[0]['slug'], 'admin.php' ) : $children[0]['slug'] ) : esc_url( pgds_shell_native_url( $slug ) );
		$groups[ $slug ] = array(
			'label'    => pgds_shell_menu_label( $item[0] ?? $slug ),
			'cap'      => (string) ( $item[1] ?? 'manage_options' ),
			'url'      => $url,
			'children' => $children,
		);
	}

	return $groups;
}

/**
 * Native screens listed under "Kỹ thuật (wp-admin)" for this request (set while the menu is built).
 *
 * @param array|null $groups Groups to store; null to read.
 * @return array
 */
function pgds_shell_native_registry( $groups = null ) {
	static $store = array();
	if ( is_array( $groups ) ) {
		$store = $groups;
	}

	return $store;
}

/**
 * Native group of the current screen, once the menu has been rendered open on it.
 *
 * @param string|null $group Group slug to store; null to read.
 * @return string
 */
function pgds_shell_native_current( $group = null ) {
	static $current = '';
	if ( null !== $group ) {
		$current = (string) $group;
	}

	return $current;
}

/**
 * Pages of a native group shown one level deeper (none when its only page repeats the parent link).
 *
 * @param string $group Native top-level slug.
 * @return array
 */
function pgds_shell_native_children( $group ) {
	$groups   = pgds_shell_native_registry();
	$children = $groups[ $group ]['children'] ?? array();
	if ( 1 === count( $children ) && esc_url( $children[0]['rel'] ) === $groups[ $group ]['url'] ) {
		return array();
	}

	return $children;
}

/**
 * Open "Kỹ thuật (wp-admin)" on a native screen: mark the group and list its own pages one level deeper.
 *
 * @param string $group Native top-level slug of the current screen.
 */
function pgds_shell_open_native_group( $group ) {
	global $menu, $submenu;

	$groups = pgds_shell_native_registry();
	if ( ! isset( $groups[ $group ], $submenu['index.php'] ) || pgds_shell_native_current() === $group ) {
		return;
	}
	pgds_shell_native_current( $group );

	/*
	 * menu-header.php runs get_admin_page_parent() after this filter, and it walks $submenu again: on a screen
	 * such as themes.php (no post type) it finds the group's own sub-menu first and resets $parent_file to
	 * "themes.php". Mapping the group to "index.php" (what WordPress does for renamed parents) keeps
	 * "Kỹ thuật" current. Access checks ran before the menu, so this changes the highlight only.
	 */
	$GLOBALS['_wp_real_parent_file'][ $group ] = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- see above.

	foreach ( (array) $menu as $index => $item ) {
		if ( 'index.php' === ( $item[2] ?? '' ) && false === strpos( (string) ( $item[4] ?? '' ), 'pgds-tech-open' ) ) {
			$menu[ $index ][4] = ( $item[4] ?? '' ) . ' pgds-tech-open';
		}
	}

	// A single page that only repeats its parent adds nothing.
	$children = pgds_shell_native_children( $group );

	$entries = array();
	foreach ( $submenu['index.php'] as $entry ) {
		$is_group  = 'pgds-native-item' === ( $entry[4] ?? '' ) && $entry[2] === $groups[ $group ]['url'];
		$entry[4]  = $is_group && $children ? 'pgds-native-item pgds-native-open' : ( $entry[4] ?? '' );
		$entries[] = $entry;
		if ( ! $is_group ) {
			continue;
		}
		$last = count( $children ) - 1;
		foreach ( $children as $position => $child ) {
			$class     = 'pgds-sub-2' . ( 0 === $position ? ' pgds-sub-2-first' : '' ) . ( $last === $position ? ' pgds-sub-2-last' : '' );
			$entries[] = array( esc_html( $child['label'] ), $child['cap'], $child['url'], $child['label'], $class );
		}
	}
	$submenu['index.php'] = $entries;
}

/**
 * Sub-menu entry of the current native screen under "Kỹ thuật (wp-admin)".
 *
 * @param string|null $submenu_file Sub-menu slug WordPress computed.
 * @return string|null
 */
function pgds_shell_native_submenu_file( $submenu_file ) {
	global $pagenow, $typenow, $plugin_page;

	$groups = pgds_shell_native_registry();
	$group  = pgds_shell_native_current();
	if ( '' === $group || ! isset( $groups[ $group ] ) ) {
		return $submenu_file;
	}

	$candidates = array_filter( array( (string) $submenu_file, (string) $plugin_page, $typenow ? $pagenow . '?post_type=' . $typenow : '', (string) $pagenow ) );
	foreach ( $candidates as $candidate ) {
		foreach ( pgds_shell_native_children( $group ) as $child ) {
			if ( $child['slug'] === $candidate ) {
				return $child['url'];
			}
		}
	}

	return $groups[ $group ]['url'];
}

/**
 * Current display status on the article list (the role's default queue when absent).
 *
 * @return string
 */
function pgds_current_status_tab() {
	$role   = pgds_user_workflow_role();
	$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';

	return in_array( $status, pgds_status_tabs( $role ), true ) ? $status : pgds_default_status_tab( $role );
}

/**
 * Highlight "Bài viết" on its list and on the native article editor.
 *
 * @param string $parent_file Parent menu slug.
 * @return string
 */
function pgds_shell_parent_file( $parent_file ) {
	global $pagenow, $typenow, $plugin_page;

	if ( in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) && 'post' === $typenow ) {
		return 'pgds-articles';
	}
	if ( 'profile.php' === $pagenow ) {
		return 'profile.php';
	}

	// QTV on a native screen: "Kỹ thuật (wp-admin)" is the current item and opens on the screen's group.
	$groups = pgds_shell_native_registry();
	$group  = isset( $groups[ (string) $parent_file ] ) ? (string) $parent_file : ( $plugin_page && isset( $groups[ $plugin_page ] ) ? (string) $plugin_page : '' );
	if ( '' !== $group ) {
		pgds_shell_open_native_group( $group );
		return 'index.php';
	}

	return $parent_file;
}
add_filter( 'parent_file', 'pgds_shell_parent_file', 20 );

/**
 * Mark the current status entry of the sub-menu.
 *
 * @param string|null $submenu_file Submenu slug.
 * @param string      $parent_file  Parent menu slug.
 * @return string|null
 */
function pgds_shell_submenu_file( $submenu_file, $parent_file ) {
	global $plugin_page;

	if ( 'pgds-articles' === $parent_file && 'pgds-articles' === $plugin_page ) {
		return 'pgds-articles&status=' . pgds_current_status_tab();
	}
	if ( 'profile.php' === $parent_file ) {
		return 'profile.php';
	}
	if ( 'index.php' === $parent_file ) {
		return pgds_shell_native_submenu_file( $submenu_file );
	}

	return $submenu_file;
}
add_filter( 'submenu_file', 'pgds_shell_submenu_file', 20, 2 );

/* ===========================================================================
 * Route guard: native screens hidden from PV and BTV (plan section 5).
 * ======================================================================== */

/**
 * Decide what to do with one admin request.
 *
 * @param string $pagenow Admin file name.
 * @param array  $query   Query arguments.
 * @param string $role    qtv|btv|pv.
 * @return array{0:string,1?:string} `array( 'allow' )`, `array( 'redirect', $url )` or `array( 'deny' )`.
 */
function pgds_admin_route_decision( $pagenow, array $query, $role ) {
	$post_type = isset( $query['post_type'] ) ? sanitize_key( (string) $query['post_type'] ) : '';
	if ( 'post.php' === $pagenow && ! empty( $query['post'] ) ) {
		$post_type = (string) get_post_type( absint( $query['post'] ) );
	} elseif ( in_array( $pagenow, array( 'edit.php', 'post-new.php' ), true ) && '' === $post_type ) {
		$post_type = 'post';
	}

	// The native article list is replaced by "Bài viết" for every role.
	if ( 'edit.php' === $pagenow && 'post' === $post_type ) {
		$map    = array(
			'draft'   => 'draft',
			'pending' => 'pending',
			'future'  => 'future',
			'publish' => 'publish',
			'trash'   => 'trash',
		);
		$native = isset( $query['post_status'] ) ? sanitize_key( (string) $query['post_status'] ) : '';
		$status = $map[ $native ] ?? '';
		if ( ! $status && ( isset( $query['trashed'] ) || isset( $query['deleted'] ) ) ) {
			$status = 'trash';
		}
		if ( $status && ! in_array( $status, pgds_status_tabs( $role ), true ) ) {
			$status = '';
		}
		// Links from the old per-type lists ("Quay lại danh sách …") keep their type as the list filter.
		$type = isset( $query['pgds_surface'] ) ? pgds_sanitize_editorial_surface( $query['pgds_surface'] ) : '';
		return array( 'redirect', pgds_articles_url( $status, $type ? array( 'type' => $type ) : array() ) );
	}

	if ( 'qtv' === $role ) {
		return array( 'allow' );
	}

	if ( 'index.php' === $pagenow ) {
		return array( 'redirect', admin_url( 'admin.php?page=pgds-newsroom' ) );
	}

	$editable = 'btv' === $role ? array( 'post', 'pgds_teaching', 'pgds_lunar_note' ) : array( 'post' );
	switch ( $pagenow ) {
		case 'admin.php':
			$page = isset( $query['page'] ) ? (string) $query['page'] : '';
			return 0 === strpos( $page, 'pgds-' ) ? array( 'allow' ) : array( 'deny' );
		case 'post.php':
		case 'post-new.php':
			return in_array( $post_type, $editable, true ) ? array( 'allow' ) : array( 'deny' );
		case 'edit.php':
			return 'btv' === $role && in_array( $post_type, array( 'pgds_teaching', 'pgds_lunar_note' ), true ) ? array( 'allow' ) : array( 'deny' );
		case 'edit-comments.php':
		case 'comment.php':
			return 'btv' === $role ? array( 'allow' ) : array( 'deny' );
		case 'profile.php':
		case 'user-edit.php':
		case 'revision.php':
		case 'media-upload.php':
			return array( 'allow' );
		default:
			return array( 'deny' );
	}
}

/**
 * Query arguments the route guard decides on.
 *
 * The classic editor (Lời Phật dạy, lunar notes) saves with a POST to post.php whose post ID
 * travels in the form body as `post_ID`, not in the URL; without it the guard would see an
 * unknown post type and refuse the save. post.php checks the nonce and the capability itself.
 *
 * @param string $pagenow Admin file name.
 * @param array  $get     Unslashed $_GET.
 * @param array  $post    Unslashed $_POST.
 * @return array
 */
function pgds_admin_route_query( $pagenow, array $get, array $post ) {
	if ( 'post.php' === $pagenow && empty( $get['post'] ) && ! empty( $post['post_ID'] ) && is_scalar( $post['post_ID'] ) ) {
		$get['post'] = absint( $post['post_ID'] );
	}

	return $get;
}

/**
 * Apply the route decision to the current admin request.
 */
function pgds_guard_admin_route() {
	global $pagenow;

	if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ! is_user_logged_in() ) {
		return;
	}
	if ( in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php', 'async-upload.php' ), true ) ) {
		return;
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing only; post.php verifies its own nonce.
	$query    = pgds_admin_route_query( (string) $pagenow, wp_unslash( $_GET ), wp_unslash( $_POST ) );
	$decision = pgds_admin_route_decision( (string) $pagenow, $query, pgds_user_workflow_role() );
	if ( 'redirect' === $decision[0] ) {
		wp_safe_redirect( $decision[1] );
		exit;
	}
	if ( 'deny' === $decision[0] ) {
		wp_die(
			sprintf(
				'<p>%1$s</p><p><a href="%2$s">%3$s</a></p>',
				esc_html( 'Trang này không dành cho tài khoản của bạn trong Tòa soạn PGDS.' ),
				esc_url( admin_url( 'admin.php?page=pgds-newsroom' ) ),
				esc_html( 'Về Tòa soạn' )
			),
			esc_html( 'Không có quyền truy cập' ),
			array( 'response' => 403 )
		);
	}
}
add_action( 'admin_init', 'pgds_guard_admin_route', 1 );
// WordPress refuses screens missing from the user's menu inside wp-admin/menu.php, before
// admin_init; answer those with the PGDS 403 page as well.
add_action( 'admin_page_access_denied', 'pgds_guard_admin_route', 1 );

/**
 * Keep the expanded 240px sidebar between 783px and 960px instead of WordPress's icon rail.
 */
function pgds_shell_user_settings() {
	if ( wp_doing_ajax() || headers_sent() || ! is_user_logged_in() ) {
		return;
	}
	if ( ! get_user_setting( 'unfold' ) ) {
		set_user_setting( 'unfold', 1 );
	}
	if ( 'f' === get_user_setting( 'mfold' ) ) {
		delete_user_setting( 'mfold' );
	}
}
add_action( 'admin_init', 'pgds_shell_user_settings', 2 );

/**
 * Hide update, plugin and SMTP notices from PV and BTV; PGDS notices stay.
 */
function pgds_shell_trim_notices() {
	global $wp_filter;

	if ( 'qtv' === pgds_user_workflow_role() ) {
		return;
	}

	foreach ( array( 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' ) as $hook ) {
		if ( empty( $wp_filter[ $hook ] ) ) {
			continue;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if ( is_string( $function ) && 0 === strpos( $function, 'pgds_' ) ) {
					continue;
				}
				remove_action( $hook, $function, $priority );
			}
		}
	}
}
add_action( 'in_admin_header', 'pgds_shell_trim_notices', 0 );

/**
 * Trim the toolbar on the reading site for PV and BTV.
 *
 * @param WP_Admin_Bar $bar Toolbar.
 */
function pgds_shell_trim_admin_bar( $bar ) {
	if ( ! is_user_logged_in() || 'qtv' === pgds_user_workflow_role() ) {
		return;
	}
	foreach ( array( 'wp-logo', 'comments', 'new-content', 'updates', 'customize', 'search', 'themes', 'widgets', 'menus', 'dashboard', 'appearance' ) as $node ) {
		$bar->remove_node( $node );
	}
	$bar->add_node(
		array(
			'id'     => 'pgds-newsroom',
			'title'  => 'Tòa soạn',
			'href'   => admin_url( 'admin.php?page=pgds-newsroom' ),
			'parent' => 'site-name',
		)
	);
}
add_action( 'admin_bar_menu', 'pgds_shell_trim_admin_bar', 999 );

/* ===========================================================================
 * Topbar, account block and assets.
 * ======================================================================== */

/**
 * Whether the current screen uses the block editor (which brings its own header).
 *
 * @return bool
 */
function pgds_shell_is_block_editor() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

	return $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();
}

/**
 * Inline line icon (the mockup's set: 24px grid, 1.8px stroke).
 *
 * @param string $name Icon name.
 * @param int    $size Pixel size.
 * @return string SVG markup.
 */
function pgds_shell_icon( $name, $size = 18 ) {
	$paths = array(
		'menu'   => '<path d="M4 6h16M4 12h16M4 18h16"/>',
		'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
		'bell'   => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10 20a2 2 0 0 0 4 0"/>',
		'plus'   => '<path d="M12 5v14M5 12h14"/>',
		'file'   => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 17h6"/>',
		'book'   => '<path d="M4 5a2 2 0 0 1 2-2h14v16H6a2 2 0 0 0-2 2z"/><path d="M4 19V5M8 7h8"/>',
		'video'  => '<rect x="3" y="5" width="14" height="14" rx="2"/><path d="m17 10 4-2v8l-4-2"/>',
		'globe'  => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>',
		'link'   => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
		'x'      => '<path d="M6 6l12 12M18 6 6 18"/>',
		'check'  => '<path d="M5 12l5 5 9-10"/>',
	);

	return sprintf(
		'<svg class="pgds-i" width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%2$s</svg>',
		(int) $size,
		$paths[ $name ] ?? ''
	);
}

/**
 * Article types offered by "Viết bài", with the mockup's descriptions.
 *
 * @return array<string,array{label:string,desc:string,icon:string,url:string}>
 */
function pgds_shell_new_post_types() {
	$extra = array(
		'article'          => array( 'Tin, bài thông thường của các chuyên mục.', 'file' ),
		'emagazine'        => array( 'Bài dài nhiều chương, ảnh lớn, trích dẫn nổi bật.', 'book' ),
		'video'            => array( 'Bài kèm một video YouTube.', 'video' ),
		'vietnam-buddhism' => array( 'Bài tiếng Anh cho độc giả quốc tế.', 'globe' ),
	);
	$types = array();
	foreach ( pgds_editorial_surfaces() as $surface => $definition ) {
		$types[ $surface ] = array(
			'label' => $definition['label'],
			'desc'  => $extra[ $surface ][0] ?? '',
			'icon'  => $extra[ $surface ][1] ?? 'file',
			'url'   => pgds_editorial_new_url( $surface ),
		);
	}

	return $types;
}

/**
 * Render the topbar above every newsroom screen except the block editor.
 */
function pgds_render_topbar() {
	if ( pgds_shell_is_block_editor() ) {
		return;
	}

	global $plugin_page;
	$on_list = 'pgds-articles' === $plugin_page;
	?>
	<header class="pgds-topbar">
		<button type="button" class="pgds-icon-btn pgds-menu-btn" aria-label="Mở menu" aria-expanded="false" aria-controls="adminmenuwrap"><?php echo pgds_shell_icon( 'menu' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></button>
		<?php if ( ! $on_list ) : ?>
			<form class="pgds-search" role="search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="pgds-articles">
				<label class="screen-reader-text" for="pgds-top-search">Tìm bài</label>
				<?php echo pgds_shell_icon( 'search', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
				<input type="search" id="pgds-top-search" name="s" placeholder="Tìm bài theo tít…" autocomplete="off">
			</form>
		<?php endif; ?>
		<div class="pgds-grow"></div>
		<?php pgds_render_locale_switch(); ?>
		<?php if ( current_user_can( 'edit_posts' ) ) : ?>
			<button type="button" class="pgds-btn pgds-btn-primary pgds-new-btn" aria-haspopup="dialog" aria-controls="pgds-new-dialog"><?php echo pgds_shell_icon( 'plus', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?> Viết bài</button>
		<?php endif; ?>
	</header>
	<div class="pgds-nav-scrim" hidden></div>
	<?php if ( current_user_can( 'edit_posts' ) ) : ?>
		<dialog id="pgds-new-dialog" class="pgds-modal" aria-labelledby="pgds-new-title">
			<h2 id="pgds-new-title" class="pgds-modal__title">Viết bài mới</h2>
			<p class="pgds-muted">Chọn loại bài, có thể đổi lại trong lúc soạn. Bài chỉ được tạo khi bạn bấm Lưu.</p>
			<div class="pgds-type-grid">
				<?php foreach ( pgds_shell_new_post_types() as $type ) : ?>
					<a class="pgds-type-card" href="<?php echo esc_url( $type['url'] ); ?>">
						<?php echo pgds_shell_icon( $type['icon'], 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
						<strong><?php echo esc_html( $type['label'] ); ?></strong>
						<span><?php echo esc_html( $type['desc'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
			<div class="pgds-modal__foot"><button type="button" class="pgds-btn" data-pgds-dialog-close>Đóng</button></div>
		</dialog>
	<?php endif; ?>
	<?php
}
add_action( 'in_admin_header', 'pgds_render_topbar' );

/**
 * Account block at the bottom of the sidebar.
 *
 * WordPress prints this hook just before closing `<ul id="adminmenu">`. The block closes the list
 * first and opens an empty, hidden one for WordPress's own `</ul>`, so it sits in #adminmenuwrap
 * after the scrolling list and stays in view however long the list is. It runs last so items other
 * code adds on this hook stay inside the list.
 */
function pgds_render_menu_account() {
	$user  = wp_get_current_user();
	$roles = array(
		'qtv' => 'Quản trị viên',
		'btv' => 'Biên tập viên',
		'pv'  => 'Phóng viên',
	);
	$words = preg_split( '/\s+/u', trim( (string) $user->display_name ) );
	$short = '';
	foreach ( array_slice( (array) $words, -2 ) as $word ) {
		$short .= mb_strtoupper( mb_substr( $word, 0, 1 ) );
	}
	echo '</ul>';
	printf(
		'<div class="pgds-me"><span class="pgds-avatar" aria-hidden="true">%1$s</span><span class="pgds-me__text"><span class="pgds-me__name">%2$s</span><span class="pgds-me__role">%3$s</span></span>',
		esc_html( $short ),
		esc_html( $user->display_name ),
		esc_html( $roles[ pgds_user_workflow_role() ] )
	);
	echo '</div><ul class="pgds-menu-end" hidden>';
}
add_action( 'adminmenu', 'pgds_render_menu_account', PHP_INT_MAX );

/**
 * Interface language switch in the topbar (A11): a compact VI / EN segmented control that posts to
 * admin-post.php and comes back to the same screen.
 */
function pgds_render_locale_switch() {
	$english = 'en_US' === get_user_meta( get_current_user_id(), 'locale', true );
	$back    = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	?>
	<form class="pgds-locale" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" role="group" aria-label="Ngôn ngữ giao diện WordPress">
		<input type="hidden" name="action" value="pgds_set_locale">
		<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $back ); ?>">
		<?php wp_nonce_field( 'pgds_set_locale', '_wpnonce', false ); ?>
		<button type="submit" class="pgds-locale__opt" name="pgds_locale" value="" lang="vi" aria-label="Tiếng Việt" title="Tiếng Việt" aria-pressed="<?php echo $english ? 'false' : 'true'; ?>">VI</button>
		<button type="submit" class="pgds-locale__opt" name="pgds_locale" value="en_US" lang="en" aria-label="English" title="English" aria-pressed="<?php echo $english ? 'true' : 'false'; ?>">EN</button>
	</form>
	<?php
}

/**
 * Apply an interface-language request: '' follows the site language (Vietnamese), 'en_US' is English.
 *
 * Only WordPress core and plugin strings change; PGDS's own strings are Vietnamese in both modes.
 *
 * @param array $request Unslashed request fields (_wpnonce, pgds_locale, redirect_to).
 * @param int   $user_id Current user.
 * @return string|WP_Error Where to send the user back to.
 */
function pgds_shell_apply_locale_request( array $request, $user_id ) {
	$nonce = isset( $request['_wpnonce'] ) && is_string( $request['_wpnonce'] ) ? $request['_wpnonce'] : '';
	if ( ! $user_id || ! wp_verify_nonce( $nonce, 'pgds_set_locale' ) ) {
		return new WP_Error( 'pgds_locale_nonce', 'Liên kết đã hết hạn. Hãy tải lại trang và thử lại.', array( 'status' => 403 ) );
	}
	if ( ! user_can( $user_id, 'read' ) ) {
		return new WP_Error( 'pgds_locale_cap', 'Không có quyền đổi ngôn ngữ.', array( 'status' => 403 ) );
	}
	$locale = isset( $request['pgds_locale'] ) && is_string( $request['pgds_locale'] ) ? $request['pgds_locale'] : '';
	if ( ! in_array( $locale, array( '', 'en_US' ), true ) ) {
		return new WP_Error( 'pgds_locale_value', 'Ngôn ngữ không hợp lệ.', array( 'status' => 400 ) );
	}
	update_user_meta( $user_id, 'locale', $locale );

	$fallback = admin_url( 'admin.php?page=pgds-newsroom' );
	$back     = isset( $request['redirect_to'] ) && is_string( $request['redirect_to'] ) ? trim( $request['redirect_to'] ) : '';

	return '' === $back ? $fallback : wp_validate_redirect( $back, $fallback );
}

/**
 * admin-post.php?action=pgds_set_locale: switch the current user's interface language, then go back.
 */
function pgds_handle_set_locale() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in pgds_shell_apply_locale_request().
	$result = pgds_shell_apply_locale_request( wp_unslash( $_POST ), get_current_user_id() );
	if ( is_wp_error( $result ) ) {
		wp_die( esc_html( $result->get_error_message() ), esc_html( 'Không đổi được ngôn ngữ' ), array( 'response' => (int) ( $result->get_error_data()['status'] ?? 403 ) ) );
	}
	wp_safe_redirect( $result );
	exit;
}
add_action( 'admin_post_pgds_set_locale', 'pgds_handle_set_locale' );

/**
 * Body class so the shell styles apply only where it is active.
 *
 * @param string $classes Space-separated classes.
 * @return string
 */
function pgds_shell_body_class( $classes ) {
	global $plugin_page;

	$own = in_array( $plugin_page, wp_list_pluck( pgds_admin_pages(), 'slug' ), true ) ? ' pgds-page-own' : '';

	return $classes . ' pgds-shell pgds-role-' . pgds_user_workflow_role() . $own;
}
add_filter( 'admin_body_class', 'pgds_shell_body_class' );

/**
 * Load the shell styles and the drawer script.
 */
function pgds_enqueue_admin_shell() {
	$base = get_template_directory() . '/assets/admin/';
	$uri  = get_template_directory_uri() . '/assets/admin/';

	wp_enqueue_style( 'pgds-admin-shell', $uri . 'shell.css', array(), (string) filemtime( $base . 'shell.css' ) );
	wp_enqueue_script( 'pgds-admin-shell', $uri . 'shell.js', array(), (string) filemtime( $base . 'shell.js' ), array( 'in_footer' => true ) );
}
add_action( 'admin_enqueue_scripts', 'pgds_enqueue_admin_shell' );
