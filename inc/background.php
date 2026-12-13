<?php
/**
 * Background images: a weighted list with tone/device rules (like tw527e.zip), rotation rules,
 * and an optional remote "random background" link that reports which image it chose.
 *
 * List format (one image per line, options in any order after the URL, separated by "|"):
 *   https://example.com/sky.avif | light | desktop | 2
 *   /wp-content/uploads/night.webp | dark
 *   # comment lines are ignored
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Parse the admin textarea into [{src, tone?, device?, weight?}].
 *
 * @return array<int, array<string, mixed>>
 */
function liquid_glass_parse_background_list(string $raw): array {
	$out = array();
	foreach (preg_split('/\r\n|\r|\n/', $raw) ?: array() as $line) {
		$line = trim($line);
		if ($line === '' || strpos($line, '#') === 0) {
			continue;
		}
		$parts = array_map('trim', explode('|', $line));
		$raw   = (string) array_shift($parts);
		if (strpos($raw, '/') === 0 && strpos($raw, '//') !== 0) {
			// Root-relative path, e.g. /wp-content/uploads/sky.webp: resolve against the site's origin
			// (not home_url(), which would double the folder of a WordPress installed under /blog).
			$raw = liquid_glass_site_origin() . $raw;
		}
		$src = esc_url_raw($raw, array('http', 'https'));
		if ($src === '') {
			continue;
		}
		$item = array('src' => $src);
		foreach ($parts as $p) {
			$lp = strtolower($p);
			if ($lp === 'light' || $lp === 'dark') {
				$item['tone'] = $lp;
			} elseif ($lp === 'mobile' || $lp === 'desktop') {
				$item['device'] = $lp;
			} elseif (is_numeric($p) && is_finite((float) $p)) {
				$item['weight'] = min(1000.0, max(0.0, (float) $p));
			}
		}
		$out[] = $item;
	}
	return $out;
}

/** scheme://host[:port] of the site, without any subfolder. */
function liquid_glass_site_origin(): string {
	$home = wp_parse_url(home_url('/'));
	$port = isset($home['port']) ? ':' . $home['port'] : '';
	return ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . $port;
}

/**
 * Sanitize the background list textarea line by line. sanitize_textarea_field() would strip URL
 * escapes such as %E5%A4%8F (non-ASCII file names), so each URL goes through esc_url_raw() and
 * only known rule tokens are kept.
 */
function liquid_glass_sanitize_background_list(string $raw): string {
	$lines = array();
	foreach (preg_split('/\r\n|\r|\n/', $raw) ?: array() as $line) {
		$line = trim($line);
		if ($line === '') {
			continue;
		}
		if (strpos($line, '#') === 0) {
			$lines[] = sanitize_text_field($line);
			continue;
		}
		$parts = array_map('trim', explode('|', $line));
		$url   = (string) array_shift($parts);
		$url   = (strpos($url, '/') === 0 && strpos($url, '//') !== 0)
			? esc_url_raw($url)
			: esc_url_raw($url, array('http', 'https'));
		if ($url === '') {
			continue;
		}
		$out = array($url);
		foreach ($parts as $p) {
			$lp = strtolower($p);
			if (in_array($lp, array('light', 'dark', 'mobile', 'desktop'), true)) {
				$out[] = $lp;
			} elseif (is_numeric($p) && is_finite((float) $p)) {
				$out[] = (string) min(1000.0, max(0.0, (float) $p));
			}
		}
		$lines[] = implode(' | ', $out);
	}
	return implode("\n", $lines);
}

/**
 * Effective image list: admin list, else the legacy single URL option, else the bundled image.
 *
 * @return array<int, array<string, mixed>>
 */
