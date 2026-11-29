<?php
/**
 * "Bài viết": the newsroom article list (admin redesign plan, section 6).
 *
 * One list per display status (editorial-status.php), filtered by article type, category,
 * author and "Gửi cho tôi". Each row shows the PV · BTV · QTV progress, the facts each role
 * needs, the SEO bar for reviewers and one action that opens the article, as in the mockup.
 * Duyệt, Trả bài and Gỡ bài live in the PGDS meta box of the editor (plan section 4), not on
 * the list. The row parts are shared with the Tòa soạn page (admin-newsroom.php).
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ===========================================================================
 * "Gửi cho": the editor a reporter addresses an article to (0 = the whole desk).
 * ======================================================================== */

/**
 * Keep only editors as assignees.
 *
 * @param mixed $value Raw user ID.
 * @return int
 */
function pgds_sanitize_assignee( $value ) {
	$user_id = absint( $value );

	return $user_id && 'btv' === pgds_user_workflow_role( $user_id ) ? $user_id : 0;
}

/**
 * Whether a user may write `_pgds_assignee` on an article over REST: they can edit it and they
 * are its author or a reviewer. The reporter's meta-box path (editor-review.php) is checked
 * there.
 *
 * @param int $user_id User ID.
 * @param int $post_id Post ID; 0 when the article is being created.
 * @return bool
 */
function pgds_user_can_write_assignee( $user_id, $post_id ) {
	$user_id = (int) $user_id;
	if ( ! $post_id ) {
		return user_can( $user_id, 'edit_posts' );
	}
	$post = get_post( $post_id );
	if ( ! $post || ! user_can( $user_id, 'edit_post', $post->ID ) ) {
		return false;
	}

	return (int) $post->post_author === $user_id || user_can( $user_id, 'pgds_review_posts' );
}

/**
 * Register `_pgds_assignee`: the author or a reviewer who may edit the article may address it.
 */
function pgds_register_assignee_meta() {
	register_post_meta(
		'post',
		'_pgds_assignee',
		array(
			'type'              => 'integer',
			'single'            => true,
			'default'           => 0,
			// Editor user IDs stay out of public reads: only `context=edit` responses carry the key.
			'show_in_rest'      => array(
				'schema' => array(
					'type'    => 'integer',
					'context' => array( 'edit' ),
				),
			),
			'sanitize_callback' => 'pgds_sanitize_assignee',
			'auth_callback'     => static function ( $allowed, $meta_key, $post_id, $user_id ) {
				unset( $allowed, $meta_key );

				return pgds_user_can_write_assignee( $user_id, $post_id );
			},
		)
	);
}
add_action( 'init', 'pgds_register_assignee_meta' );

/**
 * Editors a reporter can address an article to: the same users pgds_sanitize_assignee() keeps.
 * `pgds_review_posts` is granted at runtime to the editor role (editorial-roles.php), so the
 * query selects editors and the filter drops any who are also administrators.
 *
 * @return WP_User[]
 */
function pgds_assignable_reviewers() {
	$users = get_users(
		array(
			'role'    => 'editor',
			'orderby' => 'display_name',
			'order'   => 'ASC',
		)
	);

	return array_values(
		array_filter(
			$users,
			static function ( $user ) {
				return 0 !== pgds_sanitize_assignee( $user->ID );
			}
		)
	);
}

/* ===========================================================================
 * Shared row parts.
 * ======================================================================== */

/**
 * Display name of a user, or a fallback.
 *
 * @param int    $user_id  User ID.
 * @param string $fallback Text when the user is missing.
 * @return string
 */
function pgds_admin_user_name( $user_id, $fallback = '—' ) {
	$user = $user_id ? get_userdata( (int) $user_id ) : false;

	return $user ? (string) $user->display_name : $fallback;
}

/**
 * Short local time, "H:i · d/m".
 *
 * @param int $timestamp Unix time.
 * @return string
 */
function pgds_admin_time( $timestamp ) {
	return $timestamp ? (string) wp_date( 'H:i · d/m', (int) $timestamp ) : '';
}

/**
 * Unix time of a site-local "Y-m-d H:i:s" value.
 *
 * @param string $local Site-local date.
 * @return int
 */
function pgds_admin_local_timestamp( $local ) {
	if ( ! $local || '0000-00-00 00:00:00' === $local ) {
		return 0;
	}
	$date = date_create_immutable( $local, wp_timezone() );

	return $date ? $date->getTimestamp() : 0;
}

/**
 * Inline line icon for the PGDS screens.
 *
 * @param string $name Icon name.
 * @param int    $size Pixel size.
 * @return string SVG markup.
 */
