<?php
/**
 * Custom post type `shuoshuo` (keeps exact post type name for Argon data compatibility).
 */

if (!defined('ABSPATH')) {
	exit;
}

function liquid_glass_register_shuoshuo(): void {
	register_post_type('shuoshuo', array(
		'labels' => array(
			'name'                  => __('Moments', 'liquid-glass'),
			'singular_name'         => __('Moment', 'liquid-glass'),
			'menu_name'             => __('Moments', 'liquid-glass'),
			'name_admin_bar'        => __('Moment', 'liquid-glass'),
			'add_new'               => __('Add Moment', 'liquid-glass'),
			'add_new_item'          => __('Add Moment', 'liquid-glass'),
			'new_item'              => __('New Moment', 'liquid-glass'),
			'edit_item'             => __('Edit Moment', 'liquid-glass'),
			'view_item'             => __('View Moment', 'liquid-glass'),
			'view_items'            => __('View Moments', 'liquid-glass'),
			'all_items'             => __('All Moments', 'liquid-glass'),
			'search_items'          => __('Search Moments', 'liquid-glass'),
			'not_found'             => __('No Moments found.', 'liquid-glass'),
			'not_found_in_trash'    => __('No Moments found in Trash.', 'liquid-glass'),
			'archives'              => __('Moments Archive', 'liquid-glass'),
			'attributes'            => __('Moment Attributes', 'liquid-glass'),
			'insert_into_item'      => __('Insert into Moment', 'liquid-glass'),
			'uploaded_to_this_item' => __('Uploaded to this Moment', 'liquid-glass'),
			'filter_items_list'     => __('Filter Moments', 'liquid-glass'),
			'items_list_navigation' => __('Moments navigation', 'liquid-glass'),
			'items_list'            => __('Moments list', 'liquid-glass'),
			'item_published'        => __('Moment published.', 'liquid-glass'),
			'item_published_privately' => __('Moment published privately.', 'liquid-glass'),
			'item_reverted_to_draft'   => __('Moment reverted to draft.', 'liquid-glass'),
			'item_trashed'          => __('Moment moved to Trash.', 'liquid-glass'),
			'item_scheduled'        => __('Moment scheduled.', 'liquid-glass'),
			'item_updated'          => __('Moment updated.', 'liquid-glass'),
			'item_link'             => __('Moment Link', 'liquid-glass'),
			'item_link_description' => __('A link to a Moment.', 'liquid-glass'),
		),
		'public'        => true,
		'has_archive'   => true,
		'show_in_rest'  => true,
		'menu_icon'     => 'dashicons-format-quote',
		'menu_position' => 6,
		'supports'      => array('title', 'editor', 'author', 'comments', 'custom-fields'),
		'rewrite'       => array('slug' => 'shuoshuo'),
	));
}
add_action('init', 'liquid_glass_register_shuoshuo');

function liquid_glass_refresh_rewrites(): void {
	flush_rewrite_rules(false);
	update_option('liquid_glass_rewrite_version', LIQUID_GLASS_VERSION);
}
add_action('after_switch_theme', 'liquid_glass_refresh_rewrites');
add_action('init', static function (): void {
	// Run after registration and WordPress's theme switch check at priority 99.
	if (get_option('liquid_glass_rewrite_version') !== LIQUID_GLASS_VERSION) {
		liquid_glass_refresh_rewrites();
	}
}, 100);

add_action('admin_notices', static function (): void {
	if (!current_user_can('manage_options') || get_option('permalink_structure')) {
		return;
	}
	?>
	<div class="notice notice-info is-dismissible" id="lg-permalink-notice">
		<p>
			<?php esc_html_e('Plain permalinks use query strings, so the Moments archive path may show the home page. Choose Post name or another custom structure to enable the archive URL.', 'liquid-glass'); ?>
			<a href="<?php echo esc_url(admin_url('options-permalink.php')); ?>"><?php esc_html_e('Settings → Permalinks', 'liquid-glass'); ?></a>
		</p>
	</div>
	<?php
});

/**
 * Optionally include shuoshuo in home feed when configured.
 */
function liquid_glass_home_shuoshuo(WP_Query $query): void {
	if (!is_admin() && $query->is_main_query() && $query->is_home() && lg_opt('home_show_shuoshuo', 'false') === 'true') {
		$query->set('post_type', array('post', 'shuoshuo'));
	}
}
add_action('pre_get_posts', 'liquid_glass_home_shuoshuo');

/**
 * AJAX upvote endpoint for shuoshuo posts.
 */
function liquid_glass_upvote_shuoshuo(): void {
	check_ajax_referer('lg_shuoshuo_upvote', 'nonce');
	$post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
	if (!$post_id || get_post_type($post_id) !== 'shuoshuo' || get_post_status($post_id) !== 'publish') {
		wp_send_json_error(array('message' => 'invalid post'), 400);
	}
	global $wpdb;
	$update = $wpdb->prepare(
		"UPDATE {$wpdb->postmeta} SET meta_value = meta_value + 1
		 WHERE post_id = %d AND meta_key = %s ORDER BY meta_id LIMIT 1",
		$post_id,
		'upvote'
	);
	$updated = $wpdb->query($update);
	if ($updated === 0) {
		// Post meta keys are not unique. Serialize first writes to avoid duplicate rows.
		$lock = 'lg_upvote_' . sha1(DB_NAME . ':' . $wpdb->postmeta . ':' . $post_id);
		if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock)) !== 1) {
			wp_send_json_error(array('message' => 'upvote write failed'), 500);
		}
		try {
			$updated = $wpdb->query($update);
			if ($updated === 0) {
				$updated = $wpdb->insert($wpdb->postmeta, array('post_id' => $post_id, 'meta_key' => 'upvote', 'meta_value' => '1'), array('%d', '%s', '%s'));
			}
		} finally {
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
		}
	}
	if ($updated !== 1) {
		wp_send_json_error(array('message' => 'upvote write failed'), 500);
	}
	wp_cache_delete($post_id, 'post_meta');
	$count = $wpdb->get_var($wpdb->prepare(
		"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id LIMIT 1",
		$post_id,
		'upvote'
	));
	if ($count === null) {
		wp_send_json_error(array('message' => 'upvote read failed'), 500);
	}
	wp_send_json_success(array('count' => (int) $count));
}
add_action('wp_ajax_lg_upvote_shuoshuo', 'liquid_glass_upvote_shuoshuo');
add_action('wp_ajax_nopriv_lg_upvote_shuoshuo', 'liquid_glass_upvote_shuoshuo');