function liquid_glass_background_list(): array {
	$list = array();
	foreach (liquid_glass_parse_background_list(lg_opt('bg_list', '')) as $item) {
		// The boot fallback picks the first entry even when no positive weight fits.
		if (($item['weight'] ?? 1) <= 0) {
			continue;
		}
		$file = liquid_glass_background_file($item['src']);
		if ($file && !str_ends_with($file, '-lgbg.webp')) {
			$copy = liquid_glass_background_copy_path($file);
			if (is_file($copy) && !is_link($copy) && is_readable($copy) && filemtime($copy) >= filemtime($file) && wp_filesize($copy)) {
				$item['src'] = liquid_glass_background_file_url($copy);
			}
		}
		$list[] = $item;
	}
	return $list ?: array(array('src' => liquid_glass_default_background_url()));
}

/**
 * Client configuration printed before the boot script.
 *
 * @return array<string, mixed>
 */
function liquid_glass_background_config(): array {
	static $cfg = null;
	if ($cfg !== null) {
		return $cfg;
	}
	$mode   = lg_opt('bg_mode', 'list') === 'remote' && lg_opt('bg_remote_url', '') !== '' ? 'remote' : 'list';
	$rotate = lg_opt('bg_rotate', 'session');
	if (!in_array($rotate, array('session', 'page', 'hourly', 'daily'), true)) {
		$rotate = 'session';
	}
	$list = liquid_glass_background_list();
	$cfg  = array(
		'mode'    => $mode,
		'rotate'  => $rotate,
		'list'    => $list,
		'remote'  => $mode === 'remote' ? admin_url('admin-ajax.php?action=lg_bg_remote') : '',
		'timeout' => max(1000, min(10000, (int) lg_opt('bg_remote_timeout', '4000'))),
		'fallback' => liquid_glass_default_background_url(),
	);
	$cfg['hash'] = substr(md5((string) wp_json_encode(array($mode, $rotate, $list, lg_opt('bg_remote_url', '')))), 0, 10);
	return $cfg;
}

function liquid_glass_render_background(): void {
	$maps_url = get_template_directory_uri() . '/assets/dist/maps/';
	$cfg      = apply_filters('liquid_glass_background_config', liquid_glass_background_config());
	echo '<div class="lg-bg" aria-hidden="true" data-maps="' . esc_url($maps_url) . '">';
	echo '<img class="lg-bg__img" alt="" fetchpriority="high" />';
	echo '<div class="lg-bg__scrim"></div>';
	echo "</div>\n";

	$boot = get_template_directory() . '/assets/js/bg-boot.js';
	$json = wp_json_encode($cfg, JSON_UNESCAPED_SLASHES);
	if ($json === false) {
		$json = (string) wp_json_encode(array('mode' => 'list', 'rotate' => 'session', 'list' => array(array('src' => liquid_glass_default_background_url())), 'remote' => '', 'timeout' => 4000, 'hash' => 'fallback'));
	}
	echo '<script>window.LG_BG=' . $json . ';</script>' . "\n";
	if (is_readable($boot)) {
		echo '<script>' . file_get_contents($boot) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}
}
add_action('wp_body_open', 'liquid_glass_render_background', 5);

/**
 * Pull an image URL (and optional metadata) out of a JSON payload from a random-image API.
 * Accepts common shapes: {url}, {src}, {image}, {imgurl}, {data:{url}}, {data:[{url}]}, {images:[{url}]}.
 *
 * @param mixed $json
 * @return array<string, string>|null
 */
function liquid_glass_background_from_json($json): ?array {
	if (!is_array($json)) {
		return null;
	}
	foreach (array('data', 'images', 'result') as $wrap) {
		if (isset($json[$wrap]) && is_array($json[$wrap])) {
			$inner = isset($json[$wrap][0]) && is_array($json[$wrap][0]) ? $json[$wrap][0] : $json[$wrap];
			$found = liquid_glass_background_from_json($inner);
			if ($found) {
				return $found;
			}
		}
	}
	$src = '';
	foreach (array('url', 'src', 'image', 'img', 'imgurl', 'pic') as $k) {
		if (!empty($json[$k]) && is_string($json[$k])) {
			$src = $json[$k];
			break;
		}
	}
	if ($src === '') {
		return null;
	}
	$out = array('src' => $src);
	foreach (array('tone' => array('tone', 'theme'), 'title' => array('title', 'name', 'copyright'), 'link' => array('link', 'source', 'page', 'copyrightlink')) as $field => $keys) {
		foreach ($keys as $k) {
			if (!empty($json[$k]) && is_string($json[$k])) {
				$out[$field] = $json[$k];
				break;
			}
		}
	}
	return $out;
}