function pgds_admin_icon( $name, $size = 16 ) {
	$paths = array(
		'image'    => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/>',
		'video'    => '<path d="m16 13 5.2 3.5a.5.5 0 0 0 .8-.4V7.9a.5.5 0 0 0-.8-.4L16 11"/><rect x="2" y="6" width="14" height="12" rx="2"/>',
		'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'check'    => '<path d="M20 6 9 17l-5-5"/>',
		'x'        => '<path d="M18 6 6 18M6 6l12 12"/>',
		'star'     => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/>',
		'trend'    => '<path d="m22 7-8.5 8.5-5-5L2 17"/><path d="M16 7h6v6"/>',
		'camera'   => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3"/>',
		'external' => '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
		'filter'   => '<path d="M22 3H2l8 9.5V19l4 2v-8.5z"/>',
		'send'     => '<path d="m22 2-7 20-4-9-9-4z"/><path d="M22 2 11 13"/>',
		'message'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
		'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
		'undo'     => '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
		'globe'    => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
	);

	return sprintf(
		'<svg class="pgds-i" width="%1$d" height="%1$d" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%2$s</svg>',
		(int) $size,
		$paths[ $name ] ?? ''
	);
}

/**
 * Status pill: neutral label with one coloured dot.
 *
 * @param string $status Display status key.
 * @return string
 */
function pgds_render_status_pill( $status ) {
	$statuses = pgds_article_statuses();
	if ( ! isset( $statuses[ $status ] ) ) {
		return '';
	}

	return sprintf( '<span class="pgds-pill st-%1$s">%2$s</span>', esc_attr( $status ), esc_html( $statuses[ $status ]['label'] ) );
}

/**
 * The three editorial segments of one article (who holds it: PV → BTV → QTV).
 *
 * done = finished (solid), cur = the step the article waits on (outlined), bad = sent back
 * or taken down (solid red).
 *
 * @param string  $status Display status key.
 * @param WP_Post $post   Post, to name who returned it.
 * @return array{steps:string[],label:string,step:int,tone:string}
 */
function pgds_article_progress( $status, $post = null ) {
	$returned_by = 'BTV';
	if ( 'returned' === $status && $post instanceof WP_Post && 'qtv' === pgds_user_workflow_role( (int) get_post_meta( $post->ID, '_pgds_returned_by', true ) ) ) {
		$returned_by = 'QTV';
	}

	$map = array(
		'draft'       => array( array( 'cur', '', '' ), 'Đang viết', 1, '' ),
		'returned'    => array( array( 'done', 'bad', '' ), $returned_by . ' trả lại', 1, 'bad' ),
		'pending'     => array( array( 'done', 'cur', '' ), 'Chờ biên tập duyệt', 2, '' ),
		'ready'       => array( array( 'done', 'done', 'cur' ), 'Chờ xuất bản', 3, '' ),
		'future'      => array( array( 'done', 'done', 'cur' ), 'Đã hẹn giờ xuất bản', 3, '' ),
		'publish'     => array( array( 'done', 'done', 'done' ), 'Đã xuất bản', 0, 'ok' ),
		'unpublished' => array( array( 'done', 'done', 'bad' ), 'Đã gỡ khỏi trang', 0, 'bad' ),
		'trash'       => array( array( '', '', '' ), 'Trong thùng rác', 0, 'off' ),
	);
	$entry = $map[ $status ] ?? $map['draft'];

	return array(
		'steps' => $entry[0],
		'label' => $entry[1],
		'step'  => $entry[2],
		'tone'  => $entry[3],
	);
}

/**
 * Compact progress bar, always labelled in words.
 *
 * @param string  $status Display status key.
 * @param WP_Post $post   Post.
 * @return string
 */
function pgds_render_progress( $status, $post = null ) {
	$progress = pgds_article_progress( $status, $post );
	$long     = array( 'Phóng viên', 'Biên tập viên', 'Quản trị viên' );
	$short    = array( 'PV', 'BTV', 'QTV' );
	$step     = $progress['step'] ? sprintf( 'Bước %d/3', $progress['step'] ) : ( 'ok' === $progress['tone'] ? 'Hoàn tất' : '' );
	$aria     = 'Tiến độ bài: ' . $progress['label'] . ( $progress['step'] ? sprintf( ', bước %d trên 3 (%s)', $progress['step'], $long[ $progress['step'] - 1 ] ) : '' );

	$segments = '';
	foreach ( $progress['steps'] as $index => $state ) {
		$segments .= sprintf( '<span class="pgds-pseg %1$s"><i></i><small>%2$s</small></span>', esc_attr( $state ), esc_html( $short[ $index ] ) );
	}

	return sprintf(
		'<div class="pgds-prog%1$s" role="img" aria-label="%2$s"><div class="pgds-prog__head"><span class="pgds-prog__label">%3$s</span><span class="pgds-prog__step">%4$s</span></div><div class="pgds-prog__bar">%5$s</div></div>',
		$progress['tone'] ? ' is-' . esc_attr( $progress['tone'] ) : '',
		esc_attr( $aria ),
		esc_html( $progress['label'] ),
		esc_html( $step ),
		$segments // Built from escaped parts above.
	);
}

