<?php
/**
 * Editor configuration and the review controls of the PGDS meta box (EPIC #61, Phase 4).
 *
 * The block editor stays WordPress's own (plan section 2, D2). This module only:
 * - limits the insertable blocks per article type (`allowed_block_types_all`), keeping
 *   every block the five E-magazine patterns use;
 * - trims editor panels the newsroom does not use (Discussion, Template) for PV and BTV;
 * - adds "Đã duyệt", "Thời gian xuất bản" / "Giờ đăng đề xuất" and the "Duyệt bài",
 *   "Trả bài…", "Gỡ bài…" buttons to the PGDS meta box. The buttons post to the Phase 1
 *   handlers (`admin-post.php?action=pgds_approve|pgds_return|pgds_unpublish`), which check
 *   the nonce and the capability; Trả bài and Gỡ bài ask for a required reason first.
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===========================================================================
 * Blocks per article type.
 * ======================================================================== */

/**
 * Blocks an article type may insert.
 *
 * Every type gets the text, image and embed blocks; E-magazine adds the layout blocks its
 * patterns are built from. `core/freeform` keeps imported Classic content editable.
 *
 * @param string $surface article|emagazine|video|vietnam-buddhism.
 * @return string[]
 */
function pgds_allowed_blocks_for_surface( $surface ) {
	$base = array(
		'core/paragraph',
		'core/heading',
		'core/list',
		'core/list-item',
		'core/quote',
		'core/image',
		'core/gallery',
		'core/embed',
		'core/table',
		'core/separator',
		'core/freeform',
	);
	if ( 'emagazine' === $surface ) {
		$base = array_merge( $base, array( 'core/group', 'core/pullquote', 'core/cover', 'core/columns', 'core/column', 'core/media-text', 'core/spacer' ) );
	}

	return $base;
}

/**
 * Limit the block inserter of articles to their type's blocks.
 *
 * @param bool|string[]           $allowed Allowed block types.
 * @param WP_Block_Editor_Context $context Editor context.
 * @return bool|string[]
 */
function pgds_allowed_block_types( $allowed, $context ) {
	if ( ! $context instanceof WP_Block_Editor_Context || ! $context->post instanceof WP_Post || 'post' !== $context->post->post_type ) {
		return $allowed;
	}

	return pgds_allowed_blocks_for_surface( pgds_current_editorial_surface( (int) $context->post->ID ) );
}
add_filter( 'allowed_block_types_all', 'pgds_allowed_block_types', 10, 2 );

/**
 * Editor panels hidden for PV and BTV.
 *
 * @param string $role qtv|btv|pv.
 * @return string[]
 */
function pgds_trimmed_editor_panels( $role ) {
	return 'qtv' === $role ? array() : array( 'discussion-panel', 'template' );
}

/* ===========================================================================
 * Review controls in the PGDS meta box.
 * ======================================================================== */

/**
 * Which review buttons the current user gets on one article.
 *
 * BTV approves (mockup: QTV publishes with the native button instead); BTV and QTV return
 * pending and approved articles and take live or scheduled ones down.
 *
 * @param WP_Post $post Post.
 * @return array{approve:bool,return:bool,unpublish:bool}
 */
