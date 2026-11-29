<?php
/**
 * Editor configuration and the review controls of the PGDS meta box (EPIC #61, Phase 4).
 *
 * The block editor stays WordPress's own (plan section 2, D2; its look follows the mockup since D14, see
 * editor-mockup.php). This module only:
 * - limits the insertable blocks per article type (`allowed_block_types_all`), keeping
 *   every block the five E-magazine patterns use, and offers those patterns on E-magazine
 *   articles only;
 * - removes the native panels a PGDS field already covers (Categories, excerpt, post format)
 *   for every role, and trims panels the newsroom does not use (Discussion, Template) for PV and BTV;
 * - adds "Đã duyệt", "Thời gian xuất bản" / "Giờ đăng đề xuất" and the "Duyệt bài",
 *   "Trả bài…", "Gỡ bài…" buttons to the PGDS meta box. The buttons submit forms printed in
 *   the admin footer, outside Gutenberg's meta-box form, to the Phase 1 handlers
 *   (`admin-post.php?action=pgds_approve|pgds_return|pgds_unpublish`), which check the nonce
 *   and the capability; Trả bài and Gỡ bài ask for a required reason first;
 * - gives the reporter "Gửi cho" (`_pgds_assignee`) on new, draft and returned articles.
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
 * Every type gets the text, media, file, button, code and embed blocks, footnotes and synced
 * patterns (`core/block`); E-magazine adds the layout blocks its patterns are built from.
 * `core/freeform` keeps imported Classic content editable. Custom HTML (`core/html`) stays out.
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
		'core/video',
		'core/audio',
		'core/file',
		'core/embed',
		'core/table',
		'core/separator',
		'core/buttons',
		'core/button',
		'core/details',
		'core/footnotes',
		'core/preformatted',
		'core/code',
		'core/block',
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

/* ===========================================================================
 * E-magazine patterns: offered on E-magazine articles only.
 *
 * The block editor fetches patterns and pattern categories over REST
 * (`/wp/v2/block-patterns/patterns|categories`), without the edited post. The editor page
 * therefore tags those requests with an `X-PGDS-Surface` header (an apiFetch middleware);
 * the categories request WordPress preloads while rendering the editor page uses the page's
 * own surface. Anything that is not an E-magazine editor gets the lists without them.
 * ======================================================================== */

/**
 * Whether a pattern (registry entry or REST item) is one of the E-magazine patterns.
 *
 * @param array $pattern Pattern data with `name` and `categories`.
 * @return bool
 */
function pgds_is_emagazine_pattern( $pattern ) {
	$categories = isset( $pattern['categories'] ) ? (array) $pattern['categories'] : array();

	return in_array( 'pgds-emagazine', $categories, true ) || 0 === strpos( (string) ( $pattern['name'] ?? '' ), 'pgds/emagazine-' );
}

/**
 * Surface of the article editor page being rendered, or '' elsewhere.
 *
 * @return string
 */
function pgds_editor_page_surface() {
	if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
		return '';
	}
	$screen = get_current_screen();
	if ( ! $screen || 'post' !== $screen->base || 'post' !== $screen->post_type ) {
		return '';
	}
	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only context.

	return pgds_current_editorial_surface( $post_id );
}

/**
 * Surface a pattern request comes from: the editor's header, else the editor page itself.
 *
 * @param WP_REST_Request $request Request.
 * @return string
 */
function pgds_pattern_request_surface( WP_REST_Request $request ) {
	$header = (string) $request->get_header( 'x_pgds_surface' );
	if ( '' !== $header ) {
		return (string) pgds_sanitize_editorial_surface( $header );
	}

	return pgds_editor_page_surface();
}

/**
 * Drop the E-magazine patterns and their category from pattern REST responses outside
 * E-magazine articles.
 *
 * @param WP_REST_Response|WP_Error|mixed $response Response.
 * @param array                           $handler  Route handler.
 * @param WP_REST_Request                 $request  Request.
 * @return WP_REST_Response|WP_Error|mixed
 */