/**
 * Page numbers shown by the list pager: the first, the last and the current page with one
 * neighbour on each side; 0 marks a gap ("…").
 *
 * @param int $current Current page.
 * @param int $pages   Number of pages.
 * @return int[]
 */
function pgds_article_pager_numbers( $current, $pages ) {
	$keep = array_unique( array_filter( array( 1, $current - 1, $current, $current + 1, $pages ), static fn( $n ) => $n >= 1 && $n <= $pages ) );
	sort( $keep );
	$out  = array();
	$last = 0;
	foreach ( $keep as $n ) {
		if ( $n - $last === 2 ) {
			$out[] = $n - 1; // A one-page gap is shown as that page, not as "…".
		} elseif ( $n - $last > 2 ) {
			$out[] = 0;
		}
		$out[] = $n;
		$last  = $n;
	}

	return $out;
}

/**
 * List pager: "Trang trước" and "Trang sau" buttons on either side of the page numbers.
 * The ends of the range keep the buttons, disabled, so the numbers do not move.
 *
 * @param int    $current Current page.
 * @param int    $pages   Number of pages.
 * @param string $base    List URL without `paged`.
 * @return string
 */
function pgds_render_article_pager( $current, $pages, $base ) {
	$current = max( 1, min( (int) $current, (int) $pages ) );
	$url     = static fn( $n ) => esc_url( add_query_arg( 'paged', $n, $base ) );
	$chevron = static fn( $d ) => '<svg class="pgds-i" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . $d . '"/></svg>';
	$side    = static function ( $target, $enabled, $label, $icon, $after ) use ( $url ) {
		$inner = $after ? esc_html( $label ) . $icon : $icon . esc_html( $label );
		return $enabled
			? sprintf( '<a class="pgds-btn pgds-pager__step" href="%1$s">%2$s</a>', $url( $target ), $inner )
			: sprintf( '<span class="pgds-btn pgds-pager__step" aria-disabled="true">%s</span>', $inner );
	};

	$html  = sprintf( '<nav class="pgds-pager" aria-label="%s">', esc_attr( sprintf( 'Phân trang, trang %1$d / %2$d', $current, $pages ) ) );
	$html .= $side( $current - 1, $current > 1, 'Trang trước', $chevron( 'M15 6l-6 6 6 6' ), false );
	$html .= '<span class="pgds-pager__pages">';
	foreach ( pgds_article_pager_numbers( $current, $pages ) as $n ) {
		if ( 0 === $n ) {
			$html .= '<span class="pgds-pager__gap" aria-hidden="true">…</span>';
		} elseif ( $n === $current ) {
			$html .= sprintf( '<span class="pgds-btn pgds-pager__num is-current" aria-current="page" aria-label="Trang %1$d"><span>%1$d</span></span>', $n );
		} else {
			$html .= sprintf( '<a class="pgds-btn pgds-pager__num" href="%1$s" aria-label="Trang %2$d">%2$d</a>', $url( $n ), $n );
		}
	}
	$html .= '</span>';
	$html .= $side( $current + 1, $current < $pages, 'Trang sau', $chevron( 'M9 6l6 6-6 6' ), true );

	return $html . '</nav>';
}

/**
 * Editorial surface (article type) of a post.
 *
 * @param int $post_id Post ID.
 * @return string Surface key.
 */
function pgds_article_surface( $post_id ) {
	return (string) pgds_get_editorial_classification( $post_id )['surface'];
}

