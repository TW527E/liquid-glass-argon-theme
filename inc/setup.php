<?php
/**
 * Theme setup, menus, widgets, stats, related posts, quotes, and inline SVG icons.
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Keep WordPress Link Manager enabled so [friendlinks] can read existing wp_links bookmarks.
 */
add_filter('pre_option_link_manager_enabled', '__return_true');

function liquid_glass_setup(): void {
	add_theme_support('title-tag');
	add_theme_support('post-thumbnails');
	add_theme_support('automatic-feed-links');
	add_theme_support('custom-logo', array(
		'height'      => 224,
		'width'       => 224,
		'flex-height' => true,
		'flex-width'  => true,
	));
	add_theme_support('html5', array(
		'search-form',
		'comment-form',
		'comment-list',
		'gallery',
		'caption',
		'style',
		'script',
	));

	load_theme_textdomain('liquid-glass', get_template_directory() . '/languages');

	// Preserve exact legacy Argon menu location slugs so existing WP menu assignments work immediately.
	register_nav_menus(array(
		'toolbar_menu'         => __('Top Navigation', 'liquid-glass'),
		'leftbar_menu'         => __('Sidebar Menu', 'liquid-glass'),
		'leftbar_author_links' => __('Sidebar Author Links', 'liquid-glass'),
		'leftbar_friend_links' => __('Sidebar Friend Links', 'liquid-glass'),
	));
}
add_action('after_setup_theme', 'liquid_glass_setup');

function liquid_glass_widgets_init(): void {
	register_sidebar(array(
		'name'          => __('Sidebar Widgets', 'liquid-glass'),
		'id'            => 'leftbar-tools',
		'description'   => __('Widgets displayed in the sidebar.', 'liquid-glass'),
		'before_widget' => '<section id="%1$s" class="lg-widget %2$s">',
		'after_widget'  => '</section>',
		'before_title'  => '<h3 class="lg-widget__title">',
		'after_title'   => '</h3>',
	));
}
add_action('widgets_init', 'liquid_glass_widgets_init');

// Archive templates put the type in the eyebrow above the title.
add_filter('get_the_archive_title', static function ($title, $original) {
	return $original;
}, 10, 2);

function liquid_glass_empty_create_link(string $type = 'post'): void {
	if (!current_user_can('manage_options') || !current_user_can('edit_posts')) {
		return;
	}
	$url   = admin_url('post-new.php?post_type=' . $type);
	$label = $type === 'shuoshuo' ? __('New Moment', 'liquid-glass') : __('Write a post', 'liquid-glass');
	?>
	<a class="lg-btn lg-btn--accent" href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
	<?php
}

/**
 * Helper to fetch a theme option with fallback.
 */
function lg_opt(string $key, string $default = ''): string {
	$val = get_option('liquid_glass_' . $key, $default);
	if ($val === false || $val === null || $val === '') {
		return $default;
	}
	return (string) $val;
}

/**
 * Count total CJK characters + Latin words in a post.
 */
function liquid_glass_word_count(?int $post_id = null): int {
	$content = (string) get_post_field('post_content', $post_id ?: get_the_ID());
	$plain   = wp_strip_all_tags(strip_shortcodes($content));
	$cjk     = preg_match_all('/[\x{4e00}-\x{9fff}\x{3400}-\x{4dbf}\x{3040}-\x{30ff}\x{ac00}-\x{d7af}]/u', $plain);
	$latin   = str_word_count(preg_replace('/[\x{4e00}-\x{9fff}\x{3400}-\x{4dbf}\x{3040}-\x{30ff}\x{ac00}-\x{d7af}]/u', ' ', $plain) ?? '');
	return max(0, (int) $cjk + (int) $latin);
}

/**
 * Estimate reading time in minutes (supports CJK + Latin words).
 */
function liquid_glass_reading_time(?int $post_id = null): int {
	$content  = (string) get_post_field('post_content', $post_id ?: get_the_ID());
	$plain    = wp_strip_all_tags(strip_shortcodes($content));
	$cjk      = preg_match_all('/[\x{4e00}-\x{9fff}\x{3400}-\x{4dbf}\x{3040}-\x{30ff}\x{ac00}-\x{d7af}]/u', $plain);
	$latin    = str_word_count(preg_replace('/[\x{4e00}-\x{9fff}\x{3400}-\x{4dbf}\x{3040}-\x{30ff}\x{ac00}-\x{d7af}]/u', ' ', $plain) ?? '');
	$speed_zh = max(100, (int) lg_opt('reading_speed', '300'));
	$speed_en = max(80, (int) lg_opt('reading_speed_en', '160'));
	$minutes  = (int) ceil(($cjk / $speed_zh) + ($latin / $speed_en));
	return max(1, $minutes);
}

