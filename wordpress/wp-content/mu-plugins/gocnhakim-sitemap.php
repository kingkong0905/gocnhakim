<?php
/**
 * Plugin Name: gocnhakim Sitemap
 * Description: Keeps the sitemap at /wp-sitemap.xml to posts, products and the main pages.
 *
 * WordPress builds the sitemap itself. This file only chooses what goes in it: no taxonomy pages, no author page
 * (it shows the username), and no WooCommerce account pages (cart, checkout, my account) or the sample page.
 *
 * @package gocnhakim
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Posts, pages and products only.
add_filter(
	'wp_sitemaps_post_types',
	static function ( $post_types ) {
		return array_intersect_key( $post_types, array_flip( array( 'post', 'page', 'product' ) ) );
	}
);

// No taxonomy sitemaps (categories, product categories, product tags) and no author sitemap.
add_filter(
	'wp_sitemaps_add_provider',
	static function ( $provider, $name ) {
		return in_array( $name, array( 'taxonomies', 'users' ), true ) ? false : $provider;
	},
	10,
	2
);

// Leave out the pages that are not content: cart, checkout, my account, and the sample page.
add_filter(
	'wp_sitemaps_posts_query_args',
	static function ( $args, $post_type ) {
		if ( 'page' !== $post_type ) {
			return $args;
		}

		$exclude = array();
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $key ) {
				$id = (int) wc_get_page_id( $key );
				if ( $id > 0 ) {
					$exclude[] = $id;
				}
			}
		}
		$sample = get_page_by_path( 'sample-page' );
		if ( $sample ) {
			$exclude[] = $sample->ID;
		}

		if ( $exclude ) {
			$args['post__not_in'] = array_merge(
				isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(),
				$exclude
			);
		}
		return $args;
	},
	10,
	2
);
