<?php
/**
 * Clean, modern reimplementation of all legacy Argon shortcode tags.
 * Keeps exact shortcode tag names AND WordPress Link Manager compatibility for [friendlinks].
 */

if (!defined('ABSPATH')) {
	exit;
}

function lg_sc_br(): string {
	return '<br />';
}
add_shortcode('br', 'lg_sc_br');

function lg_sc_label($attr, ?string $content = ''): string {
	$a = shortcode_atts(array(
		'color' => 'accent',
		'shape' => 'pill',
	), (array) $attr);
	$color = sanitize_html_class((string) $a['color']);
	$shape = $a['shape'] === 'square' ? 'is-square' : 'is-pill';
	return '<span class="lg-sc-label lg-sc-color--' . $color . ' ' . $shape . '">' . wp_kses_post(do_shortcode((string) $content)) . '</span>';
}
add_shortcode('label', 'lg_sc_label');

function lg_sc_progressbar($attr, ?string $content = ''): string {
	$a = shortcode_atts(array(
		'progress' => '100',
		'color'    => 'accent',
	), (array) $attr);
	$pct   = max(0, min(100, (int) $a['progress']));
	$color = sanitize_html_class((string) $a['color']);
	$label = trim((string) $content);
	$out   = '<div class="lg-sc-progress">';
	if ($label !== '') {
		$out .= '<div class="lg-sc-progress__head"><span>' . wp_kses_post($label) . '</span><span>' . $pct . '%</span></div>';
	}
	$out .= '<div class="lg-sc-progress__track"><div class="lg-sc-progress__bar lg-sc-color--' . $color . '" style="width:' . $pct . '%"></div></div></div>';
	return $out;
}
add_shortcode('progressbar', 'lg_sc_progressbar');

function lg_sc_checkbox($attr, ?string $content = ''): string {
	$a       = shortcode_atts(array('checked' => 'false'), (array) $attr);
	$checked = $a['checked'] === 'true' ? ' checked' : '';
	return '<label class="lg-sc-checkbox" data-lg-cursor="off"><input type="checkbox" disabled' . $checked . ' /><span>' . wp_kses_post(do_shortcode((string) $content)) . '</span></label>';
}
add_shortcode('checkbox', 'lg_sc_checkbox');

function lg_sc_alert($attr, ?string $content = ''): string {
	$a = shortcode_atts(array(
		'color' => 'accent',
		'title' => '',
	), (array) $attr);
	$color = sanitize_html_class((string) $a['color']);
	$title = trim((string) $a['title']);
	$out   = '<div class="lg-sc-callout lg-sc-color--' . $color . '">';
	if ($title !== '') {
		$out .= '<div class="lg-sc-callout__title">' . esc_html($title) . '</div>';
	}
	$out .= '<div class="lg-sc-callout__body">' . wp_kses_post(do_shortcode((string) $content)) . '</div></div>';
	return $out;
}
add_shortcode('alert', 'lg_sc_alert');
add_shortcode('admonition', 'lg_sc_alert');

function lg_sc_collapse($attr, ?string $content = ''): string {
	$a = shortcode_atts(array(
		'title'     => __('Details', 'liquid-glass'),
		'collapsed' => 'true',
		'color'     => 'accent',
	), (array) $attr);
	$open  = $a['collapsed'] === 'false' ? ' open' : '';
	$color = sanitize_html_class((string) $a['color']);
	return '<details class="lg-sc-collapse lg-sc-color--' . $color . '"' . $open . '>'
		. '<summary class="lg-sc-collapse__summary" data-lg-cursor="highlight" data-lg-cursor-magnet="0">' . esc_html((string) $a['title']) . '</summary>'
		. '<div class="lg-sc-collapse__body">' . wp_kses_post(do_shortcode((string) $content)) . '</div>'
		. '</details>';
}
add_shortcode('collapse', 'lg_sc_collapse');
add_shortcode('fold', 'lg_sc_collapse');

function lg_sc_hidden($attr, ?string $content = ''): string {
	$a   = shortcode_atts(array('tip' => ''), (array) $attr);
	$tip = $a['tip'] !== '' ? ' title="' . esc_attr((string) $a['tip']) . '"' : '';
	return '<span class="lg-sc-spoiler" tabindex="0"' . $tip . '>' . wp_kses_post(do_shortcode((string) $content)) . '</span>';
}
add_shortcode('hidden', 'lg_sc_hidden');
add_shortcode('spoiler', 'lg_sc_hidden');

