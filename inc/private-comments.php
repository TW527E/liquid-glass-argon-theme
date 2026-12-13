<?php
/** Preserve the visibility of approved private comments migrated from Argon. */

if (!defined('ABSPATH')) {
	exit;
}

function liquid_glass_argon_comment_cookie(): string {
	$value = $_COOKIE['argon_user_token'] ?? '';
	$value = is_string($value) ? wp_unslash($value) : '';
	return strlen($value) === 32 ? $value : '';
}

function liquid_glass_private_comment_token(int $comment_id): string {
	$value = $comment_id > 0 ? get_comment_meta($comment_id, 'private_mode', true) : '';
	return is_string($value) && strlen($value) === 32 ? $value : '';
}

function liquid_glass_can_view_private_comment(int $comment_id): bool {
	$token = liquid_glass_private_comment_token($comment_id);
	return $token === '' || current_user_can('manage_options') || hash_equals($token, liquid_glass_argon_comment_cookie());
}

function liquid_glass_private_comments_where(string $cookie = ''): string {
	global $wpdb;
	$exclude = "private_comment.comment_id = {$wpdb->comments}.comment_ID
		AND private_comment.meta_key = 'private_mode' AND OCTET_LENGTH(private_comment.meta_value) = 32";
	if ($cookie !== '') {
		$exclude .= $wpdb->prepare(' AND BINARY private_comment.meta_value <> %s', $cookie);
	}
	return "NOT EXISTS (SELECT 1 FROM {$wpdb->commentmeta} AS private_comment WHERE $exclude)";
}

add_action('pre_get_comments', function (WP_Comment_Query $query): void {
	// Core caches comment IDs and descendant IDs by recognized query arguments.
	$query->query_var_defaults['liquid_glass_private_scope'] = '';
	$query->query_vars['liquid_glass_private_scope'] = current_user_can('manage_options')
		? 'admin' : hash('sha256', liquid_glass_argon_comment_cookie());
});

add_filter('comments_clauses', function (array $clauses): array {
	if (!current_user_can('manage_options')) {
		$clauses['where'] .= ($clauses['where'] === '' ? '' : ' AND ') . liquid_glass_private_comments_where(liquid_glass_argon_comment_cookie());
	}
	return $clauses;
});

add_filter('comment_feed_where', function (string $where): string {
	return $where . ' AND ' . liquid_glass_private_comments_where();
});

add_filter('rest_request_before_callbacks', function ($response, $handler, WP_REST_Request $request) {
	if (preg_match('~^/wp/v2/comments/\d+$~D', $request->get_route()) && !liquid_glass_can_view_private_comment((int) $request['id'])) {
		return new WP_Error('rest_comment_invalid_id', __('Invalid comment ID.'), array('status' => 404));
	}
	return $response;
}, 10, 3);

add_action('send_headers', function (): void {
	if (liquid_glass_argon_comment_cookie() !== '') {
		nocache_headers();
	}
});

add_filter('rest_send_nocache_headers', function (bool $send): bool {
	return $send || liquid_glass_argon_comment_cookie() !== '';
});

add_filter('pre_comment_approved', function ($approved, array $data) {
	if (!liquid_glass_can_view_private_comment((int) ($data['comment_parent'] ?? 0))) {
		return new WP_Error('lg_private_comment_parent', __('Invalid comment ID.'), array('status' => 404));
	}
	return $approved;
}, 10, 2);

function liquid_glass_inherit_private_comment(array $data, bool $slashed = false): array {
	$token = liquid_glass_private_comment_token((int) ($data['comment_parent'] ?? 0));
	if ($token !== '') {
		$data['comment_meta']['private_mode'] = $slashed ? wp_slash($token) : $token;
	}
	return $data;
}

add_filter('preprocess_comment', function (array $data): array {
	return liquid_glass_inherit_private_comment($data, true);
});

add_filter('rest_pre_insert_comment', function ($data) {
	return is_array($data) ? liquid_glass_inherit_private_comment($data) : $data;
});
