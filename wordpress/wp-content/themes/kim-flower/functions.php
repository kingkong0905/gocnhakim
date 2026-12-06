<?php
/**
 * Kim Flower theme setup.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KIM_FLOWER_VERSION', '1.0.0' );

require_once get_template_directory() . '/inc/icons.php';
require_once get_template_directory() . '/inc/template-tags.php';
require_once get_template_directory() . '/inc/customizer.php';
require_once get_template_directory() . '/inc/avatar.php';
require_once get_template_directory() . '/inc/shop-query.php';
require_once get_template_directory() . '/inc/load-more.php';
require_once get_template_directory() . '/inc/gallery.php';
require_once get_template_directory() . '/inc/post-product.php';
require_once get_template_directory() . '/inc/analytics.php';
require_once get_template_directory() . '/inc/seo.php';

function kim_flower_setup() {
	load_theme_textdomain( 'kim-flower', get_template_directory() . '/languages' );

	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'woocommerce' );
	add_theme_support(
		'html5',
		array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' )
	);
}
add_action( 'after_setup_theme', 'kim_flower_setup' );

/**
 * Fonts and the design stylesheet. The design uses Cormorant Garamond for headings and DM Sans for text.
 */
function kim_flower_assets() {
	wp_enqueue_style(
		'kim-flower-fonts',
		'https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=DM+Sans:wght@400;500;600;700&display=swap',
		array(),
		null
	);
	wp_enqueue_style(
		'kim-flower',
		get_theme_file_uri( 'assets/css/kim-flower.css' ),
		array( 'kim-flower-fonts' ),
		kim_flower_asset_version( 'assets/css/kim-flower.css' )
	);
	wp_enqueue_style(
		'kim-flower-wp',
		get_theme_file_uri( 'assets/css/kim-flower-wp.css' ),
		array( 'kim-flower' ),
		kim_flower_asset_version( 'assets/css/kim-flower-wp.css' )
	);
}
add_action( 'wp_enqueue_scripts', 'kim_flower_assets' );

/**
 * The shop pages have their own layout, so WooCommerce's default styles are not loaded.
 */
add_filter( 'woocommerce_enqueue_styles', '__return_empty_array' );

/**
 * Version of a theme file: its modified time, so a changed file is loaded again.
 *
 * @param string $relative Path inside the theme.
 * @return string
 */
function kim_flower_asset_version( $relative ) {
	$path = get_theme_file_path( $relative );
	return file_exists( $path ) ? (string) filemtime( $path ) : KIM_FLOWER_VERSION;
}

/**
 * jQuery loads at the end of the page, so it does not hold up the first paint.
 */
function kim_flower_scripts_in_footer() {
	if ( is_admin() ) {
		return;
	}
	$scripts = wp_scripts();
	foreach ( array( 'jquery', 'jquery-core', 'jquery-migrate' ) as $handle ) {
		if ( isset( $scripts->registered[ $handle ] ) ) {
			$scripts->add_data( $handle, 'group', 1 );
		}
	}
	// Scripts that need jQuery move too. Otherwise WordPress keeps jQuery in the head for them.
	foreach ( $scripts->registered as $handle => $script ) {
		if ( in_array( 'jquery', (array) $script->deps, true ) ) {
			$scripts->add_data( $handle, 'group', 1 );
		}
	}
}
add_action( 'wp_enqueue_scripts', 'kim_flower_scripts_in_footer', 100 );

/**
 * WooCommerce's order tracking scripts are for checkout. Visitors order through Instagram, so they are not loaded.
 */
function kim_flower_drop_tracking_scripts() {
	wp_dequeue_script( 'wc-order-attribution' );
	wp_dequeue_script( 'sourcebuster-js' );
}
add_action( 'wp_enqueue_scripts', 'kim_flower_drop_tracking_scripts', 100 );

/**
 * Connections to the font servers and to the photo domain start early, before the stylesheets ask for them.
 */
function kim_flower_preconnect() {
	echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
	echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
	$settings = get_option( 'gocnhakim_ig_settings', array() );
	if ( is_array( $settings ) && ! empty( $settings['r2_enabled'] ) && ! empty( $settings['r2_public_url'] ) ) {
		$host = wp_parse_url( (string) $settings['r2_public_url'], PHP_URL_HOST );
		if ( $host ) {
			echo '<link rel="preconnect" href="https://' . esc_attr( $host ) . '" crossorigin>' . "\n";
		}
	}
}
add_action( 'wp_head', 'kim_flower_preconnect', 1 );