function pgds_filter_pattern_rest_response( $response, $handler, $request ) {
	unset( $handler );
	if ( ! $request instanceof WP_REST_Request || ! $response instanceof WP_REST_Response || $response->is_error() ) {
		return $response;
	}
	$route = untrailingslashit( $request->get_route() );
	if ( ! in_array( $route, array( '/wp/v2/block-patterns/patterns', '/wp/v2/block-patterns/categories' ), true ) ) {
		return $response;
	}
	if ( 'emagazine' === pgds_pattern_request_surface( $request ) ) {
		return $response;
	}
	$data = $response->get_data();
	if ( ! is_array( $data ) ) {
		return $response;
	}
	$is_categories = '/wp/v2/block-patterns/categories' === $route;
	$response->set_data(
		array_values(
			array_filter(
				$data,
				static function ( $item ) use ( $is_categories ) {
					if ( ! is_array( $item ) ) {
						return true;
					}
					return $is_categories ? 'pgds-emagazine' !== ( $item['name'] ?? '' ) : ! pgds_is_emagazine_pattern( $item );
				}
			)
		)
	);

	return $response;
}
add_filter( 'rest_request_after_callbacks', 'pgds_filter_pattern_rest_response', 10, 3 );

/**
 * Same rule for patterns handed to the editor in its settings.
 *
 * @param array                   $settings Editor settings.
 * @param WP_Block_Editor_Context $context  Editor context.
 * @return array
 */
function pgds_filter_pattern_editor_settings( $settings, $context ) {
	if ( ! $context instanceof WP_Block_Editor_Context || ! $context->post instanceof WP_Post || 'post' !== $context->post->post_type ) {
		return $settings;
	}
	if ( 'emagazine' === pgds_current_editorial_surface( (int) $context->post->ID ) ) {
		return $settings;
	}
	foreach ( array( '__experimentalBlockPatterns', '__experimentalAdditionalBlockPatterns' ) as $key ) {
		if ( isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ) {
			$settings[ $key ] = array_values( array_filter( $settings[ $key ], static fn( $pattern ) => ! is_array( $pattern ) || ! pgds_is_emagazine_pattern( $pattern ) ) );
		}
	}
	foreach ( array( '__experimentalBlockPatternCategories', '__experimentalAdditionalBlockPatternCategories' ) as $key ) {
		if ( isset( $settings[ $key ] ) && is_array( $settings[ $key ] ) ) {
			$settings[ $key ] = array_values( array_filter( $settings[ $key ], static fn( $category ) => ! is_array( $category ) || 'pgds-emagazine' !== ( $category['name'] ?? '' ) ) );
		}
	}

	return $settings;
}
add_filter( 'block_editor_settings_all', 'pgds_filter_pattern_editor_settings', 10, 2 );

/**
 * Editor panels removed from the article editor.
 *
 * Every role loses the native panels that duplicate a PGDS meta-box field (one control per
 * field): Categories, because "Loại nội dung" + "Chuyên mục bài viết" write `categories`
 * and `_pgds_primary_cat` together, and the excerpt, because Sa-pô is the summary the theme
 * renders (pgds_excerpt_from_sapo() hands it to feeds and REST). PV and BTV also lose
 * Discussion and Template, which the newsroom does not use.
 *
 * @param string $role qtv|btv|pv.
 * @return string[]
 */
function pgds_trimmed_editor_panels( $role ) {
	$duplicates = array( 'taxonomy-panel-category', 'post-excerpt' );
	return 'qtv' === $role ? $duplicates : array_merge( $duplicates, array( 'discussion-panel', 'template' ) );
}

/**
 * Hide the native post-format selector on the article editor.
 *
 * "Loại nội dung" already says whether a post is a Video or an E-magazine; nothing in the
 * theme reads the post format. The setting only drops the editor control, so the REST
 * `format` field and the theme support stay as they were.
 *
 * @param array                   $settings Editor settings.
 * @param WP_Block_Editor_Context $context  Editor context.
 * @return array
 */
