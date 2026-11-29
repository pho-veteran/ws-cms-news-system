<?php
/**
 * Two-step review on native statuses plus post meta (admin redesign plan, section 4).
 *
 * WordPress keeps owning the statuses: `draft`, `pending`, `future`, `publish`, `trash`.
 * The newsroom steps in between are post meta written only by reviewers:
 *
 *   Bị trả lại      draft   + _pgds_return_note, _pgds_returned_by, _pgds_returned_at
 *   Chờ xuất bản    pending + _pgds_approved_by, _pgds_approved_at
 *   Giờ đăng đề xuất          _pgds_proposed_date (site-local "Y-m-d H:i:s", never post_date)
 *   Gỡ xuống        draft   + _pgds_unpublished_note, _pgds_unpublished_by, _pgds_unpublished_at
 *
 * The `_at` stamps are GMT "Y-m-d H:i:s"; `_pgds_returned_at` and `_pgds_unpublished_at` are
 * protected, unregistered meta written only by the handlers below.
 *
 * Reviewers (`pgds_review_posts`: editors and administrators) approve, return and take down
 * articles through admin-post.php. Publishing and scheduling stay on the native Gutenberg
 * buttons, which only accounts with `publish_posts` (administrators) see.
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Workflow meta keys and their REST types.
 *
 * @return array<string,string>
 */
function pgds_workflow_meta_keys() {
	return array(
		'_pgds_return_note'      => 'string',
		'_pgds_returned_by'      => 'integer',
		'_pgds_approved_by'      => 'integer',
		'_pgds_approved_at'      => 'string',
		'_pgds_proposed_date'    => 'string',
		'_pgds_unpublished_note' => 'string',
		'_pgds_unpublished_by'   => 'integer',
	);
}

/**
 * Normalize a proposed publication time to the site-local `Y-m-d H:i:s` format.
 *
 * Accepts the `datetime-local` input format (`Y-m-d\TH:i`) and the stored format.
 *
 * @param mixed $value Raw value.
 * @return string Normalized value, or an empty string when it is not a valid time.
 */