/**
 * Ask the configured random-background link for one image, server side (no CORS needed for
 * the API itself), and report which image it chose so the browser can keep it across pages.
 * Supports JSON APIs, redirects to the chosen image, and plain-text URL responses. A link that
 * streams image bytes without revealing a URL is reported with persist=false.
 */
function liquid_glass_ajax_background_remote(): void {
	$url = lg_opt('bg_remote_url', '');
	if (lg_opt('bg_mode', 'list') !== 'remote' || $url === '') {
		wp_send_json_error(array('message' => 'remote background disabled'), 404);
	}

	// Basic per-visitor throttle: the endpoint makes an outbound request.
	$ip   = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REMOTE_ADDR'])) : '';
	$tkey = 'lg_bg_rl_' . md5($ip);
	$hits = (int) get_transient($tkey);
	if ($hits >= 20) {
		wp_send_json_error(array('message' => 'rate limited'), 429);
	}
	set_transient($tkey, $hits + 1, MINUTE_IN_SECONDS);

	$timeout  = max(1, min(10, (int) ceil((int) lg_opt('bg_remote_timeout', '4000') / 1000)));
	// Follow redirects one hop at a time: a redirect to the chosen image is the answer itself,
	// so the image bytes are never downloaded here.
	$current  = $url;
	$response = null;
	$found    = null;
	for ($hop = 0; $hop <= 5; $hop++) {
		$response = wp_safe_remote_get($current, array(
			'timeout'             => $timeout,
			'redirection'         => 0,
			'user-agent'          => 'LiquidGlassTheme/' . LIQUID_GLASS_VERSION,
			'headers'             => array('Accept' => 'application/json, image/*;q=0.9, text/plain;q=0.8'),
			'limit_response_size' => 512 * 1024,
		));
		if (is_wp_error($response)) {
			wp_send_json_error(array('message' => 'remote failed'), 502);
		}
		$code     = (int) wp_remote_retrieve_response_code($response);
		$location = (string) wp_remote_retrieve_header($response, 'location');
		if ($code >= 300 && $code < 400 && $location !== '') {
			$current = WP_Http::make_absolute_url($location, $current);
			if (preg_match('/\.(avif|webp|jpe?g|png|gif)(\?|#|$)/i', (string) wp_parse_url($current, PHP_URL_PATH) . '')) {
				$found = array('src' => $current);
				break;
			}
			continue;
		}
		break;
	}
	if (!$found && (!$response || is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) >= 300)) {
		wp_send_json_error(array('message' => 'remote failed'), 502);
	}

	$type  = strtolower((string) wp_remote_retrieve_header($response, 'content-type'));
	$body  = (string) wp_remote_retrieve_body($response);
	$final = $current;

	if ($found) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedIf -- redirected straight to an image URL.
	} elseif (strpos($type, 'json') !== false || (isset($body[0]) && ($body[0] === '{' || $body[0] === '['))) {
		$found = liquid_glass_background_from_json(json_decode($body, true));
	} elseif (strpos($type, 'image/') === 0) {
		// Redirect-style APIs reveal the chosen image as the final URL.
		$found = array('src' => $final);
		if ($final === $url) {
			$found['persist'] = false;
		}
	} elseif (preg_match('#^https?://\S+$#', trim($body))) {
		$found = array('src' => trim($body));
	}

	if (!$found) {
		wp_send_json_error(array('message' => 'no image in response'), 502);
	}
	// Relative paths in a JSON answer are relative to the API, not to this site.
	$found['src'] = esc_url_raw(WP_Http::make_absolute_url($found['src'], $final), array('http', 'https'));
	if ($found['src'] === '') {
		wp_send_json_error(array('message' => 'invalid image url'), 502);
	}
	if (isset($found['link'])) {
		$found['link'] = esc_url_raw(WP_Http::make_absolute_url($found['link'], $final), array('http', 'https'));
	}
	if (isset($found['title'])) {
		$found['title'] = wp_strip_all_tags($found['title']);
	}
	if (isset($found['tone']) && !in_array($found['tone'], array('light', 'dark'), true)) {
		unset($found['tone']);
	}
	nocache_headers();
	wp_send_json_success($found);
}
add_action('wp_ajax_lg_bg_remote', 'liquid_glass_ajax_background_remote');
add_action('wp_ajax_nopriv_lg_bg_remote', 'liquid_glass_ajax_background_remote');