function pgds_disable_post_format_control( $settings, $context ) {
	if ( isset( $context->post ) && $context->post instanceof WP_Post && 'post' === $context->post->post_type ) {
		$settings['disablePostFormats'] = true;
	}
	return $settings;
}
add_filter( 'block_editor_settings_all', 'pgds_disable_post_format_control', 10, 2 );

/**
 * Give feeds, REST and search a sa-pô instead of an auto-trimmed body when no excerpt exists.
 *
 * The native excerpt panel is removed (pgds_trimmed_editor_panels()), so Sa-pô is the one
 * summary editors write. Runs before wp_trim_excerpt() (priority 10), which leaves a
 * non-empty excerpt untouched. A hand-written post_excerpt still wins.
 *
 * @param string       $excerpt Raw excerpt.
 * @param WP_Post|null $post    Post.
 * @return string
 */
function pgds_excerpt_from_sapo( $excerpt, $post = null ) {
	if ( '' !== trim( (string) $excerpt ) || ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
		return $excerpt;
	}
	$sapo = trim( (string) get_post_meta( $post->ID, '_pgds_sapo', true ) );
	return '' !== $sapo ? $sapo : $excerpt;
}
add_filter( 'get_the_excerpt', 'pgds_excerpt_from_sapo', 9, 2 );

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
 * Copy of the reason dialogs (mockup editor.js, `a.reason`).
 *
 * @return array<string,array{title:string,intro:string,confirm:string,placeholder:string,chips:string[]}>
 */