function pgds_normalize_proposed_date( $value ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	if ( '' === $value ) {
		return '';
	}

	foreach ( array( 'Y-m-d\TH:i', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s' ) as $format ) {
		$date = DateTimeImmutable::createFromFormat( '!' . $format, $value, wp_timezone() );
		if ( $date && $date->format( $format ) === $value ) {
			return $date->format( 'Y-m-d H:i:s' );
		}
	}

	return '';
}

/**
 * Sanitize one workflow meta value by type.
 *
 * @param mixed  $value    Raw value.
 * @param string $meta_key Meta key.
 * @return mixed
 */
function pgds_sanitize_workflow_meta( $value, $meta_key ) {
	switch ( $meta_key ) {
		case '_pgds_return_note':
		case '_pgds_unpublished_note':
			return sanitize_textarea_field( (string) $value );
		case '_pgds_proposed_date':
			return pgds_normalize_proposed_date( $value );
		case '_pgds_approved_at':
			return sanitize_text_field( (string) $value );
		default:
			return absint( $value );
	}
}

/**
 * Register the workflow meta. Only reviewers may write it, on every path that checks
 * meta capabilities (REST, the custom-fields box).
 */
function pgds_register_workflow_meta() {
	foreach ( pgds_workflow_meta_keys() as $key => $type ) {
		register_post_meta(
			'post',
			$key,
			array(
				'type'              => $type,
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'pgds_sanitize_workflow_meta',
				'auth_callback'     => static function ( $allowed, $meta_key, $post_id, $user_id ) {
					unset( $allowed, $meta_key );
					if ( ! user_can( $user_id, 'pgds_review_posts' ) ) {
						return false;
					}

					return $post_id ? user_can( $user_id, 'edit_post', $post_id ) : true;
				},
			)
		);
	}
}
add_action( 'init', 'pgds_register_workflow_meta' );

/**
 * Refuse workflow meta changes from non-reviewers before anything is saved.
 *
 * The block editor sends the whole `meta` object whenever one field changes, so a reporter's
 * save normally carries the workflow keys with their current (or empty) values. Those are
 * dropped as no-ops. A real change is rejected with 403 for the whole request, so a
 * reporter cannot mark their own article as approved through `/wp/v2/posts`.
 *
 * @param stdClass|WP_Error $prepared_post Prepared post.
 * @param WP_REST_Request   $request       REST request.
 * @return stdClass|WP_Error
 */
function pgds_rest_guard_workflow_meta( $prepared_post, $request ) {
	if ( is_wp_error( $prepared_post ) || ! $request->has_param( 'meta' ) || current_user_can( 'pgds_review_posts' ) ) {
		return $prepared_post;
	}

	$meta = $request->get_param( 'meta' );
	if ( ! is_array( $meta ) ) {
		return $prepared_post;
	}

	$post_id = absint( $request['id'] );
	$changed = false;
	foreach ( pgds_workflow_meta_keys() as $key => $type ) {
		if ( ! array_key_exists( $key, $meta ) ) {
			continue;
		}

		$stored   = $post_id ? get_post_meta( $post_id, $key, true ) : '';
		$supplied = null === $meta[ $key ] ? '' : $meta[ $key ];
		$same     = 'integer' === $type
			? absint( $stored ) === absint( $supplied )
			: (string) $stored === (string) $supplied;
		if ( ! $same ) {
			return new WP_Error(
				'pgds_workflow_meta_forbidden',
				'Chỉ biên tập viên hoặc quản trị viên mới thay đổi được trạng thái duyệt của bài.',
				array( 'status' => 403 )
			);
		}

		unset( $meta[ $key ] );
		$changed = true;
	}

	if ( $changed ) {
		$request->set_param( 'meta', $meta );
	}

	return $prepared_post;
}
add_filter( 'rest_pre_insert_post', 'pgds_rest_guard_workflow_meta', 5, 2 );

/**
 * Clear workflow flags that no longer describe the article, in one place.
 *
 * Runs for every save, including saves that keep the status: an author editing an approved
 * article sends it back to the reviewer (the approval no longer matches the text).
 *
 * @param string  $new_status New status.
 * @param string  $old_status Old status.
 * @param WP_Post $post       Post.
 */
function pgds_workflow_transition( $new_status, $old_status, $post ) {
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
		return;
	}

	$approval = array( '_pgds_approved_by', '_pgds_approved_at', '_pgds_proposed_date' );
	$returned = array( '_pgds_return_note', '_pgds_returned_by', '_pgds_returned_at' );
	$taken    = array( '_pgds_unpublished_note', '_pgds_unpublished_by', '_pgds_unpublished_at' );
	$clear    = array();

	if ( $new_status === $old_status ) {
		if ( 'pending' === $new_status && get_current_user_id() && ! current_user_can( 'pgds_review_posts' ) ) {
			$clear = $approval;
		}
	} elseif ( 'pending' === $new_status ) {
		// A new or repeated submission starts the review from scratch.
		$clear = array_merge( $approval, $returned, $taken );
	} elseif ( 'draft' === $new_status ) {
		// Return and take-down handlers write their own reason right after this transition.
		$clear = array_merge( $approval, $returned, $taken );
	} elseif ( in_array( $new_status, array( 'publish', 'future' ), true ) ) {
		// The approval is kept as a record; the proposal is now the real post date.
		$clear = array_merge( array( '_pgds_proposed_date' ), $returned, $taken );
	}

	foreach ( $clear as $key ) {
		delete_post_meta( $post->ID, $key );
	}
}
add_action( 'transition_post_status', 'pgds_workflow_transition', 10, 3 );

/**
 * Check that the current user may review this article.
 *
 * @param int $post_id Post ID.
 * @return WP_Post|WP_Error
 */
function pgds_workflow_reviewable_post( $post_id ) {
	$post = get_post( absint( $post_id ) );
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
		return new WP_Error( 'pgds_workflow_missing_post', 'Không tìm thấy bài viết.', array( 'status' => 404 ) );
	}
	if ( ! current_user_can( 'pgds_review_posts' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error( 'pgds_workflow_forbidden', 'Bạn không có quyền duyệt bài này.', array( 'status' => 403 ) );
	}

	return $post;
}

/**
 * Clean a required reason.
 *
 * @param mixed $reason Raw reason.
 * @return string|WP_Error
 */
function pgds_workflow_reason( $reason ) {
	$reason = sanitize_textarea_field( is_scalar( $reason ) ? (string) $reason : '' );
	if ( '' === trim( $reason ) ) {
		return new WP_Error( 'pgds_workflow_reason_required', 'Cần ghi lý do để tác giả biết phải sửa gì.', array( 'status' => 400 ) );
	}

	return trim( $reason );
}

