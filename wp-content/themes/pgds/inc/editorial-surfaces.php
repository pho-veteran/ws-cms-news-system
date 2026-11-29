<?php
/**
 * Editorial surfaces built on the shared post data model.
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return the immutable editorial-surface registry.
 *
 * Category slugs are configuration; term IDs are resolved at runtime so the
 * workflow remains portable between WordPress installations.
 *
 * @return array<string,array<string,mixed>>
 */
function pgds_editorial_surfaces() {
	return array(
		'article'            => array(
			'label'         => 'Bài viết',
			'singular'      => 'bài viết',
			'icon'          => 'dashicons-media-document',
			'primary_slugs' => array(
				'tin-phat-su',
				'song-an-lanh',
				'am-thuc-chay',
				'loi-song-xanh',
				'phat-tich',
				'tot-doi-dep-dao',
			),
			'fixed_primary' => '',
			'language'      => 'vi',
		),
		'emagazine'         => array(
			'label'         => 'E-magazine',
			'singular'      => 'E-magazine',
			'icon'          => 'dashicons-book-alt',
			'primary_slugs' => array( 'emagazine' ),
			'fixed_primary' => 'emagazine',
			'language'      => 'vi',
		),
		'video'             => array(
			'label'         => 'Video',
			'singular'      => 'video',
			'icon'          => 'dashicons-video-alt3',
			'primary_slugs' => array( 'video' ),
			'fixed_primary' => 'video',
			'language'      => 'vi',
		),
		'vietnam-buddhism' => array(
			'label'         => 'Vietnam Buddhism',
			'singular'      => 'Vietnam Buddhism article',
			'icon'          => 'dashicons-translation',
			'primary_slugs' => array( 'vietnam-buddhism' ),
			'fixed_primary' => 'vietnam-buddhism',
			'language'      => 'en',
		),
	);
}

/**
 * Sanitize a surface key against the registry.
 *
 * @param mixed $surface Candidate surface.
 * @return string Empty when invalid.
 */
function pgds_sanitize_editorial_surface( $surface ) {
	$surface = is_scalar( $surface ) ? sanitize_key( (string) $surface ) : '';

	return isset( pgds_editorial_surfaces()[ $surface ] ) ? $surface : '';
}

/**
 * Resolve one surface from a canonical primary-category slug.
 *
 * @param string $slug Category slug.
 * @return string Empty when the slug does not define a surface.
 */
function pgds_editorial_surface_from_slug( $slug ) {
	foreach ( pgds_editorial_surfaces() as $surface => $definition ) {
		if ( in_array( $slug, $definition['primary_slugs'], true ) ) {
			return $surface;
		}
	}

	return '';
}

/**
 * Classify explicit primary/category values without reading a post.
 *
 * @param int   $primary_id  Primary category term ID.
 * @param int[] $assigned_ids Assigned category term IDs.
 * @return array{surface:string,valid:bool,reason:string,primary_id:int,primary_slug:string}
 */
function pgds_classify_editorial_values( $primary_id, array $assigned_ids ) {
	$primary_id   = absint( $primary_id );
	$assigned_ids = array_map( 'intval', $assigned_ids );
	$term         = $primary_id ? get_term( $primary_id, 'category' ) : null;

	if ( ! $primary_id ) {
		return array(
			'surface'      => 'article',
			'valid'        => false,
			'reason'       => 'missing_primary',
			'primary_id'   => 0,
			'primary_slug' => '',
		);
	}

	if ( ! $term instanceof WP_Term || ! in_array( $primary_id, $assigned_ids, true ) ) {
		return array(
			'surface'      => 'article',
			'valid'        => false,
			'reason'       => 'invalid_primary',
			'primary_id'   => $primary_id,
			'primary_slug' => $term instanceof WP_Term ? $term->slug : '',
		);
	}

	$surface = pgds_editorial_surface_from_slug( $term->slug );
	if ( ! $surface ) {
		return array(
			'surface'      => 'article',
			'valid'        => false,
			'reason'       => 'unsupported_primary',
			'primary_id'   => $primary_id,
			'primary_slug' => $term->slug,
		);
	}

	return array(
		'surface'      => $surface,
		'valid'        => true,
		'reason'       => '',
		'primary_id'   => $primary_id,
		'primary_slug' => $term->slug,
	);
}

