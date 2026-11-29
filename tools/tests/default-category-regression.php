<?php
/**
 * Default-category leak regressions. Run through WP-CLI:
 * wp eval-file tools/tests/default-category-regression.php
 *
 * `tin-phat-su` is the default category. A post whose valid primary category is in
 * another branch must not keep it after any save (REST, programmatic, classification
 * helper) unless an editor ticked it, and `wp pgds fix-default-category` must find and
 * repair existing leaks. All fixtures are removed on exit.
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

$term_id = static function ( $slug ) {
	$term = pgds_category_term( $slug );
	if ( ! $term instanceof WP_Term ) {
		throw new RuntimeException( 'Missing category ' . $slug );
	}
	return (int) $term->term_id;
};

$cats = static function ( $post_id ) {
	clean_object_term_cache( $post_id, 'post' );
	$ids = array_map( 'intval', wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) ) );
	sort( $ids );
	return $ids;
};

$sorted = static function ( array $ids ) {
	$ids = array_map( 'intval', $ids );
	sort( $ids );
	return $ids;
};

// A post that already carries core's fallback, as the block editor leaves it.
$leaked_post = static function ( $title, array $others = array(), $primary = 0, $status = 'draft' ) use ( &$posts ) {
	$post_id = wp_insert_post(
		array(
			'post_type'    => 'post',
			'post_status'  => $status,
			'post_title'   => $title,
			'post_content' => '<!-- wp:paragraph --><p>Nội dung kiểm thử danh mục mặc định.</p><!-- /wp:paragraph -->',
			'post_excerpt' => 'Sa-pô kiểm thử.',
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		throw new RuntimeException( $post_id->get_error_message() );
	}
	$posts[] = $post_id;
	// Core's fallback writes exactly the default term.
	wp_set_object_terms( $post_id, array( (int) get_option( 'default_category' ) ), 'category' );
	if ( $others ) {
		wp_set_object_terms( $post_id, $others, 'category', true );
		// Legacy rows have no record of an editor choice.
		delete_post_meta( $post_id, '_pgds_default_cat_explicit' );
	}
	if ( $primary ) {
		update_post_meta( $post_id, '_pgds_primary_cat', $primary );
	}
	return $post_id;
};

$rest = static function ( $method, $route, array $body ) {
	$request = new WP_REST_Request( $method, $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};

try {
	$default   = (int) get_option( 'default_category' );
	$phat_tich = $term_id( 'phat-tich' );
	$media     = $term_id( 'media' );
	$video     = $term_id( 'video' );
	$song      = $term_id( 'song-an-lanh' );
	$chay      = $term_id( 'am-thuc-chay' );
	$assert( $term_id( 'tin-phat-su' ) === $default, 'tin-phat-su is the default category' );

	$admin_id = wp_insert_user(
		array(
			'user_login' => 'pgds-defcat-' . wp_generate_password( 10, false ),
			'user_email' => wp_generate_uuid4() . '@example.invalid',
			'user_pass'  => wp_generate_password(),
			'role'       => 'administrator',
		)
	);
	if ( is_wp_error( $admin_id ) ) {
		throw new RuntimeException( $admin_id->get_error_message() );
	}
	$users[] = $admin_id;
	wp_set_current_user( $admin_id );

	// 1. Block editor: pending save resends the leaked default next to the chosen primary.
	$pending_id = $leaked_post( 'PGDS defcat pending' );
	$response   = $rest(
		'POST',
		'/wp/v2/posts/' . $pending_id,
		array(
			'status'     => 'pending',
			'categories' => array( $default, $phat_tich ),
			'meta'       => array(
				'_pgds_primary_cat' => $phat_tich,
				'_pgds_sapo'        => 'Sa-pô kiểm thử.',
			),
		)
	);
	$assert( 200 === $response->get_status(), 'REST pending save succeeds (' . $response->get_status() . ')' );
	$assert( 'pending' === get_post_status( $pending_id ), 'REST save leaves the post pending' );
	$assert( array( $phat_tich ) === $cats( $pending_id ), 'REST pending save with a primary elsewhere drops Tin Phật sự' );

	// 2. Block editor: publishing a new post with parent + child keeps both, never the default.
	// (Video posts need a YouTube ID to publish, so the REST cases use Sống an lành / Ẩm thực chay.)
	$response = $rest(
		'POST',
		'/wp/v2/posts',
		array(
			'title'      => 'PGDS defcat publish',
			'content'    => '<!-- wp:paragraph --><p>Nội dung.</p><!-- /wp:paragraph -->',
			'excerpt'    => 'Sa-pô.',
			'status'     => 'publish',
			'categories' => array( $default, $song, $chay ),
			'meta'       => array( '_pgds_primary_cat' => $chay ),
		)
	);
	$created_id = (int) ( $response->get_data()['id'] ?? 0 );
	if ( $created_id ) {
		$posts[] = $created_id;
	}
	$assert( 201 === $response->get_status() && $created_id, 'REST publish of a new post succeeds (' . $response->get_status() . ' ' . ( $response->get_data()['code'] ?? '' ) . ')' );
	$assert( $sorted( array( $song, $chay ) ) === $cats( $created_id ), 'REST publish keeps parent + child and drops a carried default' );

	// 3. Status-only REST publish of an already leaked post (no categories in the request).
	$status_id = $leaked_post( 'PGDS defcat status-only', array( $song, $chay ), $chay );
	$response  = $rest( 'POST', '/wp/v2/posts/' . $status_id, array( 'status' => 'publish' ) );
	$assert( 200 === $response->get_status() && 'publish' === get_post_status( $status_id ), 'REST status-only publish succeeds (' . $response->get_status() . ' ' . ( $response->get_data()['code'] ?? '' ) . ')' );
	$assert( $sorted( array( $song, $chay ) ) === $cats( $status_id ), 'REST status-only publish removes the leaked default only' );

	// 4. An editor explicitly ticking Tin Phật sự as a secondary keeps it.
	$explicit_id = wp_insert_post(
		array(
			'post_type'     => 'post',
			'post_status'   => 'publish',
			'post_title'    => 'PGDS defcat explicit',
			'post_content'  => 'Nội dung.',
			'post_category' => array( $phat_tich ),
		)
	);
	$posts[] = $explicit_id;
	update_post_meta( $explicit_id, '_pgds_primary_cat', $phat_tich );
	$response = $rest( 'POST', '/wp/v2/posts/' . $explicit_id, array( 'categories' => array( $phat_tich, $default ) ) );
	$assert( 200 === $response->get_status(), 'REST save that ticks Tin Phật sự succeeds' );
	$assert( $sorted( array( $default, $phat_tich ) ) === $cats( $explicit_id ), 'An explicitly ticked Tin Phật sự stays attached' );
	wp_update_post( array( 'ID' => $explicit_id, 'post_title' => 'PGDS defcat explicit edited' ) );
	$assert( $sorted( array( $default, $phat_tich ) ) === $cats( $explicit_id ), 'The explicit choice survives a later save' );

	// 5. Primary in the default branch keeps the default category.
	$own_id = $leaked_post( 'PGDS defcat own primary', array( $phat_tich ), $default );
	wp_update_post( array( 'ID' => $own_id, 'post_status' => 'publish' ) );
	$assert( $sorted( array( $default, $phat_tich ) ) === $cats( $own_id ), 'A Tin Phật sự primary keeps its category' );

	// 6. Programmatic save (classic form path goes through wp_update_post too).
	$program_id = $leaked_post( 'PGDS defcat programmatic', array( $phat_tich ), $phat_tich );
	wp_update_post( array( 'ID' => $program_id, 'post_status' => 'publish' ) );
	$assert( array( $phat_tich ) === $cats( $program_id ), 'wp_update_post publish removes the leaked default' );

	// 7. Classification helper keeps old categories but not the fallback.
	$helper_id = $leaked_post( 'PGDS defcat helper' );
	$result    = pgds_apply_editorial_classification( $helper_id, 'article', 'phat-tich' );
	$assert( $phat_tich === $result, 'Classification helper applies the primary' );
	$assert( array( $phat_tich ) === $cats( $helper_id ), 'Classification helper drops the default fallback' );

	// 8. WP-CLI repair of legacy rows, without a save.
	$legacy_a = $leaked_post( 'PGDS defcat legacy A', array( $phat_tich ), $phat_tich, 'publish' );
	$legacy_b = $leaked_post( 'PGDS defcat legacy B', array( $media, $video ), $video, 'pending' );
	$legacy_c = $leaked_post( 'PGDS defcat legacy own', array( $phat_tich ), $default, 'publish' );
	$include  = implode( ',', array( $legacy_a, $legacy_b, $legacy_c ) );
	$assert( in_array( $default, $cats( $legacy_a ), true ) && in_array( $default, $cats( $legacy_b ), true ), 'Legacy fixtures carry the default category' );

	$dry = WP_CLI::runcommand(
		'pgds fix-default-category --dry-run --include=' . $include,
		array( 'launch' => false, 'return' => 'all', 'exit_error' => false )
	);
	$dry_out = (string) $dry->stdout;
	$assert( 0 === (int) $dry->return_code, 'CLI dry-run exits 0' );
	$assert( false !== strpos( $dry_out, 'Primary elsewhere: 2.' ) && false !== strpos( $dry_out, 'IDs: ' . $legacy_a . ', ' . $legacy_b ), 'CLI dry-run lists the two leaked posts and their IDs' );
	$assert( in_array( $default, $cats( $legacy_a ), true ) && in_array( $default, $cats( $legacy_b ), true ), 'CLI dry-run changes nothing' );

	$apply = WP_CLI::runcommand(
		'pgds fix-default-category --include=' . $include,
		array( 'launch' => false, 'return' => 'all', 'exit_error' => false )
	);
	$assert( 0 === (int) $apply->return_code && false !== strpos( (string) $apply->stdout, 'from 2 post(s)' ), 'CLI apply reports two repaired posts' );
	$assert( array( $phat_tich ) === $cats( $legacy_a ), 'CLI apply removes the default from a published post' );
	$assert( $sorted( array( $media, $video ) ) === $cats( $legacy_b ), 'CLI apply keeps media + video on a pending post' );
	$assert( $sorted( array( $default, $phat_tich ) ) === $cats( $legacy_c ), 'CLI apply leaves a Tin Phật sự primary alone' );
	$assert( $phat_tich === (int) get_post_meta( $legacy_a, '_pgds_primary_cat', true ), 'CLI apply keeps the primary meta' );
} catch ( Throwable $error ) {
	++$failures;
	WP_CLI::warning( 'FAIL: ' . $error->getMessage() );
} finally {
	foreach ( $posts as $post_id ) {
		wp_delete_post( $post_id, true );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( $users as $user_id ) {
		wp_delete_user( $user_id );
	}
	wp_set_current_user( $original_user );
}

if ( $failures ) {
	WP_CLI::error( sprintf( '%d default-category check(s) failed.', $failures ) );
}

WP_CLI::success( 'Default-category regressions passed.' );
