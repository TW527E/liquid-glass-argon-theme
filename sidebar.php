<?php
/**
 * Sidebar: profile card (+ author external links), contextual TOC on articles,
 * quiet latest shuoshuo whisper card on non-single pages, and non-redundant categories/links.
 */

if (!defined('ABSPATH')) {
	exit;
}

$profile_name = lg_opt('sidebar_auther_name', get_bloginfo('name'));
$profile_bio  = lg_opt('sidebar_author_description', get_bloginfo('description'));
$button_link  = liquid_glass_profile_link('button');
$avatar_link  = liquid_glass_profile_link('avatar');
$name_link    = liquid_glass_profile_link('name');
$avatar_url   = lg_opt('sidebar_auther_image', '');
if ($avatar_url === '') {
	$avatar_url = (string) get_avatar_url(get_option('admin_email'), array('size' => 184));
}

$category_args = array('exclude' => array((int) get_option('default_category')), 'hide_empty' => true);
$stats = array_filter(array(
	__('Posts', 'liquid-glass')      => (int) wp_count_posts('post')->publish,
	__('Categories', 'liquid-glass') => (int) wp_count_terms(array('taxonomy' => 'category') + $category_args),
	__('Tags', 'liquid-glass')       => (int) wp_count_terms(array('taxonomy' => 'post_tag', 'hide_empty' => true)),
));

