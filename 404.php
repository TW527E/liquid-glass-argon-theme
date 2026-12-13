<?php
/**
 * 404 Not Found template.
 */

if (!defined('ABSPATH')) {
	exit;
}

get_header();
?>

<section class="lg-card lg-glass lg-empty lg-404" data-lg-refract>
	<p class="lg-404__code" aria-hidden="true">404</p>
	<h1 class="lg-404__title"><?php esc_html_e('Page not found', 'liquid-glass'); ?></h1>
	<p class="lg-404__desc"><?php esc_html_e('The page you are looking for may have moved or no longer exists.', 'liquid-glass'); ?></p>
	<div class="lg-404__search">
		<?php get_search_form(); ?>
	</div>
	<p class="lg-404__actions">
		<a class="lg-pill lg-btn--accent" href="<?php echo esc_url(home_url('/')); ?>" data-lg-cursor="highlight">
			&larr; <?php esc_html_e('Back to Home', 'liquid-glass'); ?>
		</a>
	</p>
</section>

<?php
get_footer();
