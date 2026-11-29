<?php
/**
 * "Tòa soạn": the newsroom home (admin redesign plan, section 6).
 *
 * Three queues per role, the "Thông báo" feed and the "Lịch xuất bản". Notifications are
 * derived from the workflow state of section 4 (returned, approved, published, scheduled,
 * taken down, submitted) and from Notes (comment type `note`); the only stored state is the
 * time the user last marked them read (`pgds_notifications_read_at` user meta). The unread
 * count also drives the red dot on the topbar bell (D6).
 *
 * Every notification time comes from a GMT stamp written on the event itself (see
 * pgds_newsroom_record_event_times() and the workflow handlers), never from `post_modified`,
 * so saving an article does not turn a read notification unread.
 *
 * Caching: the feed and the unread count are cached per user under `pgds_notifications_version`,
 * an option bumped only by events that change a feed (status transitions of articles, the
 * workflow handlers, Notes, "Gửi cho" changes, "Đánh dấu đã đọc"). Unrelated writes such as the
 * editor heartbeat's `_edit_lock` leave it alone. The bell reads the cached count and builds the
 * feed only on a miss.
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How far back the feed looks. */
const PGDS_NOTIFICATION_DAYS = 30;

/* ===========================================================================
 * Cache version and per-user cache.
 * ======================================================================== */

/**
 * Current notifications version.
 *
 * @return string
 */
function pgds_notifications_version() {
	$version = (string) get_option( 'pgds_notifications_version', '' );

	return '' !== $version ? $version : pgds_bump_notifications_version();
}

/**
 * Invalidate every cached feed and unread count.
 *
 * @return string New version.
 */
function pgds_bump_notifications_version() {
	$version = sprintf( '%.6F-%d', microtime( true ), wp_rand() );
	update_option( 'pgds_notifications_version', $version, true );

	return $version;
}

/**
 * Cache key of one per-user value.
 *
 * @param string $name    feed|unread.
 * @param int    $user_id User ID.
 * @return string
 */
function pgds_notifications_cache_key( $name, $user_id ) {
	return 'pgds_notif_' . $name . '_' . (int) $user_id;
}

/**
 * Read a per-user cached value stored under one fingerprint.
 *
 * With a persistent object cache the value lives there; without one, in a short transient.
 *
 * @param string $name        feed|unread.
 * @param int    $user_id     User ID.
 * @param string $fingerprint Version the value must have been stored under.
 * @return mixed|null Null on a miss.
 */
function pgds_notifications_cache_get( $name, $user_id, $fingerprint ) {
	$key = pgds_notifications_cache_key( $name, $user_id );
	$hit = wp_using_ext_object_cache() ? wp_cache_get( $key, 'pgds' ) : get_transient( $key );

	return is_array( $hit ) && isset( $hit['v'], $hit['data'] ) && $hit['v'] === $fingerprint ? $hit['data'] : null;
}

/**
 * Store a per-user value under one fingerprint.
 *
 * @param string $name        feed|unread.
 * @param int    $user_id     User ID.
 * @param string $fingerprint Version.
 * @param mixed  $data        Value.
 */
function pgds_notifications_cache_set( $name, $user_id, $fingerprint, $data ) {
	$key   = pgds_notifications_cache_key( $name, $user_id );
	$value = array(
		'v'    => $fingerprint,
		'data' => $data,
	);
	if ( wp_using_ext_object_cache() ) {
		wp_cache_set( $key, $value, 'pgds', 5 * MINUTE_IN_SECONDS );
	} else {
		set_transient( $key, $value, MINUTE_IN_SECONDS );
	}
}

/* ===========================================================================
 * Event stamps and version bumps.
 * ======================================================================== */

/**
 * Record when an article was submitted, scheduled or published, and by whom.
 *
 * GMT stamps that change only on the transition itself: `_pgds_submitted_at` every time the
 * article is sent for review, `_pgds_scheduled_at` / `_pgds_scheduled_by` when it becomes
 * scheduled, `_pgds_published_at` / `_pgds_published_by` when it goes live (a backdated or
 * re-published article keeps its post date but gets the real time of the event). The actor is 0
 * when cron publishes a scheduled article.
 *
 * @param string  $new_status New native status.
 * @param string  $old_status Previous native status.
 * @param WP_Post $post       Post.
 */