function pgds_review_reason_copy() {
	return array(
		'return'    => array(
			'title'       => 'Trả bài cho tác giả',
			'intro'       => 'Tác giả sẽ thấy lý do ngay đầu bài và ở tab Trao đổi.',
			'confirm'     => 'Trả bài',
			'placeholder' => 'Cần sửa gì để bài được duyệt?',
			'chips'       => array( 'Thiếu nguồn ảnh', 'Sa-pô quá dài', 'Cần kiểm tra lại số liệu', 'Tít chưa rõ ý', 'Sai chính tả' ),
		),
		'unpublish' => array(
			'title'       => 'Gỡ bài khỏi trang',
			'intro'       => 'Bài rời khỏi trang chủ và chuyên mục ngay. QTV có thể xuất bản lại.',
			'confirm'     => 'Gỡ bài',
			'placeholder' => 'Vì sao gỡ bài?',
			'chips'       => array( 'Sai thông tin', 'Vi phạm bản quyền ảnh', 'Theo yêu cầu của nhân vật', 'Trùng bài' ),
		),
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

/*
 * "Gửi cho" uses the rules of admin-articles.php: the candidates are
 * pgds_assignable_reviewers() (workflow role BTV, so administrators are left out) and every
 * stored value goes through pgds_sanitize_assignee(). The meta box is the reporter's path;
 * REST writes are limited by the `_pgds_assignee` auth_callback there.
 */

/**
 * Whether the current user gets "Gửi cho" on an article: PV, on new, draft and returned ones.
 *
 * @param WP_Post $post Post.
 * @return bool
 */
function pgds_review_shows_assignee( WP_Post $post ) {
	return 'post' === $post->post_type
		&& 'pv' === pgds_user_workflow_role()
		&& current_user_can( 'edit_post', $post->ID )
		&& ( 'auto-draft' === $post->post_status || in_array( pgds_article_status_of( $post ), array( 'draft', 'returned' ), true ) );
}

/**
 * Whether the reporter's meta-box save may write "Gửi cho" on an article.
 *
 * The select is shown on new, draft and returned articles. Gutenberg saves the meta boxes
 * after the post itself, so when the reporter picks an editor and presses "Gửi để duyệt" the
 * save arrives with the article already pending: that status is accepted too. Approved,
 * scheduled and published articles are not.
 *
 * @param WP_Post $post Post.
 * @return bool
 */
function pgds_review_accepts_assignee( WP_Post $post ) {
	return 'post' === $post->post_type
		&& 'pv' === pgds_user_workflow_role()
		&& current_user_can( 'edit_post', $post->ID )
		&& in_array( pgds_article_status_of( $post ), array( 'draft', 'returned', 'pending' ), true );
}

/**
 * "Gửi cho" section of the reporter (mockup editor.js, `showAssignee`).
 *
 * @param WP_Post $post Post.
 */
function pgds_render_assignee_control( WP_Post $post ) {
	$current = pgds_sanitize_assignee( get_post_meta( $post->ID, '_pgds_assignee', true ) );
	?>
	<section class="pgds-review" data-pgds-assignee aria-labelledby="pgds-assignee-title">
		<h3 class="pgds-review__title" id="pgds-assignee-title">Gửi cho</h3>
		<div class="pgds-review__field">
			<label class="pgds-review__label" for="pgds-assignee">Biên tập viên nhận bài</label>
			<input type="hidden" name="pgds_assignee_present" value="1">
			<select class="pgds-review__select" id="pgds-assignee" name="pgds_assignee" aria-describedby="pgds-assignee-help">
				<option value="0"<?php selected( 0, $current ); ?>>Ban biên tập (BTV nào trực cũng nhận)</option>
				<?php foreach ( pgds_assignable_reviewers() as $user ) : ?>
					<option value="<?php echo (int) $user->ID; ?>"<?php selected( (int) $user->ID, $current ); ?>><?php echo esc_html( $user->display_name ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="pgds-review__help" id="pgds-assignee-help">Người nhận thấy bài ở bộ lọc “Gửi cho tôi”. Để mặc định thì BTV nào trực cũng nhận.</p>
		</div>
	</section>
	<?php
}

/**
 * Save "Gửi cho" with the PGDS meta box (same nonce as the rest of the box).
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post.
 */
function pgds_save_review_assignee( $post_id, $post ) {
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
		return;
	}
	if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below.
	if ( empty( $_POST['pgds_assignee_present'] ) || ! isset( $_POST['pgds_meta_nonce'], $_POST['pgds_assignee'] ) ) {
		return;
	}
	$nonce = sanitize_text_field( wp_unslash( $_POST['pgds_meta_nonce'] ) );
	if ( ! wp_verify_nonce( $nonce, 'pgds_meta_save' ) || ! pgds_review_accepts_assignee( $post ) ) {
		return;
	}
	$assignee = pgds_sanitize_assignee( sanitize_text_field( wp_unslash( $_POST['pgds_assignee'] ) ) );
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	update_post_meta( $post_id, '_pgds_assignee', $assignee );
}
add_action( 'save_post', 'pgds_save_review_assignee', 20, 2 );

/**
 * Check icon of the "Duyệt bài" button (mockup `icon('check', 16)`).
 *
 * @return string
 */
function pgds_review_check_icon() {
	return '<svg class="pgds-i" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12l5 5 9-10"/></svg>';
}

/**
 * Render the PGDS sections at the top of the meta box: "Gửi cho" for PV, the review section
 * for BTV and QTV.
 *
 * @param WP_Post $post Post.
 */
function pgds_render_review_controls( WP_Post $post ) {
	if ( pgds_review_shows_assignee( $post ) ) {
		pgds_render_assignee_control( $post );
		return;
	}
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
	// Only BTV approving a pending article edits the proposal; everyone else reads it, and QTV moves the time in the native Publish control (D11).
	$editable = $actions['approve'];
	// A scheduled article has no proposal any more (it became the post date): show that date as "Hẹn giờ".
	$scheduled = 'future' === $status;
	$at        = $scheduled || '' !== $proposed;
	if ( $scheduled ) {
		$value = str_replace( ' ', 'T', substr( (string) $post->post_date, 0, 16 ) );
	} else {
		$value = $proposed ? str_replace( ' ', 'T', substr( $proposed, 0, 16 ) ) : wp_date( 'Y-m-d\TH:i', time() + DAY_IN_SECONDS );
	}
	$readonly = $editable ? '' : ' readonly';
	?>
	<section class="pgds-review" data-pgds-review data-post="<?php echo (int) $post->ID; ?>" aria-labelledby="pgds-review-title">
		<h3 class="pgds-review__title" id="pgds-review-title">Thời gian xuất bản</h3>
		<div class="pgds-review__field">
			<label class="pgds-review__label" for="pgds-review-approved">Đã duyệt</label>
			<input class="pgds-review__input" id="pgds-review-approved" type="text" readonly value="<?php echo esc_attr( pgds_review_approved_text( $post->ID ) ); ?>">
		</div>
		<?php if ( $show ) : ?>
			<div class="pgds-review__when" role="radiogroup" aria-label="Thời gian xuất bản"<?php echo $editable ? '' : ' aria-readonly="true" data-pgds-readonly'; ?>>
				<label><input type="radio" name="pgds_review_when" value="now"<?php checked( ! $at ); ?>> Ngay khi QTV xuất bản</label>
				<label><input type="radio" name="pgds_review_when" value="at"<?php checked( $at ); ?>> Hẹn giờ</label>
			</div>
			<div class="pgds-review__field" data-pgds-review-at<?php echo $at ? '' : ' hidden'; ?>>
				<label class="pgds-review__label" for="pgds-review-proposed"><?php echo $scheduled ? 'Giờ đăng đã hẹn' : 'Giờ đăng đề xuất'; ?></label>
				<input class="pgds-review__input" id="pgds-review-proposed" type="datetime-local" value="<?php echo esc_attr( $value ); ?>"<?php echo $readonly; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attribute. ?>>
			</div>
			<?php if ( $scheduled ) : ?>
				<p class="pgds-review__help">Bài đã lên lịch. QTV đổi giờ đăng ở mục Xuất bản của trình soạn thảo.</p>
			<?php else : ?>
				<p class="pgds-review__help">BTV đề xuất giờ đăng khi duyệt. Bài chỉ lên lịch khi QTV bấm “Lên lịch”; ngày đề xuất được điền sẵn vào ngày đăng của bài.</p>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( in_array( true, $actions, true ) ) : ?>
			<div class="pgds-review__actions">
				<?php if ( $actions['return'] ) : ?>
					<button type="button" class="pgds-btn pgds-btn-sm pgds-btn-danger" data-pgds-review-action="return" aria-haspopup="dialog" aria-controls="pgds-review-dialog">Trả bài…</button>
				<?php endif; ?>
				<?php if ( $actions['unpublish'] ) : ?>
					<button type="button" class="pgds-btn pgds-btn-sm pgds-btn-danger" data-pgds-review-action="unpublish" aria-haspopup="dialog" aria-controls="pgds-review-dialog">Gỡ bài…</button>
				<?php endif; ?>
				<?php if ( $actions['approve'] ) : ?>
					<button type="button" class="pgds-btn pgds-btn-sm pgds-btn-primary" data-pgds-review-action="approve"><?php echo pgds_review_check_icon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?> Duyệt bài</button>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</section>
	<?php
}

/**
 * Hidden fields every workflow form carries: handler, article, nonce, return address.
 *
 * @param string $action  approve|return|unpublish.
 * @param int    $post_id Post ID.
 */
function pgds_review_form_fields( $action, $post_id ) {
	printf( '<input type="hidden" name="action" value="%s">', esc_attr( 'pgds_' . $action ) );
	printf( '<input type="hidden" name="post_id" value="%d">', (int) $post_id );
	wp_nonce_field( pgds_workflow_nonce_action( $action, $post_id ), '_wpnonce', false );
	printf( '<input type="hidden" name="_wp_http_referer" value="%s">', esc_attr( admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' ) ) );
}

/**
 * The workflow forms of the edited article, printed in the admin footer: outside
 * Gutenberg's meta-box form (no nested forms) and before the footer scripts.
 *
 * "Duyệt bài" submits a hidden form; "Trả bài…" and "Gỡ bài…" open the reason dialog, whose
 * form posts the reason. An article is never both returnable and live, so one dialog serves.
 */
function pgds_render_review_forms() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'post' !== $screen->post_type || 'post' !== $screen->base || ! current_user_can( 'pgds_review_posts' ) ) {
		return;
	}
	$post = get_post();
	if ( ! $post instanceof WP_Post ) {
		return;
	}
	$actions = pgds_review_actions_for( $post );
	$url     = admin_url( 'admin-post.php' );
	if ( $actions['approve'] ) {
		?>
		<form id="pgds-review-approve-form" class="pgds-review-form" method="post" action="<?php echo esc_url( $url ); ?>" hidden>
			<?php pgds_review_form_fields( 'approve', $post->ID ); ?>
			<input type="hidden" name="pgds_proposed_date" value="">
		</form>
		<?php
	}
	$reason = $actions['return'] ? 'return' : ( $actions['unpublish'] ? 'unpublish' : '' );
	if ( ! $reason ) {
		return;
	}
	$copy = pgds_review_reason_copy()[ $reason ];
	?>
	<dialog id="pgds-review-dialog" class="pgds-modal pgds-review-dialog" aria-labelledby="pgds-review-dialog-title" aria-describedby="pgds-review-dialog-intro" data-pgds-review-dialog="<?php echo esc_attr( $reason ); ?>">
		<form class="pgds-review-form" method="post" action="<?php echo esc_url( $url ); ?>" data-pgds-review-form="<?php echo esc_attr( $reason ); ?>">
			<?php pgds_review_form_fields( $reason, $post->ID ); ?>
			<h2 id="pgds-review-dialog-title" class="pgds-modal__title"><?php echo esc_html( $copy['title'] ); ?></h2>
			<p class="pgds-muted" id="pgds-review-dialog-intro"><?php echo esc_html( $copy['intro'] ); ?></p>
			<div class="pgds-review-quick" data-pgds-review-chips>
				<?php foreach ( $copy['chips'] as $chip ) : ?>
					<button type="button" data-pgds-chip="<?php echo esc_attr( $chip ); ?>"><?php echo esc_html( $chip ); ?></button>
				<?php endforeach; ?>
			</div>
			<label class="pgds-review__label pgds-review__label--split" for="pgds-review-reason">Lý do <span class="pgds-review__req">*</span></label>
			<textarea class="pgds-review__textarea" id="pgds-review-reason" name="pgds_reason" required placeholder="<?php echo esc_attr( $copy['placeholder'] ); ?>"></textarea>
			<div class="pgds-modal__foot">
				<button type="button" class="pgds-btn" data-pgds-dialog-close>Hủy</button>
				<button type="submit" class="pgds-btn pgds-btn-danger" data-pgds-review-confirm disabled><?php echo esc_html( $copy['confirm'] ); ?></button>
			</div>
		</form>
	</dialog>
	<?php
}
add_action( 'admin_footer', 'pgds_render_review_forms' );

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

	// Tag the editor's pattern requests with the article type (see pgds_filter_pattern_rest_response()).
	wp_add_inline_script(
		'wp-api-fetch',
		sprintf(
			'( function () { var surface = %s; if ( ! window.wp || ! window.wp.apiFetch ) { return; } window.wp.apiFetch.use( function ( options, next ) { var target = String( options.path || options.url || "" ); if ( -1 !== target.indexOf( "block-patterns/" ) ) { options = Object.assign( {}, options, { headers: Object.assign( {}, options.headers, { "X-PGDS-Surface": surface } ) } ); } return next( options ); } ); } )();',
			wp_json_encode( pgds_editor_page_surface() )
		),
		'after'
	);

	$messages = array();
	foreach ( array( 'approve', 'return', 'unpublish', 'pgds_workflow_reason_required', 'pgds_workflow_invalid_state', 'pgds_workflow_invalid_date', 'pgds_workflow_past_date', 'pgds_pending_incomplete', 'pgds_video_requires_youtube', 'pgds_article_category_required' ) as $key ) {
		$messages[ $key ] = pgds_workflow_result_message( $key );
	}
	$messages['save_failed'] = 'Chưa lưu được bài nên thao tác chưa được thực hiện. Xem thông báo lỗi rồi thử lại.';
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