/**
 * Get post view count (supports Post Views Counter plugin or legacy `views` post meta).
 */
function liquid_glass_post_views(?int $post_id = null): int {
	$id = $post_id ?: (int) get_the_ID();
	if (function_exists('pvc_get_post_views')) {
		return (int) pvc_get_post_views($id);
	}
	return max(0, (int) get_post_meta($id, 'views', true));
}

/**
 * Increment legacy `views` post meta on singular front-end visits (skipping bots & previews).
 */
function liquid_glass_track_post_views(): void {
	if (is_admin() || is_preview() || is_robots() || !is_singular(array('post', 'page', 'shuoshuo'))) {
		return;
	}
	if (function_exists('pvc_get_post_views')) {
		return;
	}
	if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || liquid_glass_is_bot_request()) {
		return;
	}
	$id = get_queried_object_id();
	if (!$id) {
		return;
	}
	$purpose = ($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ' ' . ($_SERVER['HTTP_PURPOSE'] ?? '');
	if (preg_match('/\bprerender\b/i', $purpose)) {
		// A prerender is not a visit yet. Count it when (if) the reader actually opens it;
		// otherwise every visit that arrives through a prerendered link would go uncounted.
		$url = wp_json_encode(add_query_arg(array('action' => 'liquid_glass_view', 'id' => $id), admin_url('admin-ajax.php')));
		echo "<script>document.prerendering&&document.addEventListener('prerenderingchange',function(){fetch(" . $url . ",{method:'POST',keepalive:true,credentials:'same-origin'}).catch(function(){})},{once:true});</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		return;
	}
	if (preg_match('/\bprefetch\b/i', $purpose)) {
		return;
	}
	liquid_glass_bump_post_views($id);
}
add_action('wp_head', 'liquid_glass_track_post_views', 40);

function liquid_glass_is_bot_request(): bool {
	$ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
	return $ua !== '' && (bool) preg_match('/bot|crawl|spider|slurp|mediapartners/i', $ua);
}

function liquid_glass_bump_post_views(int $id): void {
	$count = (int) get_post_meta($id, 'views', true);
	update_post_meta($id, 'views', $count + 1);
}

/** Counts a view for a prerendered page once it is actually shown. */
function liquid_glass_ajax_view(): void {
	$id = isset($_GET['id']) ? absint($_GET['id']) : 0;
	if (
		($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
		|| !$id
		|| liquid_glass_is_bot_request()
		|| get_post_status($id) !== 'publish'
		|| !in_array(get_post_type($id), array('post', 'page', 'shuoshuo'), true)
		|| post_password_required($id)
	) {
		wp_send_json_error(null, 400);
	}
	liquid_glass_bump_post_views($id);
	wp_send_json_success();
}
add_action('wp_ajax_nopriv_liquid_glass_view', 'liquid_glass_ajax_view');
add_action('wp_ajax_liquid_glass_view', 'liquid_glass_ajax_view');

/**
 * Get post thumbnail URL, respecting optional first-image fallback meta/option.
 */
function liquid_glass_post_thumbnail_url(?int $post_id = null): string {
	$id = $post_id ?: (int) get_the_ID();
	if (has_post_thumbnail($id)) {
		$url = get_the_post_thumbnail_url($id, 'large');
		if (is_string($url) && $url !== '') {
			return $url;
		}
	}
	$meta      = get_post_meta($id, 'argon_first_image_as_thumbnail', true);
	$use_first = ($meta === 'true') || ($meta !== 'false' && lg_opt('first_image_as_thumbnail_by_default', 'false') === 'true');
	if ($use_first && !post_password_required($id)) {
		$content = (string) get_post_field('post_content', $id);
		if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $m)) {
			return esc_url_raw($m[1]);
		}
	}
	return '';
}

/**
 * Fetch related posts sharing categories or tags.
 *
 * @return WP_Post[]
 */
function liquid_glass_related_posts(int $post_id, int $limit = 3): array {
	$cat_ids = wp_get_post_categories($post_id);
	$tag_ids = wp_get_post_tags($post_id, array('fields' => 'ids'));
	$args    = array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => $limit,
		'post__not_in'        => array($post_id),
		'ignore_sticky_posts' => true,
		'orderby'             => 'date',
		'order'               => 'DESC',
	);
	if (!empty($cat_ids) || !empty($tag_ids)) {
		$tax_query = array('relation' => 'OR');
		if (!empty($cat_ids)) {
			$tax_query[] = array(
				'taxonomy' => 'category',
				'field'    => 'term_id',
				'terms'    => $cat_ids,
			);
		}
		if (!empty($tag_ids)) {
			$tax_query[] = array(
				'taxonomy' => 'post_tag',
				'field'    => 'term_id',
				'terms'    => $tag_ids,
			);
		}
		$args['tax_query'] = $tax_query;
	}
	return get_posts($args);
}