/**
 * Category shown on a row: the primary category with its parent.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function pgds_article_category_label( WP_Post $post ) {
	$term_id = (int) get_post_meta( $post->ID, '_pgds_primary_cat', true );
	$term    = $term_id ? get_term( $term_id, 'category' ) : null;
	if ( ! $term instanceof WP_Term ) {
		return 'Chưa chọn chuyên mục';
	}
	$parent = $term->parent ? get_term( $term->parent, 'category' ) : null;

	return $parent instanceof WP_Term ? $parent->name . ' › ' . $term->name : $term->name;
}

/**
 * Thumbnail with an overlay for video, E-magazine and English articles.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function pgds_render_article_thumb( WP_Post $post ) {
	$overlays = array(
		'video'            => pgds_admin_icon( 'video', 11 ) . ' Video',
		'emagazine'        => 'E-mag',
		'vietnam-buddhism' => 'EN',
	);
	$surface  = pgds_article_surface( $post->ID );
	$image    = has_post_thumbnail( $post ) ? get_the_post_thumbnail( $post, 'thumbnail', array( 'alt' => '', 'loading' => 'lazy' ) ) : pgds_admin_icon( 'image', 18 );

	return sprintf(
		'<div class="pgds-thumb" aria-hidden="true">%1$s%2$s</div>',
		$image, // Core thumbnail markup or a static SVG.
		isset( $overlays[ $surface ] ) ? '<span class="pgds-thumb__ov">' . $overlays[ $surface ] . '</span>' : '' // Static markup.
	);
}

/**
 * Nổi bật, Đọc nhiều and Tin ảnh flags.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function pgds_render_article_flags( WP_Post $post ) {
	$flags = array();
	if ( get_post_meta( $post->ID, '_pgds_is_featured', true ) ) {
		$rank    = (int) get_post_meta( $post->ID, '_pgds_feature_rank', true );
		$flags[] = array( 'star', $rank ? sprintf( 'Nổi bật vị trí %d', $rank ) : 'Nổi bật' );
	}
	if ( get_post_meta( $post->ID, '_pgds_is_popular', true ) ) {
		$rank    = (int) get_post_meta( $post->ID, '_pgds_popular_rank', true );
		$flags[] = array( 'trend', $rank ? sprintf( 'Đọc nhiều vị trí %d', $rank ) : 'Đọc nhiều' );
	}
	if ( get_post_meta( $post->ID, '_pgds_photo_story', true ) ) {
		$flags[] = array( 'camera', 'Tin ảnh' );
	}

	$html = '';
	foreach ( $flags as $flag ) {
		$html .= '<span class="pgds-flag">' . pgds_admin_icon( $flag[0], 13 ) . esc_html( $flag[1] ) . '</span>';
	}

	return $html;
}

/**
 * The SEO Framework's SEO bar for one article (plan D8), or '' when the plugin is absent.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function pgds_render_article_seo_bar( $post_id ) {
	$html = '';
	if ( class_exists( '\The_SEO_Framework\Admin\SEOBar\Builder' ) && method_exists( '\The_SEO_Framework\Admin\SEOBar\Builder', 'generate_bar' ) ) {
		$html = (string) \The_SEO_Framework\Admin\SEOBar\Builder::generate_bar(
			array(
				'id'  => (int) $post_id,
				'tax' => '',
				'pta' => '',
			)
		);
	} elseif ( class_exists( '\The_SEO_Framework\Interpreters\SEOBar' ) && method_exists( '\The_SEO_Framework\Interpreters\SEOBar', 'generate_bar' ) ) {
		$html = (string) \The_SEO_Framework\Interpreters\SEOBar::generate_bar(
			array(
				'id'        => (int) $post_id,
				'taxonomy'  => '',
				'post_type' => 'post',
			)
		);
	}

	if ( '' === $html ) {
		return '';
	}

	// Drawn like the mockup's bar: one image for assistive tech (the cell titles stay as hover text), and
	// no tab stop per cell (TSF's own tooltip script is not loaded on this screen).
	$titles = preg_match_all( '/\btitle="([^"]*)"/', $html, $match ) ? array_map( 'html_entity_decode', $match[1] ) : array();
	$html   = wp_kses(
		$html,
		array(
			'div'  => array( 'class' => true ),
			'span' => array(
				'class' => true,
				'title' => true,
			),
		)
	);

	return sprintf(
		'<div class="pgds-seo" role="img" aria-label="%1$s">%2$s</div>',
		esc_attr( 'Đánh giá SEO' . ( $titles ? ': ' . implode( '; ', $titles ) : '' ) ),
		$html // Filtered by wp_kses above.
	);
}

/**
 * Reason callout of a returned or taken-down article.
 *
 * @param WP_Post $post   Post.
 * @param string  $status Display status key.
 * @return string
 */
function pgds_render_article_callout( WP_Post $post, $status ) {
	$keys = array(
		'returned'    => array( '_pgds_return_note', '_pgds_returned_by' ),
		'unpublished' => array( '_pgds_unpublished_note', '_pgds_unpublished_by' ),
	);
	if ( ! isset( $keys[ $status ] ) ) {
		return '';
	}
	$note = (string) get_post_meta( $post->ID, $keys[ $status ][0], true );
	if ( '' === $note ) {
		return '';
	}

	return sprintf(
		'<div class="pgds-callout pgds-callout--danger"><b>%1$s:</b> %2$s</div>',
		esc_html( pgds_admin_user_name( (int) get_post_meta( $post->ID, $keys[ $status ][1], true ), 'Ban biên tập' ) ),
		esc_html( $note )
	);
}