/**
 * Settings page: a visual manager for the background list (media library picker, folder import,
 * automatic light/dark and phone/desktop detection). It edits the same bg_list text option.
 */
function liquid_glass_background_admin_assets(string $hook): void {
	if ($hook !== 'appearance_page_liquid-glass-settings') {
		return;
	}
	wp_enqueue_media();
	$base = get_template_directory_uri() . '/assets/admin/';
	$dir  = get_template_directory() . '/assets/admin/';
	wp_enqueue_style('liquid-glass-bg-manager', $base . 'bg-manager.css', array(), (string) filemtime($dir . 'bg-manager.css'));
	wp_enqueue_script('liquid-glass-bg-manager', $base . 'bg-manager.js', array('media-editor'), (string) filemtime($dir . 'bg-manager.js'), true);
	$uploads = wp_get_upload_dir();
	wp_localize_script('liquid-glass-bg-manager', 'LG_BG_ADMIN', array(
		'ajaxUrl'    => admin_url('admin-ajax.php'),
		'nonce'      => wp_create_nonce('lg_bg_admin'),
		'homeUrl'    => home_url('/'),
		'uploadsUrl' => trailingslashit($uploads['baseurl']),
		'defaultUrl' => get_template_directory_uri() . '/assets/img/bg-default.webp',
		'maxUpload'  => wp_max_upload_size(),
		'i18n'       => array(
			'upload'       => __('Upload images', 'liquid-glass'),
			/* translators: %s: maximum upload size per file. */
			'drop'         => sprintf(__('Drop images here or browse. JPG, PNG, WebP or AVIF, up to %s each.', 'liquid-glass'), size_format(wp_max_upload_size())),
			/* translators: %s: maximum upload size per file. */
			'tooLarge'     => sprintf(__('File exceeds %s. Resize it or import it from a folder in uploads.', 'liquid-glass'), size_format(wp_max_upload_size())),
			'invalid'      => __('Choose a JPG, PNG, WebP or AVIF image.', 'liquid-glass'),
			'failed'       => __('Request failed. Refresh the page and try again.', 'liquid-glass'),
			'processing'   => __('Processing images… %1$d of %2$d', 'liquid-glass'),
			'optimise'     => __('Optimise existing local images', 'liquid-glass'),
			'saved'        => __('Image size reduced by %s. Originals are kept.', 'liquid-glass'),
			'unchanged'    => __('No smaller copies needed.', 'liquid-glass'),
			'original'     => __('Kept the original.', 'liquid-glass'),
			'complete'     => __('Done', 'liquid-glass'),
			'addMedia'     => __('Add from Media Library', 'liquid-glass'),
			'mediaTitle'   => __('Choose background images', 'liquid-glass'),
			'mediaButton'  => __('Add to backgrounds', 'liquid-glass'),
			'folder'       => __('Choose an uploads folder', 'liquid-glass'),
			'allFolders'   => __('All uploads', 'liquid-glass'),
			'sync'         => __('Sync folder', 'liquid-glass'),
			'refresh'      => __('Refresh folders', 'liquid-glass'),
			'folderEmpty'  => __('No new images found.', 'liquid-glass'),
			'folderAdded'  => __('Added %d.', 'liquid-glass'),
			'missing'      => __('Missing file', 'liquid-glass'),
			'search'       => __('Search filenames', 'liquid-glass'),
			'closeCall'    => __('Close call', 'liquid-glass'),
			'parked'       => __('Parked', 'liquid-glass'),
			'selectAll'    => __('Select visible', 'liquid-glass'),
			'selected'     => __('%d selected', 'liquid-glass'),
			'apply'        => __('Apply', 'liquid-glass'),
			'removeMany'   => __('Remove selected', 'liquid-glass'),
			'confirmMany'  => __('Remove %d selected images from this list?', 'liquid-glass'),
			'repeats'      => __('Reduce repeats (%d)', 'liquid-glass'),
			'repeatsHint'  => __('Lower the weight of extra images from each VRChat world to 0.4. Smaller weights stay unchanged.', 'liquid-glass'),
			'noResults'    => __('No matching backgrounds.', 'liquid-glass'),
			'editText'     => __('Edit as text', 'liquid-glass'),
			'editVisual'   => __('Back to visual editor', 'liquid-glass'),
			'clearAll'     => __('Remove all', 'liquid-glass'),
			'confirmClear' => __('Remove every background from the list? (Nothing is saved until you press Save Settings.)', 'liquid-glass'),
			'empty'        => __('No backgrounds yet. The fallback image below will be used.', 'liquid-glass'),
			'count'        => __('Images (%d)', 'liquid-glass'),
			'tone'         => __('Color scheme', 'liquid-glass'),
			'toneAny'      => __('Any scheme', 'liquid-glass'),
			'toneLight'    => __('Light', 'liquid-glass'),
			'toneDark'     => __('Dark', 'liquid-glass'),
			'device'       => __('Layout', 'liquid-glass'),
			'deviceAll'    => __('Phone and desktop', 'liquid-glass'),
			'deviceMobile' => __('Phone only', 'liquid-glass'),
			'deviceDesk'   => __('Desktop only', 'liquid-glass'),
			'weight'       => __('Weight', 'liquid-glass'),
			'preview'      => __('Preview picks', 'liquid-glass'),
			'previewHelp'  => __('Each column shows a sample pick and the chances for a fresh draw. In random link mode the list is used as a fallback.', 'liquid-glass'),
			'phone'        => __('Phone', 'liquid-glass'),
			'desktop'      => __('Desktop', 'liquid-glass'),
			'remove'       => __('Remove', 'liquid-glass'),
			'analysed'     => __('Detection finished. Check the tags, then press Save Settings.', 'liquid-glass'),
			'analysedReview' => __('Review the images outlined in yellow (%d) before saving.', 'liquid-glass'),
			'autoNote'     => __('Light/dark and phone/desktop are filled in automatically from each image. Adjust them if needed.', 'liquid-glass'),
		),
	));
}
add_action('admin_enqueue_scripts', 'liquid_glass_background_admin_assets');

