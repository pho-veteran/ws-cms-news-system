<?php
/**
 * Pending counts per editorial surface (pgds_editorial_pending_counts()).
 *
 * The per-surface menus and their badges were removed in Phase 3 (#65): the "Bài viết" status
 * sub-menu shows the counts now. The aggregate stays, so this test checks it directly: it agrees
 * with the native pending views, costs one SQL query cold and none warm, and follows status and
 * category changes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'SAVEQUERIES' ) ) {
	define( 'SAVEQUERIES', true );
}

global $wpdb;
$previous_user = get_current_user_id();
$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ids' ) );
wp_set_current_user( (int) reset( $admin ) );
$definitions = pgds_editorial_surfaces();
$posts = array();
$failures = array();
$assert = static function ( $condition, $message ) use ( &$failures ) {
	if ( ! $condition ) {
		$failures[] = $message;
	}
};

$read_counts = static function () use ( $definitions, $wpdb ) {
	$before = count( $wpdb->queries ?? array() );
	$counts = pgds_editorial_pending_counts();
	$queries = array_filter( array_slice( $wpdb->queries ?? array(), $before ), static function ( $entry ) {
		return str_contains( $entry[0], 'pgds_surface_meta' ) || str_contains( $entry[0], 'SELECT FOUND_ROWS()' );
	} );
	$result = array();
	foreach ( array_keys( $definitions ) as $surface ) {
		$result[ $surface ] = (int) ( $counts[ $surface ] ?? 0 );
	}
	return array( $result, count( $queries ) );
};

try {
	$assert( ! function_exists( 'pgds_pending_menu_bubbles' ), 'The per-surface menu badges are gone with the surface menus.' );

	$expected = array();
	foreach ( $definitions as $surface => $definition ) {
		$expected[ $surface ] = pgds_editorial_view_count( $surface, 'pending' );
	}
	list( $initial ) = $read_counts();
	$assert( $initial === $expected, 'Initial counts agree with the native pending views.' );
	foreach ( $definitions as $surface => $definition ) {
		$term = (int) pgds_category_term( $definition['primary_slugs'][0] )->term_id;
		$posts[ $surface ] = wp_insert_post( array(
			'post_title'    => 'PGDS pending count ' . $surface,
			'post_status'   => 'pending',
			'post_category' => array( $term ),
			'meta_input'    => array( '_pgds_primary_cat' => $term ),
		) );
		++$expected[ $surface ];
	}
	$posts['unclassified'] = wp_insert_post( array( 'post_title' => 'PGDS unclassified pending count', 'post_status' => 'pending' ) );
	++$expected['article'];
	list( $cold_counts, $cold_queries ) = $read_counts();
	list( $warm_counts, $warm_queries ) = $read_counts();
	WP_CLI::log( sprintf( 'Pending count queries (cold / warm): %d / %d.', $cold_queries, $warm_queries ) );
	$assert( $cold_counts === $expected && $warm_counts === $expected, 'All four counts are correct, including unclassified Article posts.' );
	$assert( 1 === $cold_queries && 0 === $warm_queries, 'Counts use one SQL aggregate when cold and no count query when warm.' );

	wp_update_post( array( 'ID' => $posts['article'], 'post_status' => 'draft' ) );
	--$expected['article'];
	pgds_apply_editorial_classification( $posts['video'], 'article', 'phat-tich' );
	--$expected['video'];
	++$expected['article'];
	list( $updated ) = $read_counts();
	$assert( $expected === $updated, 'Changing status or category invalidates the counts.' );
} finally {
	wp_set_current_user( $previous_user );
	foreach ( $posts as $post_id ) {
		wp_delete_post( $post_id, true );
	}
}

if ( $failures ) {
	WP_CLI::error( implode( "\n", $failures ) );
}
WP_CLI::success( 'Pending count regressions passed.' );
