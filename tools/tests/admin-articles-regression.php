<?php
/**
 * "Bài viết" and "Tòa soạn" regressions (EPIC #61, Phase 3). Run through WP-CLI from the wpcli
 * service (PGDS_PREVIEW_ORIGIN_URL): wp eval-file tools/tests/admin-articles-regression.php
 *
 * Builds one article per display status, then checks that every list count equals its rows (query
 * and rendered page, including a status spread over two pages), that a reporter sees only their own
 * articles, the filters, the row parts and SEO bar, the newsroom queues (the BTV desk queue holds up
 * to five rows matching its count), notifications (unread, marked read, and still read after the
 * articles are saved again), "Đánh dấu đã đọc" and the publishing schedule. All fixtures are removed
 * on exit.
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
$origin        = getenv( 'PGDS_PREVIEW_ORIGIN_URL' ) ? rtrim( (string) getenv( 'PGDS_PREVIEW_ORIGIN_URL' ), '/' ) : '';
$host          = (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' );

$create_user = static function ( $role, $name ) use ( &$users ) {
	$id = wp_insert_user(
		array(
			'user_login'   => 'pgds-list-' . wp_generate_password( 10, false ),
			'user_email'   => wp_generate_uuid4() . '@example.invalid',
			'user_pass'    => wp_generate_password(),
			'role'         => $role,
			'display_name' => $name,
		)
	);
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	$users[] = $id;
	return $id;
};

$request = static function ( $user_id, $path ) use ( $origin, $host ) {
	$expire  = time() + HOUR_IN_SECONDS;
	$cookies = array(
		AUTH_COOKIE      => wp_generate_auth_cookie( $user_id, $expire, 'auth' ),
		LOGGED_IN_COOKIE => wp_generate_auth_cookie( $user_id, $expire, 'logged_in' ),
	);
	$header  = implode( '; ', array_map( static fn( $name, $value ) => $name . '=' . rawurlencode( $value ), array_keys( $cookies ), $cookies ) );
	$response = wp_remote_get(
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
	return array(
		'code' => is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response ),
		'body' => is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response ),
	);
};

/** Rows of a rendered list: post IDs and the list's declared count. */
$read_list = static function ( $html ) {
	$ids = preg_match_all( '/<article class="pgds-row" data-post="(\d+)"/', $html, $m ) ? array_map( 'intval', $m[1] ) : array();
	$count = preg_match( '/class="pgds-list" data-pgds-count="(\d+)"/', $html, $c ) ? (int) $c[1] : -1;
	return array( $ids, $count );
};

