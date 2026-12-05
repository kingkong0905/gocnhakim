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

/**
* Product page: visitors can open a product the sync created without a price (a draft with _ig_auto_draft = 1),
* the same as any other product. Other drafts stay hidden. kf_shop_where() limits the drafts.
*
* @param WP_Query $query Main query.
*/
function kf_allow_auto_draft_product( $query ) {
	if ( is_admin() || ! $query->is_main_query() || ! kf_is_product_request( $query ) ) {
		return;
	}

	$query->set( 'post_status', array( 'publish', 'draft' ) );
	$query->set( 'kf_shop', true );
}
add_action( 'pre_get_posts', 'kf_allow_auto_draft_product' );

/**
* WordPress drops drafts before the page is built, so a visitor gets 404 for a product without a price. This loads
* that one product when it is a draft the sync created (_ig_auto_draft = 1). Other drafts stay hidden.
*
* @param array    $posts Posts the query found.
* @param WP_Query $query Query.
* @return array
*/
function kf_load_auto_draft_product( $posts, $query ) {
	if ( ! empty( $posts ) || is_admin() || ! $query->is_main_query() || ! kf_is_product_request( $query ) ) {
		return $posts;
	}

	global $wpdb;
	if ( $query->get( 'p' ) ) {
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_ig_auto_draft' AND m.meta_value = '1' WHERE p.post_type = 'product' AND p.post_status = 'draft' AND p.ID = %d LIMIT 1", (int) $query->get( 'p' ) ) );
	} else {
		$name = (string) ( $query->get( 'name' ) ? $query->get( 'name' ) : $query->get( 'product' ) );
		if ( '' === $name ) {
			return $posts;
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_ig_auto_draft' AND m.meta_value = '1' WHERE p.post_type = 'product' AND p.post_status = 'draft' AND p.post_name = %s LIMIT 1", $name ) );
	}

	return $id ? array( get_post( $id ) ) : $posts;
}
add_filter( 'the_posts', 'kf_load_auto_draft_product', 10, 2 );

/**
* Is this a request for a product page? WP_Query::is_singular() is false when the post was not found, so the
* query variables are checked instead.
*
* @param WP_Query $query Query.
* @return bool
*/
function kf_is_product_request( $query ) {
	return 'product' === $query->get( 'post_type' ) || (bool) $query->get( 'product' );
}
