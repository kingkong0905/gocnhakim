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
		KIM_FLOWER_VERSION
	);
	wp_enqueue_style(
		'kim-flower-wp',
		get_theme_file_uri( 'assets/css/kim-flower-wp.css' ),
		array( 'kim-flower' ),
		KIM_FLOWER_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'kim_flower_assets' );

/**
 * The shop pages have their own layout, so WooCommerce's default styles are not loaded.
 */
add_filter( 'woocommerce_enqueue_styles', '__return_empty_array' );