/**
 * Classify a post for the admin workflow.
 *
 * Invalid and legacy classifications intentionally fall back to Article so no
 * post disappears from every editorial list.
 *
 * @param int $post_id Post ID.
 * @return array{surface:string,valid:bool,reason:string,primary_id:int,primary_slug:string}
 */
function pgds_get_editorial_classification( $post_id ) {
	$post_id      = absint( $post_id );
	$primary_id   = (int) get_post_meta( $post_id, '_pgds_primary_cat', true );
	$assigned_ids = wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) );
	$assigned_ids = is_array( $assigned_ids ) ? array_map( 'intval', $assigned_ids ) : array();

	return pgds_classify_editorial_values( $primary_id, $assigned_ids );
}

/**
 * Build the SQL predicate for posts with a valid primary/category pair.
 *
 * @param int[] $term_ids Allowed primary term IDs.
 * @return string
 */
function pgds_editorial_valid_pair_sql( array $term_ids ) {
	global $wpdb;

	$term_ids = array_values( array_filter( array_map( 'absint', $term_ids ) ) );
	if ( ! $term_ids ) {
		return '0 = 1';
	}

	$ids = implode( ',', $term_ids );

	return "EXISTS (
		SELECT 1
		FROM {$wpdb->postmeta} pgds_surface_meta
		INNER JOIN {$wpdb->term_relationships} pgds_surface_rel
			ON pgds_surface_rel.object_id = pgds_surface_meta.post_id
		INNER JOIN {$wpdb->term_taxonomy} pgds_surface_tax
			ON pgds_surface_tax.term_taxonomy_id = pgds_surface_rel.term_taxonomy_id
		WHERE pgds_surface_meta.post_id = {$wpdb->posts}.ID
			AND pgds_surface_meta.meta_key = '_pgds_primary_cat'
			AND pgds_surface_tax.taxonomy = 'category'
			AND pgds_surface_tax.term_id IN ({$ids})
			AND CAST(pgds_surface_meta.meta_value AS UNSIGNED) = pgds_surface_tax.term_id
	)";
}

/**
 * Resolve canonical category IDs for classification queries.
 *
 * @param string[] $slugs Category slugs.
 * @return int[]
 */
function pgds_editorial_term_ids( array $slugs ) {
	$ids = array();
	foreach ( $slugs as $slug ) {
		$term = pgds_category_term( $slug );
		if ( $term instanceof WP_Term ) {
			$ids[] = (int) $term->term_id;
		}
	}

	return $ids;
}

function pgds_category_archive_primary_where( $where, $query ) {
	if ( is_admin() ) {
		return $where;
	}

	// The category hero runs a secondary query that must filter exactly like the archive.
	$hero_term_id = (int) $query->get( 'pgds_category_hero' );
	if ( $hero_term_id ) {
		$term = get_term( $hero_term_id, 'category' );
	} elseif ( $query->is_main_query() && $query->is_category() ) {
		$term = $query->get_queried_object();
	} else {
		return $where;
	}

	if ( ! $term instanceof WP_Term ) {
		return $where;
	}

	$branch = get_term_children( $term->term_id, 'category' );
	if ( is_wp_error( $branch ) ) {
		return $where;
	}
	$branch[] = $term->term_id;

	// Posts without a valid primary keep their native category archive membership.
	$other_primary_ids = array_diff( pgds_editorial_term_ids( pgds_category_slugs() ), $branch );
	return $where . ' AND NOT (' . pgds_editorial_valid_pair_sql( $other_primary_ids ) . ')';
}
add_filter( 'posts_where', 'pgds_category_archive_primary_where', 10, 2 );