/**
 * Proposed publication time of an article (site-local), or 0.
 *
 * @param int $post_id Post ID.
 * @return int Unix time.
 */
function pgds_article_proposed_time( $post_id ) {
	return pgds_admin_local_timestamp( (string) get_post_meta( $post_id, '_pgds_proposed_date', true ) );
}

/**
 * Meta line: category, author, time, then the facts each status needs.
 *
 * @param WP_Post $post   Post.
 * @param string  $status Display status key.
 * @return string
 */
function pgds_render_article_meta( WP_Post $post, $status ) {
	$items   = array();
	$items[] = esc_html( pgds_article_category_label( $post ) );
	$items[] = esc_html( pgds_admin_user_name( (int) $post->post_author ) );
	$items[] = 'future' === $status
		? esc_html( 'Xuất bản lúc ' . pgds_admin_time( pgds_admin_local_timestamp( $post->post_date ) ) )
		: esc_html( pgds_admin_time( pgds_admin_local_timestamp( $post->post_modified ) ) );

	if ( 'pending' === $status ) {
		$items[] = esc_html( 'Gửi cho ' . pgds_admin_user_name( pgds_sanitize_assignee( get_post_meta( $post->ID, '_pgds_assignee', true ) ), 'Ban biên tập' ) );
	}
	if ( 'ready' === $status ) {
		$items[] = esc_html( 'Duyệt bởi ' . pgds_admin_user_name( (int) get_post_meta( $post->ID, '_pgds_approved_by', true ) ) );
	}
	if ( in_array( $status, array( 'pending', 'ready' ), true ) ) {
		$proposed = pgds_article_proposed_time( $post->ID );
		if ( $proposed ) {
			$items[] = pgds_admin_icon( 'clock', 13 ) . esc_html( 'Hẹn đăng ' . pgds_admin_time( $proposed ) );
		}
	}

	$html = '';
	foreach ( $items as $item ) {
		$html .= '<span>' . $item . '</span>';
	}

	return '<div class="pgds-meta">' . $html . pgds_render_article_flags( $post ) . '</div>';
}

/* ===========================================================================
 * Row actions.
 * ======================================================================== */

/**
 * The row's one action: a link that opens the article, labelled for the role (mockup rowAction).
 *
 * @param WP_Post $post    Post.
 * @param string  $status  Display status key.
 * @param string  $role    qtv|btv|pv.
 * @param bool    $primary Whether this row carries the screen's one black button.
 * @return string
 */
function pgds_render_article_actions( WP_Post $post, $status, $role, $primary ) {
	$can_edit = current_user_can( 'edit_post', $post->ID );
	$link     = $can_edit ? get_edit_post_link( $post->ID, 'raw' ) : '';
	$open     = static function ( $label, $is_primary ) use ( $link ) {
		if ( ! $link ) {
			return '';
		}
		return sprintf( '<a class="pgds-btn pgds-btn-sm%1$s" href="%2$s">%3$s</a>', $is_primary ? ' pgds-btn-primary' : '', esc_url( $link ), esc_html( $label ) );
	};

	if ( 'pv' === $role ) {
		$main = in_array( $status, array( 'draft', 'returned' ), true ) ? $open( 'Sửa bài', $primary && 'returned' === $status ) : $open( 'Xem', false );
	} elseif ( 'btv' === $role ) {
		$main = 'pending' === $status ? $open( 'Duyệt bài', $primary ) : $open( 'publish' === $status ? 'Sửa' : 'Mở', false );
	} elseif ( 'ready' === $status ) {
		$main = $open( 'Xuất bản…', $primary );
	} else {
		$main = 'pending' === $status ? $open( 'Duyệt bài', false ) : $open( 'publish' === $status ? 'Sửa' : 'Mở', false );
	}

	$extra = '';
	if ( 'publish' === $status ) {
		$extra .= sprintf(
			'<a class="pgds-btn pgds-btn-sm pgds-btn-ghost" href="%1$s" target="_blank" rel="noopener" title="Xem trên web" aria-label="%2$s">%3$s</a>',
			esc_url( get_permalink( $post ) ),
			esc_attr( 'Xem trên web: ' . get_the_title( $post ) ),
			pgds_admin_icon( 'external', 15 )
		);
	}

	return '<div class="pgds-row-actions">' . $main . $extra . '</div>';
}

