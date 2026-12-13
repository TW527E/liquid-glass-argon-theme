<?php
/**
 * Standard WordPress page template.
 */

if (!defined('ABSPATH')) {
	exit;
}

get_header();

while (have_posts()) :
	the_post();
	$cover_url = liquid_glass_post_thumbnail_url(get_the_ID());
	?>

	<article id="post-<?php the_ID(); ?>" <?php post_class('lg-card lg-glass lg-article'); ?> data-lg-refract>
		<?php if ($cover_url !== '') : ?>
			<figure class="lg-article__cover-wrap">
				<img class="lg-article__cover" src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr(get_the_title()); ?>" />
			</figure>
		<?php endif; ?>

		<header class="lg-article__header">
			<h1 class="lg-article__title"><?php the_title(); ?></h1>
		</header>

		<div class="lg-prose" data-lg-prose>
			<?php
			the_content();
			wp_link_pages(array(
				'before'      => '<nav class="lg-page-links" aria-label="' . esc_attr__('Pages', 'liquid-glass') . '">',
				'after'       => '</nav>',
				'link_before' => '<span class="lg-pill lg-glass">',
				'link_after'  => '</span>',
			));
			?>
		</div>
	</article>

	<?php
	if (comments_open() || get_comments_number() > 0) {
		comments_template();
	}
endwhile;

get_footer();
