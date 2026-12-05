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
				'post_status'    => array( 'publish', 'draft' ),
				'kf_shop'        => true,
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

/**
* Keeps drafts out of the shop, except the drafts the sync made for lack of a price (_ig_auto_draft = 1).
*
* @param string   $where SQL WHERE clause.
* @param WP_Query $query Query.
* @return string
*/
function kf_shop_where( $where, $query ) {
	if ( ! $query->get( 'kf_shop' ) ) {
		return $where;
	}

	global $wpdb;
	$posts = $wpdb->posts;
	$meta  = $wpdb->postmeta;

	return $where . " AND ( {$posts}.post_status = 'publish' OR ( {$posts}.post_status = 'draft' AND EXISTS ( SELECT 1 FROM {$meta} pm WHERE pm.post_id = {$posts}.ID AND pm.meta_key = '_ig_auto_draft' AND pm.meta_value = '1' ) ) )";
}
add_filter( 'posts_where', 'kf_shop_where', 10, 2 );
