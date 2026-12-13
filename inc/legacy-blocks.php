<?php
/** Load Argon's shipped save functions for posts using the original block names. */

if (!defined('ABSPATH')) {
	exit;
}

add_action('init', function (): void {
	$handle = 'liquid-glass-argon-blocks';
	$base   = get_template_directory_uri() . '/assets/blocks/';
	wp_register_script($handle, $base . 'argon-legacy.js', array('wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element'), LIQUID_GLASS_VERSION, true);
	wp_register_style($handle, $base . 'argon-legacy-editor.css', array('wp-edit-blocks'), LIQUID_GLASS_VERSION);
	foreach (array('alert', 'admonition', 'collapse', 'github', 'timeline', 'progressbar', 'todolist', 'tabpanel') as $type) {
		register_block_type('argon/' . $type, array('editor_script' => $handle, 'editor_style' => $handle));
	}
});

add_action('enqueue_block_editor_assets', function (): void {
	wp_localize_script('liquid-glass-argon-blocks', 'LiquidGlassLegacyBlockStrings', array(
		'提示' => __('Alert', 'liquid-glass'),
		'警告' => __('Admonition', 'liquid-glass'),
		'折叠区块' => __('Collapse Block', 'liquid-glass'),
		'时间线' => __('Timeline', 'liquid-glass'),
		'进度条' => __('Progress Bar', 'liquid-glass'),
		'Github Repo 信息卡' => __('GitHub Repository Card', 'liquid-glass'),
		'Tab 面板' => __('Tab Panel', 'liquid-glass'),
		'Todo List' => __('Todo List', 'liquid-glass'),
		'区块设置' => __('Block Settings', 'liquid-glass'),
		'颜色' => __('Color', 'liquid-glass'),
		'图标' => __('Icon', 'liquid-glass'),
		'Font Awesome 中的图标名，留空则不显示' => __('Font Awesome icon name. Leave blank to hide the icon.', 'liquid-glass'),
		'浏览图标' => __('View icons', 'liquid-glass'),
		'标题' => __('Title', 'liquid-glass'),
		'内容' => __('Content', 'liquid-glass'),
		'部件' => __('Components', 'liquid-glass'),
		'状态' => __('Status', 'liquid-glass'),
		'默认折叠' => __('Collapsed by Default', 'liquid-glass'),
		'左边框' => __('Left Border', 'liquid-glass'),
		'进度 (%)' => __('Progress (%)', 'liquid-glass'),
		'时间' => __('Time', 'liquid-glass'),
		'动画' => __('Animations', 'liquid-glass'),
		'条目内容' => __('Item content…', 'liquid-glass'),
		'+ 添加节点' => __('+ Add Node', 'liquid-glass'),
		'+ 添加条目' => __('+ Add Item', 'liquid-glass'),
		'+ 添加 Tab' => __('+ Add Tab', 'liquid-glass'),
		'移除此项' => __('Remove item', 'liquid-glass'),
		'切换时的淡入动画' => __('Fade animation when switching', 'liquid-glass'),
		'Repo 描述将会显示在这里' => __('The repository description appears here.', 'liquid-glass'),
	));
});

add_filter('block_categories_all', function (array $categories): array {
	$categories[] = array('slug' => 'argon', 'title' => __('Argon', 'liquid-glass'));
	return $categories;
});
