<?php
/**
 * Editor configuration and meta-box review regressions (EPIC #61, Phase 4). Run through WP-CLI:
 * wp eval-file tools/tests/editor-review-regression.php
 *
 * Blocks per article type (the five E-magazine patterns stay insertable); for each of the
 * four article types: PV creates and submits, BTV approves with a proposed time, QTV
 * publishes, and the sa-pô reaches the meta description; the review controls of the PGDS
 * meta box per role and status; the editor page over HTTP (review section, reason dialog,
 * trimmed panels, the proposed time handed to QTV's editor without touching post_date).
 * All fixtures are removed on exit.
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
			'user_login'   => 'pgds-editor-' . wp_generate_password( 12, false ),
			'user_email'   => wp_generate_uuid4() . '@example.invalid',
			'user_pass'    => wp_generate_password(),
			'role'         => $role,
			'display_name' => 'Thử ' . $role,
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
 * GET a path as a user (0 for a visitor), without following redirects.
 *
 * @return string Body, or '' on error.
 */
$fetch = static function ( $user_id, $path ) use ( $origin, $host ) {
	$headers = array( 'Host' => $host );
	if ( $user_id ) {
		$expire            = time() + HOUR_IN_SECONDS;
		$cookies           = array(
			AUTH_COOKIE      => wp_generate_auth_cookie( $user_id, $expire, 'auth' ),
			LOGGED_IN_COOKIE => wp_generate_auth_cookie( $user_id, $expire, 'logged_in' ),
		);
		$headers['Cookie'] = implode( '; ', array_map( static fn( $name, $value ) => $name . '=' . rawurlencode( $value ), array_keys( $cookies ), $cookies ) );
	}
	$response = wp_remote_get(
		$origin . '/' . ltrim( $path, '/' ),
		array(
			'headers'     => $headers,
			'redirection' => 0,
			'timeout'     => 30,
		)
	);
	return is_wp_error( $response ) ? '' : (string) wp_remote_retrieve_body( $response );
};

$block_names = static function ( array $blocks ) use ( &$block_names ) {
	$names = array();
	foreach ( $blocks as $block ) {
		if ( ! empty( $block['blockName'] ) ) {
			$names[] = $block['blockName'];
		}
		if ( ! empty( $block['innerBlocks'] ) ) {
			$names = array_merge( $names, $block_names( $block['innerBlocks'] ) );
		}
	}
	return array_values( array_unique( $names ) );
};

$terms = array(
	'article'          => (int) pgds_category_term( 'tin-phat-su' )->term_id,
	'emagazine'        => (int) pgds_category_term( 'emagazine' )->term_id,
	'video'            => (int) pgds_category_term( 'video' )->term_id,
	'vietnam-buddhism' => (int) pgds_category_term( 'vietnam-buddhism' )->term_id,
);