/**
 * Number of newest posts shown in the category hero on every archive page.
 */
const PGDS_CATEGORY_HERO_COUNT = 5;

/**
 * Whether a query is the reader-facing category archive list.
 *
 * @param WP_Query $query Query.
 * @return bool
 */
function pgds_is_category_archive_list_query( $query ) {
	return ! is_admin() && $query instanceof WP_Query && $query->is_main_query() && $query->is_category() && ! $query->is_feed();
}

/**
 * Start the category list after the hero posts on every page.
 *
 * Page 1 lists posts 6..(5 + ppp), page n the next ppp posts. The hero is queried
 * separately (pgds_category_hero_posts()), so it stays the same on every page.
 *
 * @param WP_Query $query Query.
 */
function pgds_category_archive_offset( $query ) {
	if ( ! pgds_is_category_archive_list_query( $query ) ) {
		return;
	}

	$per_page = max( 1, (int) get_option( 'posts_per_page' ) );
	$paged    = max( 1, (int) $query->get( 'paged' ) );
	$query->set( 'posts_per_page', $per_page );
	$query->set( 'offset', PGDS_CATEGORY_HERO_COUNT + ( $paged - 1 ) * $per_page );
}
add_action( 'pre_get_posts', 'pgds_category_archive_offset' );

/**
 * Leave the hero posts out of the list count so max_num_pages matches the offset.
 *
 * @param int      $found_posts Found posts.
 * @param WP_Query $query       Query.
 * @return int
 */
function pgds_category_archive_found_posts( $found_posts, $query ) {
	if ( ! pgds_is_category_archive_list_query( $query ) ) {
		return $found_posts;
	}

	return max( 0, (int) $found_posts - PGDS_CATEGORY_HERO_COUNT );
}
add_filter( 'found_posts', 'pgds_category_archive_found_posts', 10, 2 );

/**
 * The category's newest posts for the hero, filtered like the archive list.
 *
 * @param WP_Term $term Category.
 * @return WP_Post[]
 */
function pgds_category_hero_posts( $term ) {
	if ( ! $term instanceof WP_Term ) {
		return array();
	}

	$query = new WP_Query(
		array(
			'post_type'           => 'post',
			'cat'                 => (int) $term->term_id,
			'posts_per_page'      => PGDS_CATEGORY_HERO_COUNT,
			'ignore_sticky_posts' => true,
			'no_found_rows'       => true,
			'pgds_category_hero'  => (int) $term->term_id,
		)
	);

	return $query->posts;
}