/**
 * One article row.
 *
 * @param WP_Post $post      Post.
 * @param string  $role      qtv|btv|pv.
 * @param bool    $primary   Whether the row carries the one black button.
 * @param bool    $searching Whether the list mixes statuses (adds the status pill).
 * @return string
 */
function pgds_render_article_row( WP_Post $post, $role, $primary = false, $searching = false ) {
	$status = pgds_article_status_of( $post );
	$title  = get_the_title( $post );
	$link   = current_user_can( 'edit_post', $post->ID ) ? get_edit_post_link( $post->ID, 'raw' ) : '';
	$sapo   = trim( (string) get_post_meta( $post->ID, '_pgds_sapo', true ) );

	$title_html = $link
		? sprintf( '<a class="pgds-row__title" href="%1$s">%2$s</a>', esc_url( $link ), esc_html( '' !== $title ? $title : '(Chưa có tít)' ) )
		: sprintf( '<span class="pgds-row__title">%s</span>', esc_html( '' !== $title ? $title : '(Chưa có tít)' ) );

	$progress = pgds_render_progress( $status, $post );
	if ( $searching ) {
		$progress .= pgds_render_status_pill( $status );
	}
	if ( 'pv' !== $role ) {
		$progress .= pgds_render_article_seo_bar( $post->ID );
	}

	return sprintf(
		'<article class="pgds-row" data-post="%1$d" data-status="%2$s">%3$s<div class="pgds-row__body">%4$s<p class="pgds-row__sapo">%5$s</p>%6$s</div><div class="pgds-row__lad">%7$s</div><div class="pgds-row__side">%8$s</div>%9$s</article>',
		(int) $post->ID,
		esc_attr( $status ),
		pgds_render_article_thumb( $post ),
		$title_html,
		esc_html( '' !== $sapo ? $sapo : 'Chưa có sa-pô' ),
		pgds_render_article_meta( $post, $status ),
		$progress,
		pgds_render_article_actions( $post, $status, $role, $primary ),
		pgds_render_article_callout( $post, $status )
	);
}

/* ===========================================================================
 * List query and page.
 * ======================================================================== */

/**
 * Filters of the article list, read from the request.
 *
 * @param string $role qtv|btv|pv.
 * @return array{s:string,type:string,cat:string,author:int,mine:bool,paged:int}
 */
function pgds_article_list_filters( $role ) {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
	$raw = isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : '';
	if ( 'needs-review' === $raw ) {
		$cat = 'pv' === $role ? '' : 'needs-review';
	} else {
		$cat = absint( $raw ) ? (string) absint( $raw ) : '';
	}
	$filters = array(
		's'      => isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '',
		'type'   => isset( $_GET['type'] ) ? pgds_sanitize_editorial_surface( wp_unslash( $_GET['type'] ) ) : '',
		'cat'    => $cat,
		'author' => 'pv' !== $role && isset( $_GET['author'] ) ? absint( $_GET['author'] ) : 0,
		'mine'   => 'btv' === $role && ! empty( $_GET['mine'] ),
		'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
	);
	// phpcs:enable

	return $filters;
}

/**
 * WP_Query arguments of the article list.
 *
 * Without a search the list is one display status, with the same predicates as the
 * sub-menu count. A search looks through every status the role sees.
 *
 * @param string $status  Display status key.
 * @param array  $filters Filters from pgds_article_list_filters().
 * @param string $role    qtv|btv|pv.
 * @param int    $user_id Current user ID.
 * @return array
 */
function pgds_article_list_query_args( $status, array $filters, $role, $user_id ) {
	if ( '' !== $filters['s'] ) {
		$natives = array();
		foreach ( pgds_status_tabs( $role ) as $tab ) {
			$natives[] = pgds_article_status_query_args( $tab )['post_status'];
		}
		$args = array(
			'post_status'    => array_values( array_unique( $natives ) ),
			's'              => $filters['s'],
			'search_columns' => array( 'post_title' ),
		);
	} else {
		$args = pgds_article_status_query_args( $status );
	}

	$args = array_merge(
		$args,
		array(
			'post_type'           => 'post',
			'posts_per_page'      => 20,
			'paged'               => $filters['paged'],
			'ignore_sticky_posts' => true,
			// ID breaks ties so pages never repeat or skip rows saved in the same second.
			'orderby'             => 'future' === $status && '' === $filters['s'] ? array( 'date' => 'ASC', 'ID' => 'ASC' ) : array( 'modified' => 'DESC', 'ID' => 'DESC' ),
		)
	);

	if ( ! user_can( $user_id, 'edit_others_posts' ) ) {
		$args['author'] = (int) $user_id; // Reporters see only their own articles (D5).
	} elseif ( $filters['author'] ) {
		$args['author'] = (int) $filters['author'];
	}

	if ( $filters['type'] ) {
		$args['pgds_surface'] = $filters['type'];
	}
	if ( 'needs-review' === $filters['cat'] ) {
		$args['pgds_surface']        = 'article';
		$args['pgds_classification'] = 'needs-review';
	} elseif ( $filters['cat'] ) {
		$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			array(
				'taxonomy'         => 'category',
				'field'            => 'term_id',
				'terms'            => array( (int) $filters['cat'] ),
				'include_children' => true,
			),
		);
	}
	if ( $filters['mine'] ) {
		$args['meta_query']   = isset( $args['meta_query'] ) ? $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$args['meta_query'][] = array(
			'key'   => '_pgds_assignee',
			'value' => (int) $user_id,
			'type'  => 'NUMERIC',
		);
	}

	return $args;
}