/** All background tools are confined to the settings page and the uploads directory. */
function liquid_glass_background_admin_check(): void {
	if (!current_user_can('manage_options') || !check_ajax_referer('lg_bg_admin', 'nonce', false)) {
		wp_send_json_error(array('message' => __('Refresh the settings page and try again.', 'liquid-glass')), 403);
	}
}

/** Resolve only local uploads, including percent-encoded filenames. */
function liquid_glass_background_file(string $src): string {
	$uploads = wp_get_upload_dir();
	$prefix  = trailingslashit($uploads['baseurl']);
	if (!str_starts_with($src, $prefix)) {
		return '';
	}
	$path = rawurldecode(strtok(substr($src, strlen($prefix)), '?#') ?: '');
	$base = realpath($uploads['basedir']);
	if (!$base || str_contains($path, "\0") || !preg_match('/\.(avif|webp|jpe?g|png)$/iD', $path)) {
		return '';
	}
	$file = realpath($base . '/' . $path);
	return $file && str_starts_with($file, $base . DIRECTORY_SEPARATOR) && is_file($file) && !is_link($base . '/' . $path) ? $file : '';
}

function liquid_glass_background_file_url(string $file): string {
	$uploads = wp_get_upload_dir();
	$path    = substr($file, strlen(realpath($uploads['basedir'])) + 1);
	return trailingslashit($uploads['baseurl']) . implode('/', array_map('rawurlencode', explode(DIRECTORY_SEPARATOR, $path)));
}

