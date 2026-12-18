<?php
/**
 * Theme header: sticky 3-pill Apple Liquid Glass navigation bar, reading progress line, and hero.
 */

if (!defined('ABSPATH')) {
	exit;
}

$site_name    = get_bloginfo('name');
$hero_title   = lg_opt('banner_title', $site_name);
$subtitle_cfg = liquid_glass_subtitle_payload();
$has_toolbar  = has_nav_menu('toolbar_menu');
$is_article   = is_singular(array('post', 'page'));
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo('charset'); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
	<meta name="color-scheme" content="light dark" />
	<meta name="theme-color" content="#dfe7f2" media="(prefers-color-scheme: light)" />
	<meta name="theme-color" content="#11131b" media="(prefers-color-scheme: dark)" />
	<meta name="view-transition" content="same-origin" />
	<?php if (!has_site_icon() && lg_opt('fun_enabled', 'true') === 'true' && lg_opt('fun_icon', 'true') === 'true') : ?>
		<link rel="icon" type="image/svg+xml" href="<?php echo esc_url(get_template_directory_uri() . '/assets/img/drop.svg'); ?>" />
	<?php endif; ?>
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php /* Everything a same-document navigation replaces; the wallpaper (.lg-bg) stays outside. */ ?>
<div class="lg-page" data-lg-page>

<?php if ($is_article) : ?>
	<div class="lg-reading-progress" aria-hidden="true">
		<div class="lg-reading-progress__bar" data-reading-progress></div>
	</div>
<?php endif; ?>

<a class="lg-skip-link" href="#main"><?php esc_html_e('Skip to content', 'liquid-glass'); ?></a>

<header class="lg-header">
	<div class="lg-header__inner">
		<a class="lg-brand lg-pill lg-glass" href="<?php echo esc_url(home_url('/')); ?>" rel="home" data-lg-cursor="highlight">
			<?php if (has_custom_logo()) : ?>
				<span class="lg-brand__mark"><?php echo wp_get_attachment_image((int) get_theme_mod('custom_logo'), array(28, 28), false, array('class' => 'lg-brand__logo', 'alt' => '')); ?></span>
			<?php else : ?>
				<span class="lg-brand__dot" aria-hidden="true"></span>
			<?php endif; ?>
			<span class="lg-brand__name"><?php echo esc_html($site_name); ?></span>
		</a>

		<?php if ($has_toolbar) : ?>
			<nav class="lg-nav lg-bar lg-glass" aria-label="<?php esc_attr_e('Top Navigation', 'liquid-glass'); ?>">
				<?php
				wp_nav_menu(array(
					'theme_location' => 'toolbar_menu',
					'container'      => false,
					'menu_class'     => 'lg-nav__list',
					'depth'          => 1,
					'fallback_cb'    => false,
				));
				?>
			</nav>
		<?php endif; ?>

		<div class="lg-toolbar lg-bar lg-glass" role="toolbar" aria-label="<?php esc_attr_e('Page controls', 'liquid-glass'); ?>">
			<button type="button" class="lg-icon-btn" data-search-focus aria-label="<?php esc_attr_e('Focus search', 'liquid-glass'); ?>" title="<?php esc_attr_e('Search', 'liquid-glass'); ?>" data-lg-cursor="highlight">
				<?php echo liquid_glass_icon('search'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
			<button type="button" class="lg-icon-btn lg-theme-btn" data-theme-toggle data-theme-mode="auto" aria-label="<?php esc_attr_e('Color scheme: Auto', 'liquid-glass'); ?>" title="<?php esc_attr_e('Switch color scheme (Auto / Light / Dark)', 'liquid-glass'); ?>" data-lg-cursor="highlight">
				<span class="lg-theme-btn__icon lg-theme-btn__icon--auto"><?php echo liquid_glass_icon('sun-moon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="lg-theme-btn__icon lg-theme-btn__icon--light"><?php echo liquid_glass_icon('sun'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="lg-theme-btn__icon lg-theme-btn__icon--dark"><?php echo liquid_glass_icon('moon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</button>
			<?php if ($has_toolbar) : ?>
				<button type="button" class="lg-icon-btn lg-mobile-menu-btn" data-drawer-open aria-label="<?php esc_attr_e('Open navigation menu', 'liquid-glass'); ?>" title="<?php esc_attr_e('Menu', 'liquid-glass'); ?>" data-lg-cursor="highlight">
					<?php echo liquid_glass_icon('menu'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</button>
			<?php endif; ?>
			<button type="button" class="lg-icon-btn" data-bg-shuffle hidden aria-label="<?php esc_attr_e('Another background', 'liquid-glass'); ?>" title="<?php esc_attr_e('Another background', 'liquid-glass'); ?>" data-lg-cursor="highlight">
				<?php echo liquid_glass_icon('shuffle'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
			<button type="button" class="lg-icon-btn" data-bg-view aria-pressed="false" aria-label="<?php esc_attr_e('View background', 'liquid-glass'); ?>" data-label-on="<?php esc_attr_e('Return to page', 'liquid-glass'); ?>" data-label-off="<?php esc_attr_e('View background', 'liquid-glass'); ?>" title="<?php esc_attr_e('View background', 'liquid-glass'); ?>" data-lg-cursor="highlight">
				<?php echo liquid_glass_icon('image'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
		</div>
	</div>
</header>

<?php if (is_front_page() && is_home() && !is_paged()) :
	$show_title = $hero_title !== lg_opt('sidebar_auther_name', $site_name);
	$show_quote = $subtitle_cfg['initial'] !== '' || in_array($subtitle_cfg['mode'], array('hitokoto', 'api'), true);
	?>
	<?php if ($show_title || $show_quote) : ?>
		<section class="lg-hero">
			<div class="lg-hero__inner lg-glass lg-glass--clear" data-lg-refract>
				<h1 class="lg-hero__title<?php echo $show_title ? '' : ' lg-sr-only'; ?>"><?php echo esc_html($hero_title); ?></h1>
				<?php if ($show_quote) : ?>
					<p class="lg-hero__subtitle" data-hero-subtitle><?php echo esc_html($subtitle_cfg['initial']); ?></p>
				<?php endif; ?>
			</div>
		</section>
	<?php else : ?>
		<h1 class="lg-sr-only"><?php echo esc_html($hero_title); ?></h1>
	<?php endif; ?>
<?php elseif (is_home()) : ?>
	<h1 class="lg-sr-only"><?php echo esc_html(single_post_title('', false) ?: $site_name); ?></h1>
<?php endif; ?>

<div class="lg-shell">
	<main id="main" class="lg-main" tabindex="-1">
	<?php if (liquid_glass_layout_mode() === 'reading') : ?>
		<div class="lg-reading">
			<div class="lg-reading__col">
				<div class="lg-toc-slot" data-lg-toc-slot></div>
	<?php endif; ?>