/**
 * Add a post-level Note so the author sees the reason inside the editor.
 *
 * @param int    $post_id Post ID.
 * @param string $text    Note text.
 * @return int Comment ID, or 0 on failure.
 */
function pgds_workflow_add_note( $post_id, $text ) {
	$user = wp_get_current_user();

	return (int) wp_insert_comment(
		array(
			'comment_post_ID'      => $post_id,
			'comment_type'         => 'note',
			'comment_content'      => $text,
			'comment_parent'       => 0,
			'comment_approved'     => '0', // Open thread, as the editor creates it.
			'user_id'              => $user->ID,
			'comment_author'       => $user->display_name,
			'comment_author_email' => $user->user_email,
		)
	);
}

/**
 * Attach a Note to the first block of the content, as Gutenberg does for a block note.
 *
 * Gutenberg lists a note without a block as "Original block deleted". Anchoring the reason
 * to the first block keeps it at the top of the article with a normal thread.
 *
 * @param string $content Post content.
 * @param int    $note_id Note (comment) ID.
 * @return string Content, unchanged when it has no block to anchor to.
 */
function pgds_workflow_anchor_note( $content, $note_id ) {
	if ( ! $note_id || ! has_blocks( $content ) ) {
		return $content;
	}

	$blocks = parse_blocks( $content );
	foreach ( $blocks as $index => $block ) {
		if ( empty( $block['blockName'] ) ) {
			continue;
		}
		$metadata = isset( $block['attrs']['metadata'] ) && is_array( $block['attrs']['metadata'] ) ? $block['attrs']['metadata'] : array();
		$ids      = isset( $metadata['noteId'] ) ? array_map( 'intval', (array) $metadata['noteId'] ) : array();
		$ids[]    = (int) $note_id;

		$metadata['noteId']                    = array_values( array_unique( $ids ) );
		$blocks[ $index ]['attrs']['metadata'] = $metadata;

		return serialize_blocks( $blocks );
	}

	return $content;
}

/**
 * Move an article to draft and record the reason as a Note on its first block.
 *
 * A never-published (pending) article goes back to a floating date: a date saved while it
 * waited, such as the proposed time QTV's editor pre-fills, must not carry into the next
 * review cycle (plan section 8, risk 5). A taken-down article keeps its publication date.
 *
 * @param WP_Post $post   Post.
 * @param string  $prefix "Trả bài" or "Gỡ bài".
 * @param string  $reason Reason.
 * @return true|WP_Error
 */
function pgds_workflow_move_to_draft_with_note( WP_Post $post, $prefix, $reason ) {
	$note_id = pgds_workflow_add_note( $post->ID, $prefix . ': ' . $reason );
	$update  = array(
		'ID'          => $post->ID,
		'post_status' => 'draft',
	);
	if ( 'pending' === $post->post_status ) {
		$update['post_date']     = current_time( 'mysql' );
		$update['post_date_gmt'] = '0000-00-00 00:00:00';
	}
	$content = pgds_workflow_anchor_note( $post->post_content, $note_id );
	if ( $content !== $post->post_content ) {
		$update['post_content'] = wp_slash( $content );
	}

	$result = wp_update_post( $update, true );
	if ( is_wp_error( $result ) ) {
		if ( $note_id ) {
			wp_delete_comment( $note_id, true );
		}
		return $result;
	}

	return true;
}

/**
 * Approve a pending article (Chờ duyệt → Chờ xuất bản), optionally with a proposed time.
 *
 * @param int    $post_id       Post ID.
 * @param string $proposed_date Optional site-local time, `Y-m-d\TH:i` or `Y-m-d H:i:s`.
 * @return true|WP_Error
 */