function liquid_glass_ajax_background_upload(): void {
	liquid_glass_background_admin_check();
	if (!current_user_can('upload_files')) {
		wp_send_json_error(array('message' => __('You cannot upload files.', 'liquid-glass')), 403);
	}
	$file = $_FILES['image'] ?? array();
	if (in_array($file['error'] ?? 0, array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), true) || ($file['size'] ?? 0) > wp_max_upload_size()) {
		wp_send_json_error(array('message' => sprintf(__('Maximum upload size is %s.', 'liquid-glass'), size_format(wp_max_upload_size()))), 413);
	}
	$mimes = array_intersect(get_allowed_mime_types(), array('image/jpeg', 'image/png', 'image/webp', 'image/avif'));
	if (empty($file['tmp_name']) || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || !in_array(wp_get_image_mime($file['tmp_name']), $mimes, true)) {
		wp_send_json_error(array('message' => __('Choose a JPG, PNG, WebP or AVIF image.', 'liquid-glass')), 400);
	}
	$id = media_handle_upload('image', 0, array(), array('test_form' => false, 'mimes' => $mimes));
	if (is_wp_error($id)) {
		wp_send_json_error(array('message' => $id->get_error_message()), 400);
	}
	wp_send_json_success(array('src' => wp_get_attachment_url($id), 'thumb' => wp_get_attachment_thumb_url($id)));
}
add_action('wp_ajax_lg_bg_upload', 'liquid_glass_ajax_background_upload');

/** Resize without cropping, preserving portrait orientation and small images. */
function liquid_glass_background_editor(string $file, int $edge) {
	$editor = wp_get_image_editor($file);
	if (is_wp_error($editor)) {
		return $editor;
	}
	$editor->maybe_exif_rotate();
	$size = $editor->get_size();
	if (max($size['width'], $size['height']) > $edge) {
		$result = $editor->resize($edge, $edge, false);
		if (is_wp_error($result)) {
			return $result;
		}
	}
	return $editor;
}

/** Distinguish e.g. sky.jpg from sky.png without overwriting either copy. */
function liquid_glass_background_copy_path(string $file): string {
	$stem = preg_replace('/\.[^.]+$/', '', $file);
	foreach (array('jpg', 'jpeg', 'png', 'webp', 'avif') as $ext) {
		if ($stem . '.' . $ext !== $file && is_file($stem . '.' . $ext)) {
			return $file . '-lgbg.webp';
		}
	}
	return $stem . '-lgbg.webp';
}

/** One image per request, so a large folder never has to fit in a single PHP request. */
function liquid_glass_ajax_background_optimise(): void {
	liquid_glass_background_admin_check();
	$file = liquid_glass_background_file(wp_unslash((string) ($_POST['src'] ?? '')));
	if (!$file) {
		wp_send_json_error(array('message' => __('Missing file', 'liquid-glass')), 404);
	}
	$size = wp_getimagesize($file);
	if (!$size) {
		wp_send_json_error(array('message' => __('Could not read this image.', 'liquid-glass')), 400);
	}
	$bytes = wp_filesize($file);
	if (str_ends_with($file, '-lgbg.webp') || ($bytes <= 200 * KB_IN_BYTES && max($size[0], $size[1]) <= 2560)) {
		wp_send_json_success(array('saved' => 0));
	}

	$copy = liquid_glass_background_copy_path($file);
	if (!file_exists($copy) && !is_link($copy)) {
		// WordPress resets the quality on format conversion, even after set_quality().
		add_filter('wp_editor_set_quality', static fn() => 60);
		$editor = liquid_glass_background_editor($file, 2560);
		if (is_wp_error($editor)) {
			wp_send_json_error(array('message' => $editor->get_error_message()), 400);
		}
		if (!$editor->supports_mime_type('image/webp')) {
			wp_send_json_error(array('message' => __('This server cannot create WebP images.', 'liquid-glass')), 400);
		}
		$result = $editor->save($copy, 'image/webp');
		if (is_wp_error($result)) {
			wp_send_json_error(array('message' => $result->get_error_message()), 400);
		}
		if ($result['filesize'] >= $bytes) {
			wp_delete_file($result['path']);
			wp_send_json_success(array('saved' => 0));
		}
	}
	if (is_link($copy) || !is_file($copy) || !wp_getimagesize($copy) || filemtime($copy) < filemtime($file)) {
		wp_send_json_error(array('message' => __('The copy is invalid or out of date. Check the file in uploads.', 'liquid-glass')), 409);
	}
	$saved = $bytes - wp_filesize($copy);
	wp_send_json_success($saved > 0 ? array('src' => liquid_glass_background_file_url($copy), 'saved' => $saved) : array('saved' => 0));
}
add_action('wp_ajax_lg_bg_optimise', 'liquid_glass_ajax_background_optimise');