function pgds_prevent_editorial_category_fallback( $data, $postarr ) {
	static $clear_default = null;
	if ( $clear_default ) {
		remove_action( 'set_object_terms', $clear_default );
		$clear_default = null;
	}
	if ( 'post' !== $data['post_type'] || array_filter( (array) ( $postarr['post_category'] ?? array() ) ) ) {
		return $data;
	}

	$classic_nonce = isset( $_POST['pgds_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['pgds_meta_nonce'] ) ) : '';
	if ( 'draft' !== $data['post_status'] && ! wp_verify_nonce( $classic_nonce, 'pgds_meta_save' ) ) {
		return $data;
	}

	// Core has already resolved the fallback. Remove it before later form and REST term writes.
	$post_id       = (int) ( $postarr['ID'] ?? 0 );
	$default_id    = (int) get_option( 'default_category' );
	$clear_default = static function ( $saved_id, $terms, $tt_ids, $taxonomy ) use ( $post_id, $default_id, &$clear_default ) {
		if ( 'category' !== $taxonomy || array( $default_id ) !== array_map( 'intval', $terms ) || ( $post_id && $post_id !== $saved_id ) ) {
			return;
		}
		remove_action( 'set_object_terms', $clear_default );
		$clear_default = null;
		wp_remove_object_terms( $saved_id, $default_id, 'category' );
	};
	add_action( 'set_object_terms', $clear_default, 10, 4 );

	return $data;
}
add_filter( 'wp_insert_post_data', 'pgds_prevent_editorial_category_fallback', PHP_INT_MAX, 2 );

/*
 * Default-category leak.
 *
 * `tin-phat-su` is the site's default_category, so core attaches it to any post saved
 * without categories. The block editor then keeps that term in its edited state and sends
 * it back with the next save, next to the primary the editor picked, so the article also
 * shows up in "Tin Phật sự". The rule below: when a post has a valid primary outside the
 * default branch, the default category is removed on every save unless an editor
 * explicitly ticked it (recorded in _pgds_default_cat_explicit).
 */

/**
 * Whether a term is the default category or one of its descendants.
 *
 * @param int $term_id    Category term ID.
 * @param int $default_id Default category term ID.
 * @return bool
 */
function pgds_is_default_category_branch( $term_id, $default_id ) {
	$term_id    = (int) $term_id;
	$default_id = (int) $default_id;
	if ( ! $term_id || ! $default_id ) {
		return false;
	}

	return $term_id === $default_id || term_is_ancestor_of( $default_id, $term_id, 'category' );
}

/**
 * Record whether the default category was chosen by an editor or added by core.
 *
 * Core's fallback writes exactly the default term. An editor choice adds the default term
 * next to at least one other category. Removing the default term clears the record.
 *
 * @param int    $object_id  Object ID.
 * @param array  $terms      Requested terms.
 * @param array  $tt_ids     New term taxonomy IDs.
 * @param string $taxonomy   Taxonomy.
 * @param bool   $append     Whether terms were appended.
 * @param array  $old_tt_ids Previous term taxonomy IDs.
 */
function pgds_track_default_category_choice( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
	unset( $terms );
	if ( 'category' !== $taxonomy || 'post' !== get_post_type( $object_id ) ) {
		return;
	}

	$default = get_term( (int) get_option( 'default_category' ), 'category' );
	if ( ! $default instanceof WP_Term ) {
		return;
	}

	$default_tt = (int) $default->term_taxonomy_id;
	$new_tt     = array_map( 'intval', (array) $tt_ids );
	$old_tt     = array_map( 'intval', (array) $old_tt_ids );
	$all_tt     = $append ? array_unique( array_merge( $old_tt, $new_tt ) ) : $new_tt;

	if ( ! in_array( $default_tt, $all_tt, true ) ) {
		delete_post_meta( $object_id, '_pgds_default_cat_explicit' );
		return;
	}

	if ( ! in_array( $default_tt, $old_tt, true ) && count( $all_tt ) > 1 ) {
		update_post_meta( $object_id, '_pgds_default_cat_explicit', 1 );
	}
}
add_action( 'set_object_terms', 'pgds_track_default_category_choice', 5, 6 );

/**
 * Whether the post carries the default category only because of core's fallback.
 *
 * @param int  $post_id      Post ID.
 * @param bool $respect_choice Whether an explicit editor choice keeps the term.
 * @return bool
 */
function pgds_has_default_category_leak( $post_id, $respect_choice = true ) {
	$post_id    = absint( $post_id );
	$default_id = (int) get_option( 'default_category' );
	if ( ! $post_id || ! $default_id || 'post' !== get_post_type( $post_id ) ) {
		return false;
	}

	$assigned = wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) );
	$assigned = is_array( $assigned ) ? array_map( 'intval', $assigned ) : array();
	if ( ! in_array( $default_id, $assigned, true ) ) {
		return false;
	}

	$primary_id = pgds_validate_primary_category_id( get_post_meta( $post_id, '_pgds_primary_cat', true ), $post_id, $assigned );
	if ( ! $primary_id || pgds_is_default_category_branch( $primary_id, $default_id ) ) {
		return false;
	}

	return ! ( $respect_choice && get_post_meta( $post_id, '_pgds_default_cat_explicit', true ) );
}

