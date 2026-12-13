<?php
/**
 * Native, zero-jQuery WordPress admin settings page for Liquid Glass.
 * Supports exporting liquid_glass_* JSON and importing both liquid_glass_* and legacy Argon argon_* backups.
 */

if (!defined('ABSPATH')) {
	exit;
}

function liquid_glass_profile_fields(): array {
	$fields = array(
		'sidebar_profile_url' => array(
			'label'   => __('Personal homepage URL', 'liquid-glass'),
			'type'    => 'url',
			'default' => LIQUID_GLASS_PROFILE_URL,
			'help'    => __('Inherited settings include both the destination and the tab choice.', 'liquid-glass'),
		),
	);
	$labels = array(
		'button' => __('Homepage button', 'liquid-glass'),
		'avatar' => __('Avatar', 'liquid-glass'),
		'name'   => __('Display name', 'liquid-glass'),
	);
	$choices = array(
		'profile' => __('Open personal homepage', 'liquid-glass'),
		'custom'  => __('Open custom URL', 'liquid-glass'),
		'button'  => __('Use button settings', 'liquid-glass'),
		'avatar'  => __('Use avatar settings', 'liquid-glass'),
		'name'    => __('Use name settings', 'liquid-glass'),
	);
	foreach ($labels as $trigger => $label) {
		$key = 'sidebar_profile_' . $trigger;
		$options = $choices;
		unset($options[$trigger]);
		$options['none'] = $trigger === 'button' ? __('Hide button', 'liquid-glass') : __('No link', 'liquid-glass');
		$fields[$key] = array(
			'label'   => $label,
			'type'    => 'select',
			'default' => LIQUID_GLASS_PROFILE_ACTIONS[$trigger],
			'options' => $options,
			'help'    => '',
		);
		$fields[$key . '_url'] = array(
			/* translators: %s: profile button, avatar or display name. */
			'label'   => sprintf(__('%s custom URL', 'liquid-glass'), $label),
			'type'    => 'url',
			'default' => '',
			'help'    => '',
		);
		$fields[$key . '_new_tab'] = array(
			'label'   => $label,
			'type'    => 'checkbox',
			'default' => 'false',
			'help'    => __('Open in a new tab', 'liquid-glass'),
		);
	}
	return $fields;
}

function liquid_glass_fun_fields(): array {
	$effects = array(
		'enabled' => array(__('Playful effects', 'liquid-glass'), __('Enable the effects below. Turning this off keeps your individual choices.', 'liquid-glass')),
		'tilt'    => array(__('Avatar tilt', 'liquid-glass'), __('Tilt the portrait on hover, focus or touch.', 'liquid-glass')),
		'avatar'  => array(__('Avatar surprise', 'liquid-glass'), __('Triple-click or press Space for confetti. A single click waits a third of a second before opening the link. Enter opens it immediately.', 'liquid-glass')),
		'nap'     => array(__('Sleepy avatar', 'liquid-glass'), __('Let the portrait doze after 45 seconds of quiet.', 'liquid-glass')),
		'reading' => array(__('Reading buddy', 'liquid-glass'), __('A little drop follows the progress bar and thanks you at the end.', 'liquid-glass')),
		'copy'    => array(__('Copy bubble', 'liquid-glass'), __('Show a bubble after copying code or a link.', 'liquid-glass')),
		'theme'   => array(__('Sun and moon', 'liquid-glass'), __('Spin the icon when switching color schemes.', 'liquid-glass')),
		'launch'  => array(__('Lift-off', 'liquid-glass'), __('Launch a drop when returning to the top.', 'liquid-glass')),
		'lost'    => array(__('Lost drop', 'liquid-glass'), __('Give the zero on the 404 page a little surprise.', 'liquid-glass')),
		'icon'    => array(__('Tab companion', 'liquid-glass'), __('Use the little drop as the browser icon when no site icon is set.', 'liquid-glass')),
	);
	$fields = array();
	$lines = liquid_glass_fun_lines();
	foreach ($effects as $key => [$label, $help]) {
		$fields['fun_' . $key] = array('type' => 'checkbox', 'default' => 'true', 'label' => $label, 'help' => $help);
		if (isset($lines[$key])) {
			$fields['fun_' . $key . '_text'] = array(
				'type'    => $key === 'avatar' ? 'textarea' : 'text',
				'default' => $lines[$key],
				/* translators: %s: name of a playful effect. */
				'label'   => sprintf(__('%s message', 'liquid-glass'), $label),
				'help'    => $key === 'avatar' ? __('One short line per surprise, picked at random.', 'liquid-glass') : '',
			);
		}
	}
	return $fields;
}

