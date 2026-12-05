<?php
/**
 * Shop product list: newest Instagram post first.
 *
 * The sync stores the post's time in _ig_timestamp. Products without that value (for example products created by
 * hand) are not listed. The next sync adds the value to products that were created before it existed.
 *
 * @package kim_flower
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param array $args Extra WP_Query arguments, such as posts_per_page or post__not_in.
 * @return WP_Query
 */
function kf_shop_query( array $args = array() ) {
	return new WP_Query(
		array_merge(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 24,
				'meta_key'       => '_ig_timestamp',
				'orderby'        => array(
					'meta_value_num' => 'DESC',
					'ID'             => 'DESC',
				),
				'no_found_rows'  => true,
			),
			$args
		)
	);
}
