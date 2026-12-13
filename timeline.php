<?php
/**
 * Template Name: Timeline
 */

if (!defined('ABSPATH')) {
	exit;
}

get_header();

$posts = get_posts(array(
	'post_type'      => 'post',
	'post_status'    => 'publish',
	'posts_per_page' => -1,
	'orderby'        => 'date',
	'order'          => 'DESC',
	'update_post_meta_cache' => false,
	'update_post_term_cache' => false,
));

$by_year_month = array();
foreach ($posts as $p) {
	$year  = get_the_date('Y', $p);
	$month = get_the_date('n', $p);
	$by_year_month[$year][$month][] = $p;
}
?>

<section class="lg-card lg-glass lg-glass--clear lg-banner-card" data-lg-refract>
	<p class="lg-eyebrow"><?php esc_html_e('Timeline', 'liquid-glass'); ?></p>
	<h1 class="lg-banner-card__title"><?php echo esc_html(get_the_title(get_queried_object_id())); ?></h1>
	<p class="lg-banner-card__desc">
		<?php
		/* translators: %d: number of articles */
		echo esc_html(sprintf(_n('%d published article', '%d published articles', count($posts), 'liquid-glass'), count($posts)));
		?>
	</p>
</section>

<section class="lg-card lg-glass lg-timeline-page" data-lg-refract>
	<?php if (!empty($by_year_month)) : ?>
		<?php foreach ($by_year_month as $year => $months) : ?>
			<div class="lg-timeline-year">
				<h2 class="lg-timeline-year__heading"><?php echo esc_html((string) $year); ?></h2>
				<?php foreach ($months as $month_posts) : ?>
					<div class="lg-timeline-month">
						<h3 class="lg-timeline-month__heading"><?php echo esc_html(wp_date('F', get_post_timestamp($month_posts[0]))); ?></h3>
						<ol class="lg-sc-timeline">
							<?php foreach ($month_posts as $p) : ?>
								<li class="lg-sc-timeline__item">
									<time class="lg-sc-timeline__time" datetime="<?php echo esc_attr(get_the_date(DATE_W3C, $p)); ?>">
										<?php echo esc_html(get_the_date('m-d', $p)); ?>
									</time>
									<a class="lg-sc-timeline__link" href="<?php echo esc_url(get_permalink($p)); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0">
										<?php echo esc_html(get_the_title($p)); ?>
									</a>
								</li>
							<?php endforeach; ?>
						</ol>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
	<?php else : ?>
		<p><?php esc_html_e('No articles published yet.', 'liquid-glass'); ?></p>
		<?php liquid_glass_empty_create_link(); ?>
	<?php endif; ?>
</section>

<?php
get_footer();