function pgds_workflow_approve( $post_id, $proposed_date = '' ) {
	$post = pgds_workflow_reviewable_post( $post_id );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( 'pending' !== $post->post_status ) {
		return new WP_Error( 'pgds_workflow_invalid_state', 'Chỉ duyệt được bài đang chờ duyệt.', array( 'status' => 409 ) );
	}

	$missing = pgds_pending_submission_errors_for_post( $post->ID );
	if ( $missing ) {
		$surface = pgds_get_editorial_classification( $post->ID )['surface'];
		return new WP_Error( 'pgds_pending_incomplete', pgds_pending_submission_message( $missing, $surface, true ), array( 'status' => 400 ) );
	}

	$publishable = pgds_validate_editorial_publish_post( $post->ID );
	if ( is_wp_error( $publishable ) ) {
		$surface = pgds_get_editorial_classification( $post->ID )['surface'];
		$code    = $publishable->get_error_code();
		return new WP_Error( $code, pgds_meta_feedback_messages( $surface )[ $code ] ?? 'Bài chưa đủ điều kiện xuất bản.', array( 'status' => 400 ) );
	}

	$date = '';
	if ( '' !== trim( (string) $proposed_date ) ) {
		$date = pgds_normalize_proposed_date( $proposed_date );
		if ( '' === $date ) {
			return new WP_Error( 'pgds_workflow_invalid_date', 'Giờ đăng đề xuất không hợp lệ.', array( 'status' => 400 ) );
		}
		$timestamp = ( new DateTimeImmutable( $date, wp_timezone() ) )->getTimestamp();
		if ( $timestamp <= time() ) {
			return new WP_Error( 'pgds_workflow_past_date', 'Giờ đăng đề xuất phải ở tương lai.', array( 'status' => 400 ) );
		}
	}

	update_post_meta( $post->ID, '_pgds_approved_by', get_current_user_id() );
	update_post_meta( $post->ID, '_pgds_approved_at', current_time( 'mysql', true ) );
	if ( $date ) {
		update_post_meta( $post->ID, '_pgds_proposed_date', $date );
	} else {
		delete_post_meta( $post->ID, '_pgds_proposed_date' );
	}

	/** Fires after a reviewer approved, returned or took down an article. */
	do_action( 'pgds_workflow_changed', $post->ID, 'approve' );

	return true;
}

/**
 * Return a pending article to its author with a reason (→ Bị trả lại).
 *
 * @param int    $post_id Post ID.
 * @param string $reason  Required reason.
 * @return true|WP_Error
 */
function pgds_workflow_return( $post_id, $reason ) {
	$post = pgds_workflow_reviewable_post( $post_id );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( 'pending' !== $post->post_status ) {
		return new WP_Error( 'pgds_workflow_invalid_state', 'Chỉ trả được bài đang chờ duyệt hoặc chờ xuất bản.', array( 'status' => 409 ) );
	}

	$reason = pgds_workflow_reason( $reason );
	if ( is_wp_error( $reason ) ) {
		return $reason;
	}

	$result = pgds_workflow_move_to_draft_with_note( $post, 'Trả bài', $reason );
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	update_post_meta( $post->ID, '_pgds_return_note', $reason );
	update_post_meta( $post->ID, '_pgds_returned_by', get_current_user_id() );
	// GMT time of the return: the notification time, unaffected by later saves or Notes.
	update_post_meta( $post->ID, '_pgds_returned_at', current_time( 'mysql', true ) );

	do_action( 'pgds_workflow_changed', $post->ID, 'return' );

	return true;
}

/**
 * Take a live or scheduled article off the site with a reason (→ Gỡ xuống).
 *
 * `wp_update_post()` fires `transition_post_status`, so the page cache is purged by the
 * pgds-cache-flush mu-plugin.
 *
 * @param int    $post_id Post ID.
 * @param string $reason  Required reason.
 * @return true|WP_Error
 */
function pgds_workflow_unpublish( $post_id, $reason ) {
	$post = pgds_workflow_reviewable_post( $post_id );
	if ( is_wp_error( $post ) ) {
		return $post;
	}
	if ( ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		return new WP_Error( 'pgds_workflow_invalid_state', 'Chỉ gỡ được bài đang hiển thị hoặc đã hẹn giờ.', array( 'status' => 409 ) );
	}

	$reason = pgds_workflow_reason( $reason );
	if ( is_wp_error( $reason ) ) {
		return $reason;
	}

	$result = pgds_workflow_move_to_draft_with_note( $post, 'Gỡ bài', $reason );
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	update_post_meta( $post->ID, '_pgds_unpublished_note', $reason );
	update_post_meta( $post->ID, '_pgds_unpublished_by', get_current_user_id() );
	update_post_meta( $post->ID, '_pgds_unpublished_at', current_time( 'mysql', true ) );

	do_action( 'pgds_workflow_changed', $post->ID, 'unpublish' );

	return true;
}

