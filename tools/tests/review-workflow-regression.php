<?php
/**
 * Two-step review regressions (admin redesign plan, section 4). Run through WP-CLI:
 * wp eval-file tools/tests/review-workflow-regression.php
 *
 * One block per row of the state table, each with its refused cases, plus the REST guard on
 * the workflow meta, editors updating live articles (risk 2) and direct publishing of
 * teachings (D12). All fixtures are removed on exit.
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
$original_post = $_POST;
$users         = array();
$posts         = array();

$create_user = static function ( $role ) use ( &$users ) {
	$id = wp_insert_user(
		array(
			'user_login' => 'pgds-review-' . wp_generate_password( 12, false ),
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

$term_id    = (int) pgds_category_term( 'tin-phat-su' )->term_id;
$video_term = (int) pgds_category_term( 'video' )->term_id;

$create_article = static function ( $author, $status = 'draft', array $extra = array() ) use ( &$posts, $term_id ) {
	$id = wp_insert_post(
		array_merge(
			array(
				'post_title'    => 'PGDS review ' . wp_generate_password( 6, false ),
				'post_status'   => $status,
				'post_author'   => $author,
				'post_content'  => '<!-- wp:paragraph --><p>Nội dung bài kiểm thử.</p><!-- /wp:paragraph -->',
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

$rest = static function ( $method, $route, array $body = array(), array $query = array() ) {
	$request = new WP_REST_Request( $method, $route );
	if ( $body ) {
		$request->set_body_params( $body );
	}
	if ( $query ) {
		$request->set_query_params( $query );
	}
	return rest_do_request( $request );
};

$meta = static function ( $post_id, $key ) {
	return get_post_meta( $post_id, $key, true );
};

$notes = static function ( $post_id ) {
	return get_comments(
		array(
			'post_id' => $post_id,
			'type'    => 'note',
			'status'  => 'all',
		)
	);
};

try {
	$reporter = $create_user( 'pgds_reporter' );
	$editor   = $create_user( 'editor' );
	$admins   = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) );
	if ( ! $admins ) {
		throw new RuntimeException( 'The suite requires an administrator account.' );
	}
	$admin = (int) $admins[0];

	/* Roles. */
	$assert( ! user_can( $reporter, 'pgds_review_posts' ) && user_can( $editor, 'pgds_review_posts' ) && user_can( $admin, 'pgds_review_posts' ), 'only editors and administrators review' );
	$assert( ! user_can( $editor, 'publish_posts' ) && user_can( $editor, 'edit_published_posts' ), 'editors update live articles without publishing them (D4)' );
	$assert( user_can( $admin, 'publish_posts' ), 'administrators publish and schedule' );

	/* Đang viết: draft by default, no workflow flags. */
	wp_set_current_user( $reporter );
	$draft = $rest( 'POST', '/wp/v2/posts', array( 'title' => 'PGDS review draft', 'status' => 'draft' ) );
	$draft_id = (int) ( $draft->get_data()['id'] ?? 0 );
	if ( $draft_id ) {
		$posts[] = $draft_id;
	}
	$assert( 201 === $draft->get_status() && 'draft' === get_post_status( $draft_id ), 'Đang viết: a reporter creates a draft' );
	$assert( '' === $meta( $draft_id, '_pgds_approved_by' ) && '' === $meta( $draft_id, '_pgds_return_note' ), 'Đang viết: a new draft has no workflow flags' );

	/* Chờ duyệt: the native submission. */
	$article = $create_article( $reporter );
	$response = $rest( 'POST', '/wp/v2/posts/' . $article, array( 'status' => 'pending' ) );
	$assert( 200 === $response->get_status() && 'pending' === get_post_status( $article ), 'Chờ duyệt: a reporter submits a complete article' );
	$response = $rest( 'POST', '/wp/v2/posts/' . $article, array( 'status' => 'publish' ) );
	$assert( 403 === $response->get_status() && 'pending' === get_post_status( $article ), 'Chờ duyệt: a reporter cannot publish' );

	/* Chờ xuất bản: only reviewers approve, and only complete pending articles. */
	$result = pgds_workflow_approve( $article );
	$assert( is_wp_error( $result ) && 'pgds_workflow_forbidden' === $result->get_error_code(), 'Chờ xuất bản: a reporter cannot approve' );
	$response = $rest( 'POST', '/wp/v2/posts/' . $article, array( 'meta' => array( '_pgds_approved_by' => $reporter ) ) );
	$assert( 403 === $response->get_status() && '' === $meta( $article, '_pgds_approved_by' ), 'Chờ xuất bản: a reporter cannot set _pgds_approved_by through REST' );
	$response = $rest( 'POST', '/wp/v2/posts/' . $article, array( 'meta' => array( '_pgds_proposed_date' => '2030-01-01 08:00:00' ) ) );
	$assert( 403 === $response->get_status() && '' === $meta( $article, '_pgds_proposed_date' ), 'Chờ xuất bản: a reporter cannot propose a publication time through REST' );
	$response = $rest(
		'POST',
		'/wp/v2/posts/' . $article,
		array(
			'title' => 'PGDS review resaved',
			'meta'  => array(
				'_pgds_sapo'        => 'Sa-pô kiểm thử.',
				'_pgds_approved_by' => 0,
				'_pgds_return_note' => '',
			),
		)
	);
	$assert( 200 === $response->get_status() && 'pending' === get_post_status( $article ), 'a reporter save that repeats empty workflow meta still succeeds' );

	wp_set_current_user( $editor );
	$draft_result = pgds_workflow_approve( $draft_id );
	$assert( is_wp_error( $draft_result ) && 'pgds_workflow_invalid_state' === $draft_result->get_error_code(), 'Chờ xuất bản: a draft cannot be approved' );
	$past = pgds_workflow_approve( $article, wp_date( 'Y-m-d\TH:i', time() - HOUR_IN_SECONDS ) );
	$assert( is_wp_error( $past ) && 'pgds_workflow_past_date' === $past->get_error_code() && '' === $meta( $article, '_pgds_approved_by' ), 'Giờ đăng đề xuất: a past time is refused and nothing is approved' );
	$bad = pgds_workflow_approve( $article, 'ngày mai' );
	$assert( is_wp_error( $bad ) && 'pgds_workflow_invalid_date' === $bad->get_error_code(), 'Giờ đăng đề xuất: an unreadable time is refused' );

	$post_date_before = get_post( $article )->post_date_gmt;
	$proposed_local   = wp_date( 'Y-m-d\TH:i', time() + 2 * DAY_IN_SECONDS );
	$result           = pgds_workflow_approve( $article, $proposed_local );
	$assert( true === $result && (int) $meta( $article, '_pgds_approved_by' ) === $editor && '' !== $meta( $article, '_pgds_approved_at' ), 'Chờ xuất bản: an editor approves a pending article' );
	$assert( 'pending' === get_post_status( $article ), 'Chờ xuất bản: approval keeps the native pending status' );
	$assert( str_replace( 'T', ' ', $proposed_local ) . ':00' === $meta( $article, '_pgds_proposed_date' ), 'Giờ đăng đề xuất: the proposed time is stored in site time' );
	$assert( $post_date_before === get_post( $article )->post_date_gmt, 'Giờ đăng đề xuất: approval does not write post_date (risk 5)' );

	$video = $create_article(
		$reporter,
		'pending',
		array(
			'post_category' => array( $video_term ),
			'meta_input'    => array(
				'_pgds_primary_cat' => $video_term,
				'_pgds_sapo'        => 'Sa-pô video.',
			),
		)
	);
	$result = pgds_workflow_approve( $video );
	$assert( is_wp_error( $result ) && 'pgds_video_requires_youtube' === $result->get_error_code(), 'Chờ xuất bản: a Video without YouTube cannot be approved' );

	/* An editor keeps the approval when editing; the author's edit clears it. */
	wp_update_post( array( 'ID' => $article, 'post_title' => 'PGDS review edited by editor' ) );
	$assert( (int) $meta( $article, '_pgds_approved_by' ) === $editor, 'an editor edit keeps the approval' );
	wp_set_current_user( $reporter );
	wp_update_post( array( 'ID' => $article, 'post_content' => '<!-- wp:paragraph --><p>Tác giả sửa lại.</p><!-- /wp:paragraph -->' ) );
	$assert( '' === $meta( $article, '_pgds_approved_by' ) && '' === $meta( $article, '_pgds_proposed_date' ) && 'pending' === get_post_status( $article ), 'an author edit of an approved article clears the approval and the proposal' );

	/* Bị trả lại: reason required, reporter refused, reason also lands in a Note. */
	$result = pgds_workflow_return( $article, 'Không có lý do.' );
	$assert( is_wp_error( $result ) && 'pgds_workflow_forbidden' === $result->get_error_code(), 'Bị trả lại: a reporter cannot return an article' );
	wp_set_current_user( $editor );
	$result = pgds_workflow_return( $article, "   \n " );
	$assert( is_wp_error( $result ) && 'pgds_workflow_reason_required' === $result->get_error_code() && 'pending' === get_post_status( $article ), 'Bị trả lại: a return without a reason is refused' );
	pgds_workflow_approve( $article );
	$result = pgds_workflow_return( $article, 'Sa-pô quá dài, cần rút gọn.' );
	$assert( true === $result && 'draft' === get_post_status( $article ), 'Bị trả lại: an editor returns the article to draft' );
	$assert( 'Sa-pô quá dài, cần rút gọn.' === $meta( $article, '_pgds_return_note' ) && (int) $meta( $article, '_pgds_returned_by' ) === $editor, 'Bị trả lại: the reason and the reviewer are stored' );
	$assert( '' === $meta( $article, '_pgds_approved_by' ), 'Bị trả lại: returning clears the approval' );
	$article_notes = $notes( $article );
	$assert( 1 === count( $article_notes ) && str_contains( $article_notes[0]->comment_content, 'Sa-pô quá dài' ) && 0 === (int) $article_notes[0]->comment_parent, 'Bị trả lại: the reason is added as a post-level Note' );
	$first_block = parse_blocks( get_post( $article )->post_content )[0] ?? array();
	$assert( $article_notes && in_array( (int) $article_notes[0]->comment_ID, array_map( 'intval', (array) ( $first_block['attrs']['metadata']['noteId'] ?? array() ) ), true ), 'Bị trả lại: the reason Note is anchored to the first block, so Gutenberg shows it as a normal thread' );
	$result = pgds_workflow_return( $article, 'Lần nữa.' );
	$assert( is_wp_error( $result ) && 'pgds_workflow_invalid_state' === $result->get_error_code(), 'Bị trả lại: a draft cannot be returned again' );

	/* Resubmission clears the return. */
	wp_set_current_user( $reporter );
	wp_update_post( array( 'ID' => $article, 'post_status' => 'pending' ) );
	$assert( 'pending' === get_post_status( $article ) && '' === $meta( $article, '_pgds_return_note' ) && '' === $meta( $article, '_pgds_returned_by' ), 'Chờ duyệt: resubmitting clears the return reason' );

	/* Hẹn giờ: only the administrator schedules; scheduling consumes the proposal. */
	wp_set_current_user( $editor );
	pgds_workflow_approve( $article, wp_date( 'Y-m-d\TH:i', time() + DAY_IN_SECONDS ) );
	$future_gmt = gmdate( 'Y-m-d\TH:i:s', time() + DAY_IN_SECONDS );
	$response   = $rest( 'POST', '/wp/v2/posts/' . $article, array( 'status' => 'future', 'date_gmt' => $future_gmt ) );
	$assert( 403 === $response->get_status() && 'pending' === get_post_status( $article ), 'Hẹn giờ: an editor cannot schedule an article' );
	wp_set_current_user( $admin );
	$response = $rest( 'POST', '/wp/v2/posts/' . $article, array( 'status' => 'future', 'date_gmt' => $future_gmt ) );
	$assert( 200 === $response->get_status() && 'future' === get_post_status( $article ), 'Hẹn giờ: the administrator schedules the approved article' );
	$assert( '' === $meta( $article, '_pgds_proposed_date' ) && (int) $meta( $article, '_pgds_approved_by' ) === $editor, 'Hẹn giờ: scheduling clears the proposal and keeps the approval record' );

	/* Đã xuất bản. */
	$live = $create_article( $reporter, 'pending' );
	wp_set_current_user( $editor );
	$response = $rest( 'POST', '/wp/v2/posts/' . $live, array( 'status' => 'publish' ) );
	$assert( 403 === $response->get_status() && 'pending' === get_post_status( $live ), 'Đã xuất bản: an editor cannot publish' );
	wp_set_current_user( $admin );
	$response = $rest( 'POST', '/wp/v2/posts/' . $live, array( 'status' => 'publish' ) );
	$assert( 200 === $response->get_status() && 'publish' === get_post_status( $live ), 'Đã xuất bản: the administrator publishes' );

	/* Risk 2: an editor updates a live article without pulling it back into review. */
	wp_set_current_user( $editor );
	$response = $rest( 'GET', '/wp/v2/posts/' . $live, array(), array( 'context' => 'edit' ) );
	$links    = $response->get_links();
	$assert( 200 === $response->get_status() && ! empty( $links['https://api.w.org/action-publish'] ), 'risk 2: a live article offers editors the publish action, so Gutenberg labels the button Save' );
	$pending_check = $rest( 'GET', '/wp/v2/posts/' . $video, array(), array( 'context' => 'edit' ) );
	$assert( empty( $pending_check->get_links()['https://api.w.org/action-publish'] ), 'risk 2: a pending article still offers editors only Submit for Review' );
	$response = $rest( 'POST', '/wp/v2/posts/' . $live, array( 'status' => 'publish', 'title' => 'PGDS live article updated' ) );
	$assert( 200 === $response->get_status() && 'publish' === get_post_status( $live ) && 'PGDS live article updated' === get_post( $live )->post_title, 'risk 2: an editor saves a live article and it stays published' );
	$response = $rest( 'POST', '/wp/v2/posts/' . $live, array( 'status' => 'pending' ) );
	$assert( 403 === $response->get_status() && 'publish' === get_post_status( $live ), 'risk 2: an editor cannot send a live article back to pending' );
	wp_set_current_user( $admin );
	$response = $rest( 'GET', '/wp/v2/posts/' . $video, array(), array( 'context' => 'edit' ) );
	$assert( ! empty( $response->get_links()['https://api.w.org/action-publish'] ), 'the administrator keeps the native publish action' );

	/* Gỡ xuống: reason required, reporter refused, purge path, Note. */
	wp_set_current_user( $reporter );
	$result = pgds_workflow_unpublish( $live, 'Sai thông tin.' );
	$assert( is_wp_error( $result ) && 'pgds_workflow_forbidden' === $result->get_error_code() && 'publish' === get_post_status( $live ), 'Gỡ xuống: a reporter cannot take an article down' );
	wp_set_current_user( $editor );
	$result = pgds_workflow_unpublish( $live, '' );
	$assert( is_wp_error( $result ) && 'pgds_workflow_reason_required' === $result->get_error_code() && 'publish' === get_post_status( $live ), 'Gỡ xuống: taking down without a reason is refused' );
	$result = pgds_workflow_unpublish( $video, 'Chưa xuất bản.' );
	$assert( is_wp_error( $result ) && 'pgds_workflow_invalid_state' === $result->get_error_code(), 'Gỡ xuống: a pending article cannot be taken down' );
	$transitions = array();
	$watch       = static function ( $new_status, $old_status, $post ) use ( &$transitions, $live ) {
		if ( (int) $post->ID === (int) $live ) {
			$transitions[] = $old_status . '>' . $new_status;
		}
	};
	add_action( 'transition_post_status', $watch, 10, 3 );
	$result = pgds_workflow_unpublish( $live, 'Ảnh chưa có bản quyền.' );
	remove_action( 'transition_post_status', $watch, 10 );
	$assert( true === $result && 'draft' === get_post_status( $live ), 'Gỡ xuống: an editor takes a live article down to draft' );
	$assert( in_array( 'publish>draft', $transitions, true ), 'Gỡ xuống: the take-down fires publish → draft, which purges the page cache' );
	$assert( 'Ảnh chưa có bản quyền.' === $meta( $live, '_pgds_unpublished_note' ) && (int) $meta( $live, '_pgds_unpublished_by' ) === $editor, 'Gỡ xuống: the reason and the reviewer are stored' );
	$assert( (bool) array_filter( $notes( $live ), static fn( $note ) => str_contains( $note->comment_content, 'Ảnh chưa có bản quyền' ) ), 'Gỡ xuống: the reason is added as a post-level Note' );
	wp_set_current_user( $admin );
	wp_update_post( array( 'ID' => $live, 'post_status' => 'publish' ) );
	$assert( 'publish' === get_post_status( $live ) && '' === $meta( $live, '_pgds_unpublished_note' ), 'republishing clears the take-down reason' );

	/* Thùng rác. */
	wp_trash_post( $live );
	$assert( 'trash' === get_post_status( $live ), 'Thùng rác: native trash still works' );

	/* admin-post.php handlers: nonce and capability. */
	$redirects = array();
	$catch     = static function ( $location ) use ( &$redirects ) {
		$redirects[] = $location;
		throw new RuntimeException( 'redirect' );
	};
	$die = static function () {
		return static function ( $message, $title = '', $args = array() ) {
			throw new RuntimeException( 'die:' . (int) ( $args['response'] ?? 0 ) );
		};
	};
	add_filter( 'wp_redirect', $catch, 0 );
	add_filter( 'wp_die_handler', $die );
	$call = static function ( $action, array $post ) {
		$_POST = $post;
		try {
			pgds_handle_workflow_request( $action );
			return '';
		} catch ( RuntimeException $exception ) {
			return $exception->getMessage();
		}
	};
	$queued = $create_article( $reporter, 'pending' );
	wp_set_current_user( $editor );
	$outcome = $call( 'approve', array( 'post_id' => $queued, '_wpnonce' => 'invalid' ) );
	$assert( 'die:403' === $outcome && '' === $meta( $queued, '_pgds_approved_by' ), 'admin-post: an invalid nonce is refused with 403' );
	wp_set_current_user( $reporter );
	$outcome = $call( 'approve', array( 'post_id' => $queued, '_wpnonce' => wp_create_nonce( pgds_workflow_nonce_action( 'approve', $queued ) ) ) );
	$assert( 'die:403' === $outcome && '' === $meta( $queued, '_pgds_approved_by' ), 'admin-post: a reporter with a valid nonce is refused with 403' );
	wp_set_current_user( $editor );
	$outcome = $call( 'return', array( 'post_id' => $queued, '_wpnonce' => wp_create_nonce( pgds_workflow_nonce_action( 'return', $queued ) ), 'pgds_reason' => '' ) );
	$assert( 'redirect' === $outcome && str_contains( (string) end( $redirects ), 'pgds_workflow_error=pgds_workflow_reason_required' ) && 'pending' === get_post_status( $queued ), 'admin-post: a return without a reason redirects back with the error' );
	$outcome = $call( 'approve', array( 'post_id' => $queued, '_wpnonce' => wp_create_nonce( pgds_workflow_nonce_action( 'approve', $queued ) ) ) );
	$assert( 'redirect' === $outcome && str_contains( (string) end( $redirects ), 'pgds_workflow=approve' ) && (int) $meta( $queued, '_pgds_approved_by' ) === $editor, 'admin-post: an editor approves with a valid nonce' );
	remove_filter( 'wp_redirect', $catch, 0 );
	remove_filter( 'wp_die_handler', $die );

	/* D12: editors publish and schedule teachings directly; reporters do not manage them. */
	wp_set_current_user( $editor );
	$teaching = $rest(
		'POST',
		'/wp/v2/pgds_teaching',
		array(
			'title'  => 'PGDS review teaching',
			'status' => 'publish',
			'meta'   => array( '_pgds_youtube_id' => 'M7lc1UVf-VE' ),
		)
	);
	$teaching_id = (int) ( $teaching->get_data()['id'] ?? 0 );
	if ( $teaching_id ) {
		$posts[] = $teaching_id;
	}
	$assert( 201 === $teaching->get_status() && 'publish' === get_post_status( $teaching_id ), 'D12: an editor publishes a teaching directly' );
	$scheduled = $rest(
		'POST',
		'/wp/v2/pgds_teaching',
		array(
			'title'    => 'PGDS review scheduled teaching',
			'status'   => 'future',
			'date_gmt' => $future_gmt,
			'meta'     => array( '_pgds_youtube_id' => 'M7lc1UVf-VE' ),
		)
	);
	$scheduled_id = (int) ( $scheduled->get_data()['id'] ?? 0 );
	if ( $scheduled_id ) {
		$posts[] = $scheduled_id;
	}
	$assert( 201 === $scheduled->get_status() && 'future' === get_post_status( $scheduled_id ), 'D12: an editor schedules a teaching directly' );
	$lunar = get_posts( array( 'post_type' => 'pgds_lunar_note', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) );
	if ( $lunar ) {
		$assert( current_user_can( 'edit_post', $lunar[0] ), 'D12: an editor still edits the lunar calendar note' );
	}
	wp_set_current_user( $reporter );
	$assert( ! current_user_can( 'edit_pgds_teachings' ) && ! current_user_can( 'publish_pgds_teachings' ), 'D12: reporters do not manage teachings' );
	if ( $teaching_id ) {
		$assert( ! current_user_can( 'edit_post', $teaching_id ), 'D12: a reporter cannot edit a published teaching' );
	}

	/* Badges, widget and the completeness fallback follow the reviewer capability. */
	global $menu;
	$previous_menu = $menu;
	$menu          = array( array( 'Bài viết', '', '', '', '', 'menu-posts-article' ) );
	wp_set_current_user( $editor );
	pgds_pending_menu_bubbles();
	$assert( str_contains( $menu[0][0], 'awaiting-mod' ), 'editors see the pending-count badge' );
	$menu = array( array( 'Bài viết', '', '', '', '', 'menu-posts-article' ) );
	wp_set_current_user( $reporter );
	pgds_pending_menu_bubbles();
	$assert( ! str_contains( $menu[0][0], 'awaiting-mod' ), 'reporters do not see the pending-count badge' );
	$menu = $previous_menu;

	require_once ABSPATH . 'wp-admin/includes/admin.php';
	require_once ABSPATH . 'wp-admin/includes/dashboard.php';
	set_current_screen( 'dashboard' );
	global $wp_meta_boxes;
	wp_set_current_user( $editor );
	$wp_meta_boxes = array();
	pgds_register_pending_dashboard_widget();
	$assert( ! empty( $wp_meta_boxes['dashboard']['normal']['core']['pgds_pending_review'] ), 'editors get the pending-review dashboard widget' );
	wp_set_current_user( $reporter );
	$wp_meta_boxes = array();
	pgds_register_pending_dashboard_widget();
	$assert( empty( $wp_meta_boxes['dashboard']['normal']['core']['pgds_pending_review'] ), 'reporters do not get the pending-review dashboard widget' );

	$incomplete = $create_article( $editor, 'draft', array( 'meta_input' => array( '_pgds_primary_cat' => $term_id ) ) );
	wp_set_current_user( $editor );
	wp_update_post( array( 'ID' => $incomplete, 'post_status' => 'pending' ) );
	$assert( 'pending' === get_post_status( $incomplete ), 'the completeness fallback does not demote a reviewer\'s own pending article' );
	$reporter_incomplete = $create_article( $reporter, 'draft', array( 'meta_input' => array( '_pgds_primary_cat' => $term_id ) ) );
	wp_set_current_user( $reporter );
	wp_update_post( array( 'ID' => $reporter_incomplete, 'post_status' => 'pending' ) );
	$assert( 'draft' === get_post_status( $reporter_incomplete ), 'the completeness fallback still returns a reporter\'s incomplete submission to draft' );
} catch ( Throwable $exception ) {
	$assert( false, $exception->getMessage() );
} finally {
	$_POST = $original_post;
	wp_set_current_user( $original_user );
	foreach ( $posts as $post_id ) {
		if ( $post_id && ! is_wp_error( $post_id ) ) {
			foreach ( get_comments( array( 'post_id' => $post_id, 'type' => 'note', 'status' => 'all', 'fields' => 'ids' ) ) as $note_id ) {
				wp_delete_comment( $note_id, true );
			}
			wp_delete_post( $post_id, true );
		}
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $users as $user_id ) {
		wp_delete_user( $user_id );
	}
}

if ( $failures ) {
	WP_CLI::error( sprintf( 'Review workflow regressions: %d failure(s).', $failures ) );
}
WP_CLI::success( 'Review workflow regressions passed.' );
