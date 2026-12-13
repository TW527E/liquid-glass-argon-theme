<?php
/**
 * Accessible search form with real <input type="search"> and icon submit button.
 */

if (!defined('ABSPATH')) {
	exit;
}

$uid = wp_unique_id('lg-search-');
?>
<form role="search" method="get" class="lg-search-form" action="<?php echo esc_url(home_url('/')); ?>">
	<label class="lg-sr-only" for="<?php echo esc_attr($uid); ?>"><?php esc_html_e('Search posts', 'liquid-glass'); ?></label>
	<input
		id="<?php echo esc_attr($uid); ?>"
		type="search"
		class="lg-field lg-search-form__input"
		name="s"
		value="<?php echo esc_attr(get_search_query()); ?>"
		placeholder="<?php esc_attr_e('Search…', 'liquid-glass'); ?>"
		autocomplete="off"
	/>
	<button
		type="submit"
		class="lg-search-form__submit"
		aria-label="<?php esc_attr_e('Submit search', 'liquid-glass'); ?>"
		data-lg-cursor="highlight"
	>
		<?php echo liquid_glass_icon('search'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</button>
</form>