/**
 * Remove a leaked default category from a post. Other secondary categories stay.
 *
 * @param int $post_id Post ID.
 * @return bool True when the term was removed.
 */
function pgds_remove_default_category_leak( $post_id ) {
	if ( pgds_category_migration_context() || ! pgds_has_default_category_leak( $post_id ) ) {
		return false;
	}

	$removed = wp_remove_object_terms( $post_id, (int) get_option( 'default_category' ), 'category' );
	clean_object_term_cache( $post_id, 'post' );

	return true === $removed;
}

/**
 * Save-path hook: runs after the meta box, REST meta and term writes.
 *
 * @param int $post_id Post ID.
 */
function pgds_strip_default_category_after_save( $post_id ) {
	$post_id = $post_id instanceof WP_Post ? $post_id->ID : $post_id;
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
		return;
	}
	pgds_remove_default_category_leak( $post_id );
}
add_action( 'rest_after_insert_post', 'pgds_strip_default_category_after_save', 30, 1 );
add_action( 'wp_after_insert_post', 'pgds_strip_default_category_after_save', 30, 1 );

/**
 * Read the allowlisted surface carried by the current admin request.
 *
 * @return string Empty when absent or invalid.
 */
function pgds_requested_editorial_surface() {
	if ( isset( $_GET['pgds_surface'] ) ) {
		return pgds_sanitize_editorial_surface( wp_unslash( $_GET['pgds_surface'] ) );
	}
	if ( isset( $_POST['pgds_surface'] ) ) {
		return pgds_sanitize_editorial_surface( wp_unslash( $_POST['pgds_surface'] ) );
	}

	return '';
}

/**
 * Resolve the active editor surface from request context or stored data.
 *
 * @param int $post_id Optional post ID.
 * @return string
 */
function pgds_current_editorial_surface( $post_id = 0 ) {
	$requested = pgds_requested_editorial_surface();
	if ( $requested ) {
		return $requested;
	}

	if ( $post_id ) {
		return pgds_get_editorial_classification( $post_id )['surface'];
	}

	return 'article';
}

/**
 * Build a native Posts-list URL for a surface.
 *
 * @param string $surface Surface key.
 * @param array  $args    Additional query arguments.
 * @return string
 */
function pgds_editorial_list_url( $surface, array $args = array() ) {
	$surface = pgds_sanitize_editorial_surface( $surface );
	$surface = $surface ? $surface : 'article';

	return add_query_arg(
		array_merge(
			array(
				'post_type'    => 'post',
				'pgds_surface' => $surface,
			),
			$args
		),
		admin_url( 'edit.php' )
	);
}

/**
 * Build a native Add Post URL for a surface.
 *
 * @param string $surface Surface key.
 * @return string
 */
function pgds_editorial_new_url( $surface ) {
	$surface = pgds_sanitize_editorial_surface( $surface );
	$surface = $surface ? $surface : 'article';

	return add_query_arg(
		array(
			'post_type'    => 'post',
			'pgds_surface' => $surface,
		),
		admin_url( 'post-new.php' )
	);
}

/**
 * Resolve the target category slug for a classification submission.
 *
 * @param string $surface     Surface key.
 * @param string $article_slug Article primary slug when selecting Article.
 * @return string|WP_Error
 */
function pgds_editorial_target_slug( $surface, $article_slug = '' ) {
	$surface     = pgds_sanitize_editorial_surface( $surface );
	$definitions = pgds_editorial_surfaces();

	if ( ! $surface ) {
		return new WP_Error( 'pgds_invalid_editorial_surface' );
	}

	if ( 'article' !== $surface ) {
		return $definitions[ $surface ]['fixed_primary'];
	}

	$article_slug = sanitize_title( $article_slug );
	if ( ! in_array( $article_slug, $definitions['article']['primary_slugs'], true ) ) {
		return new WP_Error( 'pgds_article_category_required' );
	}

	return $article_slug;
}