function pgds_newsroom_record_event_times( $new_status, $old_status, $post ) {
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
		return;
	}
	$now = gmdate( 'Y-m-d H:i:s' );
	if ( $new_status === $old_status ) {
		// A reporter editing an approved article sends it back for review (pgds_workflow_transition()
		// clears the approval right after this, at priority 10): that is a new submission.
		if ( 'pending' === $new_status && get_current_user_id() && ! current_user_can( 'pgds_review_posts' ) && (int) get_post_meta( $post->ID, '_pgds_approved_by', true ) > 0 ) {
			update_post_meta( $post->ID, '_pgds_submitted_at', $now );
			pgds_bump_notifications_version();
		}
		return;
	}
	if ( 'future' === $new_status ) {
		update_post_meta( $post->ID, '_pgds_scheduled_at', $now );
		update_post_meta( $post->ID, '_pgds_scheduled_by', get_current_user_id() );
	} elseif ( 'pending' === $new_status ) {
		update_post_meta( $post->ID, '_pgds_submitted_at', $now );
	} elseif ( 'publish' === $new_status ) {
		update_post_meta( $post->ID, '_pgds_published_at', $now );
		update_post_meta( $post->ID, '_pgds_published_by', get_current_user_id() );
	}
}
add_action( 'transition_post_status', 'pgds_newsroom_record_event_times', 5, 3 );

/**
 * A status change of an article changes feeds. Runs after pgds_workflow_transition() (priority
 * 10) has cleared the flags that no longer apply.
 *
 * @param string  $new_status New native status.
 * @param string  $old_status Previous native status.
 * @param WP_Post $post       Post.
 */
function pgds_newsroom_transition_bump( $new_status, $old_status, $post ) {
	if ( $new_status !== $old_status && $post instanceof WP_Post && 'post' === $post->post_type ) {
		pgds_bump_notifications_version();
	}
}
add_action( 'transition_post_status', 'pgds_newsroom_transition_bump', 20, 3 );

/**
 * A scheduled article moved to another time (future → future): a new scheduling event.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $after   Post after the update.
 * @param WP_Post $before  Post before the update.
 */
function pgds_newsroom_record_reschedule( $post_id, $after, $before ) {
	if ( ! $after instanceof WP_Post || ! $before instanceof WP_Post || 'post' !== $after->post_type ) {
		return;
	}
	if ( 'future' !== $after->post_status || 'future' !== $before->post_status || $after->post_date_gmt === $before->post_date_gmt ) {
		return;
	}
	update_post_meta( $post_id, '_pgds_scheduled_at', gmdate( 'Y-m-d H:i:s' ) );
	update_post_meta( $post_id, '_pgds_scheduled_by', get_current_user_id() );
	pgds_bump_notifications_version();
}
add_action( 'post_updated', 'pgds_newsroom_record_reschedule', 10, 3 );

/**
 * "Gửi cho" changed: the article reaches other editors, so it counts as a new submission while
 * it waits for review.
 *
 * @param int|int[] $meta_id    Meta ID(s).
 * @param int       $post_id    Post ID.
 * @param string    $meta_key   Meta key.
 * @param mixed     $meta_value New value.
 */
function pgds_newsroom_assignee_changed( $meta_id, $post_id, $meta_key, $meta_value ) {
	unset( $meta_id );
	if ( '_pgds_assignee' !== $meta_key || 'post' !== get_post_type( $post_id ) ) {
		return;
	}
	// Adding "the whole desk" to an article that had no value changes nothing.
	if ( 'added_post_meta' === current_action() && ! pgds_sanitize_assignee( $meta_value ) ) {
		return;
	}
	if ( 'pending' === pgds_article_status_of( (int) $post_id ) ) {
		update_post_meta( $post_id, '_pgds_submitted_at', gmdate( 'Y-m-d H:i:s' ) );
	}
	pgds_bump_notifications_version();
}
add_action( 'added_post_meta', 'pgds_newsroom_assignee_changed', 10, 4 );
add_action( 'updated_post_meta', 'pgds_newsroom_assignee_changed', 10, 4 );
add_action( 'deleted_post_meta', 'pgds_newsroom_assignee_changed', 10, 4 );

/**
 * A Note was added, edited or removed.
 *
 * @param int $comment_id Comment ID.
 */
function pgds_newsroom_note_changed( $comment_id ) {
	$comment = get_comment( $comment_id );
	if ( $comment instanceof WP_Comment && 'note' === $comment->comment_type ) {
		pgds_bump_notifications_version();
	}
}
add_action( 'wp_insert_comment', 'pgds_newsroom_note_changed' );
add_action( 'edit_comment', 'pgds_newsroom_note_changed' );
add_action( 'delete_comment', 'pgds_newsroom_note_changed' );

add_action( 'pgds_workflow_changed', 'pgds_bump_notifications_version', 10, 0 );

/**
 * Time of a recorded workflow event (GMT meta).
 *
 * Articles saved before a stamp existed fall back to `$fallback` (or their last change), written
 * back once: an article inserted straight into "future" carries its publication date as
 * post_modified, so the clamped value would otherwise follow the clock and resurface as unread on
 * every load.
 *
 * @param WP_Post $post     Post.
 * @param string  $key      Meta key holding a GMT "Y-m-d H:i:s" value.
 * @param int     $fallback Unix time to use when the stamp is missing (0: last change).
 * @return int Unix time.
 */
