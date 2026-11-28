<?php
/**
 * "Bài viết" and "Tòa soạn" regressions (EPIC #61, Phase 3). Run through WP-CLI from the wpcli
 * service (PGDS_PREVIEW_ORIGIN_URL): wp eval-file tools/tests/admin-articles-regression.php
 *
 * Builds one article per display status, then checks that every list count equals its rows (query
 * and rendered page), that a reporter sees only their own articles, the filters, the row parts,
 * the newsroom queues, notifications (unread and marked read) and the publishing schedule. All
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
	$assert( str_contains( $pending_page, 'Hẹn đăng' ) && str_contains( $pending_page, 'Gửi cho Trần Thu Hà' ), 'a pending row shows "Gửi cho" and "Hẹn đăng"' );
	$assert( str_contains( $pending_page, 'Gửi cho tôi' ) && str_contains( $pending_page, 'id="pgds-filter-author"' ), 'editors get the author filter and "Gửi cho tôi"' );
	$publish_page = $request( $admin, 'admin.php?page=pgds-articles&status=publish' )['body'];
	$assert( str_contains( $publish_page, 'pgds-prog is-ok' ) && str_contains( $publish_page, 'Hoàn tất' ), 'a published row shows the green finished progress' );
	$ready_page = $request( $admin, 'admin.php?page=pgds-articles&status=ready' )['body'];
	$assert( str_contains( $ready_page, 'Xuất bản…' ) && str_contains( $ready_page, 'Duyệt bởi Trần Thu Hà' ), 'QTV sees "Xuất bản…" and "Duyệt bởi" on approved articles' );
	$assert( ! str_contains( $pending_page . $ready_page . $publish_page, 'admin-post.php' ) && ! preg_match( '/>(Trả bài…|Gỡ bài…|Duyệt)</u', $pending_page . $ready_page . $publish_page ), 'list rows carry one open link only; Duyệt, Trả bài and Gỡ bài live in the meta box (decision for #65)' );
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
	$assert( str_contains( $pv_home, 'Cần sửa lại' ) && str_contains( $pv_home, 'Ảnh chưa ghi nguồn.' ) && str_contains( $pv_home, 'pgds-dot' ), 'PV Tòa soạn shows the returned article with its reason and the bell dot' );
	$qtv_home = $request( $admin, 'admin.php?page=pgds-newsroom' )['body'];
	$assert( str_contains( $qtv_home, 'Chờ xuất bản' ) && str_contains( $qtv_home, 'Hẹn giờ' ) && str_contains( $qtv_home, 'Đã gỡ' ), 'QTV Tòa soạn shows Chờ xuất bản, Hẹn giờ and Đã gỡ' );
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
