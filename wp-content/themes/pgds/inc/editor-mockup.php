<?php
/**
 * Article editor in the mockup layout over the native block editor (D14, "cách A").
 *
 * The editor stays WordPress's block editor on the same route (post.php / post-new.php):
 * blocks, autosave, post lock, preview, revisions, Notes and the native Save / Submit for
 * Review / Publish / Schedule buttons are untouched. This module only dresses it like the
 * mockup editor (docs/mockups/cms-admin/editor.js):
 *
 * - editor-mockup.css restyles Gutenberg's header, sidebar and buttons;
 * - editor-mockup.js (vanilla ES2020 over the `window.wp` globals, no build step) adds the
 *   header crumb (back link, type tag, stepper, status, save time), header proxies of the
 *   PGDS review buttons, the canvas banners, and the panel tabs Thông tin / Trang chủ / SEO /
 *   Trao đổi as PluginDocumentSettingPanel containers. The PGDS and SEO Framework meta boxes
 *   are moved into those containers; every moved control keeps Gutenberg's meta-box <form>
 *   as its form owner (the `form` attribute), so the meta-box save still posts it;
 * - editor-canvas.css is handed to the editor iframe (editor settings) for the canvas
 *   column and the Canvas Title / Canvas Body typography.
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current admin screen is the block editor of an article (post type `post`).
 *
 * @return bool
 */
function pgds_is_article_block_editor() {
	if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
		return false;
	}
	$screen = get_current_screen();

	return $screen && 'post' === $screen->base && 'post' === $screen->post_type && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor();
}

/**
 * Canvas styles for the editor iframe: the shell tokens followed by editor-canvas.css.
 *
 * The shell's `:root` block is reused so the canvas uses the same `--pgds-*` values; the editor
 * scopes `:root` and `body` to `.editor-styles-wrapper`.
 *
 * @return string
 */