function pgds_newsroom_event_time( WP_Post $post, $key, $fallback = 0 ) {
	$time = pgds_admin_gmt_timestamp( (string) get_post_meta( $post->ID, $key, true ) );
	if ( ! $time || $time > time() ) {
		$time = $fallback > 0 ? min( time(), (int) $fallback ) : pgds_newsroom_modified_time( $post );
		if ( $time > 0 ) {
			update_post_meta( $post->ID, $key, gmdate( 'Y-m-d H:i:s', $time ) );
		}
	}

	return $time;
}

/**
 * Unix time of a GMT "Y-m-d H:i:s" value.
 *
 * @param string $gmt GMT date.
 * @return int
 */
function pgds_admin_gmt_timestamp( $gmt ) {
	if ( ! $gmt || '0000-00-00 00:00:00' === $gmt ) {
		return 0;
	}
	$time = strtotime( $gmt . ' UTC' );

	return false === $time ? 0 : $time;
}

/**
 * When an article last changed, from its site-local modified date (the GMT column stays empty on
 * unscheduled drafts and pending posts), never in the future.
 *
 * @param WP_Post $post Post.
 * @return int Unix time.
 */
function pgds_newsroom_modified_time( WP_Post $post ) {
	return min( time(), pgds_admin_local_timestamp( $post->post_modified ) );
}

/**
 * Link to an article: its editor, or its public page when the user cannot edit it. A reporter
 * cannot open their own scheduled article (WordPress needs edit rights to show a protected
 * status), so that title stays plain text in the same weight.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function pgds_newsroom_post_link( WP_Post $post ) {
	$title = get_the_title( $post );
	$title = '' !== $title ? $title : '(Chưa có tít)';
	$link  = current_user_can( 'edit_post', $post->ID ) ? get_edit_post_link( $post->ID, 'raw' ) : '';
	if ( ! $link && 'publish' === $post->post_status ) {
		$link = get_permalink( $post );
	}

	return $link ? sprintf( '<a href="%1$s">%2$s</a>', esc_url( $link ), esc_html( $title ) ) : sprintf( '<strong class="pgds-plain-title">%s</strong>', esc_html( $title ) );
}

/**
 * Times of the latest workflow reason Note ("Trả bài: …" / "Gỡ bài: …") of several articles, in
 * one query. Only articles returned or taken down before `_pgds_returned_at` /
 * `_pgds_unpublished_at` existed need it.
 *
 * @param array<int,string> $prefixes Post ID => note prefix.
 * @return array<int,int> Post ID => Unix time.
 */
function pgds_newsroom_reason_note_times( array $prefixes ) {
	if ( ! $prefixes ) {
		return array();
	}
	$times = array();
	foreach ( get_comments(
		array(
			'post__in'                  => array_map( 'intval', array_keys( $prefixes ) ),
			'type'                      => 'note',
			'status'                    => 'all',
			'orderby'                   => 'comment_date_gmt',
			'order'                     => 'DESC',
			'no_found_rows'             => true,
			'update_comment_meta_cache' => false,
		)
	) as $note ) {
		$post_id = (int) $note->comment_post_ID;
		if ( ! isset( $times[ $post_id ] ) && 0 === strpos( (string) $note->comment_content, $prefixes[ $post_id ] . ':' ) ) {
			$times[ $post_id ] = pgds_admin_gmt_timestamp( $note->comment_date_gmt );
		}
	}

	return $times;
}

/**
 * Whether a notification is about the viewer's own action.
 *
 * @param mixed $actor   Stored actor ID.
 * @param int   $user_id Viewer.
 * @return bool
 */
function pgds_newsroom_is_own_action( $actor, $user_id ) {
	return (int) $actor > 0 && (int) $actor === (int) $user_id;
}

/**
 * Notifications of one user, newest first.
 *
 * @param int $user_id User ID.
 * @return array<int,array{key:string,time:int,kind:string,icon:string,html:string}>
 */
