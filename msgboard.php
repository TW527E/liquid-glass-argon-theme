<?php
/**
 * Template Name: Guestbook
 */

if (!defined('ABSPATH')) {
	exit;
}

get_header();

while (have_posts()) :
	the_post();
	$content = trim((string) get_the_content());
	?>
	<section class="lg-card lg-glass lg-glass--clear lg-banner-card" data-lg-refract>
		<p class="lg-eyebrow"><?php esc_html_e('Guestbook', 'liquid-glass'); ?></p>
		<h1 class="lg-banner-card__title"><?php the_title(); ?></h1>
		<?php if ($content !== '') : ?>
			<div class="lg-prose lg-banner-card__desc">
				<?php the_content(); ?>
			</div>
		<?php endif; ?>
		<?php if (!comments_open() && !get_comments_number()) : ?>
			<p class="lg-banner-card__desc"><?php esc_html_e('The guestbook is closed to new messages.', 'liquid-glass'); ?></p>
		<?php endif; ?>
	</section>

	<?php
	if (comments_open() || get_comments_number() > 0) {
		comments_template();
	}
endwhile;

get_footer();