$is_article         = is_singular(array('post', 'page'));
$show_latest_note   = !$is_article && !is_post_type_archive('shuoshuo') && !is_page_template('shuoshuo.php') && lg_opt('sidebar_show_latest_shuoshuo', 'true') === 'true';
$latest_shuoshuo    = $show_latest_note ? liquid_glass_latest_shuoshuo() : null;
$show_sidebar_menu  = has_nav_menu('leftbar_menu') && !liquid_glass_sidebar_menu_is_duplicate();
$has_author_links   = has_nav_menu('leftbar_author_links');
$has_friend_links   = has_nav_menu('leftbar_friend_links');
$categories         = get_categories(array('orderby' => 'count', 'order' => 'DESC', 'number' => 6) + $category_args);
?>
<aside class="lg-sidebar" aria-label="<?php esc_attr_e('Sidebar', 'liquid-glass'); ?>">
	<section class="lg-card lg-glass lg-glass--clear lg-profile" data-lg-refract>
		<div class="lg-profile__head">
			<?php if ($avatar_url !== '') : ?>
				<div class="lg-profile__portrait">
					<?php if ($avatar_link) : ?>
						<a class="lg-profile__avatar-link" href="<?php echo esc_url($avatar_link['url']); ?>"<?php if ($avatar_link['new_tab']) : ?> target="_blank" rel="noopener noreferrer"<?php endif; ?>>
					<?php endif; ?>
					<img class="lg-profile__avatar" data-lg-cursor data-lg-cursor-magnet="0" src="<?php echo esc_url($avatar_url); ?>" alt="<?php echo esc_attr($profile_name); ?>" width="84" height="84" loading="eager" />
					<?php if ($avatar_link) : ?>
						</a>
					<?php endif; ?>
					<?php if ($button_link) : ?>
						<a class="lg-profile__button lg-pill lg-glass" href="<?php echo esc_url($button_link['url']); ?>"<?php if ($button_link['new_tab']) : ?> target="_blank" rel="noopener noreferrer"<?php endif; ?> aria-label="<?php esc_attr_e('Visit personal homepage', 'liquid-glass'); ?>">
							<?php echo liquid_glass_icon('external-link'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<div class="lg-profile__identity">
				<h2 class="lg-profile__name">
					<?php if ($name_link) : ?>
						<a href="<?php echo esc_url($name_link['url']); ?>"<?php if ($name_link['new_tab']) : ?> target="_blank" rel="noopener noreferrer"<?php endif; ?>><?php echo esc_html($profile_name); ?></a>
					<?php else : ?>
						<?php echo esc_html($profile_name); ?>
					<?php endif; ?>
				</h2>
				<?php if ($profile_bio !== '') : ?>
					<p class="lg-profile__bio"><?php echo esc_html($profile_bio); ?></p>
				<?php endif; ?>
			</div>
		</div>

		<?php if ($stats) : ?>
			<dl class="lg-stats">
				<?php foreach ($stats as $label => $count) : ?>
					<div class="lg-stats__item">
						<dt><?php echo esc_html($label); ?></dt>
						<dd><?php echo esc_html((string) $count); ?></dd>
					</div>
				<?php endforeach; ?>
			</dl>
		<?php endif; ?>

		<?php get_search_form(); ?>

		<?php if ($has_author_links) : ?>
			<div class="lg-author-links">
				<?php
				wp_nav_menu(array(
					'theme_location' => 'leftbar_author_links',
					'container'      => false,
					'menu_class'     => 'lg-author-links__list',
					'depth'          => 1,
					'fallback_cb'    => false,
				));
				?>
			</div>
		<?php endif; ?>
	</section>

	<?php if ($is_article) : ?>
		<nav class="lg-card lg-glass lg-toc" data-lg-toc hidden aria-label="<?php esc_attr_e('Table of Contents', 'liquid-glass'); ?>" data-lg-refract>
			<div class="lg-toc__head">
				<?php echo liquid_glass_icon('list'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<h3 class="lg-sidebar-nav__title"><?php esc_html_e('On this page', 'liquid-glass'); ?></h3>
			</div>
			<ol class="lg-toc__list" data-lg-toc-list></ol>
		</nav>
	<?php endif; ?>

	<?php if ($latest_shuoshuo instanceof WP_Post) :
		$note_plain = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(strip_shortcodes($latest_shuoshuo->post_content))) ?? '');
		$note_url   = liquid_glass_shuoshuo_page_url();
		if ($note_plain !== '') :
			?>
			<section class="lg-card lg-glass lg-whisper" data-lg-refract>
				<div class="lg-whisper__head">
					<span class="lg-whisper__label">
						<?php echo liquid_glass_icon('quote'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php esc_html_e('Latest Moments', 'liquid-glass'); ?></span>
					</span>
					<time class="lg-whisper__time" datetime="<?php echo esc_attr(get_the_date(DATE_W3C, $latest_shuoshuo)); ?>">
						<?php echo esc_html(get_the_date('M j', $latest_shuoshuo)); ?>
					</time>
				</div>
				<p class="lg-whisper__text"><?php echo esc_html(wp_html_excerpt($note_plain, 96, '…')); ?></p>
				<a class="lg-whisper__more" href="<?php echo esc_url($note_url); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0.2">
					<?php esc_html_e('All Moments', 'liquid-glass'); ?> <span aria-hidden="true">&rarr;</span>
				</a>
			</section>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ($show_sidebar_menu) : ?>
		<nav class="lg-card lg-glass lg-sidebar-nav" aria-label="<?php esc_attr_e('Sidebar Menu', 'liquid-glass'); ?>" data-lg-refract>
			<h3 class="lg-sidebar-nav__title"><?php esc_html_e('Navigation', 'liquid-glass'); ?></h3>
			<?php
			wp_nav_menu(array(
				'theme_location' => 'leftbar_menu',
				'container'      => false,
				'menu_class'     => 'lg-sidebar-nav__list',
				'depth'          => 1,
				'fallback_cb'    => false,
			));
			?>
		</nav>
	<?php endif; ?>

	<?php if (!empty($categories)) : ?>
		<nav class="lg-card lg-glass lg-sidebar-nav" aria-label="<?php esc_attr_e('Categories', 'liquid-glass'); ?>" data-lg-refract>
			<h3 class="lg-sidebar-nav__title"><?php esc_html_e('Categories', 'liquid-glass'); ?></h3>
			<ul class="lg-sidebar-nav__list">
				<?php foreach ($categories as $cat) : ?>
					<li>
						<a class="lg-sidebar-nav__link<?php echo is_category($cat->term_id) ? ' is-active' : ''; ?>" href="<?php echo esc_url(get_category_link($cat->term_id)); ?>" data-lg-cursor="highlight" data-lg-cursor-magnet="0.2">
							<span><?php echo esc_html($cat->name); ?></span>
							<span class="lg-sidebar-nav__count"><?php echo esc_html((string) $cat->count); ?></span>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</nav>
	<?php endif; ?>

	<?php if ($has_friend_links) : ?>
		<nav class="lg-card lg-glass lg-sidebar-nav" aria-label="<?php esc_attr_e('Friends', 'liquid-glass'); ?>" data-lg-refract>
			<h3 class="lg-sidebar-nav__title"><?php esc_html_e('Links', 'liquid-glass'); ?></h3>
			<?php
			wp_nav_menu(array(
				'theme_location' => 'leftbar_friend_links',
				'container'      => false,
				'menu_class'     => 'lg-sidebar-nav__list',
				'depth'          => 1,
				'fallback_cb'    => false,
			));
			?>
		</nav>
	<?php endif; ?>

	<?php if (is_active_sidebar('leftbar-tools')) : ?>
		<div class="lg-card lg-glass lg-widgets" data-lg-refract>
			<?php dynamic_sidebar('leftbar-tools'); ?>
		</div>
	<?php endif; ?>
</aside>
