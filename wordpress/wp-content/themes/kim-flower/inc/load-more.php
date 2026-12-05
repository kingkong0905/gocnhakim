<?php
/**
 * "Scroll to load more" for the shop and the blog. The first page is rendered by the server. When the visitor
 * scrolls to the sentinel at the bottom, assets/js/kim-flower-load-more.js fetches the next page and appends its
 * items. Without JavaScript, a link to the next page is shown.
 *
 * The page number is kf_page, not paged. WordPress answers ?paged=2 on a static page with a 404 or a redirect.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page number from the URL (?kf_page=2).
 *
 * @return int
 */
function kf_current_page() {
	return isset( $_GET['kf_page'] ) ? max( 1, absint( wp_unslash( $_GET['kf_page'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page number.
}

/**
 * Sentinel that triggers the next load. When there is no next page, only the bottom spacing is printed.
 *
 * @param int $max_pages    Total pages.
 * @param int $current_page Page shown now.
 */
function kf_load_more_sentinel( $max_pages, $current_page ) {
	$max_pages    = (int) $max_pages;
	$current_page = (int) $current_page;
	if ( $max_pages <= $current_page ) {
		echo '<div class="pb-16"></div>';
		return;
	}

	$base     = is_front_page() ? kf_shop_url() : kf_blog_url();
	$next_url = add_query_arg( 'kf_page', $current_page + 1, remove_query_arg( 'kf_page', $base ) );

	echo '<div class="pb-16" data-kf-sentinel data-kf-next="' . esc_attr( (string) ( $current_page + 1 ) ) . '" data-kf-max="' . esc_attr( (string) $max_pages ) . '"></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributes are escaped above.
	echo '<noscript><p class="pb-16 text-center"><a href="' . esc_url( $next_url ) . '">' . esc_html__( 'Xem thêm', 'kim-flower' ) . '</a></p></noscript>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
}

/**
 * Loads the scroll script on the shop and the blog only.
 */
function kim_flower_load_more_assets() {
	if ( ! is_front_page() && ! is_home() ) {
		return;
	}
	wp_enqueue_script(
		'kim-flower-load-more',
		get_theme_file_uri( 'assets/js/kim-flower-load-more.js' ),
		array(),
		kim_flower_asset_version( 'assets/js/kim-flower-load-more.js' ),
		true
	);
}
add_action( 'wp_enqueue_scripts', 'kim_flower_load_more_assets' );