/**
 * Nonce action for one workflow button on one article.
 *
 * @param string $action  approve|return|unpublish.
 * @param int    $post_id Post ID.
 * @return string
 */
function pgds_workflow_nonce_action( $action, $post_id ) {
	return 'pgds_' . $action . '_' . absint( $post_id );
}

/**
 * Redirect back after a workflow request.
 *
 * @param string $location URL.
 */
function pgds_workflow_redirect( $location ) {
	wp_safe_redirect( $location );
	exit;
}

/**
 * Handle one admin-post.php workflow request.
 *
 * @param string $action approve|return|unpublish.
 */
function pgds_handle_workflow_request( $action ) {
	$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
	$nonce   = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
	if ( ! $post_id || ! wp_verify_nonce( $nonce, pgds_workflow_nonce_action( $action, $post_id ) ) ) {
		wp_die( esc_html( 'Liên kết đã hết hạn. Hãy tải lại trang rồi thử lại.' ), '', array( 'response' => 403, 'back_link' => true ) );
	}

	switch ( $action ) {
		case 'approve':
			$date   = isset( $_POST['pgds_proposed_date'] ) ? sanitize_text_field( wp_unslash( $_POST['pgds_proposed_date'] ) ) : '';
			$result = pgds_workflow_approve( $post_id, $date );
			break;
		case 'return':
			$reason = isset( $_POST['pgds_reason'] ) ? wp_unslash( $_POST['pgds_reason'] ) : '';
			$result = pgds_workflow_return( $post_id, $reason );
			break;
		case 'unpublish':
			$reason = isset( $_POST['pgds_reason'] ) ? wp_unslash( $_POST['pgds_reason'] ) : '';
			$result = pgds_workflow_unpublish( $post_id, $reason );
			break;
		default:
			$result = new WP_Error( 'pgds_workflow_unknown_action', '', array( 'status' => 400 ) );
	}

	if ( is_wp_error( $result ) && 403 === (int) ( $result->get_error_data()['status'] ?? 0 ) ) {
		wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403, 'back_link' => true ) );
	}

	$redirect = wp_get_referer();
	$redirect = $redirect ? $redirect : admin_url( 'edit.php?post_type=post' );
	$redirect = remove_query_arg( array( 'pgds_workflow', 'pgds_workflow_error', 'pgds_workflow_post' ), $redirect );
	$redirect = add_query_arg(
		is_wp_error( $result )
			? array(
				'pgds_workflow_error' => $result->get_error_code(),
				'pgds_workflow_post'  => $post_id,
			)
			: array(
				'pgds_workflow'      => $action,
				'pgds_workflow_post' => $post_id,
			),
		$redirect
	);

	pgds_workflow_redirect( $redirect );
}

add_action( 'admin_post_pgds_approve', static function () {
	pgds_handle_workflow_request( 'approve' );
} );
add_action( 'admin_post_pgds_return', static function () {
	pgds_handle_workflow_request( 'return' );
} );
add_action( 'admin_post_pgds_unpublish', static function () {
	pgds_handle_workflow_request( 'unpublish' );
} );

/**
 * User-facing result of a workflow request, keyed by action or error code.
 *
 * @param string $key Action or error code.
 * @return string
 */
function pgds_workflow_result_message( $key ) {
	$messages = array(
		'approve'                       => 'Đã duyệt bài. Bài chuyển sang Chờ xuất bản.',
		'return'                        => 'Đã trả bài cho tác giả kèm lý do.',
		'unpublish'                     => 'Đã gỡ bài khỏi trang.',
		'pgds_workflow_reason_required' => 'Chưa thực hiện. Cần ghi lý do.',
		'pgds_workflow_invalid_state'   => 'Chưa thực hiện. Trạng thái bài đã thay đổi, hãy tải lại trang.',
		'pgds_workflow_invalid_date'    => 'Chưa duyệt. Giờ đăng đề xuất không hợp lệ.',
		'pgds_workflow_past_date'       => 'Chưa duyệt. Giờ đăng đề xuất phải ở tương lai.',
		'pgds_pending_incomplete'       => 'Chưa duyệt. Bài còn thiếu tít, sa-pô, nội dung hoặc chuyên mục.',
		'pgds_video_requires_youtube'   => 'Chưa duyệt. Bài Video cần có video YouTube hợp lệ.',
		'pgds_article_category_required' => 'Chưa duyệt. Bài cần chuyên mục chính hợp lệ.',
	);

	return $messages[ $key ] ?? 'Chưa thực hiện được thao tác.';
}

