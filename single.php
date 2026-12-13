<?php
/**
 * Single post template: editorial article glass card, stats, unified Share & Support trigger,
 * related posts, adjacent navigation, and comments.
 */

if (!defined('ABSPATH')) {
	exit;
}

get_header();

while (have_posts()) :
	the_post();
	$post_id    = get_the_ID();
	$cover_url  = liquid_glass_post_thumbnail_url($post_id);
	$categories = get_the_category($post_id);
	$tags       = get_the_tags($post_id);
	$views      = liquid_glass_post_views($post_id);
	$words      = liquid_glass_word_count($post_id);
	$read_mins  = liquid_glass_reading_time($post_id);
	$show_rt    = lg_opt('show_readingtime', 'true') === 'true'
		&& get_post_meta($post_id, 'argon_hide_readingtime', true) !== 'true'
		&& !has_shortcode((string) get_post_field('post_content', $post_id), 'hide_reading_time');

	$outdated_setting = (string) get_post_meta($post_id, 'argon_show_post_outdated_info', true);
	$days_since_mod   = (int) floor((time() - (int) get_the_modified_time('U')) / DAY_IN_SECONDS);
	$show_outdated    = ($outdated_setting === 'always') || ($outdated_setting !== 'never' && $days_since_mod >= 365);
	$after_note       = trim((string) get_post_meta($post_id, 'argon_after_post', true));
	$related          = liquid_glass_related_posts($post_id, 3);
	?>

	<article id="post-<?php the_ID(); ?>" <?php post_class('lg-card lg-glass lg-article'); ?> data-lg-refract>
		<?php if ($cover_url !== '') : ?>
			<figure class="lg-article__cover-wrap">
				<img class="lg-article__cover" src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr(get_the_title()); ?>" />
			</figure>
		<?php endif; ?>

		<header class="lg-article__header">
			<?php if (!empty($categories)) : ?>
				<div class="lg-article__cats">
					<?php foreach ($categories as $cat) :
						if ((int) $cat->term_id === (int) get_option('default_category')) {
							continue;
						}
						?>
						<a class="lg-badge lg-badge--accent" href="<?php echo esc_url(get_category_link($cat->term_id)); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0">
							<?php echo esc_html($cat->name); ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<h1 class="lg-article__title"><?php the_title(); ?></h1>

			<div class="lg-meta">
				<span class="lg-meta__item">
					<?php echo liquid_glass_icon('calendar'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>"><?php echo esc_html(get_the_date()); ?></time>
				</span>

				<?php if (get_the_modified_date('Y-m-d') !== get_the_date('Y-m-d')) : ?>
					<span class="lg-meta__item">
						<span><?php echo esc_html(sprintf(__('Updated %s', 'liquid-glass'), get_the_modified_date())); ?></span>
					</span>
				<?php endif; ?>

				<?php if ($views > 0) : ?>
					<span class="lg-meta__item">
						<?php echo liquid_glass_icon('eye'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html(number_format_i18n($views)); ?></span>
					</span>
				<?php endif; ?>

				<?php if ($show_rt) : ?>
					<?php if ($words > 0) : ?>
						<span class="lg-meta__item">
							<?php echo liquid_glass_icon('file-text'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span><?php echo esc_html(sprintf(__('%s words', 'liquid-glass'), number_format_i18n($words))); ?></span>
						</span>
					<?php endif; ?>
					<span class="lg-meta__item">
						<?php echo liquid_glass_icon('clock'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html(sprintf(_n('%d min read', '%d min read', $read_mins, 'liquid-glass'), $read_mins)); ?></span>
					</span>
				<?php endif; ?>

				<?php if (comments_open() || get_comments_number() > 0) : ?>
					<a class="lg-meta__link" href="#comments" data-lg-cursor="highlight" data-lg-cursor-magnet="0">
						<?php echo liquid_glass_icon('comment'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html((string) get_comments_number()); ?></span>
					</a>
				<?php endif; ?>
			</div>
		</header>

		<?php if ($show_outdated) : ?>
			<div class="lg-sc-callout lg-sc-color--warning" role="note">
				<div class="lg-sc-callout__title"><?php esc_html_e('Older article', 'liquid-glass'); ?></div>
				<div class="lg-sc-callout__body">
					<?php
					/* translators: %d: days since last update */
					echo esc_html(sprintf(__('Last updated %d days ago. Some details or links may have changed since publication.', 'liquid-glass'), max(1, $days_since_mod)));
					?>
				</div>
			</div>
		<?php endif; ?>

		<div class="lg-prose" data-lg-prose>
			<?php
			the_content();
			wp_link_pages(array(
				'before'      => '<nav class="lg-page-links" aria-label="' . esc_attr__('Post pages', 'liquid-glass') . '">',
				'after'       => '</nav>',
				'link_before' => '<span class="lg-pill lg-glass">',
				'link_after'  => '</span>',
			));
			?>
		</div>

		<?php if ($after_note !== '') : ?>
			<aside class="lg-article__after">
				<?php echo wp_kses_post($after_note); ?>
			</aside>
		<?php endif; ?>

		<footer class="lg-article__footer">
			<div class="lg-tags">
				<?php if (is_array($tags) && count($tags) > 0) : ?>
					<?php foreach ($tags as $tag) : ?>
						<a class="lg-tag" href="<?php echo esc_url(get_tag_link($tag->term_id)); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0">#<?php echo esc_html($tag->name); ?></a>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
			<button type="button" class="lg-pill lg-article__share-btn" data-share-open popovertarget="lg-share" aria-haspopup="menu" aria-controls="lg-share" aria-expanded="false" data-lg-cursor="highlight">
				<?php echo liquid_glass_icon('share'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span><?php esc_html_e('Share & Support', 'liquid-glass'); ?></span>
			</button>
		</footer>
	</article>

	<?php if (!empty($related)) : ?>
		<section class="lg-related" aria-label="<?php esc_attr_e('Related articles', 'liquid-glass'); ?>">
			<h2 class="lg-section-label"><?php esc_html_e('Related articles', 'liquid-glass'); ?></h2>
			<div class="lg-related__grid">
				<?php foreach ($related as $rel) : ?>
					<a class="lg-tile lg-glass lg-related__item" href="<?php echo esc_url(get_permalink($rel)); ?>" data-lg-cursor="lift">
						<time class="lg-related__date" datetime="<?php echo esc_attr(get_the_date(DATE_W3C, $rel)); ?>">
							<?php echo esc_html(get_the_date('', $rel)); ?>
						</time>
						<strong class="lg-related__title"><?php echo esc_html(get_the_title($rel)); ?></strong>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php
	$prev_post = get_previous_post();
	$next_post = get_next_post();
	if ($prev_post || $next_post) :
		?>
		<nav class="lg-post-nav" aria-label="<?php esc_attr_e('Adjacent posts', 'liquid-glass'); ?>">
			<?php if ($prev_post) : ?>
				<a class="lg-tile lg-glass lg-post-nav__item" href="<?php echo esc_url(get_permalink($prev_post)); ?>" rel="prev" data-lg-cursor="lift">
					<span class="lg-post-nav__label">&larr; <?php esc_html_e('Previous', 'liquid-glass'); ?></span>
					<strong class="lg-post-nav__title"><?php echo esc_html(get_the_title($prev_post)); ?></strong>
				</a>
			<?php endif; ?>
			<?php if ($next_post) : ?>
				<a class="lg-tile lg-glass lg-post-nav__item lg-post-nav__item--next" href="<?php echo esc_url(get_permalink($next_post)); ?>" rel="next" data-lg-cursor="lift">
					<span class="lg-post-nav__label"><?php esc_html_e('Next', 'liquid-glass'); ?> &rarr;</span>
					<strong class="lg-post-nav__title"><?php echo esc_html(get_the_title($next_post)); ?></strong>
				</a>
			<?php endif; ?>
		</nav>
	<?php endif; ?>

	<?php
	if (comments_open() || get_comments_number() > 0) {
		comments_template();
	}
endwhile;

get_footer();