/**
 * Fetch the single most recent published shuoshuo (for quiet sidebar whisper card & subtitle mode).
 */
function liquid_glass_latest_shuoshuo(): ?WP_Post {
	static $latest = false;
	if ($latest !== false) {
		return $latest;
	}

	$items = get_posts(array(
		'post_type'      => 'shuoshuo',
		'post_status'    => 'publish',
		'has_password'   => false,
		'posts_per_page' => 1,
		'orderby'        => 'date',
		'order'          => 'DESC',
	));
	return $latest = $items[0] ?? null;
}

/**
 * Find the best link to the full Shuoshuo page (page using shuoshuo.php template or CPT archive).
 */
function liquid_glass_shuoshuo_page_url(): string {
	static $url;
	if ($url !== null) {
		return $url;
	}

	$pages = get_pages(array(
		'meta_key'   => '_wp_page_template',
		'meta_value' => 'shuoshuo.php',
		'number'     => 1,
	));
	return $url = (string) (!empty($pages) ? get_permalink($pages[0]) : get_post_type_archive_link('shuoshuo'));
}

/**
 * Default curated Traditional Chinese quote bank (used as default subtitle source & offline fallback).
 */
function liquid_glass_default_quotes(): string {
	return implode("\n", array(
		'你好，一個孤獨的靈魂',
		'凡是過往，皆為序章。',
		'保持熱愛，奔赴山海。',
		'在清透的光影裡，慢慢寫下此刻。',
		'山海自有歸期，風雨自有相逢。',
		'願你眼裡有光，心中有海，不慌不忙。',
		'把普通的一天，過成值得記得的日子。',
		'星光不問趕路人，時光不負有心人。',
	));
}

/**
 * Compute initial subtitle & client-side quote config for header hero.
 */
function liquid_glass_subtitle_payload(): array {
	static $payload;
	if ($payload !== null) {
		return $payload;
	}

	$mode       = lg_opt('subtitle_mode', 'custom');
	$typewriter = lg_opt('subtitle_typewriter', 'true') === 'true';
	$raw_quotes = lg_opt('subtitle_quotes', liquid_glass_default_quotes());
	$quotes     = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $raw_quotes) ?: array())));
	if (empty($quotes)) {
		$quotes = array(lg_opt('banner_subtitle', get_bloginfo('description')));
	}

	$static_text = lg_opt('banner_subtitle', get_bloginfo('description'));
	$fallback    = $quotes[array_rand($quotes)];
	if ($fallback === '') {
		$fallback = $static_text;
	}

	$initial = $fallback;
	if ($mode === 'static') {
		$initial = $static_text;
	} elseif ($mode === 'shuoshuo') {
		$latest = liquid_glass_latest_shuoshuo();
		if ($latest instanceof WP_Post) {
			$plain   = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(strip_shortcodes($latest->post_content))) ?? '');
			$initial = $plain !== '' ? wp_html_excerpt($plain, 64, '…') : $fallback;
		}
	}

	return $payload = array(
		'mode'       => $mode,
		'initial'    => $initial,
		'quotes'     => $quotes,
		'apiUrl'     => lg_opt('subtitle_api_url', ''),
		'typewriter' => $typewriter,
	);
}

/**
 * Check whether leftbar_menu points to the exact same WP menu object as toolbar_menu (avoid duplicate nav).
 */
/**
 * Main-column layout mode: 'reading' (single post/page: centered column + TOC rail),
 * 'notes' (shuoshuo listings) or 'stream' (post grids). The outer shell width never changes.
 */
function liquid_glass_layout_mode(): string {
	if (is_page_template('shuoshuo.php') || is_post_type_archive('shuoshuo') || is_singular('shuoshuo')) {
		return 'notes';
	}
	if (is_singular()) {
		return 'reading';
	}
	return 'stream';
}

add_filter('body_class', function (array $classes): array {
	$classes[] = 'lg-layout--' . liquid_glass_layout_mode();
	return $classes;
});

function liquid_glass_sidebar_menu_is_duplicate(): bool {
	$locs = get_nav_menu_locations();
	if (empty($locs['toolbar_menu']) || empty($locs['leftbar_menu'])) {
		return false;
	}
	return (int) $locs['toolbar_menu'] === (int) $locs['leftbar_menu'];
}

/**
 * Render clean glass pagination bar.
 */
