<?php
/**
 * Optional dashboard setup for Liquid Glass. Pages are identified by template, not title.
 */

if (!defined('ABSPATH')) {
	exit;
}

function liquid_glass_starter_pages(): array {
	$pages = array(
		'shuoshuo.php' => array('title' => __('Moments', 'liquid-glass')),
		'timeline.php' => array('title' => __('Timeline', 'liquid-glass')),
		'msgboard.php' => array('title' => __('Guestbook', 'liquid-glass')),
	);
	$existing = get_posts(array(
		'post_type'      => 'page',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'meta_key'       => '_wp_page_template',
		'meta_value'     => array_keys($pages),
		'meta_compare'   => 'IN',
		'update_post_term_cache' => false,
	));
	foreach ($existing as $page) {
		$template = get_page_template_slug($page);
		if (isset($pages[$template]) && empty($pages[$template]['published'])) {
			$pages[$template]['id'] = $page->ID;
			$pages[$template]['published'] = $page->post_status === 'publish';
		}
	}
	return $pages;
}

function liquid_glass_starter_menu(array $pages, array &$created): ?WP_Error {
	$locations = get_nav_menu_locations();
	if (!empty($locations['toolbar_menu'])) {
		return null;
	}
	$title = __('Top Navigation', 'liquid-glass');
	$menu  = wp_get_nav_menu_object($title);
	$id    = $menu ? $menu->term_id : wp_create_nav_menu($title);
	if (is_wp_error($id)) {
		return $id;
	}
	if (!$menu) {
		$created[] = $title;
	}

	// Reuse an unassigned menu or resume an interrupted setup without duplicating links.
	$urls = array_map('untrailingslashit', wp_list_pluck(wp_get_nav_menu_items($id), 'url'));
	$links = array(array(
		'menu-item-type'  => 'custom',
		'menu-item-title' => __('Home', 'liquid-glass'),
		'menu-item-url'   => home_url('/'),
	));
	foreach ($pages as $page) {
		$links[] = array(
			'menu-item-type'      => 'post_type',
			'menu-item-object'    => 'page',
			'menu-item-object-id' => $page['id'],
			'menu-item-url'       => get_permalink($page['id']),
		);
	}
	foreach ($links as $link) {
		if (in_array(untrailingslashit($link['menu-item-url']), $urls, true)) {
			continue;
		}
		$result = wp_update_nav_menu_item($id, 0, $link + array('menu-item-status' => 'publish'));
		if (is_wp_error($result)) {
			return $result;
		}
	}
	$locations['toolbar_menu'] = $id;
	set_theme_mod('nav_menu_locations', $locations);
	if (!has_nav_menu('toolbar_menu')) {
		return new WP_Error('lg_menu', __('Could not assign Top Navigation. Please check the menu locations.', 'liquid-glass'));
	}
	return null;
}

function liquid_glass_create_starters(array &$created): ?WP_Error {
	$pages = liquid_glass_starter_pages();
	foreach ($pages as $template => $page) {
		if (isset($page['id'])) {
			continue;
		}
		$id = wp_insert_post(array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_title'     => $page['title'],
			'page_template'  => $template,
			'comment_status' => $template === 'msgboard.php' ? 'open' : 'closed',
		), true);
		if (is_wp_error($id)) {
			return $id;
		}
		$created[] = $page['title'];
		$pages[$template]['id'] = $id;
	}
	if (in_array(false, array_column($pages, 'published'), true)) {
		return new WP_Error('lg_unpublished', __('An existing page is not public. Review and publish it before adding it to Top Navigation.', 'liquid-glass'));
	}
	return liquid_glass_starter_menu($pages, $created);
}

add_action('admin_post_liquid_glass_onboarding', static function (): void {
	if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !current_user_can('manage_options')) {
		wp_die(esc_html__('You cannot run this setup.', 'liquid-glass'), '', array('response' => 403));
	}
	check_admin_referer('liquid_glass_onboarding', 'lg_setup_nonce');
	if (isset($_POST['dismiss'])) {
		update_option('liquid_glass_onboarding_dismissed', '1', false);
	} else {
		if (!current_user_can('publish_pages') || !current_user_can('edit_theme_options')) {
			wp_die(esc_html__('You cannot run this setup.', 'liquid-glass'), '', array('response' => 403));
		}
		// Two tabs can submit before either one has saved the page templates.
		global $wpdb;
		$lock = 'lg_setup_' . sha1(DB_NAME . $wpdb->prefix);
		$created = array();
		$had_menu = has_nav_menu('toolbar_menu');
		if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) === 1) {
			try {
				$error = liquid_glass_create_starters($created);
			} finally {
				$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
			}
		} else {
			$error = new WP_Error('lg_busy', __('Setup is already running. Check the list again in a moment.', 'liquid-glass'));
		}
		/* translators: %s: names of newly created pages and menus. */
		$message = $created ? sprintf(__('Created %s.', 'liquid-glass'), implode(', ', $created)) : '';
		if ($error) {
			$message .= ' ' . $error->get_error_message();
		} elseif (!$had_menu) {
			$message .= ' ' . __('Top Navigation assigned.', 'liquid-glass');
		} elseif (!$message) {
			$message = __('The pages and Top Navigation are already in place.', 'liquid-glass');
		}
		set_transient('lg_setup_result_' . get_current_user_id(), array($message, (bool) $error), MINUTE_IN_SECONDS);
	}
	wp_safe_redirect(wp_get_referer() ?: admin_url());
	exit;
});

