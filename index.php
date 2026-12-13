<?php
/**
 * Main index template: renders posts (and optionally shuoshuo) as Liquid Glass cards.
 */

if (!defined('ABSPATH')) {
	exit;
}

get_header();
?>

<div class="lg-stream">
	<?php if (have_posts()) : ?>
		<?php while (have_posts()) : the_post(); ?>
			<?php
			if (get_post_type() === 'shuoshuo') {
				get_template_part('template-parts/shuoshuo-card');
			} else {
				global $wp_query;
				$is_featured = is_home() && !is_paged() && (int) $wp_query->current_post === 0;
				get_template_part('template-parts/post-card', null, array('featured' => $is_featured));
			}
			?>
		<?php endwhile; ?>
		<?php liquid_glass_pagination(); ?>
	<?php else : ?>
		<section class="lg-card lg-glass lg-empty" data-lg-refract>
			<h2><?php esc_html_e('Nothing here yet', 'liquid-glass'); ?></h2>
			<p><?php esc_html_e('Check back later for new posts.', 'liquid-glass'); ?></p>
			<?php liquid_glass_empty_create_link(); ?>
		</section>
	<?php endif; ?>
</div>

<?php
get_footer();
