<?php
/**
 * Template Name: Moments
 */

if (!defined('ABSPATH')) {
	exit;
}

get_header();

$paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
$q     = new WP_Query(array(
	'post_type'      => 'shuoshuo',
	'post_status'    => 'publish',
	'posts_per_page' => (int) get_option('posts_per_page', 10),
	'paged'          => $paged,
));
?>

<section class="lg-card lg-glass lg-glass--clear lg-banner-card" data-lg-refract>
	<p class="lg-eyebrow"><?php esc_html_e('Moments', 'liquid-glass'); ?></p>
	<h1 class="lg-banner-card__title"><?php the_title(); ?></h1>
	<?php if (has_excerpt()) : ?>
		<div class="lg-banner-card__desc"><?php the_excerpt(); ?></div>
	<?php endif; ?>
</section>

<div class="lg-stream">
	<?php if ($q->have_posts()) : ?>
		<?php while ($q->have_posts()) : $q->the_post(); ?>
			<?php get_template_part('template-parts/shuoshuo-card'); ?>
		<?php endwhile; ?>
		<?php
		$links = paginate_links(array(
			'total'     => $q->max_num_pages,
			'current'   => $paged,
			'type'      => 'array',
			'prev_text' => '&larr; ' . esc_html__('Prev', 'liquid-glass'),
			'next_text' => esc_html__('Next', 'liquid-glass') . ' &rarr;',
		));
		if (is_array($links) && count($links) > 0) {
			echo '<nav class="lg-pagination" aria-label="' . esc_attr__('Pagination', 'liquid-glass') . '">';
			foreach ($links as $link) {
				echo str_replace('page-numbers', 'lg-pill lg-glass page-numbers', $link); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</nav>';
		}
		wp_reset_postdata();
		?>
	<?php else : ?>
		<section class="lg-card lg-glass lg-empty" data-lg-refract>
			<h2><?php esc_html_e('No Moments yet', 'liquid-glass'); ?></h2>
			<p><?php esc_html_e('Check back later for updates.', 'liquid-glass'); ?></p>
			<?php liquid_glass_empty_create_link('shuoshuo'); ?>
		</section>
	<?php endif; ?>
</div>

<?php
get_footer();
