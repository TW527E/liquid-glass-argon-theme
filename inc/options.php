<?php
/**
 * Liquid Glass profile links and legacy Argon (argon_*) migration.
 */

if (!defined('ABSPATH')) {
	exit;
}

const LIQUID_GLASS_PROFILE_URL = 'https://tw527e.zip/';
const LIQUID_GLASS_PROFILE_ACTIONS = array('button' => 'profile', 'avatar' => 'button', 'name' => 'button');

function liquid_glass_fun_lines(): array {
	return array(
		'avatar'  => implode("\n", array(
			__('Hey! Who told you about the third click?', 'liquid-glass'),
			__('One more spin and I’ll get dizzy @_@', 'liquid-glass'),
			__('You found me! Your turn to hide.', 'liquid-glass'),
			__('That counts as exercise, right?', 'liquid-glass'),
		)),
		'reading' => __('You made it! Thanks for reading.', 'liquid-glass'),
		'copy'    => __('Copied! Off to the clipboard.', 'liquid-glass'),
		'lost'    => __('I looked under the glass too!', 'liquid-glass'),
	);
}

function liquid_glass_fun_config(): array {
	if (lg_opt('fun_enabled', 'true') !== 'true') {
		return array();
	}
	$config = array();
	foreach (liquid_glass_fun_lines() as $key => $default) {
		if (lg_opt('fun_' . $key, 'true') === 'true') {
			$config[$key] = lg_opt('fun_' . $key . '_text', $default);
		}
	}
	if (isset($config['avatar'])) {
		$config['avatarHint'] = __('Triple-click or press Space for a surprise.', 'liquid-glass');
	}
	if (isset($config['lost']) && is_404()) {
		$config['lostLabel'] = __('Poke the little lost drop', 'liquid-glass');
	} else {
		unset($config['lost']);
	}
	foreach (array('tilt', 'nap', 'theme', 'launch') as $key) {
		$config[$key] = lg_opt('fun_' . $key, 'true') === 'true';
	}
	return $config;
}

/** Resolve both link and target together. Null marks a cycle, including in a partial import. */
function liquid_glass_profile_link(string $trigger, array $changes = array()): ?array {
	$seen = array();
	do {
		if (!isset(LIQUID_GLASS_PROFILE_ACTIONS[$trigger])) {
			return array();
		}
		if (isset($seen[$trigger])) {
			return null;
		}
		$seen[$trigger] = true;
		$key = 'sidebar_profile_' . $trigger;
		$trigger = $changes[$key] ?? lg_opt($key, LIQUID_GLASS_PROFILE_ACTIONS[$trigger]);
	} while ($trigger !== 'profile' && $trigger !== 'custom');
	$url = match ($trigger) {
		'profile' => $changes['sidebar_profile_url'] ?? lg_opt('sidebar_profile_url', LIQUID_GLASS_PROFILE_URL),
		'custom'  => $changes[$key . '_url'] ?? lg_opt($key . '_url'),
	};
	$url = esc_url_raw($url, array('http', 'https'));
	return $url === '' ? array() : array(
		'url' => $url,
		'new_tab' => ($changes[$key . '_new_tab'] ?? lg_opt($key . '_new_tab')) === 'true',
	);
}

/**
 * Legacy Argon internal flags that should not be migrated to liquid_glass_*.
 */
function liquid_glass_ignored_argon_options(): array {
	return array(
		'argon_has_inited',
		'argon_last_version',
		'argon_update_source',
	);
}

/**
 * One-time non-destructive migration of all argon_* wp_options to liquid_glass_*.
 * Existing liquid_glass_* values are never overwritten.
 */
function liquid_glass_maybe_migrate_from_argon(bool $force = false): int {
	if (!$force && get_option('liquid_glass_migrated_from_argon') === '1') {
		return 0;
	}

	global $wpdb;
	$like = $wpdb->esc_like('argon_') . '%';
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
			$like
		)
	);

	$ignored  = array_flip(liquid_glass_ignored_argon_options());
	$migrated = 0;

	if (is_array($rows)) {
		foreach ($rows as $row) {
			$old_name = (string) $row->option_name;
			if (isset($ignored[$old_name]) || strpos($old_name, 'argon_') !== 0) {
				continue;
			}
			$new_name = 'liquid_glass_' . substr($old_name, 6);
			if (get_option($new_name, null) === null) {
				update_option($new_name, maybe_unserialize($row->option_value));
				$migrated++;
			}
		}
	}

	update_option('liquid_glass_migrated_from_argon', '1');
	return $migrated;
}

add_action('after_switch_theme', function (): void {
	liquid_glass_maybe_migrate_from_argon(false);
});
add_action('init', function (): void {
	liquid_glass_maybe_migrate_from_argon(false);
}, 1);