/**
 * Atomically apply the workflow classification as far as WordPress APIs allow.
 *
 * The previous category set and primary metadata are restored if either write
 * fails. Secondary categories are preserved; only the previous primary is
 * replaced when the surface changes.
 *
 * @param int    $post_id      Post ID.
 * @param string $surface      Surface key.
 * @param string $article_slug Article primary slug when selecting Article.
 * @return int|WP_Error Target term ID or error.
 */
function pgds_apply_editorial_classification( $post_id, $surface, $article_slug = '' ) {
	$post_id = absint( $post_id );
	$post    = get_post( $post_id );
	if ( ! $post instanceof WP_Post || 'post' !== $post->post_type ) {
		return new WP_Error( 'pgds_invalid_editorial_post' );
	}

	$target_slug = pgds_editorial_target_slug( $surface, $article_slug );
	if ( is_wp_error( $target_slug ) ) {
		return $target_slug;
	}

	$target = pgds_category_term( $target_slug );
	if ( ! $target instanceof WP_Term ) {
		return new WP_Error( 'pgds_missing_editorial_category' );
	}

	$previous_categories = wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) );
	$previous_categories = is_array( $previous_categories ) ? array_map( 'intval', $previous_categories ) : array();
	$previous_primary    = (int) get_post_meta( $post_id, '_pgds_primary_cat', true );
	$next_categories     = $previous_categories;

	if ( $previous_primary && $previous_primary !== (int) $target->term_id ) {
		$next_categories = array_values( array_diff( $next_categories, array( $previous_primary ) ) );
	}
	$next_categories[] = (int) $target->term_id;
	$next_categories   = array_values( array_unique( array_map( 'intval', $next_categories ) ) );

	$set_result = wp_set_post_categories( $post_id, $next_categories, false );
	if ( is_wp_error( $set_result ) ) {
		return new WP_Error( 'pgds_classification_write_failed' );
	}

	$updated = update_post_meta( $post_id, '_pgds_primary_cat', (int) $target->term_id );
	if ( false === $updated && (int) get_post_meta( $post_id, '_pgds_primary_cat', true ) !== (int) $target->term_id ) {
		wp_set_post_categories( $post_id, $previous_categories, false );
		if ( $previous_primary ) {
			update_post_meta( $post_id, '_pgds_primary_cat', $previous_primary );
		} else {
			delete_post_meta( $post_id, '_pgds_primary_cat' );
		}

		return new WP_Error( 'pgds_classification_write_failed' );
	}

	// Keeping old categories as secondaries must not keep core's default-category fallback.
	pgds_remove_default_category_leak( $post_id );

	return (int) $target->term_id;
}

/**
 * Pre-classify specialized auto-drafts created through their Add New route.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Inserted post.
 * @param bool    $update  Whether this was an update.
 */
function pgds_classify_specialized_auto_draft( $post_id, $post, $update ) {
	if ( $update || ! $post instanceof WP_Post || 'post' !== $post->post_type || 'auto-draft' !== $post->post_status ) {
		return;
	}

	$surface     = pgds_requested_editorial_surface();
	$definitions = pgds_editorial_surfaces();
	if ( ! $surface || empty( $definitions[ $surface ]['fixed_primary'] ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	pgds_apply_editorial_classification( $post_id, $surface );
}
add_action( 'wp_after_insert_post', 'pgds_classify_specialized_auto_draft', 5, 3 );

/**
 * Register the editor-only grouping for E-magazine block patterns.
 */
function pgds_register_editorial_pattern_category() {
	if ( function_exists( 'register_block_pattern_category' ) ) {
		register_block_pattern_category(
			'pgds-emagazine',
			array( 'label' => __( 'PGDS E-magazine', 'pgds' ) )
		);
	}
}
add_action( 'init', 'pgds_register_editorial_pattern_category' );