/**
 * Category options: every category, children shown as "Parent › Child".
 *
 * @return array<int,string>
 */
function pgds_article_category_options() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}

	$names = array();
	foreach ( $terms as $term ) {
		$names[ $term->term_id ] = $term->name;
	}
	$options = array();
	foreach ( $terms as $term ) {
		if ( 'uncategorized' === $term->slug ) {
			continue;
		}
		$options[ $term->term_id ] = $term->parent && isset( $names[ $term->parent ] ) ? $names[ $term->parent ] . ' › ' . $term->name : $term->name;
	}
	asort( $options );

	return $options;
}

/**
 * Authors offered in the author filter.
 *
 * @return WP_User[]
 */
function pgds_article_author_options() {
	return get_users(
		array(
			'role__in' => array( 'administrator', 'editor', 'author', 'contributor', 'pgds_reporter' ),
			'orderby'  => 'display_name',
			'order'    => 'ASC',
		)
	);
}

/**
 * Hidden fields that keep the list context in a GET form.
 *
 * @param string $status Display status key.
 */
function pgds_article_list_hidden_fields( $status ) {
	echo '<input type="hidden" name="page" value="pgds-articles">';
	printf( '<input type="hidden" name="status" value="%s">', esc_attr( $status ) );
}

/**
 * Render the "Bài viết" page.
 */