function liquid_glass_settings_schema(): array {
	return array(
		'theme_color' => array(
			'label'   => __('Accent Color', 'liquid-glass'),
			'type'    => 'color',
			'default' => '#9c3f14',
			'help'    => __('Primary accent color used for links, focus rings, and active pills.', 'liquid-glass'),
		),
		'bg_list' => array(
			'label'   => __('Background Images', 'liquid-glass'),
			'type'    => 'textarea',
			'default' => '',
			'help'    => __('Higher weights make an image more likely to be picked. A weight of 0 keeps it in the list but never picks it. Sync adds new files and keeps existing tags. Local images use smaller WebP copies when possible. In text mode use one line per image in the form URL | light or dark | mobile or desktop | weight. Only the URL is required. Other sites must allow CORS. Leave empty to use the fallback below.', 'liquid-glass'),
		),
		'page_background_url' => array(
			'label'   => __('Fallback Background Image URL', 'liquid-glass'),
			'type'    => 'url',
			'default' => '',
			'help'    => __('Used when the list above is empty. Leave empty to use the bundled default VRChat sky background.', 'liquid-glass'),
		),
		'bg_rotate' => array(
			'label'   => __('Background Rotation', 'liquid-glass'),
			'type'    => 'select',
			'default' => 'session',
			'options' => array(
				'session' => __('Keep one image per browser session (recommended)', 'liquid-glass'),
				'hourly'  => __('Change every hour', 'liquid-glass'),
				'daily'   => __('Change every day', 'liquid-glass'),
				'page'    => __('New image on every page (fades in)', 'liquid-glass'),
			),
			'help'    => __('Keeping the same image while browsing avoids any background change when switching pages.', 'liquid-glass'),
		),
		'bg_mode' => array(
			'label'   => __('Background Source', 'liquid-glass'),
			'type'    => 'select',
			'default' => 'list',
			'options' => array(
				'list'   => __('Background Images list', 'liquid-glass'),
				'remote' => __('Random image link (falls back to the list)', 'liquid-glass'),
			),
			'help'    => __('A random image link is asked by the server, which records the image it returned so the same image stays while browsing.', 'liquid-glass'),
		),
		'bg_remote_url' => array(
			'label'   => __('Random Image Link', 'liquid-glass'),
			'type'    => 'url',
			'default' => '',
			'help'    => __('A JSON API returning {"url": "...", "tone": "dark", "title": "...", "link": "..."} (also url/src/image/imgurl, or data/images arrays), a link that redirects to the chosen image, or a plain-text image URL. Links that send image bytes without revealing the image URL cannot be kept across pages.', 'liquid-glass'),
		),
		'bg_remote_timeout' => array(
			'label'   => __('Random Image Link Timeout (ms)', 'liquid-glass'),
			'type'    => 'text',
			'default' => '4000',
			'help'    => __('How long to wait for the link before falling back to the list (1000 to 10000).', 'liquid-glass'),
		),
		'banner_title' => array(
			'label'   => __('Hero Title', 'liquid-glass'),
			'type'    => 'text',
			'default' => '',
			'help'    => __('Defaults to the site title. A title matching the profile name is hidden above the quote.', 'liquid-glass'),
		),
		'banner_subtitle' => array(
			'label'   => __('Static Hero Subtitle', 'liquid-glass'),
			'type'    => 'text',
			'default' => '',
			'help'    => __('Used when Subtitle Source is set to Static Subtitle (or as fallback).', 'liquid-glass'),
		),
		'subtitle_mode' => array(
			'label'   => __('Hero Subtitle Source', 'liquid-glass'),
			'type'    => 'select',
			'default' => 'custom',
			'options' => array(
				'custom'   => __('Custom Quote Bank (random, built-in)', 'liquid-glass'),
				'hitokoto' => __('Hitokoto API (auto-fallback to Quote Bank)', 'liquid-glass'),
				'shuoshuo' => __('Latest Moment', 'liquid-glass'),
				'static'   => __('Static Subtitle', 'liquid-glass'),
				'api'      => __('Custom JSON API URL (auto-fallback)', 'liquid-glass'),
			),
			'help'    => __('Choose what appears beneath the hero title on the home page.', 'liquid-glass'),
		),
		'subtitle_quotes' => array(
			'label'   => __('Custom Quote Bank', 'liquid-glass'),
			'type'    => 'textarea',
			'default' => liquid_glass_default_quotes(),
			'help'    => __('One quote per line. Used for Custom Quote Bank mode and automatic offline fallback.', 'liquid-glass'),
		),
		'subtitle_api_url' => array(
			'label'   => __('Custom Quote API URL', 'liquid-glass'),
			'type'    => 'url',
			'default' => '',
			'help'    => __('Optional JSON endpoint returning {"hitokoto":"..."} or {"quote":"..."} or {"text":"..."}.', 'liquid-glass'),
		),
		'subtitle_typewriter' => array(
			'label'   => __('Subtitle Typewriter Effect', 'liquid-glass'),
			'type'    => 'checkbox',
			'default' => 'true',
			'help'    => __('Gently type out the hero subtitle on page load (disabled when prefers-reduced-motion is active).', 'liquid-glass'),
		),
		'sidebar_auther_name' => array(
			'label'   => __('Profile Display Name', 'liquid-glass'),
			'type'    => 'text',
			'default' => '',
			'help'    => __('Shown on the sidebar profile card (defaults to site title).', 'liquid-glass'),
		),
		'sidebar_auther_image' => array(
			'label'   => __('Profile Avatar URL', 'liquid-glass'),
			'type'    => 'url',
			'default' => '',
			'help'    => __('Defaults to the admin Gravatar if empty.', 'liquid-glass'),
		),
		'sidebar_author_description' => array(
			'label'   => __('Profile Bio', 'liquid-glass'),
			'type'    => 'text',
			'default' => '',
			'help'    => __('Short bio displayed beneath the profile name.', 'liquid-glass'),
		),
	) + liquid_glass_profile_fields() + liquid_glass_fun_fields() + array(
		'sidebar_show_latest_shuoshuo' => array(
			'label'   => __('Latest Moments in Sidebar', 'liquid-glass'),
			'type'    => 'checkbox',
			'default' => 'true',
			'help'    => __('Show the most recent Moment in a small sidebar card.', 'liquid-glass'),
		),
		'home_show_shuoshuo' => array(
			'label'   => __('Mix Moments into Main Stream', 'liquid-glass'),
			'type'    => 'checkbox',
			'default' => 'false',
			'help'    => __('Show Moments alongside articles on the home page.', 'liquid-glass'),
		),
		'comment_max_length' => array(
			'label'   => __('Comment Length Limit', 'liquid-glass'),
			'type'    => 'text',
			'default' => '1000',
			'help'    => __('Most characters a comment may have (emoji count as one). 0 removes the limit. Administrators are not limited.', 'liquid-glass'),
		),
		'darkmode_autoswitch' => array(
			'label'   => __('Default Color Scheme', 'liquid-glass'),
			'type'    => 'select',
			'default' => 'system',
			'options' => array(
				'system'   => __('Follow System', 'liquid-glass'),
				'false'    => __('Light', 'liquid-glass'),
				'alwayson' => __('Dark', 'liquid-glass'),
			),
			'help'    => __('Visitors can override this at any time from the floating toolbar.', 'liquid-glass'),
		),
		'cursor_mode' => array(
			'label'   => __('Magnetic Pointer', 'liquid-glass'),
			'type'    => 'select',
			'default' => 'overlay',
			'options' => array(
				'overlay' => __('Overlay (keep OS cursor)', 'liquid-glass'),
				'ipados'  => __('True iPadOS (hide OS cursor)', 'liquid-glass'),
				'off'     => __('Disabled', 'liquid-glass'),
			),
			'help'    => __('Desktop mouse only; touch devices and prefers-reduced-motion always use native behavior.', 'liquid-glass'),
		),
		'show_readingtime' => array(
			'label'   => __('Show Reading Time & Word Count', 'liquid-glass'),
			'type'    => 'checkbox',
			'default' => 'true',
			'help'    => __('Display word count and estimated reading time on posts.', 'liquid-glass'),
		),
		'first_image_as_thumbnail_by_default' => array(
			'label'   => __('First Image as Cover', 'liquid-glass'),
			'type'    => 'checkbox',
			'default' => 'false',
			'help'    => __('Use the first image in a post as its card cover when no featured image is set.', 'liquid-glass'),
		),
		'donate_url' => array(
			'label'   => __('Support / Tip Link URL', 'liquid-glass'),
			'type'    => 'url',
			'default' => '',
			'help'    => __('Optional donation link (e.g. Buy Me a Coffee) in the Share & Support menu.', 'liquid-glass'),
		),
		'donate_qrcode' => array(
			'label'   => __('Support QR Code Image URL', 'liquid-glass'),
			'type'    => 'url',
			'default' => '',
			'help'    => __('Optional QR image in the Share & Support menu.', 'liquid-glass'),
		),
		'donate_note' => array(
			'label'   => __('Support Note', 'liquid-glass'),
			'type'    => 'text',
			'default' => '',
			'help'    => __('Short message above the donation link or QR code.', 'liquid-glass'),
		),
		'footer_html' => array(
			'label'   => __('Custom Footer HTML', 'liquid-glass'),
			'type'    => 'textarea',
			'default' => '',
			'help'    => __('Optional extra links or notice in the floating footer pill.', 'liquid-glass'),
		),
		'hide_footer_author' => array(
			'label'   => __('Compact Footer Credit', 'liquid-glass'),
			'type'    => 'checkbox',
			'default' => 'false',
			'help'    => __('Hide the author name in the footer credit.', 'liquid-glass'),
		),
	);
}