function pgds_editor_canvas_css() {
	$dir    = get_template_directory() . '/assets/admin/';
	$shell  = (string) file_get_contents( $dir . 'shell.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
	$canvas = (string) file_get_contents( $dir . 'editor-canvas.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.
	$tokens = preg_match( '/:root\s*\{[^}]*\}/', $shell, $m ) ? $m[0] : '';

	return $tokens . "\n" . $canvas;
}

/**
 * Hand the canvas styles to the article editor.
 *
 * @param array                   $settings Editor settings.
 * @param WP_Block_Editor_Context $context  Editor context.
 * @return array
 */
function pgds_editor_mockup_settings( $settings, $context ) {
	if ( ! $context instanceof WP_Block_Editor_Context || ! $context->post instanceof WP_Post || 'post' !== $context->post->post_type ) {
		return $settings;
	}
	$settings['styles']   = isset( $settings['styles'] ) && is_array( $settings['styles'] ) ? $settings['styles'] : array();
	$settings['styles'][] = array(
		'css'            => pgds_editor_canvas_css(),
		'__unstableType' => 'theme',
		'isGlobalStyles' => false,
	);

	return $settings;
}
add_filter( 'block_editor_settings_all', 'pgds_editor_mockup_settings', 20, 2 );

/**
 * "H:i · d/m" of a site-local or GMT time string, '' when empty.
 *
 * @param string $time Time string.
 * @param bool   $gmt  Whether the string is GMT.
 * @return string
 */
function pgds_editor_short_time( $time, $gmt = false ) {
	$time = trim( (string) $time );
	if ( '' === $time ) {
		return '';
	}
	try {
		$date = new DateTimeImmutable( $time, $gmt ? new DateTimeZone( 'UTC' ) : wp_timezone() );
	} catch ( Exception $e ) {
		return '';
	}

	return wp_date( 'H:i · d/m', $date->getTimestamp() );
}

/**
 * Banner the editor shows above the canvas for the article's stored state (mockup
 * `renderEdHead`): who returned it and why, why it was taken down, the proposed publish time,
 * or that the article is live. Each part is plain text; `b` parts are bold.
 *
 * @param WP_Post $post   Post.
 * @param string  $status Display status key.
 * @param string  $role   qtv|btv|pv.
 * @return array{tone:string,icon:string,parts:array}|null
 */
function pgds_editor_banner( WP_Post $post, $status, $role ) {
	$name = static function ( $user_id ) {
		$user = $user_id ? get_userdata( (int) $user_id ) : false;
		return $user ? $user->display_name : 'Biên tập viên';
	};
	if ( 'returned' === $status ) {
		$note = trim( (string) get_post_meta( $post->ID, '_pgds_return_note', true ) );
		if ( '' === $note ) {
			return null;
		}
		$when = pgds_editor_short_time( get_post_meta( $post->ID, '_pgds_returned_at', true ), true );
		return array(
			'tone'  => 'danger',
			'icon'  => 'message',
			'parts' => array(
				array( 'b' => true, 't' => $name( get_post_meta( $post->ID, '_pgds_returned_by', true ) ) . ' đã trả bài' ),
				array( 't' => ( $when ? ' lúc ' . $when : '' ) . ': “' . $note . '” Sửa xong, bấm ' ),
				array( 'b' => true, 't' => 'Gửi duyệt' ),
				array( 't' => '.' ),
			),
		);
	}
	if ( 'unpublished' === $status ) {
		$note = trim( (string) get_post_meta( $post->ID, '_pgds_unpublished_note', true ) );
		return array(
			'tone'  => 'neutral',
			'icon'  => 'lock',
			'parts' => array(
				array( 'b' => true, 't' => 'Bài đã bị gỡ khỏi trang.' ),
				array( 't' => '' !== $note ? ' Lý do: ' . $note : '' ),
			),
		);
	}
	if ( in_array( $status, array( 'pending', 'ready' ), true ) && 'pv' !== $role ) {
		$proposed = pgds_editor_short_time( get_post_meta( $post->ID, '_pgds_proposed_date', true ) );
		if ( '' === $proposed ) {
			return null;
		}
		return array(
			'tone'  => 'violet',
			'icon'  => 'clock',
			'parts' => array(
				array( 't' => 'Giờ đăng đề xuất: ' ),
				array( 'b' => true, 't' => $proposed ),
				array( 't' => '. ' . ( 'qtv' === $role ? 'Bấm “Lên lịch” để bài tự xuất bản lúc đó.' : 'QTV sẽ lên lịch khi xuất bản.' ) ),
			),
		);
	}

	return null;
}

/**
 * Configuration of the editor script for one article.
 *
 * @param WP_Post $post Post.
 * @return array
 */
function pgds_editor_mockup_config( WP_Post $post ) {
	$role    = pgds_user_workflow_role();
	$status  = pgds_article_status_of( $post );
	$status  = '' === $status ? 'draft' : $status;
	$surface = pgds_current_editorial_surface( $post->ID );

	$statuses = array();
	foreach ( pgds_article_statuses() as $key => $definition ) {
		$progress          = pgds_article_progress( $key, $post );
		$statuses[ $key ] = array(
			'label' => $definition['label'],
			'steps' => $progress['steps'],
			'tone'  => $progress['tone'],
		);
	}
	$types = array();
	foreach ( pgds_editorial_surfaces() as $key => $definition ) {
		$types[ $key ] = $definition['label'];
	}
	$author = get_userdata( (int) $post->post_author );

	return array(
		'postId'    => (int) $post->ID,
		'role'      => $role,
		'status'    => $status,
		'rawStatus' => $post->post_status,
		'surface'   => $surface,
		'types'     => $types,
		'statuses'  => $statuses,
		'steps'     => array( 'Viết bài', 'Biên tập duyệt', 'Xuất bản' ),
		'author'    => $author ? $author->display_name : '',
		'listUrl'   => pgds_articles_url(),
		'banner'    => pgds_editor_banner( $post, $status, $role ),
	);
}

/**
 * Load the mockup layout on the article block editor.
 *
 * @param string $hook Admin page.
 */
function pgds_enqueue_editor_mockup( $hook ) {
	if ( ( 'post.php' !== $hook && 'post-new.php' !== $hook ) || ! pgds_is_article_block_editor() ) {
		return;
	}
	$post = get_post();
	if ( ! $post instanceof WP_Post ) {
		return;
	}

	$base = get_template_directory() . '/assets/admin/';
	$uri  = get_template_directory_uri() . '/assets/admin/';
	wp_enqueue_style( 'pgds-editor-mockup', $uri . 'editor-mockup.css', array( 'pgds-admin-shell', 'pgds-editor-review', 'wp-edit-post' ), (string) filemtime( $base . 'editor-mockup.css' ) );
	wp_enqueue_script(
		'pgds-editor-mockup',
		$uri . 'editor-mockup.js',
		array( 'wp-plugins', 'wp-editor', 'wp-edit-post', 'wp-element', 'wp-data', 'wp-core-data', 'wp-components', 'pgds-editor-review' ),
		(string) filemtime( $base . 'editor-mockup.js' ),
		array( 'in_footer' => true )
	);
	wp_add_inline_script( 'pgds-editor-mockup', 'window.pgdsEditorMockup = ' . wp_json_encode( pgds_editor_mockup_config( $post ) ) . ';', 'before' );
}
add_action( 'admin_enqueue_scripts', 'pgds_enqueue_editor_mockup', 20 );

/**
 * Body class of the dressed editor, so its styles apply only there.
 *
 * @param string $classes Admin body classes.
 * @return string
 */
function pgds_editor_mockup_body_class( $classes ) {
	return pgds_is_article_block_editor() ? $classes . ' pgds-ed' : $classes;
}
add_filter( 'admin_body_class', 'pgds_editor_mockup_body_class' );
