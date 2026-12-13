<?php
/**
 * Post card template part used in home, archive, and search loops.
 */

if (!defined('ABSPATH')) {
	exit;
}

$post_id     = get_the_ID();
$cover_url   = liquid_glass_post_thumbnail_url($post_id);
$categories  = get_the_category($post_id);
$tags        = get_the_tags($post_id);
$views       = liquid_glass_post_views($post_id);
$words       = liquid_glass_word_count($post_id);
$read_mins   = liquid_glass_reading_time($post_id);
$show_rt     = lg_opt('show_readingtime', 'true') === 'true'
	&& get_post_meta($post_id, 'argon_hide_readingtime', true) !== 'true'
	&& !has_shortcode((string) get_post_field('post_content', $post_id), 'hide_reading_time');
$comment_num = get_comments_number($post_id);
$is_featured = !empty($args['featured']);
// The default category ("Uncategorized") adds no navigation value; don't repeat it as chrome.
$default_cat = (int) get_option('default_category');
$categories  = array_values(array_filter((array) $categories, static function ($c) use ($default_cat) {
	return (int) $c->term_id !== $default_cat;
}));
$card_class  = 'lg-card lg-glass lg-post-card'
	. ($is_featured ? ' lg-post-card--featured' : '')
	. ($cover_url !== '' ? ' has-cover' : ' no-cover');
?>
<article id="post-<?php the_ID(); ?>" <?php post_class($card_class); ?> data-lg-refract>
	<?php if ($cover_url !== '') : ?>
		<a class="lg-post-card__cover-link" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true" data-lg-cursor="lift">
			<img class="lg-post-card__cover" src="<?php echo esc_url($cover_url); ?>" alt="" loading="lazy" />
		</a>
	<?php elseif (!$is_featured) :
		$title_text = trim(wp_strip_all_tags(get_the_title()));
		$initial    = $title_text !== '' ? mb_substr($title_text, 0, 1) : '·';
		$hue        = ($post_id * 47) % 360;
		?>
		<a class="lg-post-card__cover-link lg-post-card__art" href="<?php the_permalink(); ?>" tabindex="-1" aria-hidden="true" data-lg-cursor="lift" style="--art-hue: <?php echo (int) $hue; ?>;">
			<span class="lg-post-card__art-glyph"><?php echo esc_html($initial); ?></span>
			<?php if (!empty($categories)) : ?>
				<span class="lg-post-card__art-label"><?php echo esc_html($categories[0]->name); ?></span>
			<?php endif; ?>
		</a>
	<?php endif; ?>

	<div class="lg-post-card__body">
	<header class="lg-post-card__header">
		<?php if ($is_featured) : ?>
			<p class="lg-eyebrow"><?php esc_html_e('Latest', 'liquid-glass'); ?></p>
		<?php endif; ?>
		<div class="lg-meta">
			<?php if (is_sticky()) : ?>
				<span class="lg-badge lg-badge--accent"><?php esc_html_e('Pinned', 'liquid-glass'); ?></span>
			<?php endif; ?>

			<span class="lg-meta__item">
				<?php echo liquid_glass_icon('calendar'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>"><?php echo esc_html(get_the_date()); ?></time>
			</span>

			<?php if ($views > 0) : ?>
				<span class="lg-meta__item">
					<?php echo liquid_glass_icon('eye'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span><?php echo esc_html(number_format_i18n($views)); ?></span>
				</span>
			<?php endif; ?>

			<?php if ($show_rt) : ?>
				<span class="lg-meta__item">
					<?php echo liquid_glass_icon('clock'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span><?php echo esc_html(sprintf(_n('%d min read', '%d min read', $read_mins, 'liquid-glass'), $read_mins)); ?></span>
				</span>
				<?php if ($words > 0) : ?>
					<span class="lg-meta__item lg-meta__item--words">
						<?php echo liquid_glass_icon('file-text'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html(sprintf(__('%s words', 'liquid-glass'), number_format_i18n($words))); ?></span>
					</span>
				<?php endif; ?>
			<?php endif; ?>

			<?php if (!empty($categories)) : ?>
				<a class="lg-meta__link lg-meta__link--cat" href="<?php echo esc_url(get_category_link($categories[0]->term_id)); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0">
					<?php echo liquid_glass_icon('folder'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span><?php echo esc_html($categories[0]->name); ?></span>
				</a>
			<?php endif; ?>

			<?php if ($comment_num > 0 || comments_open()) : ?>
				<a class="lg-meta__link" href="<?php echo esc_url(get_comments_link($post_id)); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0">
					<?php echo liquid_glass_icon('comment'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span><?php echo esc_html((string) $comment_num); ?></span>
				</a>
			<?php endif; ?>
		</div>

		<h2 class="lg-post-card__title">
			<a href="<?php the_permalink(); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0"><?php the_title(); ?></a>
		</h2>
	</header>

	<div class="lg-post-card__excerpt">
		<?php the_excerpt(); ?>
	</div>

	<footer class="lg-post-card__footer">
		<div class="lg-tags">
			<?php if (is_array($tags)) : ?>
				<?php foreach (array_slice($tags, 0, 4) as $tag) : ?>
					<a class="lg-tag" href="<?php echo esc_url(get_tag_link($tag->term_id)); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0">#<?php echo esc_html($tag->name); ?></a>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<a class="lg-read-more" href="<?php the_permalink(); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0.2">
			<?php esc_html_e('Read article', 'liquid-glass'); ?> <span aria-hidden="true">&rarr;</span>
		</a>
	</footer>
	</div>
</article>