function pgds_review_actions_for( WP_Post $post ) {
	$none = array(
		'approve'   => false,
		'return'    => false,
		'unpublish' => false,
	);
	if ( 'post' !== $post->post_type || ! current_user_can( 'pgds_review_posts' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
		return $none;
	}
	$status = pgds_article_status_of( $post );
	$role   = pgds_user_workflow_role();

	return array(
		'approve'   => 'btv' === $role && 'pending' === $status,
		'return'    => in_array( $status, array( 'pending', 'ready' ), true ),
		'unpublish' => in_array( $status, array( 'publish', 'future' ), true ),
	);
}

/**
 * "Đã duyệt" text: who approved and when.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function pgds_review_approved_text( $post_id ) {
	$by = (int) get_post_meta( $post_id, '_pgds_approved_by', true );
	if ( ! $by ) {
		return 'Chưa duyệt';
	}
	$user = get_userdata( $by );
	$at   = (string) get_post_meta( $post_id, '_pgds_approved_at', true );
	$time = $at ? strtotime( $at . ' UTC' ) : 0;

	return trim( ( $user ? $user->display_name : 'Biên tập viên' ) . ( $time ? ' · ' . wp_date( 'H:i d/m/Y', $time ) : '' ) );
}

/**
 * Render the review section at the top of the PGDS meta box (BTV and QTV only).
 *
 * @param WP_Post $post Post.
 */
function pgds_render_review_controls( WP_Post $post ) {
	if ( 'post' !== $post->post_type || ! current_user_can( 'pgds_review_posts' ) ) {
		return;
	}
	$status   = pgds_article_status_of( $post );
	$actions  = pgds_review_actions_for( $post );
	$proposed = (string) get_post_meta( $post->ID, '_pgds_proposed_date', true );
	$show     = in_array( $status, array( 'pending', 'ready', 'future' ), true );
	if ( ! $show && ! in_array( true, $actions, true ) ) {
		return;
	}
	$editable = $actions['approve'];
	$value    = $proposed ? str_replace( ' ', 'T', substr( $proposed, 0, 16 ) ) : wp_date( 'Y-m-d\TH:i', time() + DAY_IN_SECONDS );
	$nonces   = array();
	foreach ( array_keys( array_filter( $actions ) ) as $action ) {
		$nonces[ $action ] = wp_create_nonce( pgds_workflow_nonce_action( $action, $post->ID ) );
	}
	?>
	<section class="pgds-review" data-pgds-review data-post="<?php echo (int) $post->ID; ?>" data-nonces="<?php echo esc_attr( wp_json_encode( $nonces ) ); ?>" data-action-url="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" aria-labelledby="pgds-review-title">
		<h3 class="pgds-review__title" id="pgds-review-title">Thời gian xuất bản</h3>
		<div class="pgds-review__field">
			<label class="pgds-review__label" for="pgds-review-approved">Đã duyệt</label>
			<input class="pgds-review__input" id="pgds-review-approved" type="text" readonly value="<?php echo esc_attr( pgds_review_approved_text( $post->ID ) ); ?>">
		</div>
		<?php if ( $show ) : ?>
			<div class="pgds-review__when" role="radiogroup" aria-label="Thời gian xuất bản">
				<label><input type="radio" name="pgds_review_when" value="now"<?php checked( '' === $proposed ); ?><?php disabled( ! $editable ); ?>> Ngay khi QTV xuất bản</label>
				<label><input type="radio" name="pgds_review_when" value="at"<?php checked( '' !== $proposed ); ?><?php disabled( ! $editable ); ?>> Hẹn giờ</label>
			</div>
			<div class="pgds-review__field" data-pgds-review-at<?php echo '' === $proposed ? ' hidden' : ''; ?>>
				<label class="pgds-review__label" for="pgds-review-proposed">Giờ đăng đề xuất</label>
				<input class="pgds-review__input" id="pgds-review-proposed" type="datetime-local" value="<?php echo esc_attr( $value ); ?>"<?php disabled( ! $editable ); ?>>
			</div>
			<p class="pgds-review__help">BTV đề xuất giờ đăng khi duyệt. Bài chỉ lên lịch khi QTV bấm “Lên lịch”; ngày đề xuất được điền sẵn vào ngày đăng của bài.</p>
		<?php endif; ?>
		<?php if ( in_array( true, $actions, true ) ) : ?>
			<div class="pgds-review__actions">
				<?php if ( $actions['return'] ) : ?>
					<button type="button" class="pgds-btn pgds-btn-sm pgds-btn-danger" data-pgds-review-action="return">Trả bài…</button>
				<?php endif; ?>
				<?php if ( $actions['unpublish'] ) : ?>
					<button type="button" class="pgds-btn pgds-btn-sm pgds-btn-danger" data-pgds-review-action="unpublish">Gỡ bài…</button>
				<?php endif; ?>
				<?php if ( $actions['approve'] ) : ?>
					<button type="button" class="pgds-btn pgds-btn-sm pgds-btn-primary" data-pgds-review-action="approve"><?php echo pgds_shell_icon( 'check', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?> Duyệt bài</button>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * The reason dialog shared by "Trả bài…" and "Gỡ bài…", printed once in the editor footer.
 */
function pgds_render_review_dialog() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'post' !== $screen->post_type || 'post' !== $screen->base || ! current_user_can( 'pgds_review_posts' ) ) {
		return;
	}
	?>
	<dialog id="pgds-review-dialog" class="pgds-modal" aria-labelledby="pgds-review-dialog-title">
		<h2 id="pgds-review-dialog-title" class="pgds-modal__title"></h2>
		<p class="pgds-muted" data-pgds-review-intro></p>
		<div class="pgds-review-quick" data-pgds-review-chips></div>
		<label class="pgds-review__label" for="pgds-review-reason">Lý do <span class="pgds-review__req">*</span></label>
		<textarea class="pgds-review__textarea" id="pgds-review-reason" required></textarea>
		<div class="pgds-modal__foot">
			<button type="button" class="pgds-btn" data-pgds-dialog-close>Hủy</button>
			<button type="button" class="pgds-btn pgds-btn-danger" data-pgds-review-confirm disabled></button>
		</div>
	</dialog>
	<?php
}
add_action( 'admin_footer-post.php', 'pgds_render_review_dialog' );

/**
 * Load the review script and styles on the article editor.
 *
 * @param string $hook Admin page.
 */
function pgds_enqueue_editor_review( $hook ) {
	if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
		return;
	}
	$screen = get_current_screen();
	if ( ! $screen || 'post' !== $screen->post_type ) {
		return;
	}

	$base = get_template_directory() . '/assets/admin/';
	$uri  = get_template_directory_uri() . '/assets/admin/';
	wp_enqueue_style( 'pgds-editor-review', $uri . 'editor-review.css', array( 'pgds-admin-shell' ), (string) filemtime( $base . 'editor-review.css' ) );
	wp_enqueue_script( 'pgds-editor-review', $uri . 'editor-review.js', array(), (string) filemtime( $base . 'editor-review.js' ), array( 'in_footer' => true ) );

	$messages = array();
	foreach ( array( 'approve', 'return', 'unpublish', 'pgds_workflow_reason_required', 'pgds_workflow_invalid_state', 'pgds_workflow_invalid_date', 'pgds_workflow_past_date', 'pgds_pending_incomplete', 'pgds_video_requires_youtube', 'pgds_article_category_required' ) as $key ) {
		$messages[ $key ] = pgds_workflow_result_message( $key );
	}
	wp_add_inline_script(
		'pgds-editor-review',
		'window.pgdsEditorReview = ' . wp_json_encode(
			array(
				'panels'   => pgds_trimmed_editor_panels( pgds_user_workflow_role() ),
				'messages' => $messages,
			)
		) . ';',
		'before'
	);
}
add_action( 'admin_enqueue_scripts', 'pgds_enqueue_editor_review' );
