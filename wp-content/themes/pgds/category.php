<?php
/**
 * Category archive: section navigation, featured stories, list, pagination, sidebar.
 *
 * @package pgds
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$term       = get_queried_object();
$children   = array();
$parent     = null;

if ( $term instanceof WP_Term ) {
	$parent = $term->parent ? get_term( $term->parent, 'category' ) : $term;
	if ( is_wp_error( $parent ) ) {
		$parent = $term;
	}

	$children = get_terms(
		array(
			'taxonomy'   => 'category',
			'parent'     => $parent->term_id,
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $children ) ) {
		$children = array();
	}

	if ( $parent instanceof WP_Term && 'media' === $parent->slug ) {
		$media_child_order = array(
			'video'      => 0,
			'emagazine' => 1,
		);
		usort(
			$children,
			static function ( $left, $right ) use ( $media_child_order ) {
				$left_order  = $media_child_order[ $left->slug ] ?? PHP_INT_MAX;
				$right_order = $media_child_order[ $right->slug ] ?? PHP_INT_MAX;

				return $left_order <=> $right_order ?: strcasecmp( $left->name, $right->name );
			}
		);
	}
}

// The hero is the category's five newest posts on every page; the main query is offset
// past them (pgds_category_archive_offset()), so the list continues without repeats.
$hero_posts = pgds_category_hero_posts( $term );
$list_posts = have_posts() ? $wp_query->posts : array();

?>
<main id="pgds-main" class="pgds-wrap pgds-category" role="main">
	<header class="pgds-category__head">
		<nav class="pgds-category__tabs" aria-label="<?php esc_attr_e( 'Chuyên mục con', 'pgds' ); ?>">
			<?php if ( $parent instanceof WP_Term ) : ?>
				<?php if ( $term->term_id === $parent->term_id ) : ?>
					<h1 class="pgds-category__title"><?php echo esc_html( pgds_category_display_label( $parent->slug, $parent->name ) ); ?></h1>
				<?php else : ?>
					<a class="pgds-category__parent" href="<?php echo esc_url( get_term_link( $parent ) ); ?>"><?php echo esc_html( pgds_category_display_label( $parent->slug, $parent->name ) ); ?></a>
				<?php endif; ?>

				<?php foreach ( $children as $child ) : ?>
					<span class="pgds-category__separator" aria-hidden="true">/</span>
					<?php if ( $term->term_id === $child->term_id ) : ?>
						<h1 class="pgds-category__child pgds-category__child--current"><?php echo esc_html( pgds_category_display_label( $child->slug, $child->name ) ); ?></h1>
					<?php else : ?>
						<a class="pgds-category__child" href="<?php echo esc_url( get_term_link( $child ) ); ?>"><?php echo esc_html( pgds_category_display_label( $child->slug, $child->name ) ); ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
			<?php else : ?>
				<h1 class="pgds-category__title"><?php echo esc_html( pgds_category_display_label( $term instanceof WP_Term ? $term->slug : '', single_term_title( '', false ) ) ); ?></h1>
			<?php endif; ?>
		</nav>
	</header>
	<div class="pgds-category__rule" aria-hidden="true"></div>

	<?php if ( $hero_posts ) : ?>
		<section class="pgds-category-hero" aria-label="<?php esc_attr_e( 'Bài viết nổi bật', 'pgds' ); ?>">
			<?php
			$lead     = $hero_posts[0];
			$lead_url = get_permalink( $lead );
			?>
			<article class="pgds-category-hero__lead">
				<a class="pgds-category-hero__lead-media" href="<?php echo esc_url( $lead_url ); ?>" tabindex="-1" aria-hidden="true">
					<?php pgds_art( $lead, 'pgds-lead', 'pgds-ratio-video', true ); ?>
				</a>
				<h2 class="pgds-category-hero__lead-title">
					<a href="<?php echo esc_url( $lead_url ); ?>"><?php echo esc_html( get_the_title( $lead ) ); ?></a>
				</h2>
				<p class="pgds-category-hero__lead-sapo"><?php echo esc_html( wp_trim_words( pgds_sapo( $lead ), 45 ) ); ?></p>
			</article>

			<?php if ( count( $hero_posts ) > 1 ) : ?>
				<div class="pgds-category-hero__grid">
					<?php foreach ( array_slice( $hero_posts, 1 ) as $hero_post ) : ?>
						<?php $post_url = get_permalink( $hero_post ); ?>
						<article class="pgds-category-hero__card">
							<a class="pgds-category-hero__card-media" href="<?php echo esc_url( $post_url ); ?>" tabindex="-1" aria-hidden="true">
								<?php pgds_art( $hero_post, 'pgds-card', 'pgds-ratio-card' ); ?>
							</a>
							<h3 class="pgds-category-hero__card-title">
								<a href="<?php echo esc_url( $post_url ); ?>"><?php echo esc_html( get_the_title( $hero_post ) ); ?></a>
							</h3>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>

		<div class="pgds-category__ornament" aria-hidden="true">
			<?php pgds_icon( 'category-ornament', array( 'size' => 22 ) ); ?>
		</div>
	<?php endif; ?>

	<div class="pgds-content-grid">
		<div class="pgds-category__archive">
			<?php if ( $list_posts ) : ?>
				<div class="pgds-list pgds-category__list">
					<?php foreach ( $list_posts as $list_post ) : ?>
						<?php get_template_part( 'template-parts/list-item', null, array( 'post' => $list_post ) ); ?>
					<?php endforeach; ?>
				</div>
			<?php elseif ( ! $hero_posts ) : ?>
				<section class="pgds-empty" aria-labelledby="pgds-category-empty-title">
					<h2 class="pgds-empty__title" id="pgds-category-empty-title"><?php esc_html_e( 'Chuyên mục đang được cập nhật', 'pgds' ); ?></h2>
					<p class="pgds-empty__body"><?php esc_html_e( 'Chưa có bài viết trong chuyên mục này. Mời bạn quay lại trang chủ để đọc những nội dung mới nhất.', 'pgds' ); ?></p>
					<ul class="pgds-empty__links">
						<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Về trang chủ', 'pgds' ); ?></a></li>
					</ul>
				</section>
			<?php endif; ?>

			<?php
			/*
			 * Pagination sits OUTSIDE the list branch so readers can always move between pages.
			 * Up to seven pages are all listed; longer archives keep two numbers either side.
			 */
			$page_count = (int) $wp_query->max_num_pages;
			the_posts_pagination(
				array(
					'show_all'           => $page_count <= 7,
					'mid_size'           => 2,
					'prev_text'          => '<span class="u-sr-only">' . esc_html__( 'Trang trước', 'pgds' ) . '</span>' . pgds_get_icon( 'chevron', array( 'class' => 'pgds-icon--flip', 'size' => 14 ) ),
					'next_text'          => '<span class="u-sr-only">' . esc_html__( 'Trang sau', 'pgds' ) . '</span>' . pgds_get_icon( 'chevron', array( 'size' => 14 ) ),
					'screen_reader_text' => __( 'Phân trang', 'pgds' ),
					'aria_label'         => __( 'Phân trang', 'pgds' ),
					'class'              => 'pgds-pagination',
				)
			);
			?>
		</div>

		<?php get_sidebar(); ?>
	</div>
</main>

<?php
get_footer();
