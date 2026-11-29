<?php
/**
 * Newsroom status model shared by the sidebar, the article list and the newsroom page.
 *
 * Eight display statuses (plan section 4) are derived from the native status plus the
 * workflow meta written by editorial-workflow.php:
 *
 *   draft        draft,   no return note, no take-down note   (Đang viết)
 *   returned     draft  + _pgds_return_note                   (Bị trả lại)
 *   pending      pending, not approved                        (Chờ duyệt)
 *   ready        pending + _pgds_approved_by                  (Chờ xuất bản)
 *   future       future                                       (Hẹn giờ)
 *   publish      publish                                      (Đã xuất bản)
 *   unpublished  draft  + _pgds_unpublished_note              (Gỡ xuống)
 *   trash        trash                                        (Thùng rác)
 *
 * The same predicates feed the counts and the list queries, so a count always matches the
 * rows it links to.
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Display statuses in the fixed workflow order.
 *
 * @return array<string,array{label:string}>
 */
function pgds_article_statuses() {
	return array(
		'draft'       => array( 'label' => 'Đang viết' ),
		'returned'    => array( 'label' => 'Bị trả lại' ),
		'pending'     => array( 'label' => 'Chờ duyệt' ),
		'ready'       => array( 'label' => 'Chờ xuất bản' ),
		'future'      => array( 'label' => 'Hẹn giờ' ),
		'publish'     => array( 'label' => 'Đã xuất bản' ),
		'unpublished' => array( 'label' => 'Gỡ xuống' ),
		'trash'       => array( 'label' => 'Thùng rác' ),
	);
}

/**
 * Newsroom role of a user: qtv (administrator), btv (reviewer) or pv (reporter).
 *
 * @param int $user_id User ID; 0 for the current user.
 * @return string
 */
function pgds_user_workflow_role( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( user_can( $user_id, 'manage_options' ) ) {
		return 'qtv';
	}

	return user_can( $user_id, 'pgds_review_posts' ) ? 'btv' : 'pv';
}

/**
 * Status sub-menu entries of one role, in workflow order.
 *
 * @param string $role qtv|btv|pv.
 * @return string[]
 */
function pgds_status_tabs( $role ) {
	switch ( $role ) {
		case 'qtv':
			return array( 'draft', 'returned', 'pending', 'ready', 'future', 'publish', 'unpublished', 'trash' );
		case 'btv':
			return array( 'draft', 'returned', 'pending', 'ready', 'future', 'publish', 'unpublished' );
		default:
			return array( 'draft', 'returned', 'pending', 'ready', 'publish', 'trash' );
	}
}

/**
 * The queue each role lands on when opening "Bài viết": the one that needs them.
 *
 * @param string $role qtv|btv|pv.
 * @return string
 */
function pgds_default_status_tab( $role ) {
	$defaults = array(
		'qtv' => 'ready',
		'btv' => 'pending',
		'pv'  => 'draft',
	);

	return $defaults[ $role ] ?? 'draft';
}

/**
 * WP_Query arguments selecting one display status.
 *
 * @param string $status Display status key.
 * @return array{post_status:string,meta_query?:array}
 */
function pgds_article_status_query_args( $status ) {
	$filled = static function ( $key ) {
		return array(
			'key'     => $key,
			'value'   => '',
			'compare' => '!=',
		);
	};
	$empty  = static function ( $key ) {
		return array(
			'relation' => 'OR',
			array(
				'key'     => $key,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'   => $key,
				'value' => '',
			),
		);
	};
	$approved = array(
		'key'     => '_pgds_approved_by',
		'value'   => 0,
		'compare' => '>',
		'type'    => 'UNSIGNED',
	);
	$not_approved = array(
		'relation' => 'OR',
		array(
			'key'     => '_pgds_approved_by',
			'compare' => 'NOT EXISTS',
		),
		array(
			'key'     => '_pgds_approved_by',
			'value'   => 0,
			'compare' => '<=',
			'type'    => 'UNSIGNED',
		),
	);

	switch ( $status ) {
		case 'returned':
			return array(
				'post_status' => 'draft',
				'meta_query'  => array( $filled( '_pgds_return_note' ), $empty( '_pgds_unpublished_note' ) ),
			);
		case 'unpublished':
			return array(
				'post_status' => 'draft',
				'meta_query'  => array( $filled( '_pgds_unpublished_note' ) ),
			);
		case 'pending':
			return array(
				'post_status' => 'pending',
				'meta_query'  => array( $not_approved ),
			);
		case 'ready':
			return array(
				'post_status' => 'pending',
				'meta_query'  => array( $approved ),
			);
		case 'future':
		case 'publish':
		case 'trash':
			return array( 'post_status' => $status );
		case 'draft':
		default:
			return array(
				'post_status' => 'draft',
				'meta_query'  => array( $empty( '_pgds_return_note' ), $empty( '_pgds_unpublished_note' ) ),
			);
	}
}