function liquid_glass_admin_menu(): void {
	add_theme_page(
		__('Liquid Glass Settings', 'liquid-glass'),
		__('Liquid Glass', 'liquid-glass'),
		'manage_options',
		'liquid-glass-settings',
		'liquid_glass_render_settings_page'
	);
}
add_action('admin_menu', 'liquid_glass_admin_menu');

function liquid_glass_handle_settings_post(): void {
	if (!isset($_POST['lg_settings_action']) || !current_user_can('manage_options')) {
		return;
	}
	check_admin_referer('liquid_glass_settings_save', 'liquid_glass_settings_nonce');
	$action = sanitize_key((string) $_POST['lg_settings_action']);
	$schema = liquid_glass_settings_schema();
	$changes = array();

	if ($action === 'save') {
		foreach ($schema as $key => $field) {
			$opt = 'liquid_glass_' . $key;
			if ($field['type'] === 'checkbox') {
				$changes[$key] = isset($_POST[$opt]) ? 'true' : 'false';
				continue;
			}
			$changes[$key] = isset($_POST[$opt]) ? wp_unslash((string) $_POST[$opt]) : '';
		}
	} elseif ($action === 'import') {
		$raw_json = isset($_POST['lg_import_json']) ? wp_unslash((string) $_POST['lg_import_json']) : '';
		$decoded  = json_decode($raw_json, true);
		if (!is_array($decoded)) {
			add_settings_error('liquid_glass_settings', 'import_err', __('Invalid JSON payload.', 'liquid-glass'), 'error');
			return;
		}
		foreach ($decoded as $k => $v) {
			if (!is_string($k) || is_array($v) || is_object($v)) {
				continue;
			}
			$suffix = '';
			if (strpos($k, 'liquid_glass_') === 0) {
				$suffix = substr($k, 13);
			} elseif (strpos($k, 'argon_') === 0) {
				$suffix = substr($k, 6);
			}
			if ($suffix === '' || !isset($schema[$suffix])) {
				continue;
			}
			$changes[$suffix] = (string) $v;
		}
	} else {
		return;
	}

	// Validate the entire update before writing, including references to unchanged options.
	$clean = array();
	foreach ($changes as $key => $raw) {
		$field = $schema[$key];
		$clean[$key] = match ($field['type']) {
			'url'      => str_starts_with($key, 'sidebar_profile_') ? esc_url_raw($raw, array('http', 'https')) : esc_url_raw($raw),
			'color'    => preg_match('/^#[0-9a-fA-F]{6}$/', $raw) ? $raw : $field['default'],
			'select'   => array_key_exists($raw, $field['options']) ? $raw : $field['default'],
			'checkbox' => $raw === 'true' ? 'true' : 'false',
			'textarea' => match ($key) {
				'bg_list'         => liquid_glass_sanitize_background_list($raw),
				'subtitle_quotes', 'fun_avatar_text' => sanitize_textarea_field($raw),
				default           => wp_kses_post($raw),
			},
			default => sanitize_text_field($raw),
		};
	}
	foreach (array_keys(LIQUID_GLASS_PROFILE_ACTIONS) as $trigger) {
		if (($changes['sidebar_profile_' . $trigger] ?? '') === $trigger || liquid_glass_profile_link($trigger, $clean) === null) {
			add_settings_error('liquid_glass_settings', 'profile_cycle', __('Profile links cannot refer back to each other. No settings were saved.', 'liquid-glass'));
			return;
		}
	}
	foreach ($clean as $key => $value) {
		update_option('liquid_glass_' . $key, $value);
	}
	if ($action === 'save') {
		add_settings_error('liquid_glass_settings', 'saved', __('Settings saved.', 'liquid-glass'), 'updated');
	} else {
		add_settings_error(
			'liquid_glass_settings',
			'imported',
			sprintf(__('Imported %d option(s).', 'liquid-glass'), count($changes)),
			'updated'
		);
	}
}
add_action('admin_init', 'liquid_glass_handle_settings_post');