/** Lazy previews for folder imports and old lists, without creating files on page view. */
function liquid_glass_ajax_background_preview(): void {
	liquid_glass_background_admin_check();
	$file   = liquid_glass_background_file(wp_unslash((string) ($_GET['src'] ?? '')));
	$editor = $file ? liquid_glass_background_editor($file, 320) : null;
	if (!$editor || is_wp_error($editor)) {
		status_header(404);
		exit;
	}
	header('Cache-Control: private, max-age=3600');
	$editor->stream('image/webp');
	exit;
}
add_action('wp_ajax_lg_bg_preview', 'liquid_glass_ajax_background_preview');

/** Return recursive counts for the picker, or the originals in the selected subtree. */
function liquid_glass_ajax_background_scan(): void {
	liquid_glass_background_admin_check();
	$uploads = wp_get_upload_dir();
	$base    = realpath($uploads['basedir']);
	$listing = !isset($_POST['folder']);
	$folder  = trim(wp_unslash((string) ($_POST['folder'] ?? '')), '/');
	$target  = $base && !str_contains($folder, "\0") ? realpath($base . '/' . $folder) : false;
	if (!$target || !is_dir($target) || !is_readable($target) || !str_starts_with($target . DIRECTORY_SEPARATOR, $base . DIRECTORY_SEPARATOR)) {
		wp_send_json_error(array('message' => __('Folder not found inside wp-content/uploads.', 'liquid-glass')), 404);
	}

	$listed  = array();
	$missing = array();
	$current = json_decode(wp_unslash((string) ($_POST['current'] ?? '')), true);
	foreach (is_array($current) ? $current : array() as $src) {
		if (!is_string($src)) {
			continue;
		}
		$file = liquid_glass_background_file($src);
		if ($file) {
			$listed[$file] = true;
		} else {
			$missing[] = $src;
		}
	}

	$folders = array();
	$files   = array();
	$iter    = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
	foreach ($iter as $info) {
		if ($info->isLink() || !$info->isFile() || !preg_match('/\.(avif|webp|jpe?g|png)$/iD', $info->getFilename())) {
			continue;
		}
		$file = $info->getPathname();
		// Keep the Media Library's scaled version when WordPress also retained the original.
		if (preg_match('/-(\d+x\d+|lgbg)\.\w+$/iD', $file) || is_file(preg_replace('/(\.\w+)$/', '-scaled$1', $file))) {
			continue;
		}
		if ($listing) {
			$dir = dirname($file);
			do {
				$path = wp_normalize_path(substr($dir, strlen($base) + 1));
				$folders[$path] = ($folders[$path] ?? 0) + 1;
				if ($dir === $base) {
					break;
				}
				$dir = dirname($dir);
			} while (true);
		} elseif (!isset($listed[$file]) && !isset($listed[liquid_glass_background_copy_path($file)])) {
			$files[] = liquid_glass_background_file_url($file);
		}
	}
	ksort($folders, SORT_NATURAL);
	natsort($files);
	wp_send_json_success(array('folders' => $folders, 'files' => array_values($files), 'missing' => $missing));
}
add_action('wp_ajax_lg_bg_scan', 'liquid_glass_ajax_background_scan');
