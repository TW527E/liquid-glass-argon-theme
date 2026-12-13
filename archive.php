<?php
/**
 * Archive template (categories, tags, dates, authors, and shuoshuo CPT archive).
 */

if (!defined('ABSPATH')) {
	exit;
}

get_header();
$archive_type = match (true) {
	is_post_type_archive('shuoshuo') => __('Moments', 'liquid-glass'),
	is_category()                     => __('Category', 'liquid-glass'),
	is_tag()                          => __('Tag', 'liquid-glass'),
	is_author()                       => __('Author', 'liquid-glass'),
	is_year()                         => __('Year', 'liquid-glass'),
	is_month()                        => __('Month', 'liquid-glass'),
	is_day()                          => __('Day', 'liquid-glass'),
	is_tax()                          => get_taxonomy(get_queried_object()->taxonomy)->labels->singular_name,
	default                           => __('Archive', 'liquid-glass'),
};
?>

<section class="lg-card lg-glass lg-glass--clear lg-banner-card" data-lg-refract>
	<p class="lg-eyebrow"><?php echo esc_html($archive_type); ?></p>
	<h1 class="lg-banner-card__title"><?php echo wp_kses_post(get_the_archive_title()); ?></h1>
	<?php if (get_the_archive_description()) : ?>
		<div class="lg-banner-card__desc"><?php echo wp_kses_post(get_the_archive_description()); ?></div>
	<?php endif; ?>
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
			<h2><?php esc_html_e('No entries found', 'liquid-glass'); ?></h2>
			<p><?php esc_html_e('There are no published items in this archive yet.', 'liquid-glass'); ?></p>
			<?php liquid_glass_empty_create_link(is_post_type_archive('shuoshuo') ? 'shuoshuo' : 'post'); ?>
		</section>
	<?php endif; ?>
</div>

<?php
get_footer();
