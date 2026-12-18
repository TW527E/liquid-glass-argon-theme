<?php
/**
 * Theme footer: floating pill credits, Lite mode toggle, back-to-top,
 * Share & Support menu, native image lightbox, and mobile navigation drawer.
 */

if (!defined('ABSPATH')) {
	exit;
}

$custom_footer = trim(lg_opt('footer_html', ''));
$hide_author   = lg_opt('hide_footer_author', 'false') === 'true';
$donate_url    = trim(lg_opt('donate_url', ''));
$donate_qr     = trim(lg_opt('donate_qrcode', ''));
$donate_note   = trim(lg_opt('donate_note', __('If this article helped you, consider buying me a coffee.', 'liquid-glass')));
$share_page    = max(1, (int) get_query_var('paged'));
$share_url     = is_singular() && $share_page === 1 ? wp_get_canonical_url(get_queried_object_id()) : false;
if (!$share_url) {
	$request = wp_unslash($_SERVER['REQUEST_URI'] ?? '');
	$path = (string) wp_parse_url($request, PHP_URL_PATH);
	$home_path = (string) wp_parse_url(home_url('/'), PHP_URL_PATH);
	$relative_path = str_starts_with($path, $home_path) ? substr($path, strlen($home_path)) : '';
	wp_parse_str((string) wp_parse_url($request, PHP_URL_QUERY), $share_query);
	$public_args = array('s', 'cat', 'category_name', 'tag', 'tag_id', 'taxonomy', 'term', 'post_type', 'author', 'author_name', 'm', 'year', 'monthnum', 'day', 'w', 'paged', 'page_id', 'pagename');
	$share_url = add_query_arg(array_intersect_key($share_query, array_flip($public_args)), home_url('/' . ltrim($relative_path, '/')));
}
$share_title   = is_singular() ? get_the_title() : get_bloginfo('name');
?>
	<?php if (liquid_glass_layout_mode() === 'reading') : ?>
			</div>
			<aside class="lg-reading__rail" data-lg-toc-rail aria-label="<?php esc_attr_e('Table of Contents', 'liquid-glass'); ?>"></aside>
		</div>
	<?php endif; ?>
	</main>
	<?php get_sidebar(); /* After main in the DOM: content first for keyboard, screen readers and phones. */ ?>
</div>