function liquid_glass_pagination(): void {
	$links = paginate_links(array(
		'type'      => 'array',
		'prev_text' => '&larr; ' . esc_html__('Prev', 'liquid-glass'),
		'next_text' => esc_html__('Next', 'liquid-glass') . ' &rarr;',
	));
	if (!is_array($links) || count($links) === 0) {
		return;
	}
	echo '<nav class="lg-pagination" aria-label="' . esc_attr__('Pagination', 'liquid-glass') . '">';
	foreach ($links as $link) {
		$link = str_replace('page-numbers', 'lg-pill lg-glass page-numbers', $link);
		echo $link; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	echo '</nav>';
}

/**
 * Clean inline SVG icon helper (Lucide-style minimal paths, zero icon-font bloat).
 */
function liquid_glass_icon(string $name, string $class = 'lg-icon'): string {
	$paths = array(
		'sun-moon'      => '<path d="M12 8a2.83 2.83 0 0 0 4 4 4 4 0 1 1-4-4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.9 4.9 1.4 1.4"/><path d="m17.7 17.7 1.4 1.4"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.3 17.7-1.4 1.4"/><path d="m19.1 4.9-1.4 1.4"/>',
		'sun'           => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
		'moon'          => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
		'shuffle'       => '<path d="m18 14 4 4-4 4"/><path d="m18 2 4 4-4 4"/><path d="M2 18h1.973a4 4 0 0 0 3.3-1.7l5.454-7.6a4 4 0 0 1 3.3-1.7H22"/><path d="M2 6h1.972a4 4 0 0 1 3.6 2.2"/><path d="M22 18h-6.041a4 4 0 0 1-3.3-1.8l-.359-.45"/>',
		'image'         => '<rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>',
		'feather'       => '<path d="M12.67 19a2 2 0 0 0 1.416-.588l6.154-6.172a6 6 0 0 0-8.49-8.49L5.586 9.914A2 2 0 0 0 5 11.328V18a1 1 0 0 0 1 1z"/><path d="M16 8 2 22"/><path d="M17.5 15H9"/>',
		'search'        => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
		'arrow-up'      => '<path d="m18 15-6-6-6 6"/>',
		'menu'          => '<line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="18" y2="18"/>',
		'x'             => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
		'calendar'      => '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/>',
		'clock'         => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
		'eye'           => '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
		'file-text'     => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
		'folder'        => '<path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/>',
		'tag'           => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
		'comment'       => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
		'heart'         => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
		'share'         => '<path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><polyline points="16 6 12 2 8 6"/><line x1="12" x2="12" y1="2" y2="15"/>',
		'brand-x'       => '<path d="M3 3h5.5L21 21h-5.5zM20 3l-6.8 7.8M10.8 13.2 4 21"/>',
		'telegram'      => '<path d="m2 11 20-8-4 18-7-5-4 3v-6zM7 13l9-5-6 7 1 1"/>',
		'copy'          => '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
		'check'         => '<path d="M20 6 9 17l-5-5"/>',
		'list'          => '<line x1="8" x2="21" y1="6" y2="6"/><line x1="8" x2="21" y1="12" y2="12"/><line x1="8" x2="21" y1="18" y2="18"/><line x1="3" x2="3.01" y1="6" y2="6"/><line x1="3" x2="3.01" y1="12" y2="12"/><line x1="3" x2="3.01" y1="18" y2="18"/>',
		'smile'         => '<circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" x2="9.01" y1="9" y2="9"/><line x1="15" x2="15.01" y1="9" y2="9"/>',
		'external-link' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
		'coffee'        => '<path d="M10 2v2"/><path d="M14 2v2"/><path d="M16 8a1 1 0 0 1 1 1v8a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V9a1 1 0 0 1 1-1h14a4 4 0 1 1 0 8h-1"/><path d="M6 2v2"/>',
		'quote'         => '<path d="M16 3a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2 1 1 0 0 1 1 1v1a2 2 0 0 1-2 2 1 1 0 0 0-1 1v2a1 1 0 0 0 1 1 6 6 0 0 0 6-6V5a2 2 0 0 0-2-2z"/><path d="M5 3a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2 1 1 0 0 1 1 1v1a2 2 0 0 1-2 2 1 1 0 0 0-1 1v2a1 1 0 0 0 1 1 6 6 0 0 0 6-6V5a2 2 0 0 0-2-2z"/>',
		'chevron-down'  => '<path d="m6 9 6 6 6-6"/>',
	);
	$body = $paths[$name] ?? '';
	if ($body === '') {
		return '';
	}
	return '<svg class="' . esc_attr($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
}
