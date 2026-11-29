<?php
/**
 * Editor configuration and meta-box review regressions (EPIC #61, Phase 4). Run through WP-CLI:
 * wp eval-file tools/tests/editor-review-regression.php
 *
 * Blocks per article type (the five E-magazine patterns stay insertable, and are offered
 * over REST on E-magazine articles only); for each of the four article types: PV creates and
 * submits, BTV approves with a proposed time, QTV publishes, and the sa-pô reaches the meta
 * description; the review controls of the PGDS meta box per role and status, the footer
 * workflow forms and reason dialogs, the reporter's "Gửi cho"; the editor page over HTTP
 * (review section, reason dialog before the script, trimmed panels, the proposed time handed
 * to QTV's editor without touching post_date); QTV scheduling over REST (the proposal is
 * cleared, the review section reads "Hẹn giờ"), a returned draft floating again after a
 * QTV-style save wrote a date, and a take-down keeping its date; one "Gửi cho" rule shared
 * with the article list (BTV-only candidates, "Gửi cho tôi" after PV's meta-box save, REST
 * writes for the author or a reviewer only). All fixtures are removed on exit.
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

/* Footer forms of the editor screen of one article. */
require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
$forms = static function ( $post_id ) {
	$previous = $GLOBALS['post'] ?? null;
	$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture.
	set_current_screen( 'post' );
	ob_start();
	pgds_render_review_forms();
	$html = (string) ob_get_clean();
	$GLOBALS['current_screen'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture.
	$GLOBALS['post']           = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test fixture.
	return $html;
};

/* Pattern names and category names the editor's REST requests return for one article type. */
add_filter( 'should_load_remote_block_patterns', '__return_false' );
$rest_names = static function ( $route, $surface ) {
	$request = new WP_REST_Request( 'GET', $route );
	if ( null !== $surface ) {
		$request->set_header( 'X-PGDS-Surface', $surface );
	}
	$response = rest_do_request( $request );
	if ( $response->is_error() ) {
		return null;
	}
	return array_values( array_filter( array_map( static fn( $item ) => (string) ( $item['name'] ?? '' ), (array) $response->get_data() ) ) );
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
	$restored = array( 'core/video', 'core/audio', 'core/file', 'core/buttons', 'core/button', 'core/details', 'core/footnotes', 'core/block', 'core/preformatted', 'core/code' );
	foreach ( array( 'article', 'emagazine', 'video', 'vietnam-buddhism' ) as $surface_name ) {
		$surface_blocks = pgds_allowed_blocks_for_surface( $surface_name );
		$missing        = array_diff( $restored, $surface_blocks );
		$assert( ! $missing, sprintf( '%s can insert video, audio, file, buttons, details, footnotes, synced patterns, preformatted and code (missing: %s)', $surface_name, implode( ', ', $missing ) ) );
		$assert( ! in_array( 'core/html', $surface_blocks, true ), "$surface_name cannot insert Custom HTML" );
	}
	$registry = WP_Block_Patterns_Registry::get_instance();
	$patterns = array_filter( $registry->get_all_registered(), static fn( $pattern ) => 0 === strpos( (string) $pattern['name'], 'pgds/emagazine-' ) );
	$assert( 5 === count( $patterns ), sprintf( 'the five E-magazine patterns are registered (got %d)', count( $patterns ) ) );
	foreach ( $patterns as $pattern ) {
		$missing = array_diff( $block_names( parse_blocks( $pattern['content'] ) ), $emag_blocks );
		$assert( ! $missing, sprintf( 'E-magazine can insert pattern %s (missing: %s)', $pattern['name'], implode( ', ', $missing ) ) );
	}

	/* ---------- E-magazine patterns offered on E-magazine only ---------- */
	wp_set_current_user( $reporter );
	$emag_names = static fn( $names ) => is_array( $names ) ? array_values( array_filter( $names, static fn( $name ) => 0 === strpos( $name, 'pgds/emagazine-' ) ) ) : null;
	$expected   = array_values( array_map( static fn( $pattern ) => $pattern['name'], $patterns ) );
	sort( $expected );
	$offered = $emag_names( $rest_names( '/wp/v2/block-patterns/patterns', 'emagazine' ) );
	if ( is_array( $offered ) ) {
		sort( $offered );
	}
	$assert( 5 === count( $expected ) && $expected === $offered, sprintf( 'the E-magazine editor is offered all five patterns (got %s)', is_array( $offered ) ? implode( ', ', $offered ) : 'error' ) );
	$assert( in_array( 'pgds/emagazine-chapter-heading', (array) $offered, true ), 'the chapter heading is among the E-magazine patterns' );
	$assert( in_array( 'pgds-emagazine', (array) $rest_names( '/wp/v2/block-patterns/categories', 'emagazine' ), true ), 'the E-magazine editor gets the PGDS E-magazine category' );
	foreach ( array( 'article', 'video', 'vietnam-buddhism', null ) as $other ) {
		$label = null === $other ? 'a request without the article type' : "the $other editor";
		$names = $rest_names( '/wp/v2/block-patterns/patterns', $other );
		$assert( is_array( $names ) && array() === $emag_names( $names ), "$label is offered no E-magazine pattern" );
		$assert( ! in_array( 'pgds-emagazine', (array) $rest_names( '/wp/v2/block-patterns/categories', $other ), true ), "$label has no PGDS E-magazine pattern category" );
	}
	$settings = array(
		'__experimentalBlockPatterns'          => array( array( 'name' => 'pgds/emagazine-pull-quote', 'categories' => array( 'pgds-emagazine' ) ), array( 'name' => 'core/other', 'categories' => array( 'text' ) ) ),
		'__experimentalBlockPatternCategories' => array( array( 'name' => 'pgds-emagazine' ), array( 'name' => 'text' ) ),
	);
	$emag_post = $create_article( $reporter, 'emagazine' );
	$context   = new WP_Block_Editor_Context( array( 'post' => get_post( $emag_post ) ) );
	$assert( $emag_blocks === apply_filters( 'allowed_block_types_all', true, $context ), 'an E-magazine article gets the E-magazine block list' );
	$plain_post = $create_article( $reporter, 'article' );
	$assert( $article_blocks === apply_filters( 'allowed_block_types_all', true, new WP_Block_Editor_Context( array( 'post' => get_post( $plain_post ) ) ) ), 'an article gets the article block list' );
	$filtered = pgds_filter_pattern_editor_settings( $settings, new WP_Block_Editor_Context( array( 'post' => get_post( $plain_post ) ) ) );
	$assert( array( 'core/other' ) === array_column( $filtered['__experimentalBlockPatterns'], 'name' ) && array( 'text' ) === array_column( $filtered['__experimentalBlockPatternCategories'], 'name' ), 'editor settings of an article drop the E-magazine patterns and category' );
	$assert( $settings === pgds_filter_pattern_editor_settings( $settings, $context ), 'editor settings of an E-magazine article keep them' );
	$assert( true === apply_filters( 'allowed_block_types_all', true, new WP_Block_Editor_Context( array( 'name' => 'core/edit-site' ) ) ), 'other editors keep every block' );
	$duplicates = array( 'taxonomy-panel-category', 'post-excerpt' );
	$assert( array_merge( $duplicates, array( 'discussion-panel', 'template' ) ) === pgds_trimmed_editor_panels( 'pv' ) && pgds_trimmed_editor_panels( 'pv' ) === pgds_trimmed_editor_panels( 'btv' ), 'PV and BTV lose native Categories, excerpt, Discussion and Template' );
	$assert( $duplicates === pgds_trimmed_editor_panels( 'qtv' ), 'QTV also loses the native Categories and excerpt panels (PGDS controls cover them) and keeps Discussion and Template' );
	$format_settings = apply_filters( 'block_editor_settings_all', array( 'disablePostFormats' => false ), new WP_Block_Editor_Context( array( 'post' => get_post( $plain_post ) ) ) );
	$assert( true === $format_settings['disablePostFormats'], 'the article editor hides the native post-format selector ("Loại nội dung" covers it)' );
	$site_settings = apply_filters( 'block_editor_settings_all', array( 'disablePostFormats' => false ), new WP_Block_Editor_Context( array( 'name' => 'core/edit-site' ) ) );
	$assert( false === $site_settings['disablePostFormats'], 'other editors keep the post-format setting' );
	update_post_meta( $plain_post, '_pgds_sapo', 'Sa-pô cho nguồn tin.' );
	$assert( 'Sa-pô cho nguồn tin.' === get_the_excerpt( $plain_post ), 'without a hand-written excerpt, feeds and REST get the sa-pô as the excerpt' );
	wp_update_post( array( 'ID' => $plain_post, 'post_excerpt' => 'Tóm tắt viết tay.' ) );
	$assert( 'Tóm tắt viết tay.' === get_the_excerpt( $plain_post ), 'a stored hand-written excerpt still wins over the sa-pô' );
	wp_update_post( array( 'ID' => $plain_post, 'post_excerpt' => '' ) );
	delete_post_meta( $plain_post, '_pgds_sapo' );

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
	$assert( ! str_contains( $html, '<form' ) && ! str_contains( $html, ' disabled' ) && ! str_contains( $html, ' readonly>' ), 'BTV on Chờ duyệt: the section has no nested form and the proposal is editable' );
	$html = $forms( $pending );
	$assert( 1 === substr_count( $html, 'id="pgds-review-approve-form"' ) && str_contains( $html, 'name="action" value="pgds_approve"' ) && str_contains( $html, 'name="pgds_proposed_date"' ), 'BTV on Chờ duyệt: the approve form posts pgds_approve with the proposed time' );
	$assert( str_contains( $html, 'action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' ) && str_contains( $html, 'name="post_id" value="' . $pending . '"' ), 'the workflow forms post the article to admin-post.php' );
	$assert( 2 === preg_match_all( '/name="_wpnonce" value="([^"]+)"/', $html, $nonce_matches ) && false !== wp_verify_nonce( $nonce_matches[1][0], pgds_workflow_nonce_action( 'approve', $pending ) ) && false !== wp_verify_nonce( $nonce_matches[1][1], pgds_workflow_nonce_action( 'return', $pending ) ), 'the approve and return forms carry valid per-article nonces' );
	$assert( str_contains( $html, 'id="pgds-review-dialog"' ) && str_contains( $html, '>Trả bài cho tác giả</h2>' ) && str_contains( $html, 'name="action" value="pgds_return"' ) && str_contains( $html, 'name="pgds_reason" required' ), 'Trả bài… opens "Trả bài cho tác giả" with a required reason' );
	$chips = static fn( $markup ) => preg_match_all( '/data-pgds-chip="([^"]+)"/', $markup, $found ) ? array_map( 'html_entity_decode', $found[1] ) : array();
	$assert( array( 'Thiếu nguồn ảnh', 'Sa-pô quá dài', 'Cần kiểm tra lại số liệu', 'Tít chưa rõ ý', 'Sai chính tả' ) === $chips( $html ), 'the return dialog offers the mockup\'s five quick reasons' );
	$assert( (bool) preg_match( '/<button type="submit" class="pgds-btn pgds-btn-danger" data-pgds-review-confirm disabled>Trả bài<\/button>/', $html ) && str_contains( $html, 'data-pgds-dialog-close>Hủy</button>' ), 'the return dialog has Hủy and a danger "Trả bài", disabled until a reason exists' );
	pgds_workflow_approve( $pending, $proposed );
	$html = $controls( $pending );
	$assert( ! str_contains( $html, 'Duyệt bài' ) && str_contains( $html, 'Trả bài…' ) && str_contains( $html, 'Thử editor' ), 'BTV on Chờ xuất bản: only Trả bài…, Đã duyệt names the reviewer' );
	$assert( str_contains( $html, 'value="' . $proposed . '" readonly>' ) && ! str_contains( $html, ' disabled' ) && str_contains( $html, 'aria-readonly="true" data-pgds-readonly' ), 'the proposed time and its radios show read-only (not disabled) once approved' );
	$assert( ! str_contains( $forms( $pending ), 'pgds-review-approve-form' ), 'no approve form once approved' );

	wp_set_current_user( $admin );
	$html = $controls( $pending );
	$assert( ! str_contains( $html, 'Duyệt bài' ) && str_contains( $html, 'Trả bài…' ), 'QTV on Chờ xuất bản: Trả bài…, and publishes with the native button' );
	$assert( str_contains( $html, 'id="pgds-review-proposed" type="datetime-local" value="' . $proposed . '" readonly>' ) && ! str_contains( $html, ' disabled' ), 'QTV reads the proposed time in a read-only field; it is moved in the native Publish control (D11)' );
	$live = $create_article( $reporter, 'article', 'publish' );
	foreach ( array( $editor, $admin ) as $user_id ) {
		wp_set_current_user( $user_id );
		$html = $controls( $live );
		$assert( str_contains( $html, 'Gỡ bài…' ) && ! str_contains( $html, 'Trả bài…' ) && ! str_contains( $html, 'Duyệt bài' ), strtoupper( pgds_user_workflow_role( $user_id ) ) . ' on Đã xuất bản: only Gỡ bài…' );
		$html = $forms( $live );
		$assert( str_contains( $html, '>Gỡ bài khỏi trang</h2>' ) && str_contains( $html, 'name="action" value="pgds_unpublish"' ) && array( 'Sai thông tin', 'Vi phạm bản quyền ảnh', 'Theo yêu cầu của nhân vật', 'Trùng bài' ) === $chips( $html ) && str_contains( $html, 'data-pgds-review-confirm disabled>Gỡ bài</button>' ), strtoupper( pgds_user_workflow_role( $user_id ) ) . ' on Đã xuất bản: "Gỡ bài khỏi trang" with four quick reasons and a danger "Gỡ bài"' );
		$assert( preg_match( '/name="_wpnonce" value="([^"]+)"/', $html, $nonce_match ) && false !== wp_verify_nonce( $nonce_match[1], pgds_workflow_nonce_action( 'unpublish', $live ) ), 'the take-down form carries a valid nonce' );
	}
	$draft = $create_article( $reporter, 'article' );
	wp_set_current_user( $editor );
	$assert( '' === trim( $controls( $draft ) ) && '' === trim( $forms( $draft ) ), 'BTV gets no review section and no forms on Đang viết' );

	/* ---------- Dates through REST: QTV schedules; a saved date never survives a return ---------- */
	$rest_update = static function ( $post_id, array $params ) {
		$request = new WP_REST_Request( 'PUT', '/wp/v2/posts/' . $post_id );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	};
	$rest_date = wp_date( 'Y-m-d\TH:i:s', time() + 3 * DAY_IN_SECONDS );

	wp_set_current_user( $reporter );
	$to_schedule = $create_article( $reporter, 'article', 'pending' );
	wp_set_current_user( $editor );
	pgds_workflow_approve( $to_schedule, $rest_date );
	wp_set_current_user( $admin );
	$response = $rest_update(
		$to_schedule,
		array(
			'status' => 'future',
			'date'   => $rest_date,
		)
	);
	clean_post_cache( $to_schedule );
	$assert( ! $response->is_error() && 'future' === get_post_status( $to_schedule ), 'QTV schedules an approved article over REST with status=future and the proposed date' . ( $response->is_error() ? ' (' . $response->as_error()->get_error_message() . ')' : '' ) );
	$assert( str_replace( 'T', ' ', $rest_date ) === get_post( $to_schedule )->post_date && '' === get_post_meta( $to_schedule, '_pgds_proposed_date', true ), 'the scheduled article takes the proposed time as post_date and the proposal is cleared' );
	$assert( 'Thử editor' === explode( ' · ', pgds_review_approved_text( $to_schedule ) )[0], 'the approval record survives scheduling' );
	$html = $controls( $to_schedule );
	$assert( (bool) preg_match( '/value="at" checked=\'checked\'> Hẹn giờ/', $html ) && ! preg_match( '/value="now" checked/', $html ) && str_contains( $html, '>Giờ đăng đã hẹn</label>' ) && str_contains( $html, 'value="' . substr( $rest_date, 0, 16 ) . '" readonly>' ), 'a scheduled article reads "Hẹn giờ" with its real post date, read-only' );
	$assert( str_contains( $html, 'Gỡ bài…' ), 'a scheduled article offers Gỡ bài…' );

	wp_set_current_user( $reporter );
	$to_return = $create_article( $reporter, 'article', 'pending' );
	$assert( '0000-00-00 00:00:00' === get_post( $to_return )->post_date_gmt, 'a submitted article starts with a floating date' );
	wp_set_current_user( $editor );
	pgds_workflow_approve( $to_return, $rest_date );
	wp_set_current_user( $admin );
	$response = $rest_update( $to_return, array( 'date' => $rest_date ) );
	clean_post_cache( $to_return );
	$assert( ! $response->is_error() && 'pending' === get_post_status( $to_return ) && '0000-00-00 00:00:00' !== get_post( $to_return )->post_date_gmt, 'a QTV-style save writes the proposed date to the approved pending article' );
	$result = pgds_workflow_return( $to_return, 'Cần kiểm tra lại số liệu.' );
	clean_post_cache( $to_return );
	$returned = get_post( $to_return );
	$assert( true === $result && 'draft' === $returned->post_status && '0000-00-00 00:00:00' === $returned->post_date_gmt, 'the returned draft floats again (post_date_gmt zero)' . ( is_wp_error( $result ) ? ' (' . $result->get_error_message() . ')' : '' ) );
	$assert( str_replace( 'T', ' ', $rest_date ) !== $returned->post_date && '' === get_post_meta( $to_return, '_pgds_proposed_date', true ) && '' === get_post_meta( $to_return, '_pgds_approved_by', true ), 'the returned draft keeps neither the proposed date nor the proposal' );
	$live_gmt = get_post( $live )->post_date_gmt;
	wp_set_current_user( $editor );
	$result = pgds_workflow_unpublish( $live, 'Trùng bài.' );
	clean_post_cache( $live );
	$assert( true === $result && 'draft' === get_post_status( $live ) && $live_gmt === get_post( $live )->post_date_gmt, 'a taken-down article keeps its publication date' );

	/* ---------- "Gửi cho" for the reporter ---------- */
	$second_editor = $create_user( 'editor' );
	wp_set_current_user( $reporter );
	$html = $controls( $draft );
	$assert( str_contains( $html, '>Gửi cho</h3>' ) && str_contains( $html, '>Biên tập viên nhận bài</label>' ) && (bool) preg_match( '/<select[^>]+name="pgds_assignee"[^>]*>\s*<option value="0" selected=\'selected\'>Ban biên tập \(BTV nào trực cũng nhận\)<\/option>/', $html ), 'PV on Đang viết: "Gửi cho" select, first option Ban biên tập (value 0)' );
	$assert( str_contains( $html, '<option value="' . $editor . '"' ) && str_contains( $html, '<option value="' . $second_editor . '"' ) && ! str_contains( $html, '<option value="' . $admin . '"' ) && ! str_contains( $html, '<option value="' . $reporter . '"' ), 'the select lists editors only' );
	$assert( '' === trim( $controls( $pending ) ), 'PV gets no "Gửi cho" on Chờ duyệt' );
	$save_assignee = static function ( $post_id, $value ) {
		$_POST = array(
			'pgds_meta_nonce'       => wp_create_nonce( 'pgds_meta_save' ),
			'pgds_assignee_present' => '1',
			'pgds_assignee'         => (string) $value,
		);
		pgds_save_review_assignee( $post_id, get_post( $post_id ) );
		$_POST = array();
		return (int) get_post_meta( $post_id, '_pgds_assignee', true );
	};
	$assert( $editor === $save_assignee( $draft, $editor ), 'the meta box saves an editor as _pgds_assignee' );
	$html = $controls( $draft );
	$assert( str_contains( $html, '<option value="' . $editor . '" selected=\'selected\'>' ), 'the saved assignee is preselected' );
	$assert( 0 === $save_assignee( $draft, $admin ) && 0 === $save_assignee( $draft, $reporter ) && 0 === $save_assignee( $draft, 'abc' ), 'non-editor ids save as 0 (Ban biên tập)' );
	update_post_meta( $draft, '_pgds_assignee', $editor );
	$_POST = array(
		'pgds_meta_nonce'       => 'invalid',
		'pgds_assignee_present' => '1',
		'pgds_assignee'         => (string) $second_editor,
	);
	pgds_save_review_assignee( $draft, get_post( $draft ) );
	$_POST = array();
	$assert( $editor === (int) get_post_meta( $draft, '_pgds_assignee', true ), 'a bad nonce saves nothing' );
	wp_set_current_user( $editor );
	$assert( $editor === $save_assignee( $draft, $second_editor ), 'only PV sets "Gửi cho" from the meta box' );
	update_post_meta( $draft, '_pgds_return_note', 'Thiếu nguồn ảnh.' );
	wp_set_current_user( $reporter );
	$assert( str_contains( $controls( $draft ), 'name="pgds_assignee"' ), 'PV on Bị trả lại: "Gửi cho" select' );
	delete_post_meta( $draft, '_pgds_return_note' );
	delete_post_meta( $draft, '_pgds_assignee' );

	/* ---------- One "Gửi cho" rule for the list and the meta box (review of #77) ---------- */
	$editor_admin = $create_user( 'editor' );
	( new WP_User( $editor_admin ) )->add_role( 'administrator' );
	$candidates = array_map( 'intval', wp_list_pluck( pgds_assignable_reviewers(), 'ID' ) );
	$assert( in_array( $editor, $candidates, true ) && in_array( $second_editor, $candidates, true ) && ! in_array( $admin, $candidates, true ) && ! in_array( $editor_admin, $candidates, true ) && ! in_array( $reporter, $candidates, true ), 'assignee candidates are BTV only: administrators, also with the editor role, are left out' );
	wp_set_current_user( $reporter );
	$html    = $controls( $draft );
	$options = preg_match_all( '/<option value="(\d+)"/', $html, $option_match ) ? array_map( 'intval', $option_match[1] ) : array();
	$assert( array_merge( array( 0 ), $candidates ) === $options, 'the meta-box select lists Ban biên tập then exactly pgds_assignable_reviewers()' );
	$assert( 0 === $save_assignee( $draft, $editor_admin ), 'an editor who is also an administrator saves as 0 (Ban biên tập)' );
	$new_article = get_default_post_to_edit( 'post', true );
	$posts[]     = $new_article->ID;
	$assert( 'auto-draft' === $new_article->post_status && str_contains( $controls( $new_article->ID ), 'name="pgds_assignee"' ), 'PV on a new article (auto-draft): "Gửi cho" select' );

	// Gutenberg saves the meta boxes after the post: PV picks the editor and submits in one go.
	$addressed = $create_article( $reporter, 'article', 'draft' );
	wp_update_post(
		array(
			'ID'          => $addressed,
			'post_status' => 'pending',
		)
	);
	clean_post_cache( $addressed );
	delete_post_meta( $addressed, '_pgds_submitted_at' );
	$version = pgds_notifications_version();
	$assert( 'pending' === get_post_status( $addressed ) && $second_editor === $save_assignee( $addressed, $second_editor ), 'PV\'s meta-box save right after submitting stores the chosen editor' );
	$assert( '' !== (string) get_post_meta( $addressed, '_pgds_submitted_at', true ) && pgds_notifications_version() !== $version, 'addressing a pending article restamps _pgds_submitted_at and bumps the notifications version' );
	$mine_filters = array(
		's'      => '',
		'type'   => '',
		'cat'    => '',
		'author' => 0,
		'mine'   => true,
		'paged'  => 1,
	);
	$mine_ids     = static function ( $user_id ) use ( $mine_filters ) {
		$args                   = pgds_article_list_query_args( 'pending', $mine_filters, 'btv', $user_id );
		$args['posts_per_page'] = -1;
		$args['fields']         = 'ids';
		return array_map( 'intval', ( new WP_Query( $args ) )->posts );
	};
	$assert( in_array( $addressed, $mine_ids( $second_editor ), true ) && ! in_array( $addressed, $mine_ids( $editor ), true ), '"Gửi cho tôi" shows the article to the chosen editor only' );
	$list = $fetch( $second_editor, 'wp-admin/admin.php?page=pgds-articles&status=pending&mine=1' );
	$assert( str_contains( $list, esc_html( get_the_title( $addressed ) ) ), 'the chosen editor\'s "Gửi cho tôi" list page shows the article' );
	$list = $fetch( $editor, 'wp-admin/admin.php?page=pgds-articles&status=pending&mine=1' );
	$assert( '' !== $list && ! str_contains( $list, esc_html( get_the_title( $addressed ) ) ), 'another editor\'s "Gửi cho tôi" list page leaves it out' );
	$assert( $second_editor === $save_assignee( $addressed, $second_editor ), 'saving the same editor again keeps it' );
	wp_set_current_user( $editor );
	pgds_workflow_approve( $addressed );
	clean_post_cache( $addressed );
	wp_set_current_user( $reporter );
	$assert( $second_editor === $save_assignee( $addressed, $editor ), 'the meta box does not readdress an approved article' );

	// REST: the author or a reviewer who can edit the article may write it; nobody else.
	$outsider = $create_user( 'author' );
	( new WP_User( $outsider ) )->add_cap( 'edit_others_posts' );
	$rest_target = $create_article( $reporter, 'article', 'draft' );
	wp_set_current_user( $outsider );
	$assert( current_user_can( 'edit_post', $rest_target ) && ! current_user_can( 'pgds_review_posts' ), 'fixture: the outsider can edit the article but is neither its author nor a reviewer' );
	$response = $rest_update( $rest_target, array( 'meta' => array( '_pgds_assignee' => $editor ) ) );
	clean_post_cache( $rest_target );
	$assert( $response->is_error() && 0 === (int) get_post_meta( $rest_target, '_pgds_assignee', true ), 'a non-author non-reviewer cannot write _pgds_assignee over REST' . ( $response->is_error() ? ' (' . $response->as_error()->get_error_code() . ')' : '' ) );
	$foreign = $create_article( $second_editor, 'article', 'draft' );
	$assert( ! pgds_user_can_write_assignee( $outsider, $rest_target ) && pgds_user_can_write_assignee( $reporter, $rest_target ) && pgds_user_can_write_assignee( $editor, $rest_target ) && ! pgds_user_can_write_assignee( $reporter, $foreign ), 'write rule: author yes, reviewer yes, outsider no, a reporter on someone else\'s article no' );
	wp_set_current_user( $reporter );
	$response = $rest_update( $rest_target, array( 'meta' => array( '_pgds_assignee' => $editor ) ) );
	clean_post_cache( $rest_target );
	$assert( ! $response->is_error() && $editor === (int) get_post_meta( $rest_target, '_pgds_assignee', true ), 'the author writes _pgds_assignee over REST' . ( $response->is_error() ? ' (' . $response->as_error()->get_error_message() . ')' : '' ) );
	wp_set_current_user( $editor );
	$response = $rest_update( $rest_target, array( 'meta' => array( '_pgds_assignee' => $second_editor ) ) );
	clean_post_cache( $rest_target );
	$assert( ! $response->is_error() && $second_editor === (int) get_post_meta( $rest_target, '_pgds_assignee', true ), 'a reviewer writes _pgds_assignee over REST' . ( $response->is_error() ? ' (' . $response->as_error()->get_error_message() . ')' : '' ) );
	$response = $rest_update( $rest_target, array( 'meta' => array( '_pgds_assignee' => $editor_admin ) ) );
	clean_post_cache( $rest_target );
	$assert( 0 === (int) get_post_meta( $rest_target, '_pgds_assignee', true ), 'REST stores an administrator-editor as 0 (pgds_sanitize_assignee)' );
	wp_set_current_user( $reporter );

	/* ---------- Editor page over HTTP ---------- */
	$page = $fetch( $editor, 'wp-admin/post.php?post=' . $pending . '&action=edit' );
	$assert( str_contains( $page, 'data-pgds-review' ) && str_contains( $page, 'id="pgds-review-dialog"' ), 'BTV editor page has the review section and the reason dialog' );
	$dialog_at = strpos( $page, 'id="pgds-review-dialog"' );
	$script_at = strpos( $page, 'editor-review.js' );
	$assert( false !== $dialog_at && false !== $script_at && $dialog_at < $script_at, 'the reason dialog is in the page before the review script runs' );
	$assert( 0 === substr_count( $page, 'id="pgds-review-approve-form"' ) && 1 === substr_count( $page, 'id="pgds-review-dialog"' ), 'the approved article\'s page prints the reason dialog once and no approve form' );
	$assert( str_contains( $page, '"X-PGDS-Surface": surface' ) && str_contains( $page, 'var surface = "article"' ), 'the editor tags its pattern requests with the article type' );
	$assert( str_contains( $page, 'editor-review.js' ) && str_contains( $page, '"discussion-panel"' ) && str_contains( $page, '"taxonomy-panel-category"' ) && str_contains( $page, '"post-excerpt"' ), 'BTV editor page loads the review script with the trimmed panels, native Categories and excerpt included' );
	$assert( str_contains( $page, 'var proposedDate = "";' ), 'BTV editor does not move the date' );
	$before = get_post( $pending )->post_date;
	$page   = $fetch( $admin, 'wp-admin/post.php?post=' . $pending . '&action=edit' );
	$assert( str_contains( $page, 'var proposedDate = "' . $proposed . ':00";' ), 'QTV editor receives the proposed time for the native date (button "Lên lịch")' );
	$assert( str_contains( $page, '"panels":["taxonomy-panel-category","post-excerpt"]' ), 'QTV editor page asks to remove the native Categories and excerpt panels' );
	$assert( $before === get_post( $pending )->post_date && 'pending' === get_post_status( $pending ), 'opening the editor writes nothing to post_date' );
	$assert( str_contains( $page, 'window.pgdsProposedDatePrefill = proposedDate;' ), 'QTV editor exposes the pre-filled date so the review script can revert it' );
	$review_js = (string) file_get_contents( get_template_directory() . '/assets/admin/editor-review.js' );
	$assert( str_contains( $review_js, "'return' === action" ) && str_contains( $review_js, 'getCurrentPostAttribute( \'date\' )' ), 'Trả bài… reverts the date edit to the stored date before the pre-save' );
	$assert( str_contains( $review_js, 'didPostSaveRequestFail' ) && str_contains( $review_js, "'pgds-review-save-failed'" ), 'a failed pre-save stops the review action with a notice' );
	$assert( str_contains( $review_js, "'unpublish' === action" ) && str_contains( $review_js, 'clearEntityRecordEdits' ), 'Gỡ bài… discards unsaved edits instead of saving them' );
	$assert( str_contains( $review_js, "[ 'core/editor', 'core/edit-post' ]" ) && str_contains( $review_js, 'removeEditorPanel( panel )' ), 'panels are removed with the official editor API, falling back to core/edit-post' );
	$admin_ux = (string) file_get_contents( get_template_directory() . '/inc/admin-ux.php' );
	$assert( ! str_contains( $admin_ux, 'setCategoryPanelVisibility' ) && ! str_contains( $admin_ux, 'core-category-panel' ), 'the label-matching hide of the Categories panel is gone' );
	$assert( str_contains( $review_js, "closest( '#pgds_article_meta, [data-pgds-moved]' )" ) && str_contains( $review_js, 'metaBoxChanged' ), 'edits in the PGDS meta box, also in the parts moved into the panel tabs, force the pre-save' );
	/* Mockup layout over the block editor (D14). */
	$mockup_js = (string) file_get_contents( get_template_directory() . '/assets/admin/editor-mockup.js' );
	$assert( str_contains( $page, 'editor-mockup.js' ) && str_contains( $page, 'window.pgdsEditorMockup = ' ) && str_contains( $page, 'editor-mockup.css' ), 'QTV editor page loads the mockup layout with its configuration' );
	$assert( str_contains( $mockup_js, "setAttribute( 'form', form.id )" ) && str_contains( $mockup_js, '.metabox-location-normal' ) && str_contains( $mockup_js, 'pgds-ed-parking' ), 'moved meta-box controls keep the meta-box form as their form owner, also while parked' );
	$assert( str_contains( $mockup_js, 'PluginDocumentSettingPanel' ) && str_contains( $mockup_js, 'edit-post/collab-history-sidebar' ) && ! preg_match( '/^\s*import\s/m', $mockup_js ), 'the panel tabs are document-setting panels, Trao đổi opens the native Notes, and the script imports nothing' );
	$config_post = get_post( $pending );
	wp_set_current_user( $admin );
	$config = pgds_editor_mockup_config( $config_post );
	wp_set_current_user( $reporter );
	$assert( 'ready' === $config['status'] && array( 'done', 'done', 'cur' ) === $config['statuses']['ready']['steps'] && 'violet' === ( $config['banner']['tone'] ?? '' ) && str_contains( (string) wp_json_encode( $config['banner'], JSON_UNESCAPED_UNICODE ), 'Giờ đăng đề xuất' ), 'an approved article with a proposed time: stepper at Xuất bản, violet "Giờ đăng đề xuất" banner (' . $config['status'] . ')' );
	$settings = pgds_editor_mockup_settings( array(), new WP_Block_Editor_Context( array( 'post' => $config_post ) ) );
	$assert( str_contains( (string) end( $settings['styles'] )['css'], '--pgds-n-900' ) && str_contains( (string) end( $settings['styles'] )['css'], 'editor-post-title' ), 'the canvas styles carry the shell tokens and the Canvas Title rule' );
	$page = $fetch( $reporter, 'wp-admin/post.php?post=' . $draft . '&action=edit' );
	$assert( '' !== $page && ! str_contains( $page, 'data-pgds-review ' ) && ! str_contains( $page, 'id="pgds-review-dialog"' ) && ! str_contains( $page, 'pgds-review-approve-form' ), 'PV editor page has no review controls' );
	$assert( str_contains( $page, 'data-pgds-assignee' ) && str_contains( $page, 'name="pgds_assignee"' ), 'PV editor page of a draft has "Gửi cho"' );
	$page = $fetch( $reporter, 'wp-admin/post.php?post=' . $emag_post . '&action=edit' );
	$assert( str_contains( $page, 'var surface = "emagazine"' ), 'the E-magazine editor tags its pattern requests as emagazine' );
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