<footer class="lg-footer">
	<div class="lg-footer__inner">
		<div class="lg-bar lg-glass lg-footer-pill">
			<span class="lg-footer__copy">&copy; <?php echo esc_html(wp_date('Y')); ?> <?php echo esc_html(get_bloginfo('name')); ?></span>
			<?php if ($custom_footer !== '') : ?>
				<span class="lg-footer__sep" aria-hidden="true">&middot;</span>
				<span class="lg-footer__custom"><?php echo wp_kses_post($custom_footer); ?></span>
			<?php endif; ?>
			<span class="lg-footer__sep" aria-hidden="true">&middot;</span>
			<span class="lg-footer__credit">
				<?php if ($hide_author) : ?>
					Liquid Glass
				<?php else : ?>
					<a href="https://github.com/TW527E/Liquid-Glass-WordPress-Theme" target="_blank" rel="noopener noreferrer" data-lg-cursor="highlight" data-lg-cursor-magnet="0">Liquid Glass</a>
					<?php esc_html_e('by TW527E', 'liquid-glass'); ?>
				<?php endif; ?>
			</span>
		</div>

		<div class="lg-bar lg-glass lg-footer-actions">
			<button type="button" class="lg-icon-btn" data-share-open popovertarget="lg-share" aria-haspopup="menu" aria-controls="lg-share" aria-expanded="false" aria-label="<?php esc_attr_e('Share & Support', 'liquid-glass'); ?>" title="<?php esc_attr_e('Share & Support', 'liquid-glass'); ?>" data-lg-cursor="highlight">
				<?php echo liquid_glass_icon('share'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
			<button type="button" class="lg-icon-btn" data-lite-toggle aria-pressed="false" aria-label="<?php esc_attr_e('Toggle Lite mode', 'liquid-glass'); ?>" title="<?php esc_attr_e('Toggle Lite mode (reduce glass effects)', 'liquid-glass'); ?>" data-lg-cursor="highlight">
				<?php echo liquid_glass_icon('feather'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
			<button type="button" class="lg-icon-btn" data-back-to-top aria-label="<?php esc_attr_e('Back to top', 'liquid-glass'); ?>" title="<?php esc_attr_e('Back to top', 'liquid-glass'); ?>" data-lg-cursor="highlight">
				<?php echo liquid_glass_icon('arrow-up'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
		</div>
	</div>
</footer>



<div class="lg-share lg-glass" id="lg-share" popover="auto" role="menu" aria-label="<?php esc_attr_e('Share & Support', 'liquid-glass'); ?>" data-lg-refract data-share-url="<?php echo esc_url((string) $share_url); ?>" data-share-title="<?php echo esc_attr((string) $share_title); ?>">
	<button type="button" role="menuitem" tabindex="-1" data-share-copy data-lg-cursor="highlight">
		<?php echo liquid_glass_icon('copy'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span data-share-copy-label><?php esc_html_e('Copy Link', 'liquid-glass'); ?></span>
	</button>
	<div role="separator"></div>
	<a role="menuitem" tabindex="-1" href="<?php echo esc_url('https://x.com/intent/tweet?text=' . rawurlencode((string) $share_title) . '&url=' . rawurlencode((string) $share_url)); ?>" target="_blank" rel="noopener noreferrer" data-lg-cursor="highlight">
		<?php echo liquid_glass_icon('brand-x'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>X</span>
	</a>
	<a role="menuitem" tabindex="-1" href="<?php echo esc_url('https://t.me/share/url?url=' . rawurlencode((string) $share_url) . '&text=' . rawurlencode((string) $share_title)); ?>" target="_blank" rel="noopener noreferrer" data-lg-cursor="highlight">
		<?php echo liquid_glass_icon('telegram'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span>Telegram</span>
	</a>
	<button type="button" role="menuitem" tabindex="-1" data-share-native hidden data-lg-cursor="highlight">
		<?php echo liquid_glass_icon('share'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span><?php esc_html_e('More…', 'liquid-glass'); ?></span>
	</button>
	<?php if ($donate_url !== '' || $donate_qr !== '') : ?>
		<div role="separator"></div>
		<button type="button" role="menuitem" tabindex="-1" aria-controls="lg-share-support" aria-expanded="false" data-lg-cursor="highlight">
			<?php echo liquid_glass_icon('heart'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span><?php esc_html_e('Support the Author', 'liquid-glass'); ?></span>
			<?php echo liquid_glass_icon('chevron-down'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>
		<div id="lg-share-support" role="group" aria-label="<?php esc_attr_e('Support the Author', 'liquid-glass'); ?>" hidden>
			<?php if ($donate_note !== '') : ?>
				<p><?php echo esc_html($donate_note); ?></p>
			<?php endif; ?>
			<?php if ($donate_qr !== '') : ?>
				<img src="<?php echo esc_url($donate_qr); ?>" alt="<?php esc_attr_e('Support QR Code', 'liquid-glass'); ?>" loading="lazy" width="160" height="160" />
			<?php endif; ?>
			<?php if ($donate_url !== '') : ?>
				<a role="menuitem" tabindex="-1" href="<?php echo esc_url($donate_url); ?>" target="_blank" rel="noopener noreferrer" data-lg-cursor="highlight">
					<?php echo liquid_glass_icon('coffee'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span><?php esc_html_e('Buy Me a Coffee', 'liquid-glass'); ?></span>
				</a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>

<dialog class="lg-lightbox" id="lg-lightbox" aria-label="<?php esc_attr_e('Image preview', 'liquid-glass'); ?>">
	<button type="button" class="lg-icon-btn lg-glass lg-lightbox__close" data-lightbox-close aria-label="<?php esc_attr_e('Close', 'liquid-glass'); ?>" data-lg-cursor="highlight">
		<?php echo liquid_glass_icon('x'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</button>
	<figure class="lg-lightbox__figure">
		<img class="lg-lightbox__img" src="" alt="" data-lightbox-img />
		<figcaption class="lg-lightbox__caption" data-lightbox-caption hidden></figcaption>
	</figure>
</dialog>

<?php if (has_nav_menu('toolbar_menu')) : ?>
	<dialog class="lg-glass lg-drawer" id="lg-nav-drawer" aria-label="<?php esc_attr_e('Navigation', 'liquid-glass'); ?>">
		<div class="lg-drawer__head">
			<span class="lg-drawer__title"><?php echo esc_html(get_bloginfo('name')); ?></span>
			<button type="button" class="lg-icon-btn" data-drawer-close aria-label="<?php esc_attr_e('Close', 'liquid-glass'); ?>" data-lg-cursor="highlight">
				<?php echo liquid_glass_icon('x'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</button>
		</div>
		<nav class="lg-drawer__nav" aria-label="<?php esc_attr_e('Mobile Navigation', 'liquid-glass'); ?>">
			<?php
			wp_nav_menu(array(
				'theme_location' => 'toolbar_menu',
				'container'      => false,
				'menu_class'     => 'lg-drawer__list',
				'depth'          => 1,
				'fallback_cb'    => false,
			));
			?>
		</nav>
	</dialog>
<?php endif; ?>

</div><!-- .lg-page -->

<div class="lg-bg-tools" data-bg-tools hidden>
	<a class="lg-bg-credit lg-pill lg-glass" data-bg-credit hidden target="_blank" rel="noopener noreferrer"></a>
</div>

<?php wp_footer(); ?>
</body>
</html>