try {
	if ( '' === $origin ) {
		throw new RuntimeException( 'PGDS_PREVIEW_ORIGIN_URL is required: run this test from the wpcli service.' );
	}

	$reporter = $create_user( 'pgds_reporter', 'Nguyễn Minh Anh' );
	$other    = $create_user( 'pgds_reporter', 'Lê Quang Huy' );
	$editor   = $create_user( 'editor', 'Trần Thu Hà' );
	$admins   = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ids',
		)
	);
	$admin    = (int) $admins[0];
	$term_id  = (int) pgds_category_term( 'tin-phat-su' )->term_id;
	$make     = static function ( $title, $status, $author, array $extra = array() ) use ( &$posts, $term_id ) {
		$id = wp_insert_post(
			array_merge(
				array(
					'post_title'    => $title,
					'post_status'   => $status,
					'post_author'   => $author,
					'post_content'  => '<!-- wp:paragraph --><p>Nội dung kiểm thử danh sách.</p><!-- /wp:paragraph -->',
					'post_category' => array( $term_id ),
					'meta_input'    => array(
						'_pgds_primary_cat' => $term_id,
						'_pgds_sapo'        => 'Sa-pô kiểm thử.',
					),
				),
				$extra
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( $id->get_error_message() );
		}
		$posts[] = $id;
		return $id;
	};

	$ids             = array();
	$ids['draft']    = $make( 'PGDS list draft', 'draft', $reporter );
	$ids['returned'] = $make( 'PGDS list returned', 'pending', $reporter );
	$ids['pending']  = $make( 'PGDS list pending', 'pending', $reporter );
	$ids['ready']    = $make( 'PGDS list ready', 'pending', $reporter );
	$ids['future']   = $make(
		'PGDS list future',
		'future',
		$reporter,
		array(
			'post_date'     => wp_date( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + 2 * DAY_IN_SECONDS ),
		)
	);
	$ids['publish']     = $make( 'PGDS list publish', 'publish', $reporter );
	$ids['unpublished'] = $make( 'PGDS list unpublished', 'publish', $reporter );
	$ids['trash']       = $make( 'PGDS list trash', 'draft', $reporter );
	$others             = array(
		$make( 'PGDS list other pending', 'pending', $other ),
		$make( 'PGDS list other publish', 'publish', $other ),
	);
	wp_trash_post( $ids['trash'] );
	update_post_meta( $ids['pending'], '_pgds_assignee', $editor );
	update_post_meta( $ids['pending'], '_pgds_proposed_date', wp_date( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) );

	wp_set_current_user( $editor );
	$assert( true === pgds_workflow_return( $ids['returned'], 'Ảnh chưa ghi nguồn.' ), 'fixture: the editor returns an article' );
	$assert( true === pgds_workflow_approve( $ids['ready'], wp_date( 'Y-m-d\TH:i', time() + 3 * DAY_IN_SECONDS ) ), 'fixture: the editor approves an article with a proposed time' );
	$assert( true === pgds_workflow_unpublish( $ids['unpublished'], 'Trích dẫn chưa đúng.' ), 'fixture: the editor takes an article down' );
	wp_set_current_user( $original_user );
	foreach ( $ids as $status => $post_id ) {
		$assert( $status === pgds_article_status_of( $post_id ), sprintf( 'fixture %s has display status %s (got %s)', $post_id, $status, pgds_article_status_of( $post_id ) ) );
	}

	/* "Gửi cho": only editors can be addressed. */
	$assert( $editor === pgds_sanitize_assignee( $editor ) && 0 === pgds_sanitize_assignee( $other ) && 0 === pgds_sanitize_assignee( $admin ), '_pgds_assignee keeps editors only' );

	/* Counts equal rows, per role and status (query and rendered page). */
	$defaults = array(
		's'      => '',
		'type'   => '',
		'cat'    => '',
		'author' => 0,
		'mine'   => false,
		'paged'  => 1,
	);
	foreach ( array(
		'pv'  => $reporter,
		'btv' => $editor,
		'qtv' => $admin,
	) as $role => $user_id ) {
		wp_set_current_user( $user_id );
		$counts = pgds_article_status_counts( $user_id );
		$ok     = true;
		foreach ( pgds_status_tabs( $role ) as $tab ) {
			$query = new WP_Query( pgds_article_list_query_args( $tab, $defaults, $role, $user_id ) );
			$page  = $request( $user_id, 'admin.php?page=pgds-articles&status=' . $tab );
			list( $rows, $declared ) = $read_list( $page['body'] );
			if ( (int) $query->found_posts !== $counts[ $tab ] || $declared !== $counts[ $tab ] || count( $rows ) !== min( 20, $counts[ $tab ] ) || 200 !== $page['code'] ) {
				$ok = false;
				WP_CLI::log( sprintf( '  %s/%s: count %d, query %d, page %d (%d rows, HTTP %d)', $role, $tab, $counts[ $tab ], $query->found_posts, $declared, count( $rows ), $page['code'] ) );
			}
		}
		$assert( $ok, strtoupper( $role ) . ': every status count equals the rows of its list' );
	}
	wp_set_current_user( $original_user );

	/* Reporters see only their own articles (D5). */
	$own_ids = array_values( $ids );
	$seen    = array();
	foreach ( pgds_status_tabs( 'pv' ) as $tab ) {
		list( $rows ) = $read_list( $request( $reporter, 'admin.php?page=pgds-articles&status=' . $tab )['body'] );
		$seen         = array_merge( $seen, $rows );
	}
	$assert( $seen && ! array_diff( $seen, $own_ids ), 'PV lists contain only their own articles' );
	list( $found ) = $read_list( $request( $reporter, 'admin.php?page=pgds-articles&s=' . rawurlencode( 'PGDS list' ) )['body'] );
	$assert( $found && ! array_intersect( $found, $others ) && ! array_diff( $found, $own_ids ), 'PV search across statuses returns only their own articles' );
	list( $all_found ) = $read_list( $request( $editor, 'admin.php?page=pgds-articles&s=' . rawurlencode( 'PGDS list' ) )['body'] );
	$assert( ! array_diff( $others, $all_found ), 'BTV search finds articles of every reporter' );

	/* Filters. */
	list( $mine ) = $read_list( $request( $editor, 'admin.php?page=pgds-articles&status=pending&mine=1' )['body'] );
	$assert( array( $ids['pending'] ) === $mine, '"Gửi cho tôi" lists only articles addressed to the editor' );
	list( $by_author ) = $read_list( $request( $editor, 'admin.php?page=pgds-articles&status=pending&author=' . $other )['body'] );
	$assert( array( $others[0] ) === $by_author, 'the author filter keeps one reporter' );
	list( $by_type ) = $read_list( $request( $editor, 'admin.php?page=pgds-articles&status=pending&type=video' )['body'] );
	$assert( ! array_intersect( $by_type, array_merge( $own_ids, $others ) ), 'the type filter drops articles of another type' );
	list( $pv_author ) = $read_list( $request( $reporter, 'admin.php?page=pgds-articles&status=pending&author=' . $other )['body'] );
	$assert( ! array_intersect( $pv_author, $others ), 'a reporter cannot widen the list with the author filter' );

	/* Row parts. */
	$returned_page = $request( $reporter, 'admin.php?page=pgds-articles&status=returned' )['body'];
	$assert( str_contains( $returned_page, 'pgds-callout--danger' ) && str_contains( $returned_page, 'Ảnh chưa ghi nguồn.' ), 'a returned row shows the reason callout' );
	$assert( (bool) preg_match( '/pgds-prog is-bad.*?pgds-pseg done.*?pgds-pseg bad/s', $returned_page ) && str_contains( $returned_page, 'BTV trả lại' ), 'a returned row shows PV done, BTV red and "BTV trả lại"' );
	$assert( 1 === substr_count( (string) strstr( $returned_page, 'class="pgds-list"' ), 'pgds-btn-primary' ), 'only the first row of the list carries the black button' );
	$assert( ! str_contains( $returned_page, 'pgds-seo' ), 'reporters get no SEO bar' );
	$pending_page = $request( $editor, 'admin.php?page=pgds-articles&status=pending' )['body'];
	if ( class_exists( '\The_SEO_Framework\Admin\SEOBar\Builder' ) ) {
		$bars = substr_count( $pending_page, 'class="pgds-seo" role="img"' );
		$rows = substr_count( $pending_page, '<article class="pgds-row"' );
		$assert( $bars === $rows && $rows > 0 && ! preg_match( '/tsf-seo-bar-item[^>]*tabindex/', $pending_page ), sprintf( 'with The SEO Framework every reviewer row carries one SEO bar, without a tab stop per cell (D8): %d bars, %d rows', $bars, $rows ) );
	} else {
		$assert( ! str_contains( $pending_page, 'pgds-seo' ), 'without The SEO Framework the rows carry no SEO bar (D8 degrades)' );
	}
	$assert( str_contains( $pending_page, 'Hẹn đăng' ) && str_contains( $pending_page, 'Gửi cho Trần Thu Hà' ), 'a pending row shows "Gửi cho" and "Hẹn đăng"' );
	$assert( str_contains( $pending_page, 'Gửi cho tôi' ) && str_contains( $pending_page, 'id="pgds-filter-author"' ), 'editors get the author filter and "Gửi cho tôi"' );
	$publish_page = $request( $admin, 'admin.php?page=pgds-articles&status=publish' )['body'];
	$assert( str_contains( $publish_page, 'pgds-prog is-ok' ) && str_contains( $publish_page, 'Hoàn tất' ), 'a published row shows the green finished progress' );
	$ready_page = $request( $admin, 'admin.php?page=pgds-articles&status=ready' )['body'];
	$assert( str_contains( $ready_page, 'Xuất bản…' ) && str_contains( $ready_page, 'Duyệt bởi Trần Thu Hà' ), 'QTV sees "Xuất bản…" and "Duyệt bởi" on approved articles' );
	// The topbar's language switch posts to admin-post.php on every screen; only the list body counts here.
	$list_pages = (string) preg_replace( '#<form class="pgds-locale".*?</form>#s', '', $pending_page . $ready_page . $publish_page );
	$assert( ! str_contains( $list_pages, 'admin-post.php' ) && ! preg_match( '/>(Trả bài…|Gỡ bài…|Duyệt)</u', $list_pages ), 'list rows carry one open link only; Duyệt, Trả bài and Gỡ bài live in the meta box (decision for #65)' );

	/* Pager: prev/next buttons around the page numbers. */
	$assert( array( 1, 0, 4, 5, 6, 0, 10 ) === pgds_pager_numbers( 5, 10 ) && array( 1, 2, 3, 4, 5 ) === pgds_pager_numbers( 3, 5 ) && array( 1 ) === pgds_pager_numbers( 1, 1 ), 'pager numbers: first, last, current ±1, "…" for gaps of two or more' );
	$pager = pgds_render_pager( 5, 10, admin_url( 'admin.php?page=pgds-articles&status=draft' ) );
	$assert( str_contains( $pager, 'class="pgds-pager__btn pgds-pager__prev" href="' ) && str_contains( $pager, 'paged=4' ) && str_contains( $pager, 'class="pgds-pager__btn pgds-pager__next" href="' ) && str_contains( $pager, 'paged=6' ) && str_contains( $pager, 'aria-current="page"' ) && 2 === substr_count( $pager, 'pgds-pager__gap' ), 'page 5 of 10: both buttons link, the current page is marked, two gaps' );
	$pager = pgds_render_pager( 1, 3, admin_url( 'admin.php?page=pgds-articles' ) );
	$assert( str_contains( $pager, '<span class="pgds-pager__btn pgds-pager__prev" aria-disabled="true">' ) && str_contains( $pager, 'pgds-pager__next" href="' ), 'page 1: "Trang trước" stays in place, disabled' );
	$reporter_list = $request( $reporter, 'admin.php?page=pgds-articles&status=draft' )['body'];
	$assert( ! str_contains( $reporter_list, 'id="pgds-filter-author"' ) && ! str_contains( $reporter_list, 'Gửi cho tôi' ) && str_contains( $reporter_list, 'Chỉ hiện bài của bạn.' ), 'reporters get neither the author filter nor "Gửi cho tôi"' );

	/* Tòa soạn: queues, notifications, schedule. */
	wp_set_current_user( $reporter );
	$items = pgds_newsroom_notifications( $reporter );
	$keys  = wp_list_pluck( $items, 'key' );
	$assert( in_array( 'returned-' . $ids['returned'], $keys, true ) && in_array( 'approved-' . $ids['ready'], $keys, true ) && in_array( 'unpublished-' . $ids['unpublished'], $keys, true ) && in_array( 'published-' . $ids['publish'], $keys, true ), 'PV notifications cover returned, approved, taken down and published articles (got ' . implode( ', ', $keys ) . ')' );
	$assert( (int) apply_filters( 'pgds_unread_notification_count', 0, $reporter ) > 0, 'PV has unread notifications before marking them read' );
	update_user_meta( $reporter, 'pgds_notifications_read_at', time() + 5 );
	$assert( 0 === (int) apply_filters( 'pgds_unread_notification_count', 0, $reporter ), 'marking read clears the unread count (times ' . implode( ', ', wp_list_pluck( $items, 'time' ) ) . ' vs ' . time() . ')' );
	delete_user_meta( $reporter, 'pgds_notifications_read_at' );
	wp_set_current_user( $editor );
	$editor_keys = wp_list_pluck( pgds_newsroom_notifications( $editor ), 'key' );
	$assert( in_array( 'submitted-' . $ids['pending'], $editor_keys, true ), 'BTV is notified of an article addressed to them' );
	wp_set_current_user( $admin );
	$admin_keys = wp_list_pluck( pgds_newsroom_notifications( $admin ), 'key' );
	$assert( in_array( 'ready-' . $ids['ready'], $admin_keys, true ), 'QTV is notified of approved articles waiting to be published' );
	$schedule = wp_list_pluck( pgds_newsroom_schedule( $admin ), 'post' );
	$schedule = wp_list_pluck( $schedule, 'ID' );
	$assert( in_array( $ids['future'], $schedule, true ) && in_array( $ids['ready'], $schedule, true ) && in_array( $ids['pending'], $schedule, true ), 'Lịch xuất bản lists scheduled articles and proposed times' );
	$pv_schedule = wp_list_pluck( wp_list_pluck( pgds_newsroom_schedule( $reporter ), 'post' ), 'post_author' );
	$assert( ! array_diff( array_map( 'intval', $pv_schedule ), array( $reporter ) ), 'PV schedule shows only their own articles' );
	wp_set_current_user( $original_user );

	foreach ( array(
		'pv'  => $reporter,
		'btv' => $editor,
		'qtv' => $admin,
	) as $role => $user_id ) {
		$page = $request( $user_id, 'admin.php?page=pgds-newsroom' );
		$assert(
			200 === $page['code'] && 3 === substr_count( $page['body'], 'class="pgds-queue' ) && str_contains( $page['body'], 'Thông báo' ) && str_contains( $page['body'], 'Lịch xuất bản' ),
			strtoupper( $role ) . ' Tòa soạn shows three queues, Thông báo and Lịch xuất bản'
		);
	}
	$pv_home = $request( $reporter, 'admin.php?page=pgds-newsroom' )['body'];
	$assert( str_contains( $pv_home, 'Cần sửa lại' ) && str_contains( $pv_home, 'Ảnh chưa ghi nguồn.' ) && ! str_contains( $pv_home, 'pgds-bell' ), 'PV Tòa soạn shows the returned article with its reason (the topbar has no bell since A11)' );
	$qtv_home = $request( $admin, 'admin.php?page=pgds-newsroom' )['body'];
	$assert( str_contains( $qtv_home, 'Chờ xuất bản' ) && str_contains( $qtv_home, 'Hẹn giờ' ) && str_contains( $qtv_home, 'Đã gỡ' ), 'QTV Tòa soạn shows Chờ xuất bản, Hẹn giờ and Đã gỡ' );

	/* "Đánh dấu đã đọc" is always offered, even with nothing unread (mockup). */
	update_user_meta( $reporter, 'pgds_notifications_read_at', time() + 60 );
	$read_home = $request( $reporter, 'admin.php?page=pgds-newsroom' )['body'];
	$assert( str_contains( $read_home, '0 chưa đọc' ) && str_contains( $read_home, 'Đánh dấu đã đọc' ) && str_contains( $read_home, 'name="action" value="pgds_notifications_read"' ), '"Đánh dấu đã đọc" stays in the Thông báo header when nothing is unread' );
	delete_user_meta( $reporter, 'pgds_notifications_read_at' );

	/* Stable notification times: saving an article again does not make a read notification unread. */
	$scheduled_at = (string) get_post_meta( $ids['future'], '_pgds_scheduled_at', true );
	$submitted_at = (string) get_post_meta( $ids['pending'], '_pgds_submitted_at', true );
	$assert( '' !== $scheduled_at, 'scheduling an article records _pgds_scheduled_at' );
	$assert( '' !== $submitted_at, 'submitting an article records _pgds_submitted_at' );
	$stable_keys = array( 'future-' . $ids['future'], 'submitted-' . $ids['pending'] );
	$keys_before = array_merge( wp_list_pluck( pgds_newsroom_notifications( $reporter ), 'key' ), wp_list_pluck( pgds_newsroom_notifications( $editor ), 'key' ) );
	$assert( ! array_diff( $stable_keys, $keys_before ), 'the scheduled and submitted notifications exist before the save (got ' . implode( ', ', $keys_before ) . ')' );
	// Mark everything read now, then save both articles two seconds later (post_modified moves past the mark).
	foreach ( array( $reporter, $editor ) as $user_id ) {
		update_user_meta( $user_id, 'pgds_notifications_read_at', time() );
	}
	$assert( 0 === (int) apply_filters( 'pgds_unread_notification_count', 0, $reporter ) && 0 === (int) apply_filters( 'pgds_unread_notification_count', 0, $editor ), 'marking read clears the reporter\'s and the editor\'s unread counts' );
	sleep( 2 );
	wp_update_post(
		array(
			'ID'            => $ids['future'],
			'post_excerpt'  => 'Sửa lại sau khi đã đọc.',
			'post_date'     => get_post_field( 'post_date', $ids['future'] ),
			'post_date_gmt' => get_post_field( 'post_date_gmt', $ids['future'] ),
		)
	);
	wp_update_post(
		array(
			'ID'           => $ids['pending'],
			'post_excerpt' => 'Sửa lại sau khi đã đọc.',
		)
	);
	$assert( 'future' === get_post_status( $ids['future'] ) && 'pending' === get_post_status( $ids['pending'] ), 'the saves keep the scheduled and pending statuses' );
	pgds_bump_notifications_version(); // Rebuild the feeds so the check reads the stored times, not a cached feed.
	$assert( pgds_admin_local_timestamp( get_post_field( 'post_modified', $ids['future'] ) ) > pgds_notifications_read_at( $reporter ), 'the save moves post_modified past the read mark' );
	$assert( get_post_meta( $ids['future'], '_pgds_scheduled_at', true ) === $scheduled_at && get_post_meta( $ids['pending'], '_pgds_submitted_at', true ) === $submitted_at, 'saving without a status change keeps the recorded event times' );
	$assert( 0 === (int) apply_filters( 'pgds_unread_notification_count', 0, $reporter ), 'after the save the reporter\'s unread count stays 0' );
	$assert( 0 === (int) apply_filters( 'pgds_unread_notification_count', 0, $editor ), 'after the save the editor\'s unread count stays 0' );
	foreach ( array( $reporter, $editor ) as $user_id ) {
		delete_user_meta( $user_id, 'pgds_notifications_read_at' );
	}

	/* An article scheduled before the stamps existed (no _pgds_scheduled_at, post_modified = its future
	   date) gets one fixed time instead of one that follows the clock. */
	$legacy = $make(
		'PGDS list legacy future',
		'future',
		$reporter,
		array(
			'post_date'     => wp_date( 'Y-m-d H:i:s', time() + 4 * DAY_IN_SECONDS ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + 4 * DAY_IN_SECONDS ),
		)
	);
	delete_post_meta( $legacy, '_pgds_scheduled_at' );
	$legacy_time = static function () use ( $reporter, $legacy ) {
		foreach ( pgds_newsroom_notifications( $reporter ) as $item ) {
			if ( 'future-' . $legacy === $item['key'] ) {
				return (int) $item['time'];
			}
		}
		return -1;
	};
	$first_seen = $legacy_time();
	sleep( 2 );
	pgds_bump_notifications_version(); // Force a rebuild: the time must come from the written-back stamp.
	$assert( $first_seen > 0 && $first_seen <= time() && $first_seen === $legacy_time(), sprintf( 'a legacy scheduled article keeps one notification time (%d, then %d)', $first_seen, $legacy_time() ) );

	/* BTV "Chờ duyệt, cả ban": up to 5 rows, matching its count, never the editor's own queue. */
	$colleague = $create_user( 'editor', 'Ngô Đăng Khoa' );
	$desk      = array();
	for ( $i = 1; $i <= 6; $i++ ) {
		$desk[] = $make( 'PGDS desk pending ' . $i, 'pending', $other );
	}
	update_post_meta( $desk[0], '_pgds_assignee', $colleague );
	$mine_extra = array();
	for ( $i = 1; $i <= 5; $i++ ) {
		$mine_extra[] = $make( 'PGDS mine pending ' . $i, 'pending', $other );
		update_post_meta( end( $mine_extra ), '_pgds_assignee', $editor );
	}
	wp_set_current_user( $editor );
	$btv_home = $request( $editor, 'admin.php?page=pgds-newsroom' )['body'];
	$sections = preg_match_all( '/<section class="pgds-queue[^"]*"><h2>([^<]+)<span>(\d+)<\/span><\/h2>(.*?)<\/section>/s', $btv_home, $qm, PREG_SET_ORDER ) ? $qm : array();
	$desk_card = null;
	foreach ( $sections as $section ) {
		if ( 'Chờ duyệt, cả ban' === trim( $section[1] ) ) {
			$desk_card = $section;
		}
	}
	$desk_rows  = $desk_card ? substr_count( $desk_card[3], '<li>' ) : -1;
	$desk_count = $desk_card ? (int) $desk_card[2] : -1;
	$all_pending   = ( new WP_Query(
		array(
			'post_type'      => 'post',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		) + pgds_article_status_query_args( 'pending' )
	) )->posts;
	$expected_desk = count(
		array_filter(
			$all_pending,
			static fn( $id ) => (int) get_post_meta( $id, '_pgds_assignee', true ) !== $editor
		)
	);
	$assert( $desk_card && $desk_count === $expected_desk && $desk_rows === min( 5, $desk_count ), sprintf( '"Chờ duyệt, cả ban" shows min(5, count) rows: count %d (expected %d), rows %d', $desk_count, $expected_desk, $desk_rows ) );
	$assert( $desk_card && ! preg_match( '/PGDS mine pending|PGDS list pending</', $desk_card[3] ), '"Chờ duyệt, cả ban" leaves out articles addressed to the editor' );
	$assert( in_array( $editor, wp_list_pluck( pgds_assignable_reviewers(), 'ID' ), true ) && ! in_array( $admin, wp_list_pluck( pgds_assignable_reviewers(), 'ID' ), true ) && ! array_filter( pgds_assignable_reviewers(), static fn( $u ) => 0 === pgds_sanitize_assignee( $u->ID ) ), 'pgds_assignable_reviewers() lists exactly the users pgds_sanitize_assignee() keeps' );
	wp_set_current_user( $original_user );

	/* Notification cache: only feed events invalidate it (review of PR #78). */
	$feed_time = static function ( $user_id, $key ) {
		foreach ( pgds_newsroom_notifications( $user_id ) as $item ) {
			if ( $key === $item['key'] ) {
				return (int) $item['time'];
			}
		}
		return -1;
	};
	$feed_keys = static function ( $user_id ) {
		return wp_list_pluck( pgds_newsroom_notifications( $user_id ), 'key' );
	};
	wp_set_current_user( $reporter );
	pgds_newsroom_notifications( $reporter );
	apply_filters( 'pgds_unread_notification_count', 0, $reporter );
	$version = pgds_notifications_version();
	update_post_meta( $ids['draft'], '_edit_lock', time() . ':' . $editor ); // What the editor heartbeat writes.
	$assert( $version === pgds_notifications_version() && is_array( pgds_notifications_cache_get( 'feed', $reporter, $version ) ), 'a heartbeat _edit_lock write keeps the cached feed' );
	global $wpdb;
	$queries_before = $wpdb->num_queries;
	apply_filters( 'pgds_unread_notification_count', 0, $reporter );
	$assert( $wpdb->num_queries === $queries_before, sprintf( 'the bell reads the cached unread count without a query (%d queries)', $wpdb->num_queries - $queries_before ) );
	wp_update_post(
		array(
			'ID'          => $ids['draft'],
			'post_status' => 'pending',
		)
	);
	$assert( $version !== pgds_notifications_version() && null === pgds_notifications_cache_get( 'feed', $reporter, pgds_notifications_version() ), 'a status transition invalidates the cached feed' );
	wp_update_post(
		array(
			'ID'          => $ids['draft'],
			'post_status' => 'draft',
		)
	);
	$version = pgds_notifications_version();
	pgds_workflow_add_note( $ids['publish'], 'Ghi chú kiểm thử bộ nhớ đệm.' );
	$assert( $version !== pgds_notifications_version(), 'a new Note invalidates the cached feeds' );

	/* Stable event stamps. */
	$assert( '' !== (string) get_post_meta( $ids['returned'], '_pgds_returned_at', true ) && '' !== (string) get_post_meta( $ids['unpublished'], '_pgds_unpublished_at', true ), 'Trả bài and Gỡ bài stamp _pgds_returned_at and _pgds_unpublished_at' );
	$assert( $feed_time( $reporter, 'returned-' . $ids['returned'] ) === pgds_admin_gmt_timestamp( (string) get_post_meta( $ids['returned'], '_pgds_returned_at', true ) ) && $feed_time( $reporter, 'unpublished-' . $ids['unpublished'] ) === pgds_admin_gmt_timestamp( (string) get_post_meta( $ids['unpublished'], '_pgds_unpublished_at', true ) ), 'returned and taken-down notifications use the handler stamps' );
	$assert( '' !== (string) get_post_meta( $ids['publish'], '_pgds_published_at', true ), 'publishing stamps _pgds_published_at' );
	$backdated = $make( 'PGDS list backdated publish', 'draft', $reporter );
	wp_set_current_user( $admin ); // QTV publishes the reporter's article.
	wp_update_post(
		array(
			'ID'            => $backdated,
			'post_status'   => 'publish',
			'post_date'     => wp_date( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ),
		)
	);
	wp_set_current_user( $reporter );
	$assert( 'publish' === get_post_status( $backdated ) && abs( $feed_time( $reporter, 'published-' . $backdated ) - time() ) <= 5, sprintf( 'a backdated publish takes the time of the publish, not its post date (%d vs %d)', $feed_time( $reporter, 'published-' . $backdated ), time() ) );
	$hour_ago = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
	update_post_meta( $ids['future'], '_pgds_scheduled_at', $hour_ago );
	wp_update_post(
		array(
			'ID'            => $ids['future'],
			'post_date'     => wp_date( 'Y-m-d H:i:s', time() + 5 * DAY_IN_SECONDS ),
			'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + 5 * DAY_IN_SECONDS ),
		)
	);
	$assert( 'future' === get_post_status( $ids['future'] ) && strcmp( (string) get_post_meta( $ids['future'], '_pgds_scheduled_at', true ), $hour_ago ) > 0, 'a future → future reschedule restamps _pgds_scheduled_at' );
	update_post_meta( $ids['pending'], '_pgds_submitted_at', $hour_ago );
	$version = pgds_notifications_version();
	update_post_meta( $ids['pending'], '_pgds_assignee', $colleague );
	$assert( strcmp( (string) get_post_meta( $ids['pending'], '_pgds_submitted_at', true ), $hour_ago ) > 0 && $version !== pgds_notifications_version(), 'changing "Gửi cho" on a pending article restamps _pgds_submitted_at and invalidates the feeds' );

	/* A departed assignee falls back to the whole desk. */
	( new WP_User( $colleague ) )->set_role( 'pgds_reporter' );
	pgds_bump_notifications_version(); // Role changes are not feed events; the short cache lifetime covers them.
	wp_set_current_user( $editor );
	$assert( in_array( 'submitted-' . $ids['pending'], $feed_keys( $editor ), true ), 'an article addressed to a departed editor notifies the whole desk' );
	$pending_html = $request( $editor, 'admin.php?page=pgds-articles&status=pending' )['body'];
	$row_html     = preg_match( '/<article class="pgds-row" data-post="' . $ids['pending'] . '".*?<\/article>/s', $pending_html, $rm ) ? $rm[0] : '';
	$assert( str_contains( $row_html, 'Gửi cho Ban biên tập' ), 'the row of an article addressed to a departed editor says "Gửi cho Ban biên tập"' );

	/* No notifications about the viewer's own actions. */
	$own_pending = $make( 'PGDS list editor own pending', 'pending', $editor );
	$assert( ! in_array( 'submitted-' . $own_pending, $feed_keys( $editor ), true ), 'an editor is not notified of their own submission' );
	wp_set_current_user( $admin );
	$admin_own = $make( 'PGDS list admin own publish', 'publish', $admin );
	$assert( $admin === (int) get_post_meta( $admin_own, '_pgds_published_by', true ) && ! in_array( 'published-' . $admin_own, $feed_keys( $admin ), true ), 'an author is not notified of publishing their own article' );

	/* `_pgds_assignee` stays out of public REST reads. */
	wp_set_current_user( 0 );
	$rest_request = new WP_REST_Request( 'GET', '/wp/v2/posts' );
	$rest_request->set_param( 'include', array( $ids['publish'] ) );
	$public = rest_get_server()->response_to_data( rest_do_request( $rest_request ), false );
	$assert( isset( $public[0]['id'] ) && $ids['publish'] === (int) $public[0]['id'] && ! array_key_exists( '_pgds_assignee', (array) ( $public[0]['meta'] ?? array() ) ), 'anonymous GET /wp/v2/posts does not include _pgds_assignee' );
	wp_set_current_user( $editor );
	$edit_request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $ids['publish'] );
	$edit_request->set_param( 'context', 'edit' );
	$edit = rest_get_server()->response_to_data( rest_do_request( $edit_request ), false );
	$assert( array_key_exists( '_pgds_assignee', (array) ( $edit['meta'] ?? array() ) ), 'an editor still reads _pgds_assignee with context=edit' );

	/* Lịch xuất bản: the nearest proposals still ahead, never past ones. */
	$past_proposal = $make( 'PGDS list past proposal', 'pending', $other );
	update_post_meta( $past_proposal, '_pgds_proposed_date', wp_date( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) );
	$proposals = array();
	for ( $i = 1; $i <= 21; $i++ ) {
		// The nearest proposal belongs to the oldest article: a query by post date would drop it.
		$proposals[ $i ] = $make( 'PGDS list proposal ' . $i, 'pending', $other, array( 'post_date' => wp_date( 'Y-m-d H:i:s', time() - ( 30 - $i ) * MINUTE_IN_SECONDS ) ) );
		update_post_meta( $proposals[ $i ], '_pgds_proposed_date', wp_date( 'Y-m-d H:i:s', time() + $i * HOUR_IN_SECONDS ) );
	}
	$schedule_items = pgds_newsroom_schedule( $admin );
	$schedule_ids   = wp_list_pluck( wp_list_pluck( $schedule_items, 'post' ), 'ID' );
	$schedule_times = wp_list_pluck( $schedule_items, 'time' );
	$assert( in_array( $proposals[1], $schedule_ids, true ) && ! in_array( $past_proposal, $schedule_ids, true ) && min( $schedule_times ) >= time() - 60, 'Lịch xuất bản keeps the nearest upcoming proposals and drops past ones' );
	wp_set_current_user( $original_user );

	/* Surface-menu leftovers are gone. */
	$assert( ! function_exists( 'pgds_pending_menu_bubbles' ) && ! function_exists( 'pgds_editorial_pending_counts' ) && ! function_exists( 'pgds_editorial_parent_file' ), 'the surface-menu badge, count and parent-file helpers are removed' );

	/* Pagination: 20 rows per page; the count is the total across pages. */
	$pager = $create_user( 'pgds_reporter', 'Đỗ Khánh Linh' );
	$paged = array();
	for ( $i = 1; $i <= 23; $i++ ) {
		$paged[] = $make( 'PGDS paged draft ' . $i, 'draft', $pager );
	}
	wp_set_current_user( $pager );
	$pager_count = pgds_article_status_counts( $pager )['draft'];
	$pager_query = new WP_Query( pgds_article_list_query_args( 'draft', $defaults, 'pv', $pager ) );
	list( $page_one, $declared_one ) = $read_list( $request( $pager, 'admin.php?page=pgds-articles&status=draft' )['body'] );
	list( $page_two, $declared_two ) = $read_list( $request( $pager, 'admin.php?page=pgds-articles&status=draft&paged=2' )['body'] );
	$union = array_unique( array_merge( $page_one, $page_two ) );
	$assert( 23 === $pager_count && 23 === (int) $pager_query->found_posts && 20 === count( $pager_query->posts ), sprintf( 'found_posts equals the count (%d / %d) and page 1 holds min(20, count) rows (%d)', $pager_query->found_posts, $pager_count, count( $pager_query->posts ) ) );
	$assert( 20 === count( $page_one ) && 3 === count( $page_two ) && 23 === $declared_one && 23 === $declared_two && 23 === count( $union ) && ! array_diff( $paged, $union ), sprintf( 'the two pages hold 20 + 3 distinct rows that add up to the count (%d + %d, declared %d / %d, %d distinct)', count( $page_one ), count( $page_two ), $declared_one, $declared_two, count( $union ) ) );
	wp_set_current_user( $original_user );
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
	WP_CLI::error( sprintf( 'Article list regressions: %d failure(s).', $failures ) );
}
WP_CLI::success( 'Article list regressions passed.' );
