<?php
/**
 * Single shuoshuo entry template.
 */

if (!defined('ABSPATH')) {
	exit;
}

get_header();

while (have_posts()) :
	the_post();
	get_template_part('template-parts/shuoshuo-card');
	if (comments_open() || get_comments_number() > 0) {
		comments_template();
	}
endwhile;

get_footer();
