<?php
/**
 * WordPress Notes regressions for the newsroom roles. Run through WP-CLI:
 * wp eval-file tools/tests/notes-regression.php
 *
 * Notes (comment type `note`) are the discussion channel of the admin redesign. This
 * checks that a reporter can use them on their own draft and pending articles, cannot
 * read or write them on someone else's article, that notes never reach readers, and that
 * no email is sent. All fixtures are removed on exit.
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
$mails         = array();
$capture_mail  = static function ( $short_circuit, $atts ) use ( &$mails ) {
	$mails[] = $atts;
	return true;
};

$create_user = static function ( $role ) use ( &$users ) {
	$id = wp_insert_user(
		array(
			'user_login' => 'pgds-notes-' . wp_generate_password( 12, false ),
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

$create_note = static function ( $post_id, $content, $parent = 0 ) {
	$request = new WP_REST_Request( 'POST', '/wp/v2/comments' );
	$request->set_body_params(
		array(
			'post'    => $post_id,
			'type'    => 'note',
			'content' => $content,
			'parent'  => $parent,
		)
	);
	return rest_do_request( $request );
};

$list_notes = static function ( $post_id ) {
	$request = new WP_REST_Request( 'GET', '/wp/v2/comments' );
	$request->set_query_params(
		array(
			'post'    => $post_id,
			'type'    => 'note',
			'status'  => 'all',
			'context' => 'edit',
		)
	);
	return rest_do_request( $request );
};

try {
	add_filter( 'pre_wp_mail', $capture_mail, 10, 2 );

	$supports = get_all_post_type_supports( 'post' );
	$editor   = isset( $supports['editor'] ) && is_array( $supports['editor'] ) ? $supports['editor'] : array();
	$assert( (bool) array_filter( $editor, static fn( $item ) => is_array( $item ) && ! empty( $item['notes'] ) ), 'articles support WordPress Notes' );
	$assert( '0' === (string) get_option( 'wp_notes_notify', 1 ), 'the Notes email setting is forced off' );

	$reporter       = $create_user( 'pgds_reporter' );
	$other_reporter = $create_user( 'pgds_reporter' );
	$editor_id      = $create_user( 'editor' );
	$term_id        = (int) pgds_category_term( 'tin-phat-su' )->term_id;

	foreach ( array( 'draft', 'pending' ) as $status ) {
		$posts[ $status ] = wp_insert_post(
			array(
				'post_title'    => 'PGDS notes ' . $status,
				'post_status'   => $status,
				'post_author'   => $reporter,
				'post_content'  => '<!-- wp:paragraph --><p>Nội dung.</p><!-- /wp:paragraph -->',
				'post_category' => array( $term_id ),
				'meta_input'    => array(
					'_pgds_primary_cat' => $term_id,
					'_pgds_sapo'        => 'Sa-pô.',
				),
			),
			true
		);
		if ( is_wp_error( $posts[ $status ] ) ) {
			throw new RuntimeException( $posts[ $status ]->get_error_message() );
		}
	}
	$posts['others'] = wp_insert_post(
		array(
			'post_title'  => 'PGDS notes other reporter',
			'post_status' => 'pending',
			'post_author' => $other_reporter,
		),
		true
	);

	wp_set_current_user( $reporter );
	$created = array();
	foreach ( array( 'draft', 'pending' ) as $status ) {
		$response = $create_note( $posts[ $status ], 'Ghi chú của phóng viên trên bài ' . $status );
		$assert( 201 === $response->get_status() && 'note' === ( $response->get_data()['type'] ?? '' ), 'a reporter adds a note to their own ' . $status . ' article' );
		$created[ $status ] = (int) ( $response->get_data()['id'] ?? 0 );
	}
	$response = $list_notes( $posts['pending'] );
	$assert( 200 === $response->get_status() && 1 === count( (array) $response->get_data() ), 'a reporter reads the notes on their own pending article' );

	$response = $create_note( $posts['others'], 'Không được phép.' );
	$assert( in_array( $response->get_status(), array( 401, 403 ), true ), 'a reporter cannot add a note to another reporter\'s article' );
	$response = $list_notes( $posts['others'] );
	$assert( in_array( $response->get_status(), array( 401, 403 ), true ), 'a reporter cannot read notes on another reporter\'s article' );

	wp_set_current_user( $editor_id );
	$response = $create_note( $posts['pending'], 'Biên tập viên trả lời.', $created['pending'] );
	$assert( 201 === $response->get_status(), 'an editor replies to the reporter\'s note on a pending article' );
	$response = $list_notes( $posts['pending'] );
	$assert( 200 === $response->get_status() && 2 === count( (array) $response->get_data() ), 'an editor reads every note on the pending article' );

	clean_post_cache( $posts['pending'] );
	$assert( 0 === (int) get_post( $posts['pending'] )->comment_count, 'notes do not count as reader comments' );
	$assert( 0 === count( get_comments( array( 'post_id' => $posts['pending'] ) ) ), 'default comment queries exclude notes' );
	$assert( 0 === count( pgds_reader_comments( $posts['pending'] ) ), 'the reader comment stream excludes notes' );

	wp_set_current_user( 0 );
	$response = $list_notes( $posts['pending'] );
	$assert( in_array( $response->get_status(), array( 401, 403 ), true ), 'anonymous visitors cannot read notes' );

	$assert( array() === $mails, 'creating and answering notes sends no email' );
} catch ( Throwable $exception ) {
	$assert( false, $exception->getMessage() );
} finally {
	remove_filter( 'pre_wp_mail', $capture_mail, 10 );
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
	WP_CLI::error( sprintf( 'Notes regressions: %d failure(s).', $failures ) );
}
WP_CLI::success( 'Notes regressions passed.' );
