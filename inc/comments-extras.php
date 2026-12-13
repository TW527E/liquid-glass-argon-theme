<?php
/**
 * Comment enhancements: pinned comment sorting, author badge, and reply email notifications.
 * Preserves legacy Argon comment meta keys (`pinned`, `enable_mailnotice`).
 */

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Sort pinned top-level comments to the top while preserving chronological order among peers.
 *
 * @param WP_Comment[] $comments
 * @return WP_Comment[]
 */
function liquid_glass_sort_pinned_comments(array $comments): array {
	usort($comments, function (WP_Comment $a, WP_Comment $b): int {
		if ((int) $a->comment_parent !== 0 || (int) $b->comment_parent !== 0) {
			return 0;
		}
		$ap = get_comment_meta((int) $a->comment_ID, 'pinned', true) === 'true' ? 1 : 0;
		$bp = get_comment_meta((int) $b->comment_ID, 'pinned', true) === 'true' ? 1 : 0;
		if ($ap !== $bp) {
			return $bp <=> $ap;
		}
		return strcmp((string) $a->comment_date_gmt, (string) $b->comment_date_gmt);
	});
	return $comments;
}
add_filter('comments_array', 'liquid_glass_sort_pinned_comments', 20);

/**
 * Save reply email notification opt-in when a comment is posted.
 */
function liquid_glass_save_comment_mailnotice(int $comment_id): void {
	$enabled = isset($_POST['comment_post_mailnotice']) && $_POST['comment_post_mailnotice'] === 'true';
	update_comment_meta($comment_id, 'enable_mailnotice', $enabled ? 'true' : 'false');
}
add_action('comment_post', 'liquid_glass_save_comment_mailnotice', 10, 1);

/**
 * Generate an HMAC token for one-click unsubscribe links.
 */
function liquid_glass_unsub_token(int $comment_id): string {
	return hash_hmac('sha256', 'lg_unsub_' . $comment_id, wp_salt('nonce'));
}

/**
 * Send email notification to parent comment author when a reply is approved.
 */
function liquid_glass_notify_parent_on_reply(int $comment_id, $comment_approved): void {
	if ($comment_approved !== 1 && $comment_approved !== '1' && $comment_approved !== 'approve') {
		return;
	}
	$comment = get_comment($comment_id);
	if (!$comment || (int) $comment->comment_parent === 0) {
		return;
	}
	$parent = get_comment((int) $comment->comment_parent);
	if (!$parent || empty($parent->comment_author_email)) {
		return;
	}
	if (get_comment_meta((int) $parent->comment_ID, 'enable_mailnotice', true) !== 'true') {
		return;
	}
	if (strcasecmp((string) $parent->comment_author_email, (string) $comment->comment_author_email) === 0) {
		return;
	}
	if (get_comment_meta($comment_id, 'lg_mailnotice_sent', true) === '1') {
		return;
	}

	$post      = get_post((int) $comment->comment_post_ID);
	$site_name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
	$post_name = $post ? wp_specialchars_decode(get_the_title($post), ENT_QUOTES) : $site_name;
	$link      = get_comment_link($comment);
	$unsub_url = add_query_arg(
		array(
			'lg_unsub_comment' => (int) $parent->comment_ID,
			'token'            => liquid_glass_unsub_token((int) $parent->comment_ID),
		),
		home_url('/')
	);

	/* translators: 1: site name, 2: post title */
	$subject = sprintf(__('[%1$s] New reply on "%2$s"', 'liquid-glass'), $site_name, $post_name);
	$message = sprintf(
		/* translators: 1: parent author, 2: reply author, 3: post title, 4: reply content, 5: comment URL, 6: unsubscribe URL */
		__("Hi %1\$s,\n\n%2\$s replied to your comment on \"%3\$s\":\n\n%4\$s\n\nView reply: %5\$s\nUnsubscribe from future replies to this comment: %6\$s\n", 'liquid-glass'),
		$parent->comment_author,
		$comment->comment_author,
		$post_name,
		wp_strip_all_tags($comment->comment_content),
		$link,
		$unsub_url
	);

	if (wp_mail($parent->comment_author_email, $subject, $message)) {
		update_comment_meta($comment_id, 'lg_mailnotice_sent', '1');
	}
}
add_action('comment_post', 'liquid_glass_notify_parent_on_reply', 20, 2);
add_action('wp_set_comment_status', function (int $comment_id, string $status): void {
	if ($status === 'approve') {
		liquid_glass_notify_parent_on_reply($comment_id, 1);
	}
}, 20, 2);

/**
 * Handle one-click unsubscribe links safely.
 */
function liquid_glass_handle_comment_unsub(): void {
	if (!isset($_GET['lg_unsub_comment'], $_GET['token'])) {
		return;
	}
	$comment_id = absint($_GET['lg_unsub_comment']);
	$token      = sanitize_text_field(wp_unslash((string) $_GET['token']));
	if ($comment_id > 0 && hash_equals(liquid_glass_unsub_token($comment_id), $token)) {
		update_comment_meta($comment_id, 'enable_mailnotice', 'false');
		wp_die(
			esc_html__('You have been unsubscribed from reply notifications for this comment.', 'liquid-glass'),
			esc_html__('Unsubscribed', 'liquid-glass'),
			array('response' => 200)
		);
	}
	wp_die(
		esc_html__('Invalid or expired unsubscribe link.', 'liquid-glass'),
		esc_html__('Invalid Link', 'liquid-glass'),
		array('response' => 400)
	);
}
add_action('template_redirect', 'liquid_glass_handle_comment_unsub');

/**
 * Comment length limit in characters. 0 means no limit; users who can moderate are never limited.
 */
function liquid_glass_comment_max_length(): int {
	if (current_user_can('moderate_comments')) {
		return 0;
	}
	return max(0, min(65525, (int) lg_opt('comment_max_length', '1000')));
}

/**
 * Enforce the limit server-side through core's own length check ("Your comment is too long.").
 */
function liquid_glass_comment_field_max_lengths(array $lengths): array {
	$max = liquid_glass_comment_max_length();
	if ($max > 0) {
		$lengths['comment_content'] = min((int) ($lengths['comment_content'] ?? 65525), $max);
	}
	return $lengths;
}
add_filter('wp_get_comment_fields_max_lengths', 'liquid_glass_comment_field_max_lengths');