function pgds_newsroom_notifications( $user_id ) {
	$user_id = (int) $user_id;
	$version = pgds_notifications_version();
	// Links depend on the current user's rights, so only a user's own feed is cached.
	$cacheable = get_current_user_id() === $user_id;
	$cached    = $cacheable ? pgds_notifications_cache_get( 'feed', $user_id, $version ) : null;
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$role   = pgds_user_workflow_role( $user_id );
	$since  = time() - PGDS_NOTIFICATION_DAYS * DAY_IN_SECONDS;
	$after  = gmdate( 'Y-m-d H:i:s', $since );
	$after_local = wp_date( 'Y-m-d H:i:s', $since ); // post_modified_gmt stays empty on drafts and pending posts.
	$items  = array();
	$name   = static function ( $id, $fallback = 'Ban biên tập' ) {
		return '<b>' . esc_html( pgds_admin_user_name( (int) $id, $fallback ) ) . '</b>';
	};
	$add    = static function ( $key, $time, $kind, $icon, $html ) use ( &$items, $since ) {
		if ( $time >= $since ) {
			$items[] = compact( 'key', 'time', 'kind', 'icon', 'html' );
		}
	};

	// The user's own articles: returned, approved, published, scheduled, taken down.
	$own = get_posts(
		array(
			'post_type'        => 'post',
			'post_status'      => array( 'draft', 'pending', 'future', 'publish' ),
			'author'           => $user_id,
			'posts_per_page'   => 50,
			'orderby'          => 'modified',
			'order'            => 'DESC',
			'date_query'       => array(
				array(
					'column' => 'post_modified',
					'after'  => $after_local,
				),
			),
			'suppress_filters' => false,
		)
	);
	// Articles returned or taken down before their GMT stamp existed: one Notes query for all.
	$legacy = array();
	foreach ( $own as $post ) {
		$status = pgds_article_status_of( $post );
		if ( 'returned' === $status && '' === (string) get_post_meta( $post->ID, '_pgds_returned_at', true ) ) {
			$legacy[ $post->ID ] = 'Trả bài';
		} elseif ( 'unpublished' === $status && '' === (string) get_post_meta( $post->ID, '_pgds_unpublished_at', true ) ) {
			$legacy[ $post->ID ] = 'Gỡ bài';
		}
	}
	$reason_times = pgds_newsroom_reason_note_times( $legacy );

	foreach ( $own as $post ) {
		$status = pgds_article_status_of( $post );
		$link   = pgds_newsroom_post_link( $post );
		switch ( $status ) {
			case 'returned':
				$by = get_post_meta( $post->ID, '_pgds_returned_by', true );
				if ( pgds_newsroom_is_own_action( $by, $user_id ) ) {
					break;
				}
				$add(
					'returned-' . $post->ID,
					pgds_newsroom_event_time( $post, '_pgds_returned_at', $reason_times[ $post->ID ] ?? 0 ),
					'bad',
					'message',
					$name( $by ) . ' đã trả bài ' . $link . ' kèm ghi chú.'
				);
				break;
			case 'unpublished':
				$by = get_post_meta( $post->ID, '_pgds_unpublished_by', true );
				if ( pgds_newsroom_is_own_action( $by, $user_id ) ) {
					break;
				}
				$add(
					'unpublished-' . $post->ID,
					pgds_newsroom_event_time( $post, '_pgds_unpublished_at', $reason_times[ $post->ID ] ?? 0 ),
					'bad',
					'x',
					$name( $by ) . ' đã gỡ bài ' . $link . ' khỏi trang kèm ghi chú.'
				);
				break;
			case 'ready':
				$by = get_post_meta( $post->ID, '_pgds_approved_by', true );
				if ( pgds_newsroom_is_own_action( $by, $user_id ) ) {
					break;
				}
				$add(
					'approved-' . $post->ID,
					pgds_admin_gmt_timestamp( (string) get_post_meta( $post->ID, '_pgds_approved_at', true ) ),
					'ok',
					'check',
					$name( $by ) . ' đã duyệt ' . $link . '. Bài chờ quản trị viên xuất bản.'
				);
				break;
			case 'future':
				if ( pgds_newsroom_is_own_action( get_post_meta( $post->ID, '_pgds_scheduled_by', true ), $user_id ) ) {
					break;
				}
				$add(
					'future-' . $post->ID,
					pgds_newsroom_event_time( $post, '_pgds_scheduled_at' ),
					'ok',
					'clock',
					'Bài ' . $link . ' được hẹn đăng lúc ' . esc_html( pgds_admin_time( pgds_admin_local_timestamp( $post->post_date ) ) ) . '.'
				);
				break;
			case 'publish':
				if ( pgds_newsroom_is_own_action( get_post_meta( $post->ID, '_pgds_published_by', true ), $user_id ) ) {
					break;
				}
				$add( 'published-' . $post->ID, pgds_newsroom_event_time( $post, '_pgds_published_at', pgds_admin_gmt_timestamp( $post->post_date_gmt ) ), 'ok', 'globe', 'Bài ' . $link . ' đã được xuất bản.' );
				break;
		}
	}

	// Editors: submissions addressed to them or to the whole desk.
	if ( 'btv' === $role ) {
		$submitted = get_posts(
			array(
				'post_type'        => 'post',
				'posts_per_page'   => 30,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'date_query'       => array(
					array(
						'column' => 'post_modified',
						'after'  => $after_local,
					),
				),
				'suppress_filters' => false,
			) + pgds_article_status_query_args( 'pending' )
		);
		foreach ( $submitted as $post ) {
			// A departed or demoted assignee falls back to the whole desk.
			$assignee = pgds_sanitize_assignee( get_post_meta( $post->ID, '_pgds_assignee', true ) );
			if ( ( $assignee && $assignee !== $user_id ) || (int) $post->post_author === $user_id ) {
				continue;
			}
			$add(
				'submitted-' . $post->ID,
				pgds_newsroom_event_time( $post, '_pgds_submitted_at' ),
				'',
				'send',
				$assignee
					? $name( $post->post_author, '—' ) . ' gửi cho bạn ' . pgds_newsroom_post_link( $post ) . '.'
					: $name( $post->post_author, '—' ) . ' gửi duyệt ' . pgds_newsroom_post_link( $post ) . ' (Ban biên tập).'
			);
		}
	}

	// Administrators: approved articles waiting to be published.
	if ( 'qtv' === $role ) {
		$ready = get_posts(
			array(
				'post_type'        => 'post',
				'posts_per_page'   => 30,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'suppress_filters' => false,
			) + pgds_article_status_query_args( 'ready' )
		);
		foreach ( $ready as $post ) {
			$by = get_post_meta( $post->ID, '_pgds_approved_by', true );
			if ( pgds_newsroom_is_own_action( $by, $user_id ) ) {
				continue;
			}
			$proposed = pgds_article_proposed_time( $post->ID );
			$add(
				'ready-' . $post->ID,
				pgds_admin_gmt_timestamp( (string) get_post_meta( $post->ID, '_pgds_approved_at', true ) ),
				'',
				'check',
				$name( $by ) . ' đã duyệt ' . pgds_newsroom_post_link( $post ) . ( $proposed ? esc_html( ', đề xuất đăng ' . pgds_admin_time( $proposed ) ) : '' ) . '.'
			);
		}
	}

	// New Notes from others on the user's own articles.
	$notes = get_comments(
		array(
			'type'           => 'note',
			'status'         => 'all',
			'post_author'    => $user_id,
			'author__not_in' => array( $user_id ),
			'number'         => 30,
			'orderby'        => 'comment_date_gmt',
			'order'          => 'DESC',
			'date_query'     => array(
				array(
					'column' => 'comment_date_gmt',
					'after'  => $after,
				),
			),
		)
	);
	_prime_post_caches( array_unique( array_map( 'intval', wp_list_pluck( $notes, 'comment_post_ID' ) ) ), false, true );
	foreach ( $notes as $note ) {
		$content = trim( wp_strip_all_tags( (string) $note->comment_content ) );
		$post    = get_post( (int) $note->comment_post_ID );
		if ( ! $post instanceof WP_Post || 0 === strpos( $content, 'Trả bài:' ) || 0 === strpos( $content, 'Gỡ bài:' ) ) {
			continue;
		}
		$add(
			'note-' . $note->comment_ID,
			pgds_admin_gmt_timestamp( $note->comment_date_gmt ),
			'',
			'message',
			$name( $note->user_id, $note->comment_author ) . ' ghi chú trên ' . pgds_newsroom_post_link( $post ) . ': ' . esc_html( wp_trim_words( $content, 24, '…' ) )
		);
	}

	/**
	 * Filter the newsroom notifications of a user (account events, for example).
	 *
	 * Each item: key, time (Unix), kind ('', 'ok' or 'bad'), icon, html (already escaped).
	 *
	 * @param array $items   Notifications.
	 * @param int   $user_id User ID.
	 */
	$items = (array) apply_filters( 'pgds_newsroom_notifications', $items, $user_id );
	usort(
		$items,
		static function ( $a, $b ) {
			return (int) $b['time'] <=> (int) $a['time'];
		}
	);
	$items = array_slice( $items, 0, 30 );

	if ( $cacheable ) {
		pgds_notifications_cache_set( 'feed', $user_id, $version, $items );
	}

	return $items;
}