$create_article = static function ( $author, $surface, $status = 'draft' ) use ( &$posts, $terms ) {
	$id = wp_insert_post(
		array(
			'post_title'    => 'PGDS editor ' . $surface . ' ' . wp_generate_password( 6, false ),
			'post_status'   => $status,
			'post_author'   => $author,
			'post_content'  => '<!-- wp:paragraph --><p>Nội dung bài kiểm thử Phase 4.</p><!-- /wp:paragraph -->',
			'post_category' => array( $terms[ $surface ] ),
			'meta_input'    => array(
				'_pgds_primary_cat' => $terms[ $surface ],
				'_pgds_sapo'        => 'Sa-pô kiểm thử ' . $surface . ' cho mô tả SEO.',
			),
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	if ( 'video' === $surface ) {
		update_post_meta( $id, '_pgds_youtube_id', 'M7lc1UVf-VE' );
		update_post_meta( $id, '_pgds_youtube_dur', 367 );
	}
	$posts[] = $id;
	return $id;
};

$controls = static function ( $post_id ) {
	ob_start();
	pgds_render_review_controls( get_post( $post_id ) );
	return (string) ob_get_clean();
};

try {
	$reporter = $create_user( 'pgds_reporter' );
	$editor   = $create_user( 'editor' );
	$admin    = $create_user( 'administrator' );

	/* ---------- Blocks per article type ---------- */
	$article_blocks = pgds_allowed_blocks_for_surface( 'article' );
	$emag_blocks    = pgds_allowed_blocks_for_surface( 'emagazine' );
	$assert( in_array( 'core/paragraph', $article_blocks, true ) && in_array( 'core/image', $article_blocks, true ) && in_array( 'core/embed', $article_blocks, true ) && in_array( 'core/freeform', $article_blocks, true ), 'articles keep text, image, embed and Classic blocks' );
	$assert( ! in_array( 'core/html', $article_blocks, true ) && ! in_array( 'core/group', $article_blocks, true ), 'articles cannot insert Custom HTML or layout groups' );
	$registry = WP_Block_Patterns_Registry::get_instance();
	$patterns = array_filter( $registry->get_all_registered(), static fn( $pattern ) => 0 === strpos( (string) $pattern['name'], 'pgds/emagazine-' ) );
	$assert( 5 === count( $patterns ), sprintf( 'the five E-magazine patterns are registered (got %d)', count( $patterns ) ) );
	foreach ( $patterns as $pattern ) {
		$missing = array_diff( $block_names( parse_blocks( $pattern['content'] ) ), $emag_blocks );
		$assert( ! $missing, sprintf( 'E-magazine can insert pattern %s (missing: %s)', $pattern['name'], implode( ', ', $missing ) ) );
	}
	$emag_post = $create_article( $reporter, 'emagazine' );
	$context   = new WP_Block_Editor_Context( array( 'post' => get_post( $emag_post ) ) );
	$assert( $emag_blocks === apply_filters( 'allowed_block_types_all', true, $context ), 'an E-magazine article gets the E-magazine block list' );
	$plain_post = $create_article( $reporter, 'article' );
	$assert( $article_blocks === apply_filters( 'allowed_block_types_all', true, new WP_Block_Editor_Context( array( 'post' => get_post( $plain_post ) ) ) ), 'an article gets the article block list' );
	$assert( true === apply_filters( 'allowed_block_types_all', true, new WP_Block_Editor_Context( array( 'name' => 'core/edit-site' ) ) ), 'other editors keep every block' );
	$assert( array( 'discussion-panel', 'template' ) === pgds_trimmed_editor_panels( 'pv' ) && array() === pgds_trimmed_editor_panels( 'qtv' ), 'PV and BTV lose the Discussion and Template panels; QTV keeps them' );

	/* ---------- Four article types: create, submit, approve, publish ---------- */
	$proposed = wp_date( 'Y-m-d\TH:i', time() + 2 * DAY_IN_SECONDS );
	foreach ( array_keys( $terms ) as $surface ) {
		wp_set_current_user( $reporter );
		$id = $create_article( $reporter, $surface );
		$assert( 'draft' === pgds_article_status_of( $id ) && $surface === pgds_current_editorial_surface( $id ), "PV creates a $surface draft" );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'pending',
			)
		);
		$assert( 'pending' === pgds_article_status_of( $id ), "PV submits the $surface article for review" );

		wp_set_current_user( $editor );
		$result = pgds_workflow_approve( $id, $proposed );
		$assert( true === $result && 'ready' === pgds_article_status_of( $id ), "BTV approves the $surface article" . ( is_wp_error( $result ) ? ' (' . $result->get_error_message() . ')' : '' ) );
		$assert( str_replace( 'T', ' ', $proposed ) . ':00' === get_post_meta( $id, '_pgds_proposed_date', true ), "the proposed time of the $surface article is stored" );

		wp_set_current_user( $admin );
		$updated = wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'publish',
			),
			true
		);
		$assert( ! is_wp_error( $updated ) && 'publish' === get_post_status( $id ), "QTV publishes the $surface article" );
		$assert( 'Sa-pô kiểm thử ' . $surface . ' cho mô tả SEO.' === get_post_meta( $id, '_pgds_sapo', true ), "the $surface sa-pô survives the workflow" );
		$html = $fetch( 0, (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) . '?' . wp_parse_url( get_permalink( $id ), PHP_URL_QUERY ) );
		$assert( str_contains( $html, '<meta name="description" content="Sa-pô kiểm thử ' . $surface . ' cho mô tả SEO.">' ), "the published $surface article carries its sa-pô as the meta description" );
	}

	/* ---------- Review controls per role and status ---------- */
	wp_set_current_user( $reporter );
	$pending = $create_article( $reporter, 'article', 'pending' );
	$assert( '' === trim( $controls( $pending ) ), 'PV gets no review controls' );

	wp_set_current_user( $editor );
	$html = $controls( $pending );
	$assert( str_contains( $html, 'Duyệt bài' ) && str_contains( $html, 'Trả bài…' ) && ! str_contains( $html, 'Gỡ bài…' ), 'BTV on Chờ duyệt: Duyệt bài and Trả bài…' );
	$assert( str_contains( $html, 'Ngay khi QTV xuất bản' ) && str_contains( $html, 'Hẹn giờ' ) && str_contains( $html, 'Giờ đăng đề xuất' ) && str_contains( $html, 'value="Chưa duyệt"' ), 'BTV on Chờ duyệt: Đã duyệt reads Chưa duyệt, with the publish-time choice' );
	if ( preg_match( '/data-nonces="([^"]+)"/', $html, $match ) ) {
		$nonces = json_decode( html_entity_decode( $match[1] ), true );
		$assert( isset( $nonces['approve'], $nonces['return'] ) && false !== wp_verify_nonce( $nonces['approve'], pgds_workflow_nonce_action( 'approve', $pending ) ) && ! isset( $nonces['unpublish'] ), 'the section carries valid nonces for its own buttons only' );
	} else {
		$assert( false, 'the section carries its nonces' );
	}
	pgds_workflow_approve( $pending, $proposed );
	$html = $controls( $pending );
	$assert( ! str_contains( $html, 'Duyệt bài' ) && str_contains( $html, 'Trả bài…' ) && str_contains( $html, 'Thử editor' ), 'BTV on Chờ xuất bản: only Trả bài…, Đã duyệt names the reviewer' );
	$assert( str_contains( $html, 'value="' . $proposed . '"' ) && str_contains( $html, ' disabled' ), 'the proposed time shows read-only once approved' );

	wp_set_current_user( $admin );
	$html = $controls( $pending );
	$assert( ! str_contains( $html, 'Duyệt bài' ) && str_contains( $html, 'Trả bài…' ), 'QTV on Chờ xuất bản: Trả bài…, and publishes with the native button' );
	$live = $create_article( $reporter, 'article', 'publish' );
	foreach ( array( $editor, $admin ) as $user_id ) {
		wp_set_current_user( $user_id );
		$html = $controls( $live );
		$assert( str_contains( $html, 'Gỡ bài…' ) && ! str_contains( $html, 'Trả bài…' ) && ! str_contains( $html, 'Duyệt bài' ), strtoupper( pgds_user_workflow_role( $user_id ) ) . ' on Đã xuất bản: only Gỡ bài…' );
	}
	$draft = $create_article( $reporter, 'article' );
	wp_set_current_user( $editor );
	$assert( '' === trim( $controls( $draft ) ), 'BTV gets no review section on Đang viết' );

	/* ---------- Editor page over HTTP ---------- */
	$page = $fetch( $editor, 'wp-admin/post.php?post=' . $pending . '&action=edit' );
	$assert( str_contains( $page, 'data-pgds-review' ) && str_contains( $page, 'id="pgds-review-dialog"' ), 'BTV editor page has the review section and the reason dialog' );
	$assert( str_contains( $page, 'editor-review.js' ) && str_contains( $page, '"discussion-panel"' ), 'BTV editor page loads the review script with the trimmed panels' );
	$assert( str_contains( $page, 'var proposedDate = "";' ), 'BTV editor does not move the date' );
	$before = get_post( $pending )->post_date;
	$page   = $fetch( $admin, 'wp-admin/post.php?post=' . $pending . '&action=edit' );
	$assert( str_contains( $page, 'var proposedDate = "' . $proposed . ':00";' ), 'QTV editor receives the proposed time for the native date (button "Lên lịch")' );
	$assert( $before === get_post( $pending )->post_date && 'pending' === get_post_status( $pending ), 'opening the editor writes nothing to post_date' );
	$page = $fetch( $reporter, 'wp-admin/post.php?post=' . $draft . '&action=edit' );
	$assert( '' !== $page && ! str_contains( $page, 'data-pgds-review' ) && ! str_contains( $page, 'id="pgds-review-dialog"' ), 'PV editor page has no review controls' );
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
	WP_CLI::error( sprintf( 'Editor review regressions: %d failure(s).', $failures ) );
}
WP_CLI::success( 'Editor review regressions passed.' );