/**
 * Display status of one article.
 *
 * @param int|WP_Post $post Post.
 * @return string Display status key, or '' for statuses outside the workflow (auto-draft, private).
 */
function pgds_article_status_of( $post ) {
	$post = get_post( $post );
	if ( ! $post instanceof WP_Post ) {
		return '';
	}

	switch ( $post->post_status ) {
		case 'draft':
			if ( '' !== (string) get_post_meta( $post->ID, '_pgds_unpublished_note', true ) ) {
				return 'unpublished';
			}
			return '' !== (string) get_post_meta( $post->ID, '_pgds_return_note', true ) ? 'returned' : 'draft';
		case 'pending':
			return absint( get_post_meta( $post->ID, '_pgds_approved_by', true ) ) > 0 ? 'ready' : 'pending';
		case 'future':
		case 'publish':
		case 'trash':
			return $post->post_status;
		default:
			return '';
	}
}

/**
 * Article counts per display status, scoped like the list: a reporter counts only their own
 * articles (plan D5).
 *
 * @param int $user_id User ID; 0 for the current user.
 * @return array<string,int>
 */
function pgds_article_status_counts( $user_id = 0 ) {
	global $wpdb;

	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	$author  = user_can( $user_id, 'edit_others_posts' ) ? 0 : $user_id;
	$key     = 'pgds_status_counts:' . $author . ':' . wp_cache_get_last_changed( 'posts' );
	$cached  = wp_cache_get( $key, 'post-queries' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$author_sql = $author ? $wpdb->prepare( ' AND p.post_author = %d', $author ) : '';
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- static SQL plus a prepared author clause.
	$rows = $wpdb->get_results(
		"SELECT p.post_status AS status,
			COALESCE( MAX( un.meta_value ), '' ) <> '' AS unpublished,
			COALESCE( MAX( rn.meta_value ), '' ) <> '' AS returned,
			COALESCE( MAX( CAST( ap.meta_value AS UNSIGNED ) ), 0 ) > 0 AS approved
		FROM {$wpdb->posts} p
		LEFT JOIN {$wpdb->postmeta} un ON un.post_id = p.ID AND un.meta_key = '_pgds_unpublished_note'
		LEFT JOIN {$wpdb->postmeta} rn ON rn.post_id = p.ID AND rn.meta_key = '_pgds_return_note'
		LEFT JOIN {$wpdb->postmeta} ap ON ap.post_id = p.ID AND ap.meta_key = '_pgds_approved_by'
		WHERE p.post_type = 'post'
			AND p.post_status IN ( 'draft', 'pending', 'future', 'publish', 'trash' ){$author_sql}
		GROUP BY p.ID, p.post_status",
		ARRAY_A
	);

	$counts = array_fill_keys( array_keys( pgds_article_statuses() ), 0 );
	foreach ( (array) $rows as $row ) {
		switch ( $row['status'] ) {
			case 'draft':
				$status = $row['unpublished'] ? 'unpublished' : ( $row['returned'] ? 'returned' : 'draft' );
				break;
			case 'pending':
				$status = $row['approved'] ? 'ready' : 'pending';
				break;
			default:
				$status = $row['status'];
		}
		++$counts[ $status ];
	}

	wp_cache_set( $key, $counts, 'post-queries', MINUTE_IN_SECONDS );

	return $counts;
}

/**
 * URL of the article list for one display status.
 *
 * @param string $status Display status key; '' for the role's default queue.
 * @param array  $args   Extra query arguments.
 * @return string
 */
function pgds_articles_url( $status = '', array $args = array() ) {
	$query = array( 'page' => 'pgds-articles' );
	if ( $status ) {
		$query['status'] = $status;
	}

	return add_query_arg( array_merge( $query, $args ), admin_url( 'admin.php' ) );
}
