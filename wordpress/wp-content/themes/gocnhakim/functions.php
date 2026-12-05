<?php
/**
 * Theme setup for gocnhakim.
 *
 * @package gocnhakim
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GOCNHAKIM_VERSION', '1.0.0' );

/**
 * Register theme features and menus.
 */
function gocnhakim_setup() {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'woocommerce' );
	add_theme_support(
		'html5',
		array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' )
	);

	register_nav_menus(
		array(
			'primary' => __( 'Primary menu', 'gocnhakim' ),
		)
	);
}
add_action( 'after_setup_theme', 'gocnhakim_setup' );

/**
 * Load the theme stylesheet.
 */
function gocnhakim_enqueue_assets() {
	wp_enqueue_style(
		'gocnhakim-style',
		get_stylesheet_uri(),
		array(),
		GOCNHAKIM_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'gocnhakim_enqueue_assets' );