function liquid_glass_render_settings_page(): void {
	if (!current_user_can('manage_options')) {
		return;
	}
	$schema = liquid_glass_settings_schema();
	$export = array();
	$sections = array(
		'background' => __('Background', 'liquid-glass'),
		'home'       => __('Home and profile', 'liquid-glass'),
		'reading'    => __('Reading and footer', 'liquid-glass'),
		'fun'        => __('Playful effects', 'liquid-glass'),
		'advanced'   => __('Advanced', 'liquid-glass'),
	);
	$groups = array();
	foreach ($schema as $key => $field) {
		$export['liquid_glass_' . $key] = lg_opt($key, $field['default']);
		$section = match (true) {
			str_starts_with($key, 'bg_'), in_array($key, array('theme_color', 'darkmode_autoswitch', 'page_background_url'), true) => 'background',
			str_starts_with($key, 'banner_'), str_starts_with($key, 'subtitle_'), str_starts_with($key, 'sidebar_') => 'home',
			$key === 'home_show_shuoshuo' => 'advanced',
			str_starts_with($key, 'fun_') => 'fun',
			default => 'reading',
		};
		$groups[$section][$key] = $field;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e('Liquid Glass Theme Settings', 'liquid-glass'); ?></h1>
		<?php settings_errors('liquid_glass_settings'); ?>
		<nav class="nav-tab-wrapper lg-settings-nav" aria-label="<?php esc_attr_e('Theme settings', 'liquid-glass'); ?>">
			<?php foreach ($sections as $id => $label) : ?>
				<a class="nav-tab" href="#lg-<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></a>
			<?php endforeach; ?>
		</nav>
		<form method="post">
			<?php wp_nonce_field('liquid_glass_settings_save', 'liquid_glass_settings_nonce'); ?>
			<input type="hidden" name="lg_settings_action" value="save" />
			<?php foreach ($sections as $id => $label) : ?>
				<section id="lg-<?php echo esc_attr($id); ?>" aria-label="<?php echo esc_attr($label); ?>">
					<table class="form-table" role="presentation">
						<tbody>
						<?php foreach ($groups[$id] as $key => $field) :
							$opt = 'liquid_glass_' . $key;
							$val = $export[$opt];
							?>
							<tr>
								<th scope="row"><label for="<?php echo esc_attr($opt); ?>"><?php echo esc_html($field['label']); ?></label></th>
								<td>
									<?php if ($field['type'] === 'checkbox') : ?>
										<label>
											<input type="checkbox" id="<?php echo esc_attr($opt); ?>" name="<?php echo esc_attr($opt); ?>" value="true" <?php checked($val, 'true'); ?> />
											<?php echo esc_html($field['help']); ?>
										</label>
									<?php elseif ($field['type'] === 'select') : ?>
										<select id="<?php echo esc_attr($opt); ?>" name="<?php echo esc_attr($opt); ?>">
											<?php foreach ($field['options'] as $ov => $ol) : ?>
												<option value="<?php echo esc_attr($ov); ?>" <?php selected($val, $ov); ?>><?php echo esc_html($ol); ?></option>
											<?php endforeach; ?>
										</select>
										<p class="description"><?php echo esc_html($field['help']); ?></p>
									<?php elseif ($field['type'] === 'textarea') : ?>
										<textarea id="<?php echo esc_attr($opt); ?>" name="<?php echo esc_attr($opt); ?>" rows="4" class="large-text"><?php echo esc_textarea($val); ?></textarea>
										<p class="description"><?php echo esc_html($field['help']); ?></p>
									<?php elseif ($field['type'] === 'color') : ?>
										<input type="color" id="<?php echo esc_attr($opt); ?>" name="<?php echo esc_attr($opt); ?>" value="<?php echo esc_attr($val); ?>" />
										<p class="description"><?php echo esc_html($field['help']); ?></p>
									<?php else : ?>
										<input type="<?php echo esc_attr($field['type']); ?>" id="<?php echo esc_attr($opt); ?>" name="<?php echo esc_attr($opt); ?>" value="<?php echo esc_attr($val); ?>" class="regular-text" />
										<p class="description"><?php echo esc_html($field['help']); ?></p>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</section>
			<?php endforeach; ?>
			<?php submit_button(__('Save Settings', 'liquid-glass')); ?>
		</form>

		<hr />
		<details class="lg-settings-backup">
			<summary><?php esc_html_e('Backup & Argon Import', 'liquid-glass'); ?></summary>
			<p class="description"><?php esc_html_e('Export your current Liquid Glass settings or paste either a Liquid Glass JSON or a legacy Argon backup JSON to import.', 'liquid-glass'); ?></p>
			<h3><?php esc_html_e('Export JSON', 'liquid-glass'); ?></h3>
			<textarea readonly rows="5" class="large-text code" onclick="this.select()"><?php echo esc_textarea((string) wp_json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?></textarea>

			<h3><?php esc_html_e('Import JSON (Liquid Glass or Argon)', 'liquid-glass'); ?></h3>
			<form method="post">
				<?php wp_nonce_field('liquid_glass_settings_save', 'liquid_glass_settings_nonce'); ?>
				<input type="hidden" name="lg_settings_action" value="import" />
				<textarea name="lg_import_json" rows="5" class="large-text code" placeholder='{"argon_theme_color":"#9c3f14","argon_banner_title":"My Blog"}'></textarea>
				<?php submit_button(__('Import Backup JSON', 'liquid-glass'), 'secondary'); ?>
			</form>
		</details>
	</div>
	<?php
}
