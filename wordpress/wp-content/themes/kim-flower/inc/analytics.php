<?php
/**
 * Google Analytics 4 and click tracking. The measurement ID is set in Appearance > Customize > Analytics. Nothing
 * is loaded while it is empty.
 *
 * Events sent: select_item (a click on a product photo), and cta_click (a click on Mua ngay, Gọi, Đặt qua Zalo or
 * Xem bó hoa này), with the product and the place on the page where the click happened.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return string GA4 measurement ID (G-XXXXXXX), or '' when tracking is off.
 */
function kim_flower_ga_id() {
	$id = trim( (string) kf_text( 'kf_ga_id' ) );
	return preg_match( '/^G-[A-Z0-9]+$/', $id ) ? $id : '';
}

/**
 * The Google tag, in the page head.
 */
function kim_flower_analytics_head() {
	$id = kim_flower_ga_id();
	if ( '' === $id ) {
		return;
	}
	$js = esc_js( $id );
	echo '<script async src="https://www.googletagmanager.com/gtag/js?id=' . esc_attr( $id ) . '"></script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	echo "<script>\n"
		. "  window.dataLayer = window.dataLayer || [];\n"
		. "  function gtag(){dataLayer.push(arguments);}\n"
		. "  gtag('js', new Date());\n"
		. "  gtag('config', '" . $js . "');\n"
		. "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_js above.
}
add_action( 'wp_head', 'kim_flower_analytics_head', 2 );

/**
 * The click script, in the footer. Only loaded when tracking is on.
 */
function kim_flower_track_assets() {
	if ( '' === kim_flower_ga_id() ) {
		return;
	}
	wp_enqueue_script(
		'kim-flower-track',
		get_theme_file_uri( 'assets/js/kim-flower-track.js' ),
		array(),
		kim_flower_asset_version( 'assets/js/kim-flower-track.js' ),
		true
	);
}
add_action( 'wp_enqueue_scripts', 'kim_flower_track_assets' );

/**
 * Data attributes that tell the click script what was clicked.
 *
 * @param string $event        GA4 event name: select_item or cta_click.
 * @param string $cta          Button: buy, call, zalo or view. Empty for a photo.
 * @param int    $product_id   Product ID, or 0.
 * @param string $product_name Product name.
 * @param string $list         Where on the page: shop, product_page, post_page, profile, and so on.
 * @return string Attributes, with a leading space.
 */
function kf_track_attrs( $event, $cta, $product_id, $product_name, $list ) {
	$attrs = ' data-kf-event="' . esc_attr( $event ) . '" data-kf-list="' . esc_attr( $list ) . '"';
	if ( '' !== $cta ) {
		$attrs .= ' data-kf-cta="' . esc_attr( $cta ) . '"';
	}
	if ( $product_id ) {
		$attrs .= ' data-kf-product-id="' . (int) $product_id . '" data-kf-product-name="' . esc_attr( $product_name ) . '"';
	}
	return $attrs;
}

/**
 * Data attributes for a click on a blog post card: a cta_click with the cta "view_post".
 *
 * @param int    $post_id    Post ID.
 * @param string $post_title Post title.
 * @param string $list       Where on the page: blog_list, product_posts, post_related.
 * @return string Attributes, with a leading space.
 */
function kf_track_post_attrs( $post_id, $post_title, $list ) {
	return ' data-kf-event="cta_click" data-kf-cta="view_post" data-kf-list="' . esc_attr( $list ) . '"'
		. ' data-kf-post-id="' . (int) $post_id . '" data-kf-post-title="' . esc_attr( $post_title ) . '"';
}

/**
 * A product page view is sent as view_item, the GA4 ecommerce event for a product. A product without a price is sent
 * without a value.
 */
function kim_flower_view_item_tracking() {
	if ( '' === kim_flower_ga_id() || ! is_singular( 'product' ) || ! function_exists( 'wc_get_product' ) ) {
		return;
	}
	$product = wc_get_product( get_queried_object_id() );
	if ( ! $product ) {
		return;
	}

	$has_price = '' !== (string) $product->get_price();
	$price     = $has_price ? (float) $product->get_price() : 0;
	$item      = array(
		'item_id'   => (string) $product->get_id(),
		'item_name' => $product->get_name(),
	);
	$params    = array(
		'currency' => 'VND',
		'items'    => array( $has_price ? $item + array( 'price' => $price ) : $item ),
	);
	if ( $has_price ) {
		$params['value'] = $price;
	}

	echo '<script>if(typeof window.gtag==="function"){window.gtag("event","view_item",' . wp_json_encode( $params ) . ');}</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode output.
}
add_action( 'wp_footer', 'kim_flower_view_item_tracking', 5 );

