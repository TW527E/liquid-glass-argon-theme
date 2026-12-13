<?php
/**
 * Shuoshuo card template part with automatic long-entry folding and AJAX upvote.
 */

if (!defined('ABSPATH')) {
	exit;
}

$post_id     = get_the_ID();
$upvotes     = (int) get_post_meta($post_id, 'upvote', true);
$author_id   = (int) get_the_author_meta('ID');
$comment_num = get_comments_number($post_id);
?>
<article id="post-<?php the_ID(); ?>" <?php post_class('lg-card lg-glass lg-shuoshuo-card'); ?> data-lg-refract>
	<header class="lg-shuoshuo-card__head">
		<?php echo get_avatar($author_id, 40, '', '', array('class' => 'lg-shuoshuo-card__avatar')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div class="lg-shuoshuo-card__meta">
			<strong class="lg-shuoshuo-card__author"><?php the_author(); ?></strong>
			<a class="lg-shuoshuo-card__time" href="<?php the_permalink(); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0">
				<time datetime="<?php echo esc_attr(get_the_date(DATE_W3C)); ?>"><?php echo esc_html(get_the_date() . ' ' . get_the_time()); ?></time>
			</a>
		</div>
		<span class="lg-badge"><?php esc_html_e('Moments', 'liquid-glass'); ?></span>
	</header>

	<div class="lg-prose lg-shuoshuo-card__body"<?php echo is_singular('shuoshuo') ? '' : ' data-lg-foldable'; ?>>
		<?php the_content(); ?>
	</div>

	<footer class="lg-shuoshuo-card__footer">
		<button type="button" class="lg-pill lg-upvote-btn" data-upvote-post="<?php echo esc_attr((string) $post_id); ?>" aria-pressed="false"
			<?php /* translators: %d: like count */ ?>
			aria-label="<?php echo esc_attr(sprintf(__('Like (%d)', 'liquid-glass'), (int) $upvotes)); ?>"
			data-label-template="<?php echo esc_attr(__('Like (%d)', 'liquid-glass')); ?>"
			data-error-text="<?php esc_attr_e('Could not record your like. Please try again.', 'liquid-glass'); ?>"
			data-lg-cursor="highlight">
			<?php echo liquid_glass_icon('heart'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="lg-upvote-btn__count"><?php echo esc_html((string) $upvotes); ?></span>
		</button>
		<a class="lg-meta__link" href="<?php echo esc_url(get_comments_link($post_id)); ?>" aria-label="<?php echo esc_attr(sprintf(_n('%s comment', '%s comments', (int) $comment_num, 'liquid-glass'), number_format_i18n((int) $comment_num))); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0">
			<?php echo liquid_glass_icon('comment'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php echo esc_html((string) $comment_num); ?></span>
		</a>
	</footer>
</article>