function lg_sc_timeline($attr, ?string $content = ''): string {
	$lines = preg_split('/\r\n|\r|\n/', trim(wp_strip_all_tags((string) $content))) ?: array();
	$out   = '<ol class="lg-sc-timeline">';
	foreach ($lines as $line) {
		$line = trim($line);
		if ($line === '') {
			continue;
		}
		$parts = explode('|', $line, 3);
		$time  = trim($parts[0] ?? '');
		$title = trim($parts[1] ?? '');
		$desc  = trim($parts[2] ?? '');
		$out  .= '<li class="lg-sc-timeline__item">';
		if ($time !== '') {
			$out .= '<time class="lg-sc-timeline__time">' . esc_html($time) . '</time>';
		}
		if ($title !== '') {
			$out .= '<div class="lg-sc-timeline__title">' . esc_html($title) . '</div>';
		}
		if ($desc !== '') {
			$out .= '<div class="lg-sc-timeline__desc">' . esc_html($desc) . '</div>';
		}
		$out .= '</li>';
	}
	$out .= '</ol>';
	return $out;
}
add_shortcode('timeline', 'lg_sc_timeline');

/**
 * Render friend links from WordPress Link Manager (get_bookmarks) when content is empty,
 * or from pipe-delimited inline lines (`url | name | desc | avatar`).
 */
function lg_sc_friendlinks($attr, ?string $content = ''): string {
	$a = shortcode_atts(array(
		'sort'     => 'rating',
		'order'    => 'DESC',
		'category' => '',
	), (array) $attr);

	$items = array();
	$raw   = trim((string) $content);

	if ($raw !== '' && strpos($raw, '|') !== false) {
		$lines = preg_split('/\r\n|\r|\n/', $raw) ?: array();
		foreach ($lines as $line) {
			$line = trim(wp_strip_all_tags($line));
			if ($line === '') {
				continue;
			}
			$parts = array_map('trim', explode('|', $line));
			if ($parts[0] === 'category') {
				if (($parts[1] ?? '') !== '') {
					$items[] = array('heading' => $parts[1]);
				}
				continue;
			}
			if ($parts[0] === 'link') {
				array_shift($parts);
			}
			$url   = esc_url($parts[0] ?? '');
			if ($url === '') {
				continue;
			}
			$items[] = array(
				'url'  => $url,
				'name' => $parts[1] ?? $url,
				'desc' => $parts[2] ?? '',
				'icon' => esc_url($parts[3] ?? ''),
			);
		}
	} else {
		$bm_args = array(
			'orderby' => sanitize_key((string) $a['sort']),
			'order'   => strtoupper((string) $a['order']) === 'ASC' ? 'ASC' : 'DESC',
		);
		if ($a['category'] !== '') {
			$bm_args['category_name'] = sanitize_text_field((string) $a['category']);
		}
		$bookmarks = get_bookmarks($bm_args);
		if (is_array($bookmarks)) {
			foreach ($bookmarks as $bm) {
				$url = esc_url((string) $bm->link_url);
				if ($url === '') {
					continue;
				}
				$items[] = array(
					'url'  => $url,
					'name' => (string) $bm->link_name,
					'desc' => (string) $bm->link_description,
					'icon' => esc_url((string) $bm->link_image),
				);
			}
		}
	}

	if (empty($items)) {
		return '';
	}

	$out = '<div class="lg-sc-friends">';
	foreach ($items as $item) {
		if (isset($item['heading'])) {
			$out .= '<h3 style="grid-column: 1 / -1">' . esc_html($item['heading']) . '</h3>';
			continue;
		}
		$out .= '<a class="lg-tile lg-sc-friend" href="' . $item['url'] . '" target="_blank" rel="noopener noreferrer" data-lg-cursor="lift">';
		if ($item['icon'] !== '') {
			$out .= '<img class="lg-sc-friend__avatar" src="' . $item['icon'] . '" alt="" loading="lazy" />';
		} else {
			$initial = function_exists('mb_substr') ? mb_substr($item['name'], 0, 1) : substr($item['name'], 0, 1);
			$out    .= '<span class="lg-sc-friend__avatar lg-sc-friend__avatar--fallback" aria-hidden="true">' . esc_html($initial) . '</span>';
		}
		$out .= '<span class="lg-sc-friend__info"><strong>' . esc_html($item['name']) . '</strong>';
		if ($item['desc'] !== '') {
			$out .= '<small>' . esc_html($item['desc']) . '</small>';
		}
		$out .= '</span>' . liquid_glass_icon('external-link', 'lg-icon lg-sc-friend__ext') . '</a>';
	}
	$out .= '</div>';
	return $out;
}
add_shortcode('friendlinks', 'lg_sc_friendlinks');
add_shortcode('sfriendlinks', 'lg_sc_friendlinks');

