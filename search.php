<?php
/**
 * Search results template.
 */

if (!defined('ABSPATH')) {
	exit;
}

global $wp_query;
$found = isset($wp_query->found_posts) ? (int) $wp_query->found_posts : 0;

get_header();
?>

<section class="lg-card lg-glass lg-glass--clear lg-banner-card" data-lg-refract>
	<p class="lg-eyebrow"><?php esc_html_e('Search', 'liquid-glass'); ?></p>
	<h1 class="lg-banner-card__title">
		<?php
		/* translators: %s: search query */
		printf(esc_html__('Results for “%s”', 'liquid-glass'), esc_html(get_search_query()));
		?>
	</h1>
	<p class="lg-banner-card__desc">
		<?php
		/* translators: %d: number of results */
		echo esc_html(sprintf(_n('%d matching result', '%d matching results', $found, 'liquid-glass'), $found));
		?>
	</p>
	<div class="lg-banner-card__search">
		<?php get_search_form(); ?>
	</div>
</section>

<div class="lg-stream">
	<?php if (have_posts()) : ?>
		<?php while (have_posts()) : the_post(); ?>
			<?php
			if (get_post_type() === 'shuoshuo') {
				get_template_part('template-parts/shuoshuo-card');
			} else {
				get_template_part('template-parts/post-card');
			}
			?>
		<?php endwhile; ?>
		<?php liquid_glass_pagination(); ?>
	<?php else : ?>
		<section class="lg-card lg-glass lg-empty" data-lg-refract>
			<h2><?php esc_html_e('No matches found', 'liquid-glass'); ?></h2>
			<p><?php esc_html_e('Try a shorter keyword or a different spelling.', 'liquid-glass'); ?></p>
		</section>
	<?php endif; ?>
</div>

<?php
get_footer();