add_action('admin_enqueue_scripts', static function (): void {
	if (!current_user_can('manage_options') || get_option('liquid_glass_onboarding_dismissed') ||
		!in_array(get_current_screen()->id, array('dashboard', 'appearance_page_liquid-glass-settings'), true)) {
		return;
	}
	wp_add_inline_style('common', '
		#lg-onboarding ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 250px), 1fr)); gap: 6px 16px; max-width: 960px }
		#lg-onboarding li { display: flex; gap: 5px; margin: 0 }
		#lg-onboarding .dashicons-yes-alt { color: #008a20 }
		#lg-onboarding form p { display: flex; align-items: center; flex-wrap: wrap; gap: 8px }
	');
	add_action('admin_notices', 'liquid_glass_onboarding_notice');
});

function liquid_glass_onboarding_notice(): void {
	$key = 'lg_setup_result_' . get_current_user_id();
	$result = get_transient($key);
	if ($result) {
		delete_transient($key);
	}
	$profile = lg_opt('sidebar_auther_name') && lg_opt('sidebar_auther_image') && lg_opt('sidebar_author_description');
	$first   = get_post(1);
	$sample  = $first && $first->post_type === 'post' && $first->post_status === 'publish'
		&& in_array($first->post_name, array('hello-world', sanitize_title(_x('hello-world', 'Default post slug'))), true)
		&& $first->post_modified === $first->post_date;
	$steps = array(
		array($profile, __('Set your profile name, photo and bio', 'liquid-glass'), admin_url('themes.php?page=liquid-glass-settings#lg-home')),
		array(!$sample, __('Delete the sample post', 'liquid-glass'), $sample ? get_edit_post_link($first->ID) : ''),
	);
	foreach (liquid_glass_starter_pages() as $page) {
		/* translators: %s: page name. */
		$steps[] = array($page['published'] ?? false, sprintf(__('Publish the %s page', 'liquid-glass'), $page['title']),
			isset($page['id']) ? get_edit_post_link($page['id']) : admin_url('post-new.php?post_type=page'));
	}
	$steps[] = array(has_nav_menu('toolbar_menu'), __('Assign Top Navigation', 'liquid-glass'), admin_url('nav-menus.php?action=locations'));
	$complete = !in_array(false, array_column($steps, 0), true);
	if ($complete && !$result) {
		return;
	}
	$type = !$result ? 'info' : ($result[1] ? 'warning' : 'success');
	?>
	<div class="notice notice-<?php echo esc_attr($type); ?> is-dismissible" id="<?php echo $complete ? 'lg-setup-result' : 'lg-onboarding'; ?>">
		<?php if ($result) : ?>
			<p role="status"><?php echo esc_html($result[0]); ?></p>
		<?php endif; ?>
		<?php if (!$complete) : ?>
			<p><strong><?php esc_html_e('Get started with Liquid Glass', 'liquid-glass'); ?></strong></p>
			<ul>
				<?php foreach ($steps as [$done, $label, $url]) : ?>
					<li>
						<span class="dashicons <?php echo $done ? 'dashicons-yes-alt' : 'dashicons-minus'; ?>" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php echo esc_html($done ? __('Done', 'liquid-glass') : __('To do', 'liquid-glass')); ?></span>
						<?php if ($done || !$url) : ?>
							<?php echo esc_html($label); ?>
						<?php else : ?>
							<a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
				<input type="hidden" name="action" value="liquid_glass_onboarding" />
				<?php wp_nonce_field('liquid_glass_onboarding', 'lg_setup_nonce'); ?>
				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e('Create missing pages and menu', 'liquid-glass'); ?></button>
					<?php esc_html_e('Only missing pages are published. Your existing navigation and posts stay in place.', 'liquid-glass'); ?>
				</p>
				<button type="submit" class="notice-dismiss" name="dismiss" value="1"><span class="screen-reader-text"><?php esc_html_e('Dismiss setup', 'liquid-glass'); ?></span></button>
			</form>
		<?php endif; ?>
	</div>
	<?php
}