/**
 * When the user last marked the feed read.
 *
 * @param int $user_id User ID.
 * @return int Unix time.
 */
function pgds_notifications_read_at( $user_id ) {
	return (int) get_user_meta( (int) $user_id, 'pgds_notifications_read_at', true );
}

/**
 * Unread notifications for the bell (D6), from the per-user cache; the feed is built only on a
 * miss. The read mark is part of the fingerprint, so a new mark is never served a stale count.
 *
 * @param int $count   Count so far.
 * @param int $user_id User ID.
 * @return int
 */
function pgds_unread_notification_count( $count, $user_id ) {
	$user_id     = (int) $user_id;
	$read_at     = pgds_notifications_read_at( $user_id );
	$fingerprint = pgds_notifications_version() . '|' . $read_at;
	$unread      = pgds_notifications_cache_get( 'unread', $user_id, $fingerprint );
	if ( null === $unread ) {
		$unread = 0;
		foreach ( pgds_newsroom_notifications( $user_id ) as $item ) {
			if ( (int) $item['time'] > $read_at ) {
				++$unread;
			}
		}
		pgds_notifications_cache_set( 'unread', $user_id, $fingerprint, $unread );
	}

	return (int) $count + (int) $unread;
}
add_filter( 'pgds_unread_notification_count', 'pgds_unread_notification_count', 10, 2 );

/**
 * Mark every notification read (admin-post.php?action=pgds_notifications_read).
 */