function lg_sc_github_count(int $count): string {
	foreach (array(1000000000 => 'b', 1000000 => 'm', 1000 => 'k') as $unit => $suffix) {
		if ($count >= $unit) {
			$value = round($count / $unit, 1);
			return number_format_i18n($value, floor($value) === $value ? 0 : 1) . $suffix;
		}
	}
	return number_format_i18n($count);
}

function lg_sc_github($attr): string {
	$a       = shortcode_atts(array('author' => '', 'project' => ''), (array) $attr);
	$author  = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string) $a['author']);
	$project = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string) $a['project']);
	if (in_array($author, array('', '.', '..'), true) || in_array($project, array('', '.', '..'), true)) {
		return '';
	}
	$repo = rawurlencode($author) . '/' . rawurlencode($project);
	$key  = 'lg_github_' . md5(strtolower($repo));
	$info = get_transient($key);
	if ($info === false) {
		$response = wp_remote_get('https://api.github.com/repos/' . $repo, array(
			'timeout'     => 3,
			'redirection' => 0,
			'user-agent'  => 'Liquid Glass WordPress Theme',
			'headers'     => array('Accept' => 'application/vnd.github+json'),
		));
		$data = wp_remote_retrieve_response_code($response) === 200 ? json_decode(wp_remote_retrieve_body($response), true) : null;
		$info = array();
		if (is_array($data)) {
			foreach (array('description', 'language') as $field) {
				if (is_string($data[$field] ?? null)) {
					$info[$field] = trim($data[$field]);
				}
			}
			foreach (array('stargazers_count', 'forks_count') as $field) {
				if (is_int($data[$field] ?? null) && $data[$field] >= 0) {
					$info[$field] = $data[$field];
				}
			}
		}
		set_transient($key, $info, $info ? 12 * HOUR_IN_SECONDS : 30 * MINUTE_IN_SECONDS);
	}

	$description = $info['description'] ?? '';
	$stats = empty($info['language']) ? array() : array($info['language']);
	if (isset($info['stargazers_count'])) {
		$stats[] = '★ ' . lg_sc_github_count($info['stargazers_count']);
	}
	if (isset($info['forks_count'])) {
		$stats[] = '⑂ ' . lg_sc_github_count($info['forks_count']);
	}
	$url = 'https://github.com/' . $repo;
	return '<a class="lg-tile lg-sc-github" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer" data-lg-cursor="lift">'
		. '<span class="lg-sc-github__head"><strong class="lg-sc-github__repo">' . esc_html($author . ' / ' . $project) . '</strong><span class="lg-sc-github__meta">GitHub</span></span>'
		. '<span class="lg-sc-github__desc"' . ($description === '' ? ' hidden' : '') . '>' . esc_html($description) . '</span>'
		. '<span class="lg-sc-github__stats"' . (empty($stats) ? ' hidden' : '') . '>' . esc_html(implode(' · ', $stats)) . '</span>'
		. '</a>';
}
add_shortcode('github', 'lg_sc_github');

function lg_sc_video($attr): string {
	$a   = shortcode_atts(array('url' => null, 'mp4' => '', 'autoplay' => 'false'), (array) $attr);
	$url = esc_url((string) ($a['url'] ?? $a['mp4']));
	if ($url === '') {
		return '';
	}
	$auto = $a['autoplay'] === 'true' ? ' autoplay muted' : '';
	return '<video class="lg-sc-video" src="' . $url . '" controls playsinline' . $auto . ' data-lg-cursor="native"></video>';
}
add_shortcode('video', 'lg_sc_video');

add_shortcode('hide_reading_time', '__return_empty_string');

function lg_sc_post_time($attr): string {
	$a = shortcode_atts(array('format' => get_option('date_format')), (array) $attr);
	return esc_html(get_the_date((string) $a['format']));
}
add_shortcode('post_time', 'lg_sc_post_time');

function lg_sc_post_modified_time($attr): string {
	$a = shortcode_atts(array('format' => get_option('date_format')), (array) $attr);
	return esc_html(get_the_modified_date((string) $a['format']));
}
add_shortcode('post_modified_time', 'lg_sc_post_modified_time');

function lg_sc_noshortcode($attr, ?string $content = ''): string {
	return esc_html((string) $content);
}
add_shortcode('noshortcode', 'lg_sc_noshortcode');

function lg_sc_ref($attr, ?string $content = ''): string {
	$a     = shortcode_atts(array('id' => ''), (array) $attr);
	$label = $a['id'] !== '' ? '[' . esc_html((string) $a['id']) . ']' : '[*]';
	return '<sup class="lg-sc-ref" title="' . esc_attr(wp_strip_all_tags((string) $content)) . '">' . $label . '</sup>';
}
add_shortcode('ref', 'lg_sc_ref');
