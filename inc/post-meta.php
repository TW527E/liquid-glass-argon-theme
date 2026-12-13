<?php
/**
 * Post metabox preserving legacy Argon post meta keys so existing posts keep their settings.
 */

if (!defined('ABSPATH')) {
	exit;
}

function liquid_glass_add_post_metabox(): void {
	add_meta_box(
		'liquid_glass_post_meta',
		__('Liquid Glass Post Options', 'liquid-glass'),
		'liquid_glass_render_post_metabox',
		array('post', 'page'),
		'side',
		'default'
	);
}
add_action('add_meta_boxes', 'liquid_glass_add_post_metabox');

function liquid_glass_render_post_metabox(WP_Post $post): void {
	wp_nonce_field('liquid_glass_save_post_meta', 'liquid_glass_post_meta_nonce');
	$hide_rt  = get_post_meta($post->ID, 'argon_hide_readingtime', true);
	$first_th = get_post_meta($post->ID, 'argon_first_image_as_thumbnail', true);
	$outdated = get_post_meta($post->ID, 'argon_show_post_outdated_info', true);
	$after    = (string) get_post_meta($post->ID, 'argon_after_post', true);
	?>
	<p>
		<label>
			<input type="checkbox" name="argon_hide_readingtime" value="true" <?php checked($hide_rt, 'true'); ?> />
			<?php esc_html_e('Hide reading time', 'liquid-glass'); ?>
		</label>
	</p>
	<p>
		<label for="lg_first_thumb"><?php esc_html_e('First image as cover:', 'liquid-glass'); ?></label>
		<select id="lg_first_thumb" name="argon_first_image_as_thumbnail" class="widefat">
			<option value="default" <?php selected($first_th, 'default'); ?>><?php esc_html_e('Follow theme setting', 'liquid-glass'); ?></option>
			<option value="true" <?php selected($first_th, 'true'); ?>><?php esc_html_e('Always', 'liquid-glass'); ?></option>
			<option value="false" <?php selected($first_th, 'false'); ?>><?php esc_html_e('Never', 'liquid-glass'); ?></option>
		</select>
	</p>
	<p>
		<label for="lg_outdated"><?php esc_html_e('Outdated notice:', 'liquid-glass'); ?></label>
		<select id="lg_outdated" name="argon_show_post_outdated_info" class="widefat">
			<option value="default" <?php selected($outdated, 'default'); ?>><?php esc_html_e('Follow theme setting', 'liquid-glass'); ?></option>
			<option value="always" <?php selected($outdated, 'always'); ?>><?php esc_html_e('Always show', 'liquid-glass'); ?></option>
			<option value="never" <?php selected($outdated, 'never'); ?>><?php esc_html_e('Never show', 'liquid-glass'); ?></option>
		</select>
	</p>
	<p>
		<label for="lg_after_post"><?php esc_html_e('Footer note after post:', 'liquid-glass'); ?></label>
		<textarea id="lg_after_post" name="argon_after_post" rows="3" class="widefat"><?php echo esc_textarea($after); ?></textarea>
	</p>
	<?php
}

function liquid_glass_save_post_meta(int $post_id): void {
	if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
		return;
	}
	if (!isset($_POST['liquid_glass_post_meta_nonce']) || !wp_verify_nonce((string) $_POST['liquid_glass_post_meta_nonce'], 'liquid_glass_save_post_meta')) {
		return;
	}
	if (!current_user_can('edit_post', $post_id)) {
		return;
	}
	update_post_meta($post_id, 'argon_hide_readingtime', isset($_POST['argon_hide_readingtime']) ? 'true' : 'false');
	if (isset($_POST['argon_first_image_as_thumbnail'])) {
		$v = sanitize_key((string) $_POST['argon_first_image_as_thumbnail']);
		if (in_array($v, array('default', 'true', 'false'), true)) {
			update_post_meta($post_id, 'argon_first_image_as_thumbnail', $v);
		}
	}
	if (isset($_POST['argon_show_post_outdated_info'])) {
		$v = sanitize_key((string) $_POST['argon_show_post_outdated_info']);
		if (in_array($v, array('default', 'always', 'never'), true)) {
			update_post_meta($post_id, 'argon_show_post_outdated_info', $v);
		}
	}
	if (isset($_POST['argon_after_post'])) {
		update_post_meta($post_id, 'argon_after_post', wp_kses_post(wp_unslash((string) $_POST['argon_after_post'])));
	}
}
add_action('save_post', 'liquid_glass_save_post_meta');

// Set the flag before wp_update_post to prevent recursion and respect later manual closures.
function liquid_glass_open_guestbook(int $id, WP_Post $post): void {
	if ($post->post_type !== 'page' || $post->post_status === 'auto-draft' || get_page_template_slug($id) !== 'msgboard.php' || get_post_meta($id, '_liquid_glass_guestbook_initialised', true)) {
		return;
	}
	if (!add_post_meta($id, '_liquid_glass_guestbook_initialised', '1', true) || $post->comment_status === 'open') {
		return;
	}
	if (wp_update_post(array('ID' => $id, 'comment_status' => 'open'))) {
		$post->comment_status = 'open';
	} else {
		delete_post_meta($id, '_liquid_glass_guestbook_initialised');
	}
}
add_action('wp_after_insert_post', 'liquid_glass_open_guestbook', 10, 2);

// The block editor and direct template assignments write page metadata separately.
function liquid_glass_guestbook_template_changed($meta_id, $id, $key, $value): void {
	if ($key === '_wp_page_template' && $value === 'msgboard.php' && get_post_type($id) === 'page') {
		liquid_glass_open_guestbook($id, get_post($id));
	}
}
add_action('added_post_meta', 'liquid_glass_guestbook_template_changed', 10, 4);
add_action('updated_post_meta', 'liquid_glass_guestbook_template_changed', 10, 4);
