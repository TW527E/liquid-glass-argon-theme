<?php
/**
 * Asset enqueuing, Speculation Rules, inline theme tokens, and .lg-bg background output.
 */

if (!defined('ABSPATH')) {
	exit;
}

function liquid_glass_enqueue_assets(): void {
	$dir = get_template_directory();
	$uri = get_template_directory_uri();

	$css_rel = '/assets/dist/liquid-glass-theme.css';
	if (file_exists($dir . $css_rel)) {
		wp_enqueue_style(
			'liquid-glass-theme',
			$uri . $css_rel,
			array(),
			(string) filemtime($dir . $css_rel)
		);
	}

	$js_rel = '/assets/dist/liquid-glass-theme.js';
	if (file_exists($dir . $js_rel)) {
		wp_enqueue_script(
			'liquid-glass-theme',
			$uri . $js_rel,
			array(),
			(string) filemtime($dir . $js_rel),
			true
		);
		$config = array(
			'ajaxUrl'     => admin_url('admin-ajax.php'),
			'upvoteNonce' => wp_create_nonce('lg_shuoshuo_upvote'),
			'cursorMode'  => lg_opt('cursor_mode', 'overlay'),
			'defaultTone' => lg_opt('darkmode_autoswitch', 'system'),
			'i18n'        => array(
				'copy'       => __('Copy', 'liquid-glass'),
				'copied'     => __('Copied', 'liquid-glass'),
				'expand'     => __('Show more', 'liquid-glass'),
				'collapse'   => __('Show less', 'liquid-glass'),
				'schemeAuto' => __('Color scheme: Auto', 'liquid-glass'),
				'schemeLight'=> __('Color scheme: Light', 'liquid-glass'),
				'schemeDark' => __('Color scheme: Dark', 'liquid-glass'),
				'close'      => __('Close', 'liquid-glass'),
				'viewImage'  => __('View image', 'liquid-glass'),
				'tocToggle'  => __('(show or hide)', 'liquid-glass'),
			),
		);
		if (is_front_page() && is_home() && !is_paged()) {
			$config['subtitle'] = liquid_glass_subtitle_payload();
		}
		$fun = liquid_glass_fun_config();
		if ($fun) {
			$config['fun'] = $fun;
		}
		wp_localize_script('liquid-glass-theme', 'LiquidGlassTheme', $config);
	}

	if (is_singular() && comments_open() && get_option('thread_comments')) {
		wp_enqueue_script('comment-reply');
	}
}
add_action('wp_enqueue_scripts', 'liquid_glass_enqueue_assets', 20);

function liquid_glass_module_script_tag(string $tag, string $handle, string $src): string {
	if ($handle !== 'liquid-glass-theme') {
		return $tag;
	}
	return '<script type="module" src="' . esc_url($src) . '" id="' . esc_attr($handle) . '-js"></script>' . "\n";
}
add_filter('script_loader_tag', 'liquid_glass_module_script_tag', 10, 3);

function liquid_glass_default_background_url(): string {
	$custom = trim(lg_opt('page_background_url', ''));
	if ($custom !== '' && $custom !== '--bing--' && preg_match('#^https?://|^/#i', $custom)) {
		return $custom;
	}
	return get_template_directory_uri() . '/assets/img/bg-default.webp';
}

function liquid_glass_head_inline_script(): void {
	$default_tone = lg_opt('darkmode_autoswitch', 'system');
	$accent       = lg_opt('theme_color', '#9c3f14');
	if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
		$accent = '#9c3f14';
	}
	echo '<style>:root{--lg-accent-light:' . esc_attr($accent) . ';}</style>' . "\n";
	?>
	<script>
	(function () {
		var html = document.documentElement, saved;
		try { saved = localStorage.getItem('lg-theme'); } catch (e) {}
		var fallback = <?php echo wp_json_encode($default_tone); ?>;
		if (saved === 'light' || saved === 'dark') html.dataset.theme = saved;
		else if (fallback === 'alwayson') html.dataset.theme = 'dark';
		else if (fallback === 'false') html.dataset.theme = 'light';

		var colors = document.querySelectorAll('meta[name="theme-color"]');
		function syncColors() {
			var theme = html.dataset.theme;
			['light', 'dark'].forEach(function (tone, index) {
				colors[index].media = theme ? (theme === tone ? 'all' : 'not all') : '(prefers-color-scheme: ' + tone + ')';
			});
		}
		syncColors();
		new MutationObserver(syncColors).observe(html, { attributes: true, attributeFilter: ['data-theme'] });

		// Hold the previous snapshot while visible cards build their displacement maps and frost.
		window.addEventListener('pagereveal', function (event) {
			if (!event.viewTransition) return;
			var deadline = performance.now() + 650;
			function ready() {
				if (!window.__liquidGlass || html.classList.contains('lg-bg-wait')) return false;
				for (var layer of document.querySelectorAll('.lg-refract--composite')) {
					var card = layer.parentElement, rect = card.getBoundingClientRect();
					if (!rect.height || rect.top >= innerHeight || rect.bottom <= 0) continue;
					if (!card.hasAttribute('data-refract-ready')) return false;
					for (var img of layer.querySelectorAll('img')) {
						if (!img.complete || !img.naturalWidth) return false;
					}
				}
				return true;
			}
			function check() {
				if (performance.now() >= deadline || ready()) html.classList.remove('lg-glass-wait');
				else requestAnimationFrame(check);
			}
			html.classList.add('lg-glass-wait');
			check();
		});
	})();
	</script>
	<?php
}
add_action('wp_head', 'liquid_glass_head_inline_script', 5);

function liquid_glass_render_speculation_rules(): void {
	if (is_admin() || is_user_logged_in()) {
		return;
	}
	$rules = array(
		'prerender' => array(
			array(
				'where' => array(
					'and' => array(
						array('href_matches' => '/*'),
						array('not' => array('href_matches' => '/wp-admin/*')),
						array('not' => array('href_matches' => '/wp-login.php*')),
						array('not' => array('href_matches' => '/*\\?*(^|&)action=logout*')),
						array('not' => array('selector_matches' => '[download], [rel~="nofollow"], .no-prerender')),
					),
				),
				'eagerness' => 'moderate',
			),
		),
	);
	echo '<script type="speculationrules">' . wp_json_encode($rules, JSON_UNESCAPED_SLASHES) . "</script>\n";
}
add_action('wp_head', 'liquid_glass_render_speculation_rules', 30);