/**
 * Show the result of the last workflow request.
 */
function pgds_workflow_admin_notice() {
	if ( isset( $_GET['pgds_workflow'] ) ) {
		$key  = sanitize_key( wp_unslash( $_GET['pgds_workflow'] ) );
		$type = 'success';
	} elseif ( isset( $_GET['pgds_workflow_error'] ) ) {
		$key  = sanitize_key( wp_unslash( $_GET['pgds_workflow_error'] ) );
		$type = 'error';
	} else {
		return;
	}

	printf(
		'<div class="notice notice-%1$s is-dismissible" role="%2$s"><p>%3$s</p></div>',
		esc_attr( $type ),
		'error' === $type ? 'alert' : 'status',
		esc_html( pgds_workflow_result_message( $key ) )
	);
}
add_action( 'admin_notices', 'pgds_workflow_admin_notice' );

/* ===========================================================================
 * Live articles edited without `publish_posts` (plan risk 2, Phase 0 notes section 4).
 * ======================================================================== */

/**
 * Let Gutenberg label the primary button "Save" on a live article an editor can update.
 *
 * Gutenberg shows "Submit for Review" and saves `pending` whenever the REST response lacks
 * the `wp:action-publish` link, even for a published article. Editors keep
 * `edit_published_posts` (D4), so the link is added for articles that are already live or
 * scheduled; pgds_rest_keep_live_status() then accepts the unchanged status.
 *
 * @param WP_REST_Response $response Response.
 * @param WP_Post          $post     Post.
 * @param WP_REST_Request  $request  Request.
 * @return WP_REST_Response
 */
function pgds_rest_live_post_publish_link( $response, $post, $request ) {
	if ( 'edit' !== $request['context'] || ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		return $response;
	}
	if ( current_user_can( 'publish_posts' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
		return $response;
	}

	$links = $response->get_links();
	if ( empty( $links['https://api.w.org/action-publish'] ) ) {
		$response->add_link( 'https://api.w.org/action-publish', rest_url( rest_get_route_for_post( $post ) ) );
	}

	return $response;
}
add_filter( 'rest_prepare_post', 'pgds_rest_live_post_publish_link', 10, 3 );

/**
 * Accept an editor's update of a live article and refuse pulling it back into review.
 *
 * Core rejects `status=publish` from a user without `publish_posts` even when the article is
 * already published, so a repeated status is removed before core checks it. Moving a live
 * article to `pending` is refused: taking an article down goes through "Gỡ bài" with a reason.
 *
 * @param WP_REST_Response|WP_Error|null $response Response so far.
 * @param array                          $handler  Route handler.
 * @param WP_REST_Request                $request  Request.
 * @return WP_REST_Response|WP_Error|null
 */
function pgds_rest_keep_live_status( $response, $handler, $request ) {
	unset( $handler );

	if ( null !== $response || ! in_array( $request->get_method(), array( 'POST', 'PUT', 'PATCH' ), true ) || ! $request->has_param( 'status' ) ) {
		return $response;
	}
	if ( ! preg_match( '#^/wp/v2/posts/(\d+)$#', (string) $request->get_route(), $matches ) ) {
		return $response;
	}

	$post = get_post( (int) $matches[1] );
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || ! in_array( $post->post_status, array( 'publish', 'future' ), true ) ) {
		return $response;
	}
	if ( current_user_can( 'publish_posts' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
		return $response;
	}

	$status = sanitize_key( (string) $request->get_param( 'status' ) );
	if ( $status === $post->post_status ) {
		$request->offsetUnset( 'status' );
		return $response;
	}
	if ( 'pending' === $status ) {
		return new WP_Error(
			'pgds_live_post_to_pending',
			'Bài đang hiển thị không chuyển về Chờ duyệt được. Dùng "Gỡ bài" nếu cần rút bài khỏi trang.',
			array( 'status' => 403 )
		);
	}

	return $response;
}
add_filter( 'rest_request_before_callbacks', 'pgds_rest_keep_live_status', 10, 3 );