function pgds_handle_notifications_read() {
	check_admin_referer( 'pgds_notifications_read' );
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html( 'Bạn không có quyền thực hiện thao tác này.' ), '', array( 'response' => 403 ) );
	}
	update_user_meta( get_current_user_id(), 'pgds_notifications_read_at', time() );
	pgds_bump_notifications_version();
	wp_safe_redirect( admin_url( 'admin.php?page=pgds-newsroom' ) );
	exit;
}
add_action( 'admin_post_pgds_notifications_read', 'pgds_handle_notifications_read' );

/**
 * Articles of one display status in the user's scope.
 *
 * @param string $status  Display status key.
 * @param int    $user_id User ID.
 * @param int    $limit   Rows.
 * @param array  $extra   Extra WP_Query arguments.
 * @return WP_Query
 */
function pgds_newsroom_queue( $status, $user_id, $limit = 5, array $extra = array() ) {
	$args = array_merge(
		pgds_article_status_query_args( $status ),
		array(
			'post_type'           => 'post',
			'posts_per_page'      => $limit,
			'ignore_sticky_posts' => true,
			'orderby'             => 'future' === $status ? array( 'date' => 'ASC', 'ID' => 'ASC' ) : array( 'modified' => 'DESC', 'ID' => 'DESC' ),
		)
	);
	if ( ! user_can( $user_id, 'edit_others_posts' ) ) {
		$args['author'] = (int) $user_id;
	}
	if ( isset( $extra['meta_query'] ) ) {
		$args['meta_query'] = array_merge( $args['meta_query'] ?? array(), $extra['meta_query'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		unset( $extra['meta_query'] );
	}

	return new WP_Query( array_merge( $args, $extra ) );
}

/**
 * One queue card.
 *
 * @param string   $title Card title.
 * @param int      $count Articles in the queue.
 * @param WP_Post[] $posts Rows to show.
 * @param array    $more  Link: href, label.
 * @param bool     $quiet Muted count (not this role's work).
 * @param callable $extra Optional extra line per row.
 * @return string
 */
function pgds_render_newsroom_queue( $title, $count, array $posts, array $more, $quiet = false, $extra = null ) {
	if ( $posts ) {
		$rows = '';
		foreach ( $posts as $post ) {
			$status = pgds_article_status_of( $post );
			$rows  .= sprintf(
				'<li>%1$s<div class="pgds-meta"><span class="pgds-tag">%2$s</span><span>%3$s</span><span>%4$s</span></div>%5$s%6$s</li>',
				pgds_newsroom_post_link( $post ),
				esc_html( pgds_editorial_surfaces()[ pgds_article_surface( $post->ID ) ]['label'] ?? 'Bài viết' ),
				esc_html( pgds_admin_user_name( (int) $post->post_author ) ),
				esc_html( pgds_admin_time( pgds_admin_local_timestamp( $post->post_modified ) ) ),
				pgds_render_progress( $status, $post ),
				$extra ? call_user_func( $extra, $post, $status ) : ''
			);
		}
		$body = '<ul class="pgds-mini">' . $rows . '</ul>';
	} else {
		$body = '<p class="pgds-muted">Không có bài nào.</p>';
	}

	return sprintf(
		'<section class="pgds-queue%1$s"><h2>%2$s<span>%3$s</span></h2>%4$s<a class="pgds-card-more" href="%5$s">%6$s</a></section>',
		$quiet || ! $count ? ' is-quiet' : '',
		esc_html( $title ),
		esc_html( number_format_i18n( $count ) ),
		$body, // Escaped while building.
		esc_url( $more['href'] ),
		esc_html( $more['label'] )
	);
}

/**
 * The three queues of the current role, and the greeting line.
 *
 * @param string $role    qtv|btv|pv.
 * @param int    $user_id User ID.
 * @return array{intro:string,cards:string}
 */
function pgds_newsroom_cards( $role, $user_id ) {
	$reason = static function ( $post, $status ) {
		return pgds_render_article_callout( $post, $status );
	};

	if ( 'pv' === $role ) {
		$returned = pgds_newsroom_queue( 'returned', $user_id );
		$drafts   = pgds_newsroom_queue( 'draft', $user_id );
		// "Đã gửi, đang chờ" covers both Chờ duyệt and Chờ xuất bản.
		$waiting  = new WP_Query(
			array(
				'post_type'      => 'post',
				'post_status'    => 'pending',
				'author'         => $user_id,
				'posts_per_page' => 5,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);
		$intro    = $returned->found_posts ? sprintf( 'Bạn có %d bài bị trả lại cần sửa.', $returned->found_posts ) : 'Hôm nay bạn viết gì?';
		$cards    = pgds_render_newsroom_queue( 'Cần sửa lại', (int) $returned->found_posts, $returned->posts, array( 'href' => pgds_articles_url( 'returned' ), 'label' => 'Xem bài bị trả lại' ), false, $reason )
			. pgds_render_newsroom_queue( 'Đang viết', (int) $drafts->found_posts, $drafts->posts, array( 'href' => pgds_articles_url( 'draft' ), 'label' => 'Tất cả bản nháp' ), true )
			. pgds_render_newsroom_queue( 'Đã gửi, đang chờ', (int) $waiting->found_posts, $waiting->posts, array( 'href' => pgds_articles_url( 'pending' ), 'label' => 'Theo dõi bài đã gửi' ), true );
	} elseif ( 'btv' === $role ) {
		$mine_meta = array(
			array(
				'key'   => '_pgds_assignee',
				'value' => (int) $user_id,
				'type'  => 'NUMERIC',
			),
		);
		$mine      = pgds_newsroom_queue( 'pending', $user_id, 5, array( 'meta_query' => $mine_meta ) );
		$all       = pgds_newsroom_queue( 'pending', $user_id );
		// The whole desk's queue: pending articles not addressed to this editor (unaddressed or sent to a colleague).
		$others    = pgds_newsroom_queue(
			'pending',
			$user_id,
			5,
			array(
				'meta_query' => array(
					array(
						'relation' => 'OR',
						array(
							'key'     => '_pgds_assignee',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_pgds_assignee',
							'value'   => (int) $user_id,
							'compare' => '!=',
							'type'    => 'NUMERIC',
						),
					),
				),
			)
		);
		$ready     = pgds_newsroom_queue( 'ready', $user_id );
		$intro     = sprintf( '%1$d bài đang chờ duyệt, %2$d bài gửi cho bạn.', $all->found_posts, $mine->found_posts );
		$cards     = pgds_render_newsroom_queue( 'Gửi cho bạn', (int) $mine->found_posts, $mine->posts, array( 'href' => pgds_articles_url( 'pending', array( 'mine' => 1 ) ), 'label' => 'Mở danh sách' ) )
			. pgds_render_newsroom_queue( 'Chờ duyệt, cả ban', (int) $others->found_posts, $others->posts, array( 'href' => pgds_articles_url( 'pending' ), 'label' => 'Tất cả bài chờ duyệt' ) )
			. pgds_render_newsroom_queue( 'Đã duyệt, chờ QTV', (int) $ready->found_posts, $ready->posts, array( 'href' => pgds_articles_url( 'ready' ), 'label' => 'Xem' ), true );
	} else {
		$ready       = pgds_newsroom_queue( 'ready', $user_id );
		$future      = pgds_newsroom_queue( 'future', $user_id );
		$unpublished = pgds_newsroom_queue( 'unpublished', $user_id );
		$approved    = static function ( $post ) {
			$by = (int) get_post_meta( $post->ID, '_pgds_approved_by', true );
			return $by ? '<div class="pgds-meta"><span>' . pgds_admin_icon( 'check', 13 ) . esc_html( 'Duyệt bởi ' . pgds_admin_user_name( $by ) ) . '</span></div>' : '';
		};
		$when        = static function ( $post ) {
			return '<div class="pgds-meta"><span>' . pgds_admin_icon( 'clock', 13 ) . esc_html( pgds_admin_time( pgds_admin_local_timestamp( $post->post_date ) ) ) . '</span></div>';
		};
		$intro       = sprintf( '%d bài đã được BTV duyệt và đang chờ bạn xuất bản.', $ready->found_posts );
		$cards       = pgds_render_newsroom_queue( 'Chờ xuất bản', (int) $ready->found_posts, $ready->posts, array( 'href' => pgds_articles_url( 'ready' ), 'label' => 'Mở hàng đợi xuất bản' ), false, $approved )
			. pgds_render_newsroom_queue( 'Hẹn giờ', (int) $future->found_posts, $future->posts, array( 'href' => pgds_articles_url( 'future' ), 'label' => 'Xem lịch' ), true, $when )
			. pgds_render_newsroom_queue( 'Đã gỡ', (int) $unpublished->found_posts, $unpublished->posts, array( 'href' => pgds_articles_url( 'unpublished' ), 'label' => 'Xem bài gỡ xuống' ), true, $reason );
	}

	return array(
		'intro' => $intro,
		'cards' => $cards,
	);
}

/**
 * Upcoming publications: scheduled articles and approved or pending ones with a proposed time.
 *
 * @param int $user_id User ID.
 * @return array<int,array{time:int,post:WP_Post,status:string}>
 */
function pgds_newsroom_schedule( $user_id ) {
	$scope = user_can( $user_id, 'edit_others_posts' ) ? array() : array( 'author' => (int) $user_id );
	$items = array();

	$future = get_posts(
		array_merge(
			array(
				'post_type'        => 'post',
				'post_status'      => 'future',
				'posts_per_page'   => 20,
				'orderby'          => 'date',
				'order'            => 'ASC',
				'suppress_filters' => false,
			),
			$scope
		)
	);
	foreach ( $future as $post ) {
		$items[] = array(
			'time'   => pgds_admin_local_timestamp( $post->post_date ),
			'post'   => $post,
			'status' => 'future',
		);
	}

	// The nearest proposals still ahead, in order (the stored site-local format sorts as text).
	$proposed = get_posts(
		array_merge(
			array(
				'post_type'        => 'post',
				'post_status'      => 'pending',
				'posts_per_page'   => 20,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'pgds_proposed' => array(
						'key'     => '_pgds_proposed_date',
						'value'   => wp_date( 'Y-m-d H:i:s' ),
						'compare' => '>=',
						'type'    => 'DATETIME',
					),
				),
				'orderby'          => array(
					'pgds_proposed' => 'ASC',
					'ID'            => 'ASC',
				),
				'suppress_filters' => false,
			),
			$scope
		)
	);
	foreach ( $proposed as $post ) {
		$time = pgds_article_proposed_time( $post->ID );
		if ( $time ) {
			$items[] = array(
				'time'   => $time,
				'post'   => $post,
				'status' => pgds_article_status_of( $post ),
			);
		}
	}

	usort(
		$items,
		static function ( $a, $b ) {
			return $a['time'] <=> $b['time'];
		}
	);

	return array_slice( $items, 0, 20 );
}

/**
 * Render the "Tòa soạn" page.
 */
function pgds_render_newsroom_page() {
	$user_id  = get_current_user_id();
	$role     = pgds_user_workflow_role();
	$user     = wp_get_current_user();
	$words    = preg_split( '/\s+/u', trim( (string) $user->display_name ) );
	$first    = $words ? (string) end( $words ) : (string) $user->display_name;
	$cards    = pgds_newsroom_cards( $role, $user_id );
	$notes    = pgds_newsroom_notifications( $user_id );
	$read_at  = pgds_notifications_read_at( $user_id );
	$unread   = (int) apply_filters( 'pgds_unread_notification_count', 0, $user_id );
	$schedule = pgds_newsroom_schedule( $user_id );
	?>
	<section class="pgds-hello">
		<div>
			<h1 class="pgds-page__title"><?php echo esc_html( 'Chào ' . $first ); ?></h1>
			<p><?php echo esc_html( $cards['intro'] ); ?></p>
		</div>
	</section>

	<div class="pgds-dash"><?php echo $cards['cards']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while building. ?></div>

	<div class="pgds-dash-lower">
		<section class="pgds-panel-card" aria-labelledby="pgds-notif-h">
			<header>
				<h2 id="pgds-notif-h">Thông báo <span><?php echo esc_html( sprintf( '%d chưa đọc', $unread ) ); ?></span></h2>
				<?php // Always offered, as in the mockup; with nothing unread it only moves the read mark forward. ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="pgds_notifications_read">
					<?php wp_nonce_field( 'pgds_notifications_read' ); ?>
					<button type="submit" class="pgds-btn pgds-btn-sm pgds-btn-ghost">Đánh dấu đã đọc</button>
				</form>
			</header>
			<?php if ( $notes ) : ?>
				<ul class="pgds-notifs">
					<?php foreach ( $notes as $item ) : ?>
						<?php $is_read = (int) $item['time'] <= $read_at; ?>
						<li class="pgds-notif<?php echo $item['kind'] ? ' is-' . esc_attr( $item['kind'] ) : ''; ?><?php echo $is_read ? ' is-read' : ''; ?>">
							<span class="pgds-notif__ic" aria-hidden="true"><?php echo pgds_admin_icon( $item['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?></span>
							<div class="pgds-notif__text"><?php echo wp_kses_post( $item['html'] ); ?><span class="pgds-notif__time"><?php echo esc_html( pgds_admin_time( (int) $item['time'] ) ); ?></span></div>
							<span class="pgds-notif__dot" role="img" aria-label="<?php echo esc_attr( $is_read ? 'Đã đọc' : 'Chưa đọc' ); ?>"></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="pgds-muted pgds-panel-empty">Chưa có thông báo nào trong 30 ngày qua.</p>
			<?php endif; ?>
		</section>

		<section class="pgds-panel-card" aria-labelledby="pgds-up-h">
			<header><h2 id="pgds-up-h">Lịch xuất bản <span><?php echo esc_html( sprintf( '%d bài', count( $schedule ) ) ); ?></span></h2></header>
			<?php if ( $schedule ) : ?>
				<ul class="pgds-upcoming">
					<?php foreach ( $schedule as $item ) : ?>
						<li>
							<time datetime="<?php echo esc_attr( wp_date( 'c', $item['time'] ) ); ?>"><?php echo esc_html( wp_date( 'H:i', $item['time'] ) ); ?><small><?php echo esc_html( wp_date( 'd/m', $item['time'] ) ); ?></small></time>
							<div><?php echo pgds_newsroom_post_link( $item['post'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped link. ?><div class="pgds-meta"><span><?php echo pgds_render_status_pill( $item['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped pill. ?></span></div></div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="pgds-muted pgds-panel-empty">Chưa có bài nào được hẹn giờ.</p>
			<?php endif; ?>
		</section>
	</div>
	<?php
}
add_action( 'pgds_admin_page_newsroom', 'pgds_render_newsroom_page' );