function pgds_render_articles_page() {
	$role      = pgds_user_workflow_role();
	$user_id   = get_current_user_id();
	$status    = pgds_current_status_tab();
	$filters   = pgds_article_list_filters( $role );
	$searching = '' !== $filters['s'];
	$query     = new WP_Query( pgds_article_list_query_args( $status, $filters, $role, $user_id ) );
	$statuses  = pgds_article_statuses();
	$empty     = array(
		'returned' => 'pv' === $role ? 'Không có bài nào bị trả lại.' : 'Không có bài nào đang bị trả lại.',
		'pending'  => 'pv' === $role ? 'Bạn chưa có bài nào chờ duyệt.' : 'Không có bài chờ duyệt. Hàng đợi trống.',
		'ready'    => 'Không có bài chờ xuất bản.',
	);
	$active    = $filters['type'] || $filters['cat'] || $filters['author'] || $filters['mine'];
	?>
	<div class="pgds-page-head">
		<div>
			<h1 class="pgds-page__title"><?php echo esc_html( $searching ? 'Tìm bài' : $statuses[ $status ]['label'] ); ?></h1>
			<p class="pgds-page-sub"><?php echo esc_html( 'pv' === $role ? 'Chỉ hiện bài của bạn.' : 'Toàn bộ bài của tòa soạn.' ); ?></p>
		</div>
	</div>

	<div class="pgds-m-tools">
		<button type="button" class="pgds-btn" aria-expanded="<?php echo $active ? 'true' : 'false'; ?>" aria-controls="pgds-list-filters"><?php echo pgds_admin_icon( 'filter' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?> Bộ lọc</button>
	</div>
	<form class="pgds-filters<?php echo $active ? ' is-open' : ''; ?>" id="pgds-list-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" role="search">
		<?php pgds_article_list_hidden_fields( $status ); ?>
		<label class="screen-reader-text" for="pgds-list-search">Tìm theo tít</label>
		<input type="search" id="pgds-list-search" name="s" value="<?php echo esc_attr( $filters['s'] ); ?>" placeholder="Tìm theo tít trong mọi trạng thái…">
		<label class="screen-reader-text" for="pgds-filter-type">Loại bài</label>
		<select id="pgds-filter-type" name="type" data-pgds-autosubmit>
			<option value="">Mọi loại bài</option>
			<?php foreach ( pgds_editorial_surfaces() as $surface => $definition ) : ?>
				<option value="<?php echo esc_attr( $surface ); ?>"<?php selected( $filters['type'], $surface ); ?>><?php echo esc_html( $definition['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
		<label class="screen-reader-text" for="pgds-filter-cat">Chuyên mục</label>
		<select id="pgds-filter-cat" name="cat" data-pgds-autosubmit>
			<option value="">Mọi chuyên mục</option>
			<?php foreach ( pgds_article_category_options() as $term_id => $label ) : ?>
				<option value="<?php echo esc_attr( (string) $term_id ); ?>"<?php selected( $filters['cat'], (string) $term_id ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
			<?php if ( 'pv' !== $role ) : ?>
				<option value="needs-review"<?php selected( $filters['cat'], 'needs-review' ); ?>>Cần phân loại (bài cũ)</option>
			<?php endif; ?>
		</select>
		<?php if ( 'pv' !== $role ) : ?>
			<label class="screen-reader-text" for="pgds-filter-author">Tác giả</label>
			<select id="pgds-filter-author" name="author" data-pgds-autosubmit>
				<option value="">Mọi tác giả</option>
				<?php foreach ( pgds_article_author_options() as $author ) : ?>
					<option value="<?php echo esc_attr( (string) $author->ID ); ?>"<?php selected( $filters['author'], $author->ID ); ?>><?php echo esc_html( $author->display_name ); ?></option>
				<?php endforeach; ?>
			</select>
		<?php endif; ?>
		<?php if ( 'btv' === $role ) : ?>
			<label class="pgds-chip-check"><input type="checkbox" name="mine" value="1" data-pgds-autosubmit<?php checked( $filters['mine'] ); ?>> Gửi cho tôi</label>
		<?php endif; ?>
		<button type="submit" class="pgds-btn screen-reader-text">Lọc</button>
	</form>

	<?php if ( $searching ) : ?>
		<p class="pgds-result-note">
			<?php
			echo esc_html(
				sprintf(
					'%1$d kết quả cho “%2$s” trong mọi trạng thái%3$s.',
					(int) $query->found_posts,
					$filters['s'],
					'pv' === $role ? ' (chỉ bài của bạn)' : ''
				)
			);
			?>
		</p>
	<?php endif; ?>

	<div class="pgds-list" data-pgds-count="<?php echo esc_attr( (string) $query->found_posts ); ?>">
		<?php
		if ( $query->have_posts() ) {
			foreach ( $query->posts as $index => $post ) {
				echo pgds_render_article_row( $post, $role, 0 === $index && 1 === $filters['paged'], $searching ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building.
			}
			$pages = max( 1, (int) $query->max_num_pages );
			$base  = remove_query_arg( 'paged' );
			?>
			<div class="pgds-list-foot">
				<span><?php echo esc_html( sprintf( '%d bài', (int) $query->found_posts ) ); ?></span>
				<?php echo pgds_render_article_pager( (int) $filters['paged'], $pages, $base ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building. ?>
			</div>
			<?php
		} else {
			printf(
				'<div class="pgds-empty"><strong>%1$s</strong>%2$s</div>',
				esc_html( $searching ? 'Không tìm thấy bài nào.' : ( $empty[ $status ] ?? 'Không có bài nào ở trạng thái này.' ) ),
				esc_html( $searching ? 'Thử một từ khác trong tít bài.' : 'Bài mới sẽ hiện ở đây.' )
			);
		}
		?>
	</div>
	<?php
}
add_action( 'pgds_admin_page_articles', 'pgds_render_articles_page' );

/**
 * Load the PGDS page styles and the list script on the newsroom pages.
 *
 * @param string $hook_suffix Admin page hook.
 */
function pgds_enqueue_admin_pages( $hook_suffix ) {
	unset( $hook_suffix );
	global $plugin_page;

	if ( ! in_array( $plugin_page, array( 'pgds-newsroom', 'pgds-articles' ), true ) ) {
		return;
	}

	$base = get_template_directory() . '/assets/admin/';
	$uri  = get_template_directory_uri() . '/assets/admin/';
	wp_enqueue_style( 'pgds-admin-pages', $uri . 'pages.css', array( 'pgds-admin-shell' ), (string) filemtime( $base . 'pages.css' ) );
	wp_enqueue_script( 'pgds-admin-pages', $uri . 'pages.js', array(), (string) filemtime( $base . 'pages.js' ), array( 'in_footer' => true ) );
}
add_action( 'admin_enqueue_scripts', 'pgds_enqueue_admin_pages', 20 );
