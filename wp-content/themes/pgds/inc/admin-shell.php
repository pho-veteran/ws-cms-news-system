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
			'capability' => 'manage_options',
			'icon'       => 'dashicons-groups',
			// Away from 5-8, which pgds_register_editorial_surface_menus() writes directly.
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
	if ( isset( $byslug['pgds-members'] ) ) {
		$ordered[] = $byslug['pgds-members'];
	}
	$ordered[] = array( 'Tài khoản của tôi', 'read', 'profile.php', 'Tài khoản của tôi', 'menu-top pgds-menu-account', 'menu-pgds-account', 'dashicons-admin-users' );

	if ( 'qtv' === $role ) {
		$placed    = array( 'pgds-newsroom', 'pgds-articles', 'edit-comments.php', 'edit.php?post_type=pgds_teaching', 'pgds-members', 'profile.php', 'edit.php', 'index.php' );
		$ordered[] = array( '', 'read', 'separator-pgds', '', 'wp-menu-separator' );
		if ( isset( $byslug['index.php'] ) ) {
			$technical    = $byslug['index.php'];
			$technical[0] = 'Kỹ thuật (wp-admin)';
			$ordered[]    = $technical;
		}
		foreach ( $menu as $item ) {
			$slug = $item[2] ?? '';
			$hook = $item[5] ?? '';
			if ( in_array( $slug, $placed, true ) || 0 === strpos( (string) $hook, 'menu-posts-' ) || false !== strpos( (string) ( $item[4] ?? '' ), 'wp-menu-separator' ) ) {
				continue;
			}
			$ordered[] = $item;
		}
	} else {
		foreach ( array_keys( (array) $submenu ) as $parent ) {
			if ( ! in_array( $parent, array( 'pgds-articles', 'edit.php?post_type=pgds_teaching' ), true ) ) {
				unset( $submenu[ $parent ] );
			}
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
	global $pagenow, $typenow;

	if ( in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) && 'post' === $typenow ) {
		return 'pgds-articles';
	}
	if ( 'profile.php' === $pagenow ) {
		return 'profile.php';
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
		return array( 'redirect', pgds_articles_url( $status ) );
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

	$decision = pgds_admin_route_decision( (string) $pagenow, wp_unslash( $_GET ), pgds_user_workflow_role() );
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
 * Inline line icon.
 *
 * @param string $name Icon name.
 * @return string SVG markup.
 */
function pgds_shell_icon( $name ) {
	$paths = array(
		'menu'   => '<path d="M4 6h16M4 12h16M4 18h16"/>',
		'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
		'bell'   => '<path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
		'plus'   => '<path d="M12 5v14M5 12h14"/>',
	);

	return '<svg class="pgds-i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $paths[ $name ] ?? '' ) . '</svg>';
}

/**
 * Render the topbar above every newsroom screen except the block editor.
 */
function pgds_render_topbar() {
	if ( pgds_shell_is_block_editor() ) {
		return;
	}

	global $plugin_page;
	$unread   = max( 0, (int) apply_filters( 'pgds_unread_notification_count', 0, get_current_user_id() ) );
	$on_list  = 'pgds-articles' === $plugin_page;
	$surfaces = pgds_editorial_surfaces();
	?>
	<header class="pgds-topbar">
		<button type="button" class="pgds-icon-btn pgds-menu-btn" aria-label="Mở menu" aria-expanded="false" aria-controls="adminmenuwrap"><?php echo pgds_shell_icon( 'menu' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></button>
		<?php if ( ! $on_list ) : ?>
			<form class="pgds-search" role="search" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="pgds-articles">
				<label class="screen-reader-text" for="pgds-top-search">Tìm bài</label>
				<?php echo pgds_shell_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
				<input type="search" id="pgds-top-search" name="s" placeholder="Tìm bài theo tít…" autocomplete="off">
			</form>
		<?php endif; ?>
		<div class="pgds-grow"></div>
		<a class="pgds-icon-btn pgds-bell" href="<?php echo esc_url( admin_url( 'admin.php?page=pgds-newsroom' ) ); ?>" aria-label="<?php echo esc_attr( sprintf( 'Thông báo: %d chưa đọc', $unread ) ); ?>">
			<?php echo pgds_shell_icon( 'bell' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
			<?php if ( $unread ) : ?><span class="pgds-dot" aria-hidden="true"></span><?php endif; ?>
		</a>
		<?php if ( current_user_can( 'edit_posts' ) ) : ?>
			<div class="pgds-new">
				<button type="button" class="pgds-btn pgds-btn-primary" aria-expanded="false" aria-controls="pgds-new-menu"><?php echo pgds_shell_icon( 'plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?> Viết bài</button>
				<ul id="pgds-new-menu" class="pgds-new-menu" hidden>
					<?php foreach ( $surfaces as $surface => $definition ) : ?>
						<li><a href="<?php echo esc_url( pgds_editorial_new_url( $surface ) ); ?>"><?php echo esc_html( $definition['label'] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>
	</header>
	<div class="pgds-nav-scrim" hidden></div>
	<?php
}
add_action( 'in_admin_header', 'pgds_render_topbar' );

/**
 * Account block at the bottom of the sidebar.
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
	printf(
		'<li class="pgds-me" aria-hidden="false"><span class="pgds-avatar" aria-hidden="true">%1$s</span><span class="pgds-me__text"><span class="pgds-me__name">%2$s</span><span class="pgds-me__role">%3$s</span></span></li>',
		esc_html( $short ),
		esc_html( $user->display_name ),
		esc_html( $roles[ pgds_user_workflow_role() ] )
	);
}
add_action( 'adminmenu', 'pgds_render_menu_account' );

/**
 * Body class so the shell styles apply only where it is active.
 *
 * @param string $classes Space-separated classes.
 * @return string
 */
function pgds_shell_body_class( $classes ) {
	return $classes . ' pgds-shell pgds-role-' . pgds_user_workflow_role();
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
